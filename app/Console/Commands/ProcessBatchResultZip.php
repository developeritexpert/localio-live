<?php

namespace App\Console\Commands;

use App\Http\Controllers\Admin\ContentGenerationController;
use App\Services\BatchZipImportService;
use App\Services\BusinessImportQueue;
use App\Services\BatchWorkQueue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProcessBatchResultZip extends Command
{
    protected $signature = 'batch-results:process {importId? : Process one slice of a specific ZIP} {--cleanup : Remove old terminal imports}';

    protected $description = 'Run one bounded import, manual submission or export slice.';

    public function handle(BatchZipImportService $zips, BusinessImportQueue $businesses, BatchWorkQueue $work): int
    {
        // The scheduler and explicit CLI invocations must share the same lock.
        $lock = fopen(storage_path('app/content-import.lock'), 'c+');
        if (!$lock) {
            return self::FAILURE;
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return self::SUCCESS;
        }

        try {
            if ($this->option('cleanup')) {
                $zips->cleanupExpiredImports();
                $work->cleanup();
                DB::table('business_imports')->whereIn('status', ['completed', 'failed'])
                    ->where('updated_at', '<', now()->subDays(7))->delete();
                return self::SUCCESS;
            }
            $id = $this->argument('importId');
            if ($id) {
                $status = $zips->processImport($id);
                $this->info($status['message']);
                return $status['status'] === 'failed' ? self::FAILURE : self::SUCCESS;
            }

            // Alternate when both queues have work, without wasting idle turns.
            $last = trim(stream_get_contents($lock));
            $order = match ($last) {
                'business' => ['work', 'zip', 'business'],
                'zip' => ['business', 'work', 'zip'],
                'work' => ['zip', 'business', 'work'],
                default => ['business', 'zip', 'work'],
            };
            foreach ($order as $type) {
                $start = hrtime(true);
                $cpu = $this->cpuSeconds();
                $worked = match ($type) {
                    'zip' => $zips->processAllQueued(),
                    'business' => $businesses->runNext(app(ContentGenerationController::class)),
                    'work' => $work->runNext(app(ContentGenerationController::class)),
                };
                if ($worked) {
                    rewind($lock);
                    ftruncate($lock, 0);
                    fwrite($lock, $type);
                    fflush($lock);
                    $elapsed = (hrtime(true) - $start) / 1e9;
                    $used = $cpu === null ? 'unknown' : sprintf('%.3fs', $this->cpuSeconds() - $cpu);
                    $this->info(sprintf('%s %s slice %.2fs CPU %s peak %.1f MiB', now(), $type,
                        $elapsed, $used, memory_get_peak_usage(true) / 1048576));
                    break;
                }
            }
            return self::SUCCESS;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function cpuSeconds(): ?float
    {
        if (!function_exists('getrusage')) {
            return null;
        }
        $usage = getrusage();
        if (!isset($usage['ru_utime.tv_sec'], $usage['ru_stime.tv_sec'])) {
            return null;
        }
        return $usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec']
            + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1e6;
    }
}
