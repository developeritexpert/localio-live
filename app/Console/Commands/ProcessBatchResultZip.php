<?php

namespace App\Console\Commands;

use App\Services\BatchZipImportService;
use Illuminate\Console\Command;

class ProcessBatchResultZip extends Command
{
    protected $signature = 'batch-results:process {importId? : Specific import ID to process, or omit to process all queued imports}';

    protected $description = 'Process queued background batch result ZIP archives.';

    public function handle(BatchZipImportService $service): int
    {
        $importId = $this->argument('importId');

        if (!empty($importId)) {
            $status = $service->processImport($importId);
            $this->info($status['message'] ?? 'Processed.');
            return ($status['status'] ?? '') === 'failed' && ($status['applied_files'] ?? 0) === 0
                ? self::FAILURE
                : self::SUCCESS;
        }

        $count = $service->processAllQueued();
        $this->info("Processed {$count} queued batch ZIP import(s).");
        return self::SUCCESS;
    }
}
