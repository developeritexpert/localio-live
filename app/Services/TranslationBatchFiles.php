<?php

namespace App\Services;

use App\Models\TranslationBatch as Batch;
use App\Models\Language;
use App\Models\Bcp47Language;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/** Translation-specific payloads for the existing batch-results:process worker. */
final class TranslationBatchFiles
{
    public const SLICE = 250;
    public const JSON_LIMIT = 1048576;
    public const ZIP_LIMIT = 16777216;
    public const MAX_FILES = 1000;
    private const TYPES = [CategorySectionBatch::TYPE, 'business_translation', 'reviews'];
    private ?array $codes = null;
    private ?array $businessCodes = null;
    private ?ZipArchive $zip = null;
    private int $processed = 0;

    public static function selectable(Batch $job): bool
    {
        return $job->status === Batch::STATUS_WAITING && !$job->openai_batch_id
            && in_array($job->type, self::TYPES, true) && $job->request_count >= 1 && $job->request_count <= self::SLICE;
    }

    public static function eligible($query)
    {
        return $query->where('status', Batch::STATUS_WAITING)->whereNull('openai_batch_id')
            ->whereIn('type', self::TYPES)->whereBetween('request_count', [1, self::SLICE]);
    }

    public function codes(?array $languages = null): array
    {
        if ($this->codes !== null) return $this->codes;
        $sites = Language::where('status', 1)->get(['id','lang_code'])
            ->groupBy(fn ($l) => strtolower($l->lang_code))->filter(fn ($group) => count($group) === 1);
        $this->codes = [];
        foreach ($languages ? array_column($languages, 'code') : Bcp47Language::where('status', 1)->pluck('code') as $code) {
            $id = $sites->get(strtolower($code))?->first()?->id;
            if ($id > 1 && strtolower($code) !== 'en-us') $this->codes[$id] = $code;
        }
        return $this->codes;
    }

    // Business jobs can reference active regional site languages outside the category matrix.
    public function businessCodes(): array
    {
        return $this->businessCodes ??= Language::where('status', 1)->where('id', '>', 1)
            ->get(['id','lang_code'])->filter(fn ($l) => is_string($l->lang_code)
                && preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/iD', $l->lang_code))
            ->mapWithKeys(function ($language) {
                $parts = explode('-', strtolower($language->lang_code));
                if (count($parts) > 1) $parts[count($parts)-1] = strtoupper(end($parts));
                return [$language->id => implode('-', $parts)];
            })->all();
    }

    public static function stage(BatchWorkQueue $queue, int $owner, array $files, ?int $expected = null): string
    {
        $files = array_values($files);
        if (!$files || count($files) > 20) throw new DomainException('Upload 1–20 JSON files or one ZIP.');
        $size = 0;
        $names = $hashes = [];
        foreach ($files as $file) {
            $name = is_string($file) ? 'result.json' : $file->getClientOriginalName();
            $zip = strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'zip';
            if (!mb_check_encoding($name, 'UTF-8') || strlen($name) > 200
                || ($zip ? count($files) !== 1 : !in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['json','txt'], true))) {
                throw new DomainException('Choose JSON files or a single ZIP.');
            }
            $bytes = is_string($file) ? strlen($file) : $file->getSize();
            if (!$bytes || (!$zip && $bytes > self::JSON_LIMIT) || ($size += $bytes) > self::ZIP_LIMIT) {
                throw new DomainException('Maximum 1 MiB per JSON and 16 MiB per upload.');
            }
            $names[] = $name;
            $hashes[] = is_string($file) ? hash('sha256', $file) : hash_file('sha256', $file->getRealPath());
        }
        return $queue->enqueue($owner, 'translation-import', array_keys($files),
            compact('zip','names','hashes','expected') + ['mode'=>'results'], $files);
    }

    /** Size the selected sources before hydrating text. Never split a single job. */
    private function sizes($jobs): array
    {
        $sizes = [];
        foreach (['reviews', 'sections'] as $group) {
            $reviews = $group === 'reviews';
            $ids = $jobs->where('type', $reviews ? '=' : '!=', 'reviews')->modelKeys();
            if (!$ids) continue;
            $fields = $reviews ? ['title','description'] : ['source_headline','source_subtext'];
            $length = implode(' + ', array_map(fn ($field) => "COALESCE(LENGTH($field),0)", $fields));
            $sizes += DB::table($reviews ? 'review_translations' : 'entity_section_translations')
                ->whereIn('batch_id', $ids)->groupBy('batch_id')
                ->selectRaw("batch_id, SUM($length) as bytes, COUNT(*) as records")->get()->keyBy('batch_id')->all();
        }
        return $sizes;
    }

    public function export(array $task, int $left): array
    {
        $ids = array_slice($task['ids'], $task['cursor'], 25);
        $jobs = self::eligible(Batch::query())->whereIn('id', $ids)->orderByDesc('id')->get();
        if ($jobs->count() !== count($ids)) throw new DomainException('Selection changed. Select waiting jobs again.');
        $sizes = $this->sizes($jobs);
        $used = $bytes = 0;
        $jobs = $jobs->takeUntil(function ($job) use ($left, $sizes, &$used, &$bytes) {
            $size = $sizes[$job->id] ?? null;
            if (!$size || (int) $size->records !== $job->request_count || $size->bytes > self::JSON_LIMIT) {
                throw new DomainException("Job #$job->id has changed or is too large. Refresh the selection.");
            }
            $bytes += $size->bytes;
            if ($used + $job->request_count > $left || $bytes > 2 * self::JSON_LIMIT) return true;
            $used += $job->request_count;
            return false;
        });
        if (!$used) return [[], 0];

        $reviews = $jobs->where('type', 'reviews');
        $sections = $jobs->where('type', '!=', 'reviews');
        if ($reviews->isNotEmpty()) $reviews->load('translations.review.original');
        if ($sections->isNotEmpty()) $sections->load('entityTranslations:id,batch_id,entity_type,entity_id,field_key,lang_id,source_headline,source_subtext');
        $entries = [];
        foreach ($jobs as $job) {
            $payload = match ($job->type) {
                CategorySectionBatch::TYPE => CategorySectionBatch::payload($job, $this->codes()),
                'business_translation' => BusinessTranslationService::buildBusinessBatchPayload($job, $this->businessCodes()),
                'reviews' => ReviewTranslationService::buildCleanBatchPayload($job),
            };
            $items = $payload['translations'] ?? $payload['items'] ?? $payload['requests'];
            if (count($items) !== $job->request_count) throw new DomainException("Job #$job->id has changed. Refresh the selection.");
            $entries[] = ["localio_{$job->type}_{$job->id}", $payload];
        }
        return [$entries, $used];
    }

    private function archive(string $path, array &$task): ZipArchive
    {
        if ($this->zip) return $this->zip;
        if (!class_exists(ZipArchive::class)) throw new DomainException('Enable PHP ZipArchive before uploading ZIP files.');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CHECKCONS) !== true || !$zip->numFiles || $zip->numFiles > self::MAX_FILES) {
            throw new DomainException('Invalid ZIP or too many entries. Upload 1–1000 JSON files.');
        }
        $validator = app(BatchZipImportService::class);
        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            if (!$entry || !$validator->isValidJsonEntry($entry['name']) || strpbrk($entry['name'], "/\\") !== false
                || strlen($entry['name']) > 200 || !mb_check_encoding($entry['name'], 'UTF-8')
                || ($entry['encryption_method'] ?? 0) || !in_array($entry['comp_method'], [0, 8], true)
                || !$zip->getExternalAttributesIndex($i, $os, $attrs)
                || ($os === ZipArchive::OPSYS_UNIX && !in_array(($attrs >> 16) & 0170000, [0, 0100000], true))
                || $entry['size'] < 1 || $entry['size'] > self::JSON_LIMIT
                || $entry['size'] > 100 * max(1, $entry['comp_size'])
                || ($size += $entry['size']) > 2 * self::ZIP_LIMIT) {
                throw new DomainException('Unsafe ZIP. Use plain JSON files at the root, up to 1 MiB each and 32 MiB expanded.');
            }
        }
        $task['ids'] = range(0, $zip->numFiles - 1);
        return $this->zip = $zip;
    }

    public function importOne(array &$task, string $root, int $left): int
    {
        if (++$this->processed > 10) return $left;
        $i = $task['cursor'];
        $base = $root.'/'.$task['id'].'.input';
        $zip = $task['options']['zip'] ? $this->archive($base.'0', $task) : null;
        $name = $zip ? $zip->getNameIndex($i) : $task['options']['names'][$i];
        $used = 1;
        try {
            if ($zip) {
                $entry = $zip->statIndex($i);
                $json = $zip->getFromIndex($i, self::JSON_LIMIT + 1);
                if ($json === false || strlen($json) !== $entry['size'] || crc32($json) !== $entry['crc']) {
                    throw new DomainException('Corrupt archive entry.');
                }
            } else {
                $json = file_get_contents($base.$i, false, null, 0, self::JSON_LIMIT + 1);
            }
            if (!$json || strlen($json) > self::JSON_LIMIT) throw new DomainException('Missing or oversized JSON.');
            // Limit decoded array overhead even when the input fits the byte cap.
            if (substr_count($json, ',') > 15000 || substr_count($json, '[') + substr_count($json, '{') > 3000) {
                throw new DomainException('JSON is too complex for a translation result.');
            }
            $data = json_decode($json, true, 12, JSON_THROW_ON_ERROR);
            if (!is_array($data)) throw new DomainException('A JSON object is required.');
            $id = $data['batch_id'] ?? $task['options']['expected'] ?? null;
            if ($task['options']['expected'] && $id !== $task['options']['expected']) {
                throw new DomainException('The selected batch and file ID differ.');
            }
            if (!is_int($id) || $id < 1) throw new DomainException('A numeric batch_id is required.');
            $name = "#$id · $name";
            $items = self::items($data);
            $used = count($items);
            if ($used > $left) return $left;
            $this->apply($id, $data, $items);
            $task['results']['completed'][] = $id;
        } catch (\JsonException|DomainException|ValidationException $e) {
            $task['results']['failed'][] = $name.' — '.$e->getMessage();
        }
        $task['cursor']++;
        $task['status'] = $task['cursor'] < count($task['ids']) ? 'running'
            : (empty($task['results']['failed']) ? 'completed' : 'partial');
        return $used;
    }

    public static function items(array $data): array
    {
        $items = $data['translations'] ?? $data['results'] ?? $data['items'] ?? $data['requests'] ?? $data;
        if (!is_array($items) || !$items || !array_is_list($items) || count($items) > self::SLICE) {
            throw new DomainException('Expected a list of 1–250 translations.');
        }
        return $items;
    }

    public function apply(int $id, array $data, array $items): void
    {
        foreach ($items as $item) {
            if (!is_array($item) || !empty($item['error'])) throw new DomainException('Invalid or failed result item.');
        }
        DB::transaction(function () use ($id, $data, $items) {
            $job = self::eligible(Batch::query())->lockForUpdate()->find($id);
            if (!$job) throw new DomainException('Job unavailable, already processed or outside the manual processing limit.');
            if (($data['batch_id'] ?? $id) !== $id || ($data['type'] ?? $job->type) !== $job->type
                || count($items) !== $job->request_count) throw new DomainException('Batch ID, type or record count mismatch.');
            if ($job->type === CategorySectionBatch::TYPE) {
                if (($data['batch_id'] ?? null) !== $id) throw new DomainException('Return the original batch ID.');
                CategorySectionBatch::complete($id, $items, $this->codes());
            } elseif ($job->type === 'business_translation') {
                BusinessTranslationService::completeManualBatch($job, $items, $this->businessCodes());
            } else {
                ReviewTranslationService::completeManualBatch($job, $items);
            }
        }, 3);
    }
}
