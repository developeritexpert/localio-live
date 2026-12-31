<?php

namespace App\Services;

use App\Http\Controllers\Admin\ContentGenerationController;
use App\Models\AiBatchJob;
use App\Models\AiContentQueue;
use DomainException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

/** Private, single-host work manifests. The scheduler owns the shared import lock. */
final class BatchWorkQueue
{
    public const DIRECT_LIMIT = 25;
    public const MAX_IDS = 25000;
    private const SLICE = 50;
    private const RETENTION = 48 * 3600;
    private const ACTIVE = ['queued', 'running', 'finalizing'];
    private const PART_BYTES = 16 * 1024 * 1024;

    private function root(): string
    {
        return storage_path('app/batch_work');
    }

    private function locked(callable $fn, bool $skipBusy = false)
    {
        $dir = $this->root();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Private batch storage unavailable.');
        }
        $lock = fopen("$dir/.lock", 'c');
        try {
            if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
                if ($skipBusy) {
                    return false;
                }
                throw new DomainException('Batch processor busy. Please retry shortly.');
            }
            return $fn();
        } finally {
            if ($lock) {
                fclose($lock);
            }
        }
    }

    private function save(array $task): void
    {
        $path = $this->root().'/'.$task['id'].'.json';
        $json = json_encode($task, JSON_THROW_ON_ERROR);
        if (file_put_contents("$path.tmp", $json) !== strlen($json) || !rename("$path.tmp", $path)) {
            throw new RuntimeException('Cannot checkpoint batch work.');
        }
    }

    private function tasks(): iterable
    {
        foreach (glob($this->root().'/*.json') as $path) {
            $raw = @file_get_contents($path);
            if ($raw !== false) {
                yield json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            }
        }
    }

    private function owned(int $owner, string $id): array
    {
        foreach ($this->tasks() as $task) {
            if ($task['id'] === $id && $task['owner'] === $owner && !$this->expired($task)) {
                return $task;
            }
        }
        throw new DomainException('Task unavailable or expired.');
    }

    private function expired(array $task): bool
    {
        return !in_array($task['status'], self::ACTIVE, true) && $task['updated'] + self::RETENTION <= time();
    }

    /** Businesses accepted for manual creation before their queue rows exist. */
    public function pendingCreationIds(): array
    {
        foreach ($this->tasks() as $task) {
            if ($task['kind'] === 'create' && in_array($task['status'], self::ACTIVE, true)) {
                // enqueue() allows only one active creation task across administrators.
                return array_slice($task['ids'], $task['cursor']);
            }
        }

        return [];
    }

    public function history(int $owner, bool $translations = false): array
    {
        $rows = [];
        foreach ($this->tasks() as $task) {
            if (str_starts_with($task['kind'], 'translation-') !== $translations) continue;
            if ($task['owner'] === $owner && !$this->expired($task)) {
                $rows[] = [
                    'id' => $task['id'], 'kind' => $task['kind'], 'status' => $task['status'],
                    'total' => count($task['ids']), 'done' => $task['cursor'],
                    'eta' => $task['cursor'] > 0 && $task['status'] === 'running'
                        ? max(1, (int) ceil((time() - $task['created']) * (count($task['ids']) - $task['cursor']) / $task['cursor'] / 60))
                        : null,
                    'created' => $task['created'], 'parts' => count($task['parts']),
                    'results' => $task['results'] ?? [],
                    'error' => $task['error'], 'mode' => $task['options']['mode'] ?? null,
                ];
            }
        }
        return collect($rows)->sortByDesc('created')->values()->all();
    }

    public function enqueue(int $owner, string $kind, array $ids, array $options, array $uploads = []): string
    {
        if (!$ids || count($ids) > self::MAX_IDS || !in_array($kind, ['create', 'export', 'translation-export', 'translation-import'], true)) {
            throw new DomainException('Choose between 1 and 25,000 entries per request.');
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (in_array($kind, ['export', 'translation-export'], true)) {
            rsort($ids, SORT_NUMERIC);
        }
        return $this->locked(function () use ($owner, $kind, $ids, $options, $uploads) {
            $task = compact('owner', 'kind', 'ids', 'options');
            $retained = 0;
            foreach ($this->tasks() as $other) {
                if (str_starts_with($other['kind'], 'translation-')) $retained++;
                if ($other['kind'] !== $kind || $this->expired($other)) {
                    continue;
                }
                if ($kind === 'translation-export' && $other['status'] === 'ready'
                    && $other['owner'] === $owner && $other['ids'] === $ids) return $other['id'];
                if (!in_array($other['status'], self::ACTIVE, true)) {
                    // Do not regenerate the same pending selection before collection.
                    if ($other['status'] === 'ready' && $options['mode'] === 'pending'
                        && $other['options']['mode'] === 'pending' && $other['ids'] === $ids) {
                        if ($other['owner'] !== $owner) {
                            throw new DomainException('This pending selection has already been prepared by another administrator.');
                        }
                        return $other['id'];
                    }
                    continue;
                }
                if ($kind === 'translation-import' && $other['owner'] === $owner
                    && $other['options']['expected'] === $options['expected']
                    && $other['options']['zip'] === $options['zip']
                    && $other['options']['hashes'] === $options['hashes']) return $other['id'];
                if ($other['owner'] === $owner && $other['ids'] === $ids && $other['options'] === $options) {
                    return $other['id'];
                }
                throw new DomainException('Another task of this type is running. Wait for it to finish.');
            }
            if (str_starts_with($kind, 'translation-') && ($retained >= 20 || disk_free_space($this->root()) < 128 * 1048576)) {
                throw new DomainException('Private storage limit reached. Remove old translation tasks first.');
            }
            $id = bin2hex(random_bytes(16));
            try {
                foreach ($uploads as $index => $file) {
                    if (is_string($file)) {
                        if (file_put_contents($this->root()."/$id.input$index", $file) !== strlen($file)) {
                            throw new RuntimeException('Could not stage translation result.');
                        }
                    } else {
                        $file->move($this->root(), "$id.input$index");
                    }
                }
                $this->save($task + [
                    'id' => $id, 'status' => 'queued', 'created' => time(), 'updated' => time(),
                    'cursor' => 0, 'parts' => [], 'offset' => 0, 'bytes' => 0, 'attempts' => 0, 'error' => '',
                ]);
            } catch (\Throwable $e) {
                $this->remove($id);
                throw $e;
            }
            return $id;
        });
    }

    public function action(int $owner, string $id, string $action): void
    {
        $this->locked(function () use ($owner, $id, $action) {
            $task = $this->owned($owner, $id);
            $active = in_array($task['status'], self::ACTIVE, true);
            if ($action === 'cancel' && $active) {
                $task['status'] = 'cancelled';
                $task['error'] = '';
            } elseif ($action === 'retry' && $task['status'] === 'failed') {
                foreach ($this->tasks() as $other) {
                    if ($other['kind'] === $task['kind'] && in_array($other['status'], self::ACTIVE, true)) {
                        throw new DomainException('Wait for the active task to finish.');
                    }
                }
                $task['status'] = $task['resume'];
                $task['attempts'] = 0;
                $task['error'] = '';
            } elseif ($action === 'delete' && !$active) {
                $this->remove($id);
                return;
            } else {
                throw new DomainException('Task status changed. Refresh the list.');
            }
            $task['updated'] = time();
            $this->save($task);
        });
    }

    private function remove(string $id): void
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new RuntimeException('Invalid task ID.');
        }
        foreach (glob($this->root()."/$id.*") as $file) {
            unlink($file);
        }
    }

    public function cleanup(): void
    {
        $this->locked(function () {
            foreach ($this->tasks() as $task) {
                if ($this->expired($task) || (str_starts_with($task['kind'], 'translation-')
                    && $task['updated'] + self::RETENTION <= time())) {
                    $this->remove($task['id']);
                }
            }
            // A killed upload may leave private inputs before the manifest is published.
            foreach (glob($this->root().'/*.{input*,json.tmp}', GLOB_BRACE) as $input) {
                $id = explode('.', basename($input))[0];
                if (!is_file($this->root()."/$id.json") && filemtime($input) + 3600 < time()) unlink($input);
            }
        });
    }

    public function runNext(ContentGenerationController $controller): bool
    {
        if (!is_dir($this->root())) {
            return false;
        }
        return $this->locked(function () use ($controller) {
            $task = null;
            foreach ($this->tasks() as $candidate) {
                if (in_array($candidate['status'], self::ACTIVE, true)
                    && (!$task || $candidate['updated'] < $task['updated'])) {
                    $task = $candidate;
                }
            }
            if (!$task) {
                return false;
            }
            $checkpoint = $task;
            try {
                if (disk_free_space($this->root()) < 96 * 1024 * 1024) {
                    throw new DomainException('Insufficient private storage. Free space and retry.');
                }
                if ($task['status'] === 'finalizing') {
                    $this->finalize($task);
                } else {
                    $started = hrtime(true);
                    $cpu = $this->cpu();
                    $translation = str_starts_with($task['kind'], 'translation-');
                    $left = $translation ? TranslationBatchFiles::SLICE : self::SLICE;
                    if ($translation) $files = new TranslationBatchFiles();
                    do {
                        $before = $task['cursor'];
                        if ($task['kind'] === 'translation-import') {
                            $left -= $files->importOne($task, $this->root(), $left);
                        } elseif ($task['kind'] === 'translation-export') {
                            [$entries, $used] = $files->export($task, $left);
                            if (!$entries) break;
                            $this->append($task, $entries);
                            $left -= $used;
                        } elseif ($task['kind'] === 'create') {
                            $size = $task['options']['size'];
                            $limit = max(1, intdiv(25, $size)) * $size;
                            if ($left < $size) {
                                break;
                            }
                            $ids = array_slice($task['ids'], $before, min($limit, intdiv($left, $size) * $size));
                            $controller->createManualSlice($ids, $size, $task['options']['fields'], $task['id'].':'.$before);
                            $task['cursor'] += count($ids);
                            $task['status'] = $task['cursor'] === count($task['ids']) ? 'completed' : 'running';
                            $left -= count($ids);
                        } else {
                            $left -= $this->exportSlice($task, $controller, $left);
                        }
                        // Check budgets between indivisible batches, never inside a transaction.
                        if ($task['status'] !== 'running' || !$left || hrtime(true) - $started >= 5000000000
                            || $this->cpu() - $cpu >= 1.5 || memory_get_usage(true) >= 80 * 1048576) {
                            break;
                        }
                        $task['updated'] = time();
                        $this->save($task);
                        $checkpoint = $task;
                    } while ($task['cursor'] > $before);
                }
                $task['attempts'] = 0;
            } catch (\Throwable $e) {
                $task = $checkpoint;
                $task['resume'] = $task['status'];
                if (++$task['attempts'] >= 3 || $e instanceof DomainException) {
                    $task['status'] = 'failed';
                    $task['error'] = $e instanceof DomainException ? $e->getMessage() : 'Preparation failed. Check the server log before retrying.';
                }
                if (!$e instanceof DomainException) {
                    report($e);
                }
            }
            $task['updated'] = time();
            $this->save($task);
            if ($task['kind'] === 'translation-import' && in_array($task['status'], ['completed','partial'], true)) {
                foreach (glob($this->root().'/'.$task['id'].'.input*') as $input) unlink($input);
            }
            if ($task['status'] === 'ready') {
                unlink($this->root().'/'.$task['id'].'.spool');
            }
            return true;
        }, true);
    }

    private function cpu(): float
    {
        $r = function_exists('getrusage') ? getrusage() : [];
        return ($r['ru_utime.tv_sec'] ?? 0) + ($r['ru_stime.tv_sec'] ?? 0)
            + (($r['ru_utime.tv_usec'] ?? 0) + ($r['ru_stime.tv_usec'] ?? 0)) / 1e6;
    }

    // Count distinct resources, not queue rows (one business can have many fields).
    private function fit(array $ids, int $limit, ?int &$used = null): array
    {
        $counts = AiContentQueue::whereIn('batch_job_id', $ids)->groupBy('batch_job_id')
            ->selectRaw('batch_job_id, COUNT(DISTINCT resource_id) AS resources')->pluck('resources', 'batch_job_id');
        $sizes = AiBatchJob::whereIn('id', $ids)->selectRaw('id, LENGTH(input_payload) AS bytes')->pluck('bytes', 'id');
        $used = 0;
        $bytes = 0;
        $result = [];
        foreach ($ids as $id) {
            $limit -= max(1, $counts[$id] ?? 1);
            $bytes += (int) ($sizes[$id] ?? 0);
            if ($limit < 0 || $bytes > 2 * 1024 * 1024) {
                break;
            }
            $used += max(1, $counts[$id] ?? 1);
            $result[] = $id;
            if ($used >= 25) {
                break;
            }
        }
        return $result;
    }

    public function canDownloadDirectly(array $ids): bool
    {
        return count($ids) <= self::DIRECT_LIMIT && $this->fit($ids, self::DIRECT_LIMIT) === $ids;
    }

    private function exportSlice(array &$task, ContentGenerationController $controller, int $left): int
    {
        $ids = array_slice($task['ids'], $task['cursor'], self::SLICE);
        $ids = $this->fit($ids, $left, $used);
        if (!$ids && $left < self::SLICE) {
            return $left;
        }
        if (!$ids) {
            throw new DomainException('An individual batch exceeds the worker limit. Split the batch before exporting.');
        }
        $jobs = AiBatchJob::whereIn('id', $ids)->orderByDesc('id')
            ->get(['id', 'batch_id', 'prompt_type', 'input_payload']);
        if ($jobs->count() !== count($ids)) {
            throw new DomainException('A selected batch was deleted. Prepare a new export.');
        }
        $payloads = $controller->buildCleanBatchPayloadsForJobs($jobs);
        $entries = [];
        foreach ($jobs as $job) $entries[] = [$controller->getBatchJobFilenameCode($job), $payloads[$job->id]];
        $this->append($task, $entries);
        return $used;
    }

    private function append(array &$task, array $entries): void
    {
        $start = $task['parts'] ? end($task['parts'])['end'] : 0;
        $full = false;
        $stream = fopen($this->root().'/'.$task['id'].'.spool', 'c+b');
        try {
            // Discard uncommitted output left by an interrupted slice.
            if (fstat($stream)['size'] < $task['offset']) {
                throw new DomainException('Incomplete temporary archive. Prepare a new export.');
            }
            if (!ftruncate($stream, $task['offset']) || fseek($stream, $task['offset']) !== 0) {
                throw new RuntimeException('Unable to resume export.');
            }
            foreach ($entries as [$code, $payload]) {
                $data = json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($task['kind'] === 'translation-export'
                    && (strlen($data) > TranslationBatchFiles::JSON_LIMIT || $task['bytes'] + strlen($data) > self::PART_BYTES)) {
                    throw new DomainException('Translation archive exceeds 16 MiB or a JSON exceeds 1 MiB. Select smaller batches.');
                }
                if (strlen($data) > self::PART_BYTES) {
                    throw new DomainException('Individual JSON exceeds archive size limit.');
                }
                if ($task['bytes'] + strlen($data) > self::PART_BYTES || $task['cursor'] - $start >= BatchZipImportService::MAX_JSON_ENTRIES) {
                    $full = true;
                    break;
                }
                $line = json_encode([$code, $data], JSON_THROW_ON_ERROR)."\n";
                if (fwrite($stream, $line) !== strlen($line)) {
                    throw new RuntimeException('Incomplete export write.');
                }
                $task['cursor']++;
                $task['bytes'] += strlen($data);
            }
            if (!fflush($stream)) {
                throw new RuntimeException('Cannot flush export.');
            }
            $task['offset'] = ftell($stream);
        } finally {
            fclose($stream);
        }
        $task['status'] = ($full || $task['cursor'] === count($task['ids'])
            || $task['cursor'] - $start >= BatchZipImportService::MAX_JSON_ENTRIES)
            ? 'finalizing' : 'running';
    }

    private function finalize(array &$task): void
    {
        $base = $this->root().'/'.$task['id'];
        $part = count($task['parts']) + 1;
        $start = $task['parts'] ? end($task['parts'])['end'] : 0;
        $target = "$base.$part.zip";
        $zip = new ZipArchive();
        if ($zip->open("$target.tmp", ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create archive.');
        }
        $input = fopen("$base.spool", 'rb');
        $used = [];
        $checks = [];
        try {
            while (ftell($input) < $task['offset'] && ($line = fgets($input)) !== false) {
                [$code, $json] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                $name = "$code.json";
                for ($n = 2; isset($used[$name]); $n++) {
                    $name = $code.'_'.$n.'.json';
                }
                $used[$name] = true;
                if (!$zip->addFromString($name, $json) || !$zip->setCompressionName($name, ZipArchive::CM_STORE)) {
                    throw new RuntimeException('Cannot write archive entry.');
                }
                $checks[] = crc32($json);
            }
        } finally {
            fclose($input);
        }
        if (!$zip->close() || count($checks) !== $task['cursor'] - $start
            || $zip->open("$target.tmp", ZipArchive::CHECKCONS) !== true || $zip->numFiles !== count($checks)) {
            throw new RuntimeException('Archive verification failed.');
        }
        foreach ($checks as $index => $crc) {
            $contents = $zip->getFromIndex($index);
            if ($contents === false || crc32($contents) !== $crc) {
                throw new RuntimeException('Archive entry damaged.');
            }
        }
        $zip->close();
        if (!rename("$target.tmp", $target)) {
            throw new RuntimeException('Cannot publish archive.');
        }
        $task['parts'][] = ['start' => $start, 'end' => $task['cursor'], 'size' => filesize($target)];
        $task['bytes'] = $task['offset'] = 0;
        $task['status'] = $task['cursor'] === count($task['ids']) ? 'ready' : 'running';
    }

    public function download(int $owner, string $id, int $part): string
    {
        return $this->locked(function () use ($owner, $id, $part) {
            $task = $this->owned($owner, $id);
            $info = $task['parts'][$part - 1] ?? null;
            $path = $this->root()."/$id.$part.zip";
            if ($task['status'] !== 'ready' || !$info || !is_file($path) || filesize($path) !== $info['size']) {
                throw new DomainException('Archive unavailable. Check task progress.');
            }
            if ($task['kind'] === 'export' && $task['options']['mode'] !== 'all' && empty($info['downloaded'])) {
                $ids = array_slice($task['ids'], $info['start'], $info['end'] - $info['start']);
                DB::transaction(function () use ($ids) {
                    foreach (array_chunk($ids, 500) as $chunk) {
                        AiBatchJob::whereIn('id', $chunk)->where('provider', 'manual')
                            ->where('status', 'pending')->update(['status' => 'processing']);
                    }
                });
                $task['parts'][$part - 1]['downloaded'] = true;
                $this->save($task);
            }
            return $path;
        });
    }
}

