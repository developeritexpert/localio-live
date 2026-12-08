<?php

namespace App\Console\Commands;

use App\Services\FeatureImportService;
use Illuminate\Console\Command;

class ImportFeaturesZip extends Command
{
    protected $signature = 'features:import-zip
        {path? : Path to the ZIP archive of category feature JSON files}
        {--lang=1 : Language ID to import into}
        {--clean-orphans : Remove orphaned features missing translations before importing}
        {--dry-run : Preview matched categories and counts without writing to the database}';

    protected $description = 'Clean orphaned features and/or bulk-import category feature JSON files from a ZIP archive.';

    public function handle(FeatureImportService $importService): int
    {
        $path = $this->argument('path');
        $langId = (int) $this->option('lang');
        $cleanOrphans = (bool) $this->option('clean-orphans');
        $dryRun = (bool) $this->option('dry-run');

        if (empty($path)) {
            if ($cleanOrphans) {
                $count = $dryRun
                    ? $importService->countOrphanedFeatures()
                    : $importService->cleanupOrphanedFeatures();
                $label = $dryRun ? 'Would remove' : 'Removed';
                $this->info("{$label} {$count} orphaned feature(s) missing translations.");
                return self::SUCCESS;
            }
            $this->error('Please provide a ZIP path or pass --clean-orphans.');
            return self::FAILURE;
        }

        if (!is_file($path)) {
            $this->error("ZIP file not found: {$path}");
            return self::FAILURE;
        }

        $summary = $importService->importFromZip($path, $langId, $cleanOrphans, $dryRun);

        if ($cleanOrphans) {
            $label = $dryRun ? 'Orphans that would be removed' : 'Orphans removed';
            $this->info("{$label}: {$summary['orphans_cleaned']}");
        }

        $this->table(
            ['File', 'Category ID', 'Category', 'Processed', 'Created', 'Updated'],
            array_map(fn($d) => [
                $d['file'],
                $d['category_id'],
                $d['category_name'],
                $d['processed'],
                $d['created'],
                $d['updated'],
            ], $summary['details'])
        );

        if (!empty($summary['skipped_files'])) {
            $this->warn('Skipped files:');
            foreach ($summary['skipped_files'] as $s) {
                $this->line(" - {$s['file']}: {$s['reason']}");
            }
        }

        $this->info(sprintf(
            '%s %d features across %d categories (created: %d, updated: %d).',
            $dryRun ? '[DRY RUN] Would process' : 'Processed',
            $summary['total_processed'],
            $summary['categories_matched'],
            $summary['created'],
            $summary['updated']
        ));

        return self::SUCCESS;
    }
}
