<?php

namespace App\Services;

use App\Http\Controllers\Admin\ContentGenerationController;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use ZipArchive;

class BatchZipImportService
{
    private const BASE_DIR = 'app/batch_zip_imports';
    public const MAX_JSON_ENTRIES = 5000;
    public const MAX_ARCHIVE_ENTRIES = 10000;
    public const MAX_ENTRY_UNCOMPRESSED_BYTES = 26214400; // 25 MB per single JSON entry
    public const MAX_TOTAL_UNCOMPRESSED_BYTES = 536870912; // 512 MB total uncompressed ZIP contents
    public const STALE_PROCESSING_SECONDS = 180;
    public const RETENTION_HOURS = 168; // 7 days

    public function generateImportId(): string
    {
        return 'imp_' . now()->format('Ymd_His') . '_' . strtolower(Str::random(6));
    }

    public function sanitizeImportId(string $importId): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_-]/', '', $importId);
        if (empty($clean)) {
            throw new \InvalidArgumentException('Invalid import identifier.');
        }
        return $clean;
    }

    public function getImportDir(string $importId): string
    {
        return storage_path(self::BASE_DIR . '/' . $this->sanitizeImportId($importId));
    }

    public function saveChunk(string $importId, int $chunkIndex, UploadedFile $chunkFile): void
    {
        if ($chunkIndex < 0) {
            throw new \InvalidArgumentException('Invalid chunk index.');
        }

        $chunksDir = $this->getImportDir($importId) . '/chunks';
        if (!is_dir($chunksDir)) {
            mkdir($chunksDir, 0775, true);
        }

        $chunkFile->move($chunksDir, $chunkIndex . '.part');
    }

    /**
     * Assemble uploaded chunks into archive.zip, count JSON entries, create status.json,
     * and trigger background processing.
     */
    public function assembleAndStart(string $importId, string $originalFilename, int $totalChunks, ?int $userId = null): array
    {
        if ($totalChunks < 1) {
            throw new \InvalidArgumentException('Total chunks must be at least 1.');
        }

        $dir = $this->getImportDir($importId);
        $chunksDir = $dir . '/chunks';
        $zipPath = $dir . '/archive.zip';

        $out = fopen($zipPath, 'wb');
        if ($out === false) {
            throw new \RuntimeException('Failed to create destination ZIP file.');
        }

        try {
            for ($i = 0; $i < $totalChunks; $i++) {
                $partPath = $chunksDir . '/' . $i . '.part';
                if (!is_file($partPath)) {
                    throw new \RuntimeException("Missing uploaded chunk #{$i}.");
                }
                $in = fopen($partPath, 'rb');
                if ($in === false) {
                    throw new \RuntimeException("Unable to read chunk #{$i}.");
                }
                stream_copy_to_stream($in, $out);
                fclose($in);
                @unlink($partPath);
            }
        } finally {
            fclose($out);
        }

        @rmdir($chunksDir);

        return $this->initializeZipImportFromPath($importId, $zipPath, $originalFilename, $userId);
    }

    /**
     * Initialize a ZIP import from an already-present ZIP file on disk and launch background worker.
     */
    public function initializeZipImportFromPath(string $importId, string $zipPath, string $originalFilename, ?int $userId = null): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new \RuntimeException('PHP ZipArchive extension is not available.');
        }

        $dir = $this->getImportDir($importId);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $targetZip = $dir . '/archive.zip';
        if (realpath($zipPath) !== realpath($targetZip)) {
            if (!copy($zipPath, $targetZip)) {
                throw new \RuntimeException('Failed to stage ZIP archive for background processing.');
            }
        }

        $zip = new ZipArchive();
        if ($zip->open($targetZip) !== true) {
            @unlink($targetZip);
            throw new \InvalidArgumentException('Uploaded file is not a valid ZIP archive.');
        }

        if ($zip->numFiles > self::MAX_ARCHIVE_ENTRIES) {
            $num = $zip->numFiles;
            $zip->close();
            @unlink($targetZip);
            throw new \InvalidArgumentException("ZIP archive contains {$num} entries, exceeding the maximum allowed (" . self::MAX_ARCHIVE_ENTRIES . ").");
        }

        $jsonCount = 0;
        $totalUncompressedBytes = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($this->isUnsafeArchivePath($name)) {
                $zip->close();
                @unlink($targetZip);
                throw new \InvalidArgumentException('ZIP archive contains an unsafe file path: ' . basename((string) $name));
            }
            if (!$this->isValidJsonEntry($name)) {
                continue;
            }
            $stat = $zip->statIndex($i);
            $entrySize = is_array($stat) ? (int) ($stat['size'] ?? 0) : 0;
            if ($entrySize > self::MAX_ENTRY_UNCOMPRESSED_BYTES) {
                $zip->close();
                @unlink($targetZip);
                throw new \InvalidArgumentException(
                    "JSON entry '" . basename((string) $name) . "' exceeds the 25 MB uncompressed size limit."
                );
            }
            $totalUncompressedBytes += max(0, $entrySize);
            if ($totalUncompressedBytes > self::MAX_TOTAL_UNCOMPRESSED_BYTES) {
                $zip->close();
                @unlink($targetZip);
                throw new \InvalidArgumentException('Total uncompressed JSON size exceeds the 512 MB limit.');
            }
            $jsonCount++;
            if ($jsonCount > self::MAX_JSON_ENTRIES) {
                $zip->close();
                @unlink($targetZip);
                throw new \InvalidArgumentException('ZIP archive contains more than ' . self::MAX_JSON_ENTRIES . ' JSON files.');
            }
        }
        $zip->close();

        if ($jsonCount === 0) {
            @unlink($targetZip);
            throw new \InvalidArgumentException('No .json files were found inside the ZIP archive.');
        }

        $canSpawn = $this->canSpawnBackgroundProcess();

        $status = [
            'import_id'            => $this->sanitizeImportId($importId),
            'filename'             => basename($originalFilename),
            'user_id'              => $userId,
            'status'               => 'queued',
            'total_files'          => $jsonCount,
            'processed_files'      => 0,
            'last_processed_index' => -1,
            'applied_files'        => 0,
            'skipped_duplicates'   => 0,
            'failed_files'         => 0,
            'applied_items'        => 0,
            'applied_fields'       => 0,
            'newly_created'        => 0,
            'jobs_affected'        => 0,
            'recovered_runs'       => 0,
            'worker_pid'           => null,
            'worker_spawned'       => false,
            'errors'               => [],
            'message'              => $canSpawn
                ? "Queued {$jsonCount} JSON file(s) for background processing..."
                : "Queued {$jsonCount} JSON file(s); awaiting scheduled cron runner (`batch-results:process`).",
            'created_at'           => now()->toDateTimeString(),
            'started_at'           => null,
            'completed_at'         => null,
            'updated_at'           => now()->toDateTimeString(),
        ];

        $this->writeStatus($importId, $status);
        @file_put_contents(storage_path(self::BASE_DIR . '/latest_import.txt'), $status['import_id'], LOCK_EX);
        if ($userId) {
            @file_put_contents(storage_path(self::BASE_DIR . '/user_' . (int)$userId . '_latest.txt'), $status['import_id'], LOCK_EX);
        }

        $spawned = $this->dispatchBackgroundWorker($status['import_id']);
        if ($spawned) {
            $status['worker_spawned'] = true;
            $this->writeStatus($importId, $status);
        }

        return $status;
    }

    /**
     * Check whether the PHP runtime permits spawning a background CLI process.
     */
    public function canSpawnBackgroundProcess(): bool
    {
        $disabled = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));
        if (DIRECTORY_SEPARATOR === '\\') {
            return function_exists('popen') && !in_array('popen', $disabled, true);
        }
        return function_exists('exec') && !in_array('exec', $disabled, true);
    }

    /**
     * Spawn a detached background Artisan command so HTTP returns immediately without 502 timeouts.
     */
    public function dispatchBackgroundWorker(string $importId): bool
    {
        if (!$this->canSpawnBackgroundProcess()) {
            Log::warning("Background worker spawn unavailable (exec/popen disabled) for {$importId}; relying on scheduled cron runner.");
            return false;
        }

        $cleanId = $this->sanitizeImportId($importId);
        $artisan = base_path('artisan');
        $phpBin = PHP_BINARY ?: 'php';

        // Prefer CLI php binary if current SAPI is fpm/cgi/apache
        if (str_contains(strtolower(basename($phpBin)), 'fpm') || str_contains(strtolower(basename($phpBin)), 'cgi')) {
            $phpBin = 'php';
        }

        $logPath = storage_path('logs/batch_zip_import.log');

        try {
            if (DIRECTORY_SEPARATOR === '\\') {
                $cmd = sprintf(
                    'start /B "" %s %s batch-results:process %s >> %s 2>&1',
                    escapeshellarg($phpBin),
                    escapeshellarg($artisan),
                    escapeshellarg($cleanId),
                    escapeshellarg($logPath)
                );
                if (function_exists('popen')) {
                    $h = @popen($cmd, 'r');
                    if ($h !== false) {
                        @pclose($h);
                        return true;
                    }
                }
                return false;
            }

            $cmd = sprintf(
                'nohup %s %s batch-results:process %s >> %s 2>&1 < /dev/null &',
                escapeshellarg($phpBin),
                escapeshellarg($artisan),
                escapeshellarg($cleanId),
                escapeshellarg($logPath)
            );
            if (function_exists('exec')) {
                @exec($cmd);
                return true;
            }
            return false;
        } catch (\Throwable $e) {
            Log::warning("Background worker spawn failed for {$cleanId}, scheduler fallback will pick it up: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Execute processing for a specific queued import (safe against concurrent runs via flock).
     */
    public function processImport(string $importId): array
    {
        $dir = $this->getImportDir($importId);
        $status = $this->getStatus($importId);
        if (!$status) {
            throw new \RuntimeException("Import '{$importId}' not found.");
        }

        if (in_array($status['status'], ['completed', 'failed'], true)) {
            return $status;
        }

        $lockHandle = fopen($dir . '/process.lock', 'c+');
        if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
            if ($lockHandle) {
                fclose($lockHandle);
            }
            return $status;
        }

        @set_time_limit(0);
        @ini_set('memory_limit', '512M');

        try {
            // Re-read inside lock
            $status = $this->getStatus($importId) ?: $status;
            if (in_array($status['status'], ['completed', 'failed'], true)) {
                return $status;
            }

            $zipPath = $dir . '/archive.zip';
            if (!is_file($zipPath)) {
                $status['status'] = 'failed';
                $status['message'] = 'ZIP archive file missing on disk.';
                $status['completed_at'] = now()->toDateTimeString();
                $status['updated_at'] = now()->toDateTimeString();
                $this->writeStatus($importId, $status);
                return $status;
            }

            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) {
                $status['status'] = 'failed';
                $status['message'] = 'Failed to open ZIP archive.';
                $status['completed_at'] = now()->toDateTimeString();
                $status['updated_at'] = now()->toDateTimeString();
                $this->writeStatus($importId, $status);
                return $status;
            }

            $isRecovery = ($status['status'] === 'processing');
            $resumeAfterIndex = (int) ($status['last_processed_index'] ?? -1);
            if ($isRecovery) {
                $status['recovered_runs'] = (int) ($status['recovered_runs'] ?? 0) + 1;
            }

            $status['status'] = 'processing';
            $status['worker_pid'] = function_exists('getmypid') ? getmypid() : null;
            $status['started_at'] = $status['started_at'] ?: now()->toDateTimeString();
            $status['message'] = $isRecovery
                ? "Resuming interrupted import at file " . ($status['processed_files'] ?? 0) . " / {$status['total_files']}..."
                : "Processing {$status['total_files']} JSON file(s) in background...";
            $status['updated_at'] = now()->toDateTimeString();
            $this->writeStatus($importId, $status);

            /** @var ContentGenerationController $controller */
            $controller = app(ContentGenerationController::class);
            $jobsAffected = [];
            $processedSinceFlush = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                if ($i <= $resumeAfterIndex) {
                    continue;
                }
                $entryName = $zip->getNameIndex($i);
                if ($this->isUnsafeArchivePath($entryName)) {
                    $status['failed_files']++;
                    $status['processed_files']++;
                    $status['last_processed_index'] = $i;
                    if (count($status['errors']) < 50) {
                        $status['errors'][] = basename((string) $entryName) . ': Unsafe archive path skipped';
                    }
                    continue;
                }
                if (!$this->isValidJsonEntry($entryName)) {
                    continue;
                }

                $stat = $zip->statIndex($i);
                $entrySize = is_array($stat) ? (int) ($stat['size'] ?? 0) : 0;
                $shortName = basename($entryName);

                if ($entrySize > self::MAX_ENTRY_UNCOMPRESSED_BYTES) {
                    $status['failed_files']++;
                    if (count($status['errors']) < 50) {
                        $status['errors'][] = "{$shortName}: Exceeds 25 MB uncompressed size limit";
                    }
                } else {
                    $rawJson = $zip->getFromIndex($i);
                    if ($rawJson === false) {
                        $status['failed_files']++;
                        if (count($status['errors']) < 50) {
                            $status['errors'][] = "{$shortName}: Failed to read entry from ZIP";
                        }
                    } else {
                        try {
                            $res = $controller->processSingleBatchResultJson($rawJson, null, $shortName);
                            if (!empty($res['success'])) {
                                if (!empty($res['already_applied'])) {
                                    $status['skipped_duplicates']++;
                                } else {
                                    $status['applied_files']++;
                                }
                                if (!empty($res['job_id'])) {
                                    $jobsAffected[$res['job_id']] = true;
                                }
                                $status['applied_items']  += (int) ($res['applied_items_count'] ?? 0);
                                $status['applied_fields'] += (int) ($res['applied_fields_count'] ?? 0);
                                $status['newly_created']  += (int) ($res['newly_created_count'] ?? 0);
                            } else {
                                $status['failed_files']++;
                                if (count($status['errors']) < 50) {
                                    $status['errors'][] = "{$shortName}: " . ($res['error'] ?? 'Unknown error');
                                }
                            }
                        } catch (\Throwable $e) {
                            $status['failed_files']++;
                            Log::error("Batch ZIP import error on {$shortName}: " . $e->getMessage());
                            if (count($status['errors']) < 50) {
                                $status['errors'][] = "{$shortName}: " . $e->getMessage();
                            }
                        }
                    }
                    unset($rawJson, $res);
                }

                $status['processed_files']++;
                $status['last_processed_index'] = $i;
                $status['jobs_affected'] = max((int) ($status['jobs_affected'] ?? 0), count($jobsAffected));
                $processedSinceFlush++;

                if ($processedSinceFlush >= 10) {
                    $status['updated_at'] = now()->toDateTimeString();
                    $status['message'] = "Processing {$status['processed_files']} / {$status['total_files']} JSON file(s)...";
                    $this->writeStatus($importId, $status);
                    $processedSinceFlush = 0;
                    if (function_exists('gc_collect_cycles')) {
                        gc_collect_cycles();
                    }
                }
            }

            $zip->close();
            @unlink($zipPath);

            $status['worker_pid'] = null;
            $status['status'] = ($status['applied_files'] === 0 && $status['skipped_duplicates'] === 0 && $status['failed_files'] > 0)
                ? 'failed'
                : 'completed';
            $status['completed_at'] = now()->toDateTimeString();
            $status['updated_at'] = now()->toDateTimeString();
            $status['message'] = sprintf(
                'Completed: %d applied, %d duplicate(s) skipped, %d failed across %d batch job(s) (%d record(s), %d newly created, %d field(s)).',
                $status['applied_files'],
                $status['skipped_duplicates'],
                $status['failed_files'],
                $status['jobs_affected'],
                $status['applied_items'],
                $status['newly_created'],
                $status['applied_fields']
            );
            $this->writeStatus($importId, $status);

            return $status;
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }

    /**
     * Process queued imports and safely recover stale interrupted 'processing' imports
     * only when their lock handle is demonstrably free and stale age has elapsed.
     */
    public function processAllQueued(int $staleSeconds = self::STALE_PROCESSING_SECONDS): int
    {
        $root = storage_path(self::BASE_DIR);
        if (!is_dir($root)) {
            return 0;
        }

        $count = 0;
        foreach (glob($root . '/imp_*', GLOB_ONLYDIR) ?: [] as $dir) {
            $importId = basename($dir);
            $status = $this->getStatus($importId);
            if (!$status) {
                continue;
            }
            $state = $status['status'] ?? '';
            if ($state === 'queued') {
                $this->processImport($importId);
                $count++;
                continue;
            }

            if ($state === 'processing' && $this->isStaleInactiveProcessing($dir, $status, $staleSeconds)) {
                Log::warning("Recovering stale interrupted batch ZIP import: {$importId}");
                $this->processImport($importId);
                $count++;
            }
        }

        $this->cleanupExpiredImports();
        return $count;
    }

    public function isStaleInactiveProcessing(string $dir, array $status, int $staleSeconds = self::STALE_PROCESSING_SECONDS): bool
    {
        $updatedAt = !empty($status['updated_at']) ? strtotime((string) $status['updated_at']) : 0;
        if ($updatedAt > 0 && (time() - $updatedAt) < $staleSeconds) {
            return false;
        }

        // Verify previous worker no longer holds the kernel flock
        $lockPath = $dir . '/process.lock';
        $fh = @fopen($lockPath, 'c+');
        if ($fh === false) {
            return false;
        }
        $free = @flock($fh, LOCK_EX | LOCK_NB);
        if ($free) {
            @flock($fh, LOCK_UN);
            @fclose($fh);
            return true;
        }
        @fclose($fh);
        return false;
    }

    public function cleanupExpiredImports(int $retentionHours = self::RETENTION_HOURS): int
    {
        $root = storage_path(self::BASE_DIR);
        if (!is_dir($root)) {
            return 0;
        }
        $cutoff = time() - ($retentionHours * 3600);
        $removed = 0;
        foreach (glob($root . '/imp_*', GLOB_ONLYDIR) ?: [] as $dir) {
            $status = $this->getStatus(basename($dir));
            if ($status && in_array($status['status'] ?? '', ['queued', 'processing'], true)) {
                continue;
            }
            $refTs = ($status && !empty($status['updated_at']))
                ? strtotime((string) $status['updated_at'])
                : (@filemtime($dir) ?: time());
            if ($refTs > 0 && $refTs < $cutoff) {
                $this->deleteDirectoryRecursive($dir);
                $removed++;
            }
        }
        return $removed;
    }

    public function getStatus(string $importId): ?array
    {
        $path = $this->getImportDir($importId) . '/status.json';
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    public function getLatestImportStatus(?int $userId = null): ?array
    {
        if ($userId) {
            $userMarker = storage_path(self::BASE_DIR . '/user_' . (int)$userId . '_latest.txt');
            if (is_file($userMarker)) {
                $uidImportId = trim((string) @file_get_contents($userMarker));
                if ($uidImportId !== '') {
                    $st = $this->getStatus($uidImportId);
                    if ($st) return $st;
                }
            }
        }

        $marker = storage_path(self::BASE_DIR . '/latest_import.txt');
        if (!is_file($marker)) {
            return null;
        }
        $importId = trim((string) @file_get_contents($marker));
        if ($importId === '') {
            return null;
        }
        return $this->getStatus($importId);
    }

    private function writeStatus(string $importId, array $status): void
    {
        $dir = $this->getImportDir($importId);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $target = $dir . '/status.json';
        $tmp = $dir . '/status.json.' . uniqid('', true) . '.tmp';
        file_put_contents($tmp, json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        @rename($tmp, $target);
    }

    private function isUnsafeArchivePath($name): bool
    {
        if (!is_string($name) || $name === '') {
            return false;
        }
        if (str_contains($name, "\0") || str_contains($name, '..')) {
            return true;
        }
        if (str_starts_with($name, '/') || str_starts_with($name, '\\')) {
            return true;
        }
        return (bool) preg_match('/^[A-Za-z]:/', $name);
    }

    private function isValidJsonEntry($name): bool
    {
        if (!is_string($name) || $name === '' || str_ends_with($name, '/')) {
            return false;
        }
        if ($this->isUnsafeArchivePath($name)) {
            return false;
        }
        if (str_contains($name, '__MACOSX/') || str_starts_with(basename($name), '._')) {
            return false;
        }
        return strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'json';
    }

    private function deleteDirectoryRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . '/*') ?: [] as $item) {
            if (is_dir($item)) {
                $this->deleteDirectoryRecursive($item);
            } else {
                @unlink($item);
            }
        }
        @rmdir($dir);
    }
}
