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
    private const JSON_BASE_DIR = 'app/batch_json_imports';
    public const MAX_JSON_ENTRIES = 5000;
    public const MAX_ARCHIVE_ENTRIES = 10000;
    public const MAX_ENTRY_UNCOMPRESSED_BYTES = 26214400; // 25 MB per single JSON entry
    public const MAX_TOTAL_UNCOMPRESSED_BYTES = 536870912; // 512 MB total uncompressed ZIP/JSON contents
    public const MAX_STAGED_SINGLE_FILE_BYTES = 10485760; // 10 MB per staged JSON file
    public const MAX_TRANSIENT_RETRIES = 2;
    public const STALE_PROCESSING_SECONDS = 180;
    public const RETENTION_HOURS = 168; // 7 days

    public function generateImportId(): string
    {
        return 'imp_' . now()->format('Ymd_His') . '_' . strtolower(Str::random(6));
    }

    public function generateJsonImportId(): string
    {
        return 'json_' . now()->format('Ymd_His') . '_' . strtolower(Str::random(6));
    }

    public function isJsonImportId(string $importId): bool
    {
        return str_starts_with($this->sanitizeImportId($importId), 'json_');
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
        $clean = $this->sanitizeImportId($importId);
        $base = str_starts_with($clean, 'json_') ? self::JSON_BASE_DIR : self::BASE_DIR;
        return storage_path($base . '/' . $clean);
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
        $this->recordLatestImportPointer($status['import_id'], $userId);

        $spawned = $this->dispatchBackgroundWorker($status['import_id']);
        if ($spawned) {
            $status['worker_spawned'] = true;
            $this->writeStatus($importId, $status);
        }

        return $status;
    }

    /**
     * Stage one chunk of raw JSON files into private storage without executing business DB writes.
     *
     * @param  array<int, UploadedFile>  $uploadedFiles
     */
    public function stageJsonBatch(string $importId, array $uploadedFiles, ?int $userId = null): array
    {
        $cleanId = $this->sanitizeImportId($importId);
        if (!str_starts_with($cleanId, 'json_')) {
            throw new \InvalidArgumentException('JSON staging import ID must start with json_.');
        }

        $dir = $this->getImportDir($cleanId);
        $filesDir = $dir . '/files';
        if (!is_dir($filesDir)) {
            mkdir($filesDir, 0775, true);
        }

        $lockHandle = fopen($dir . '/stage.lock', 'c+');
        if ($lockHandle === false || !flock($lockHandle, LOCK_EX)) {
            if ($lockHandle) {
                fclose($lockHandle);
            }
            throw new \RuntimeException('Unable to acquire staging lock.');
        }

        try {
            $status = $this->getStatus($cleanId) ?? [
                'import_id'          => $cleanId,
                'type'               => 'json_batch',
                'filename'           => 'Staged JSON Batch',
                'user_id'            => $userId,
                'target_job_id'      => null,
                'status'             => 'staging',
                'total_files'        => 0,
                'uploaded_files'     => 0,
                'pending_files'      => 0,
                'processing_files'   => 0,
                'processed_files'    => 0,
                'applied_files'      => 0,
                'skipped_duplicates' => 0,
                'failed_files'       => 0,
                'applied_items'      => 0,
                'applied_fields'     => 0,
                'newly_created'      => 0,
                'jobs_affected'      => 0,
                'recovered_runs'     => 0,
                'cancel_requested'   => false,
                'worker_pid'         => null,
                'worker_spawned'     => false,
                'errors'             => [],
                'message'            => 'Staging JSON files for background processing...',
                'created_at'         => now()->toDateTimeString(),
                'started_at'         => null,
                'completed_at'       => null,
                'updated_at'         => now()->toDateTimeString(),
            ];

            if (!in_array($status['status'], ['staging', 'queued'], true)) {
                throw new \RuntimeException('Cannot add files to an import that is already ' . $status['status'] . '.');
            }

            $manifest = $this->readManifest($cleanId) ?? [
                'import_id'   => $cleanId,
                'total_bytes' => 0,
                'hashes'      => [],
                'entries'     => [],
            ];

            $stagedNow = 0;
            $stagedDuplicates = 0;
            $rejected = [];

            foreach ($uploadedFiles as $file) {
                if (!$file instanceof UploadedFile || !$file->isValid()) {
                    $rejected[] = [
                        'name'  => $file instanceof UploadedFile ? $file->getClientOriginalName() : 'unknown',
                        'error' => 'Invalid uploaded file chunk.',
                    ];
                    continue;
                }

                $origName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
                if ($origName === '' || $this->isUnsafeArchivePath($origName)) {
                    $rejected[] = ['name' => $origName ?: 'unknown', 'error' => 'Unsafe filename.'];
                    continue;
                }

                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                if (!in_array($ext, ['json', 'txt'], true)) {
                    $rejected[] = ['name' => $origName, 'error' => 'Unsupported extension (expected .json).'];
                    continue;
                }

                $size = (int) $file->getSize();
                if ($size <= 0 || $size > self::MAX_STAGED_SINGLE_FILE_BYTES) {
                    $rejected[] = ['name' => $origName, 'error' => 'File must be between 1 byte and 10 MB.'];
                    continue;
                }

                if (count($manifest['entries']) >= self::MAX_JSON_ENTRIES) {
                    $rejected[] = ['name' => $origName, 'error' => 'Maximum limit of ' . self::MAX_JSON_ENTRIES . ' staged JSON files exceeded.'];
                    continue;
                }

                if (($manifest['total_bytes'] + $size) > self::MAX_TOTAL_UNCOMPRESSED_BYTES) {
                    $rejected[] = ['name' => $origName, 'error' => 'Total staged JSON upload size exceeds 512 MB limit.'];
                    continue;
                }

                $rawBytes = @file_get_contents($file->getRealPath());
                if ($rawBytes === false) {
                    $rejected[] = ['name' => $origName, 'error' => 'Unable to read staged file contents.'];
                    continue;
                }

                $sha256 = hash('sha256', trim($rawBytes));
                if (isset($manifest['hashes'][$sha256])) {
                    $stagedDuplicates++;
                    unset($rawBytes);
                    continue;
                }

                $index = count($manifest['entries']);
                $safeBase = preg_replace('/[^A-Za-z0-9._-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
                $safeBase = substr($safeBase ?: 'payload', 0, 80);
                $storedName = sprintf('%05d_%s_%s.json', $index + 1, substr($sha256, 0, 8), $safeBase);
                $destPath = $filesDir . '/' . $storedName;

                if (file_put_contents($destPath, $rawBytes, LOCK_EX) === false) {
                    unset($rawBytes);
                    $rejected[] = ['name' => $origName, 'error' => 'Failed to write file to private staging directory.'];
                    continue;
                }
                unset($rawBytes);

                $manifest['hashes'][$sha256] = $index;
                $manifest['total_bytes'] += $size;
                $manifest['entries'][] = [
                    'index'         => $index,
                    'original_name' => $origName,
                    'stored_name'   => $storedName,
                    'sha256'        => $sha256,
                    'size'          => $size,
                    'status'        => 'staged',
                    'attempts'      => 0,
                    'error'         => null,
                    'job_id'        => null,
                ];
                $stagedNow++;
            }

            $totalStaged = count($manifest['entries']);
            $status['total_files'] = $totalStaged;
            $status['uploaded_files'] = $totalStaged;
            $status['pending_files'] = $totalStaged;
            $status['filename'] = "{$totalStaged} JSON file(s)";
            $status['message'] = "Staged {$totalStaged} JSON file(s), awaiting start...";
            $status['updated_at'] = now()->toDateTimeString();

            $this->writeManifest($cleanId, $manifest);
            $this->writeStatus($cleanId, $status);

            return [
                'success'           => ($stagedNow > 0 || $stagedDuplicates > 0) && count($rejected) === 0,
                'import_id'         => $cleanId,
                'staged_count'      => $stagedNow,
                'staged_duplicates' => $stagedDuplicates,
                'total_staged'      => $totalStaged,
                'rejected'          => $rejected,
                'status'            => $status,
            ];
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }

    /**
     * Queue staged JSON files for background processing without blocking the HTTP response.
     */
    public function startStagedJsonImport(string $importId, ?int $userId = null, ?int $targetJobId = null): array
    {
        $cleanId = $this->sanitizeImportId($importId);
        $dir = $this->getImportDir($cleanId);
        $lockHandle = fopen($dir . '/stage.lock', 'c+');
        if ($lockHandle === false || !flock($lockHandle, LOCK_EX)) {
            if ($lockHandle) {
                fclose($lockHandle);
            }
            throw new \RuntimeException('Unable to acquire staging lock.');
        }

        try {
            $status = $this->getStatus($cleanId);
            $manifest = $this->readManifest($cleanId);
            if (!$status || !$manifest || empty($manifest['entries'])) {
                throw new \InvalidArgumentException('No staged JSON files were found for this import session.');
            }

            if (in_array($status['status'], ['processing', 'completed'], true)) {
                return $status;
            }

            foreach ($manifest['entries'] as &$entry) {
                if (($entry['status'] ?? '') === 'staged') {
                    $entry['status'] = 'queued';
                }
            }
            unset($entry);

            $totalFiles = count($manifest['entries']);
            $canSpawn = $this->canSpawnBackgroundProcess();

            $status['target_job_id'] = $targetJobId ?: ($status['target_job_id'] ?? null);
            $status['status'] = 'queued';
            $status['cancel_requested'] = false;
            $status['total_files'] = $totalFiles;
            $status['uploaded_files'] = $totalFiles;
            $this->recalculateJsonCounts($manifest, $status);
            $status['message'] = $canSpawn
                ? "Queued {$totalFiles} JSON file(s) for background processing..."
                : "Queued {$totalFiles} JSON file(s); awaiting scheduled cron runner (`schedule:run`).";
            $status['updated_at'] = now()->toDateTimeString();

            $this->writeManifest($cleanId, $manifest);
            $this->writeStatus($cleanId, $status);
            $this->recordLatestImportPointer($cleanId, $userId ?? ($status['user_id'] ?? null));

            $spawned = $this->dispatchBackgroundWorker($cleanId);
            if ($spawned) {
                $status['worker_spawned'] = true;
                $this->writeStatus($cleanId, $status);
            }

            return $status;
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }

    /**
     * Request cooperative cancellation between files without corrupting in-flight DB transactions.
     */
    public function cancelImport(string $importId): array
    {
        $cleanId = $this->sanitizeImportId($importId);
        $dir = $this->getImportDir($cleanId);
        $status = $this->getStatus($cleanId);
        if (!$status) {
            throw new \InvalidArgumentException("Import '{$cleanId}' not found.");
        }

        if (in_array($status['status'], ['completed', 'failed', 'cancelled'], true)) {
            return $status;
        }

        $status['cancel_requested'] = true;
        $lockPath = $dir . '/process.lock';
        $fh = @fopen($lockPath, 'c+');
        $isFree = $fh && @flock($fh, LOCK_EX | LOCK_NB);
        if ($isFree) {
            $status['status'] = 'cancelled';
            $status['worker_pid'] = null;
            $status['message'] = 'Background import cancelled before completion.';
            @flock($fh, LOCK_UN);
        } else {
            $status['message'] = 'Cancellation requested — stopping safely after current file finishes...';
        }
        if ($fh) {
            @fclose($fh);
        }

        $status['updated_at'] = now()->toDateTimeString();
        $this->writeStatus($cleanId, $status);
        return $status;
    }

    /**
     * Re-queue only failed entries of a staged JSON import without touching completed/duplicate files.
     */
    public function retryFailedJsonImport(string $importId, ?int $userId = null): array
    {
        $cleanId = $this->sanitizeImportId($importId);
        $dir = $this->getImportDir($cleanId);
        $procLock = @fopen($dir . '/process.lock', 'c+');
        if ($procLock === false || !flock($procLock, LOCK_EX | LOCK_NB)) {
            if ($procLock) fclose($procLock);
            throw new \RuntimeException('Import worker is still active. Please wait until it finishes before retrying failed files.');
        }

        try {
            $status = $this->getStatus($cleanId);
            $manifest = $this->readManifest($cleanId);
            if (!$status || !$manifest) {
                throw new \InvalidArgumentException('Staged JSON import manifest not found for retry.');
            }

            $requeued = 0;
            foreach ($manifest['entries'] as &$entry) {
                if (in_array($entry['status'] ?? '', ['failed', 'permanent_failed'], true)) {
                    $entry['status'] = 'queued';
                    $entry['attempts'] = 0;
                    $entry['error'] = null;
                    $requeued++;
                }
            }
            unset($entry);

            if ($requeued === 0) {
                throw new \InvalidArgumentException('No failed files remain to retry in this import.');
            }

            $status['status'] = 'queued';
            $status['cancel_requested'] = false;
            $status['completed_at'] = null;
            $status['errors'] = [];
            $this->recalculateJsonCounts($manifest, $status);
            $status['message'] = "Re-queued {$requeued} failed JSON file(s) for background processing...";
            $status['updated_at'] = now()->toDateTimeString();

            $this->writeManifest($cleanId, $manifest);
            $this->writeStatus($cleanId, $status);
            $this->recordLatestImportPointer($cleanId, $userId ?? ($status['user_id'] ?? null));
        } finally {
            flock($procLock, LOCK_UN);
            fclose($procLock);
        }

        $spawned = $this->dispatchBackgroundWorker($cleanId);
        if ($spawned) {
            $status['worker_spawned'] = true;
            $this->writeStatus($cleanId, $status);
        }

        return $status;
    }

    private function recordLatestImportPointer(string $importId, ?int $userId = null): void
    {
        $zipRoot = storage_path(self::BASE_DIR);
        if (!is_dir($zipRoot)) {
            mkdir($zipRoot, 0775, true);
        }
        $cleanId = $this->sanitizeImportId($importId);
        @file_put_contents($zipRoot . '/latest_import.txt', $cleanId, LOCK_EX);
        if ($userId) {
            @file_put_contents($zipRoot . '/user_' . (int)$userId . '_latest.txt', $cleanId, LOCK_EX);
        }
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
     * Execute processing for a specific queued import (ZIP or staged JSON batch),
     * safe against concurrent runs via kernel flock.
     */
    public function processImport(string $importId): array
    {
        $cleanId = $this->sanitizeImportId($importId);
        $dir = $this->getImportDir($cleanId);
        $status = $this->getStatus($cleanId);
        if (!$status) {
            throw new \RuntimeException("Import '{$cleanId}' not found.");
        }

        if (in_array($status['status'], ['completed', 'failed', 'cancelled'], true)) {
            return $status;
        }

        if ($this->isJsonImportId($cleanId) || is_file($dir . '/manifest.json')) {
            return $this->processStagedJsonImport($cleanId);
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
     * Background worker runner for staged raw JSON uploads (supports crash recovery,
     * cancellation between files, transient retries, and canonical idempotency).
     */
    public function processStagedJsonImport(string $importId): array
    {
        $cleanId = $this->sanitizeImportId($importId);
        $dir = $this->getImportDir($cleanId);
        $status = $this->getStatus($cleanId);
        if (!$status) {
            throw new \RuntimeException("Import '{$cleanId}' not found.");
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
            $status = $this->getStatus($cleanId) ?: $status;
            $manifest = $this->readManifest($cleanId);
            if (!$manifest) {
                $status['status'] = 'failed';
                $status['message'] = 'Staging manifest missing on disk.';
                $status['completed_at'] = now()->toDateTimeString();
                $status['updated_at'] = now()->toDateTimeString();
                $this->writeStatus($cleanId, $status);
                return $status;
            }

            if (in_array($status['status'], ['completed', 'cancelled'], true) || !empty($status['cancel_requested'])) {
                if (!empty($status['cancel_requested']) && $status['status'] !== 'cancelled') {
                    $status['status'] = 'cancelled';
                    $status['worker_pid'] = null;
                    $status['updated_at'] = now()->toDateTimeString();
                    $this->writeStatus($cleanId, $status);
                }
                return $status;
            }

            $isRecovery = ($status['status'] === 'processing');
            if ($isRecovery) {
                $status['recovered_runs'] = (int) ($status['recovered_runs'] ?? 0) + 1;
            }

            $status['status'] = 'processing';
            $status['worker_pid'] = function_exists('getmypid') ? getmypid() : null;
            $status['started_at'] = $status['started_at'] ?: now()->toDateTimeString();
            $this->recalculateJsonCounts($manifest, $status);
            $status['message'] = $isRecovery
                ? "Resuming interrupted JSON import ({$status['processed_files']} / {$status['total_files']})..."
                : "Processing {$status['total_files']} staged JSON file(s) in background...";
            $status['updated_at'] = now()->toDateTimeString();
            $this->writeStatus($cleanId, $status);

            /** @var ContentGenerationController $controller */
            $controller = app(ContentGenerationController::class);
            $targetJob = !empty($status['target_job_id'])
                ? \App\Models\AiBatchJob::find((int) $status['target_job_id'])
                : null;

            $jobsAffected = [];
            foreach ($manifest['entries'] as $existingEntry) {
                if (!empty($existingEntry['job_id'])) {
                    $jobsAffected[$existingEntry['job_id']] = true;
                }
            }

            $processedSinceFlush = 0;
            $wasCancelled = false;

            foreach ($manifest['entries'] as $idx => $entry) {
                $entryState = $entry['status'] ?? 'queued';
                if (in_array($entryState, ['completed', 'duplicate', 'permanent_failed'], true)) {
                    continue;
                }
                if ($entryState === 'failed' && (int) ($entry['attempts'] ?? 0) >= self::MAX_TRANSIENT_RETRIES) {
                    $manifest['entries'][$idx]['status'] = 'permanent_failed';
                    continue;
                }

                // Cooperative cancel check between files (never interrupts mid-transaction)
                $freshStatus = $this->getStatus($cleanId);
                if (!empty($freshStatus['cancel_requested'])) {
                    $wasCancelled = true;
                    break;
                }

                $filePath = $dir . '/files/' . basename((string) ($entry['stored_name'] ?? ''));
                $shortName = $entry['original_name'] ?? ('file_' . $idx . '.json');
                $manifest['entries'][$idx]['attempts'] = (int) ($entry['attempts'] ?? 0) + 1;

                if (!is_file($filePath)) {
                    $manifest['entries'][$idx]['status'] = 'permanent_failed';
                    $manifest['entries'][$idx]['error'] = 'Staged file missing on disk.';
                } else {
                    $rawJson = @file_get_contents($filePath);
                    if ($rawJson === false) {
                        $manifest['entries'][$idx]['status'] = 'failed';
                        $manifest['entries'][$idx]['error'] = 'Failed reading staged file.';
                    } else {
                        try {
                            $res = $controller->processSingleBatchResultJson($rawJson, $targetJob, $shortName);
                            if (!empty($res['success'])) {
                                if (!empty($res['already_applied'])) {
                                    $manifest['entries'][$idx]['status'] = 'duplicate';
                                } else {
                                    $manifest['entries'][$idx]['status'] = 'completed';
                                    $status['applied_items']  += (int) ($res['applied_items_count'] ?? 0);
                                    $status['applied_fields'] += (int) ($res['applied_fields_count'] ?? 0);
                                    $status['newly_created']  += (int) ($res['newly_created_count'] ?? 0);
                                }
                                $manifest['entries'][$idx]['error'] = null;
                                if (!empty($res['job_id'])) {
                                    $manifest['entries'][$idx]['job_id'] = $res['job_id'];
                                    $jobsAffected[$res['job_id']] = true;
                                }
                            } else {
                                $isTransient = !empty($res['transient']) && $manifest['entries'][$idx]['attempts'] < self::MAX_TRANSIENT_RETRIES;
                                $manifest['entries'][$idx]['status'] = $isTransient ? 'failed' : 'permanent_failed';
                                $manifest['entries'][$idx]['error'] = $res['error'] ?? 'Validation or processing failed.';
                            }
                        } catch (\Throwable $e) {
                            $isTransient = $this->isTransientException($e) && $manifest['entries'][$idx]['attempts'] < self::MAX_TRANSIENT_RETRIES;
                            $manifest['entries'][$idx]['status'] = $isTransient ? 'failed' : 'permanent_failed';
                            $manifest['entries'][$idx]['error'] = $e->getMessage();
                            Log::error("Staged JSON import error on {$shortName}: " . $e->getMessage());
                        }
                    }
                    unset($rawJson, $res);
                }

                $status['jobs_affected'] = max((int) ($status['jobs_affected'] ?? 0), count($jobsAffected));
                $processedSinceFlush++;

                if ($processedSinceFlush >= 5) {
                    $this->recalculateJsonCounts($manifest, $status);
                    $status['message'] = "Processing {$status['processed_files']} / {$status['total_files']} JSON file(s)...";
                    $status['updated_at'] = now()->toDateTimeString();
                    $this->writeManifest($cleanId, $manifest);
                    $this->writeStatus($cleanId, $status);
                    $processedSinceFlush = 0;
                    if (function_exists('gc_collect_cycles')) {
                        gc_collect_cycles();
                    }
                }
            }

            $status['worker_pid'] = null;
            $status['jobs_affected'] = max((int) ($status['jobs_affected'] ?? 0), count($jobsAffected));
            $this->recalculateJsonCounts($manifest, $status);

            if ($wasCancelled) {
                $status['status'] = 'cancelled';
                $status['message'] = "Cancelled at {$status['processed_files']} / {$status['total_files']} ({$status['applied_files']} applied, {$status['skipped_duplicates']} duplicate(s), {$status['failed_files']} failed).";
            } else {
                // Retry once more cleanly within the same worker run for any transient 'failed' entries remaining
                $pendingTransient = array_filter($manifest['entries'], fn($e) => ($e['status'] ?? '') === 'failed');
                if (!empty($pendingTransient)) {
                    foreach ($manifest['entries'] as $idx => $entry) {
                        if (($entry['status'] ?? '') !== 'failed') continue;
                        $filePath = $dir . '/files/' . basename((string) ($entry['stored_name'] ?? ''));
                        $shortName = $entry['original_name'] ?? ('file_' . $idx . '.json');
                        $rawJson = is_file($filePath) ? @file_get_contents($filePath) : false;
                        $manifest['entries'][$idx]['attempts'] = (int) ($entry['attempts'] ?? 0) + 1;
                        if ($rawJson !== false) {
                            try {
                                $res = $controller->processSingleBatchResultJson($rawJson, $targetJob, $shortName);
                                if (!empty($res['success'])) {
                                    $manifest['entries'][$idx]['status'] = !empty($res['already_applied']) ? 'duplicate' : 'completed';
                                    $manifest['entries'][$idx]['error'] = null;
                                    if (empty($res['already_applied'])) {
                                        $status['applied_items']  += (int) ($res['applied_items_count'] ?? 0);
                                        $status['applied_fields'] += (int) ($res['applied_fields_count'] ?? 0);
                                        $status['newly_created']  += (int) ($res['newly_created_count'] ?? 0);
                                    }
                                    if (!empty($res['job_id'])) {
                                        $manifest['entries'][$idx]['job_id'] = $res['job_id'];
                                        $jobsAffected[$res['job_id']] = true;
                                    }
                                } else {
                                    $manifest['entries'][$idx]['status'] = 'permanent_failed';
                                    $manifest['entries'][$idx]['error'] = $res['error'] ?? 'Processing failed.';
                                }
                            } catch (\Throwable $e) {
                                $manifest['entries'][$idx]['status'] = 'permanent_failed';
                                $manifest['entries'][$idx]['error'] = $e->getMessage();
                            }
                            unset($rawJson, $res);
                        } else {
                            $manifest['entries'][$idx]['status'] = 'permanent_failed';
                        }
                    }
                    $status['jobs_affected'] = max((int) ($status['jobs_affected'] ?? 0), count($jobsAffected));
                    $this->recalculateJsonCounts($manifest, $status);
                }

                $status['status'] = ($status['applied_files'] === 0 && $status['skipped_duplicates'] === 0 && $status['failed_files'] > 0)
                    ? 'failed'
                    : 'completed';
                $status['completed_at'] = now()->toDateTimeString();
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
            }

            $status['updated_at'] = now()->toDateTimeString();
            $this->writeManifest($cleanId, $manifest);
            $this->writeStatus($cleanId, $status);

            return $status;
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }

    private function recalculateJsonCounts(array $manifest, array &$status): void
    {
        $total = count($manifest['entries'] ?? []);
        $applied = 0;
        $duplicates = 0;
        $failed = 0;
        $pending = 0;
        $errors = [];

        foreach ($manifest['entries'] ?? [] as $entry) {
            $st = $entry['status'] ?? 'staged';
            if ($st === 'completed') {
                $applied++;
            } elseif ($st === 'duplicate') {
                $duplicates++;
            } elseif (in_array($st, ['failed', 'permanent_failed'], true)) {
                $failed++;
                if (!empty($entry['error']) && count($errors) < 50) {
                    $errors[] = ($entry['original_name'] ?? 'file.json') . ': ' . $entry['error'];
                }
            } else {
                $pending++;
            }
        }

        $processed = $applied + $duplicates + $failed;
        $status['total_files'] = $total;
        $status['uploaded_files'] = $total;
        $status['applied_files'] = $applied;
        $status['skipped_duplicates'] = $duplicates;
        $status['failed_files'] = $failed;
        $status['pending_files'] = $pending;
        $status['processing_files'] = (($status['status'] ?? '') === 'processing' && $pending > 0) ? 1 : 0;
        $status['processed_files'] = $processed;
        $status['errors'] = $errors;
        $status['can_retry_failed'] = $failed > 0;
    }

    private function isTransientException(\Throwable $e): bool
    {
        $msg = strtolower($e->getMessage());
        foreach (['deadlock', 'lock wait timeout', 'server has gone away', 'lost connection', 'try restarting transaction', 'sqlstate[40001]', 'sqlstate[hy000]'] as $needle) {
            if (str_contains($msg, $needle)) {
                return true;
            }
        }
        return false;
    }

    private function readManifest(string $importId): ?array
    {
        $path = $this->getImportDir($importId) . '/manifest.json';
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

    private function writeManifest(string $importId, array $manifest): void
    {
        $dir = $this->getImportDir($importId);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $target = $dir . '/manifest.json';
        $tmp = $dir . '/manifest.json.' . uniqid('', true) . '.tmp';
        file_put_contents($tmp, json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        @rename($tmp, $target);
    }

    /**
     * Process queued imports (both ZIP and staged JSON) and safely recover stale
     * interrupted 'processing' imports only when their lock handle is demonstrably free.
     */
    public function processAllQueued(int $staleSeconds = self::STALE_PROCESSING_SECONDS): int
    {
        $count = 0;
        $scanRoots = [
            [storage_path(self::BASE_DIR), '/imp_*'],
            [storage_path(self::JSON_BASE_DIR), '/json_*'],
        ];

        foreach ($scanRoots as [$root, $pattern]) {
            if (!is_dir($root)) {
                continue;
            }
            foreach (glob($root . $pattern, GLOB_ONLYDIR) ?: [] as $dir) {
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
                    Log::warning("Recovering stale interrupted batch import: {$importId}");
                    $this->processImport($importId);
                    $count++;
                }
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
        $cutoff = time() - ($retentionHours * 3600);
        $removed = 0;
        $scanRoots = [
            [storage_path(self::BASE_DIR), '/imp_*'],
            [storage_path(self::JSON_BASE_DIR), '/json_*'],
        ];

        foreach ($scanRoots as [$root, $pattern]) {
            if (!is_dir($root)) {
                continue;
            }
            foreach (glob($root . $pattern, GLOB_ONLYDIR) ?: [] as $dir) {
                $basename = basename($dir);
                if (!preg_match('/^(?:imp|json)_[A-Za-z0-9_-]+$/', $basename)) {
                    continue;
                }
                $status = $this->getStatus($basename);
                if ($status && in_array($status['status'] ?? '', ['queued', 'processing'], true)) {
                    continue;
                }
                // Never delete an import whose process.lock is still held
                $lockFh = @fopen($dir . '/process.lock', 'c+');
                if ($lockFh && !@flock($lockFh, LOCK_EX | LOCK_NB)) {
                    @fclose($lockFh);
                    continue;
                }
                if ($lockFh) {
                    @flock($lockFh, LOCK_UN);
                    @fclose($lockFh);
                }

                $refTs = ($status && !empty($status['updated_at']))
                    ? strtotime((string) $status['updated_at'])
                    : (@filemtime($dir) ?: time());
                if ($refTs > 0 && $refTs < $cutoff) {
                    try {
                        $this->deleteDirectoryRecursive($dir);
                        $removed++;
                    } catch (\Throwable $e) {
                        Log::warning("Failed cleaning expired import {$basename}: " . $e->getMessage());
                    }
                }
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
