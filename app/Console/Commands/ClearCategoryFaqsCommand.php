<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ClearCategoryFaqsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'categories:clear-faqs
                            {--dry-run : Preview how many rows would be cleared without modifying data}
                            {--lang= : Limit cleanup to a specific language ID or lang_code (e.g. 1 or en-us)}
                            {--force : Skip the confirmation prompt}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'One-time cleanup to clear all faqs and faq_categories from category_translations (categories, subcategories, and feature pages)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $langOption = $this->option('lang');
        $langId = null;

        if ($langOption !== null && $langOption !== '') {
            if (is_numeric($langOption)) {
                $langId = (int) $langOption;
                $exists = DB::table('languages')->where('id', $langId)->exists();
                if (!$exists) {
                    $this->error("Language ID {$langId} not found.");
                    return self::FAILURE;
                }
            } else {
                $langId = DB::table('languages')->where('lang_code', $langOption)->value('id');
                if (!$langId) {
                    $this->error("Language code '{$langOption}' not found.");
                    return self::FAILURE;
                }
            }
        }

        $baseQuery = DB::table('category_translations')
            ->when($langId !== null, fn ($q) => $q->where('lang_id', $langId));

        $affectedQuery = (clone $baseQuery)->where(function ($q) {
            $q->whereNotNull('faqs')
              ->orWhereNotNull('faq_categories');
        });

        $totalAffected = (clone $affectedQuery)->count();
        $faqsCount = (clone $baseQuery)->whereNotNull('faqs')->count();
        $faqCategoriesCount = (clone $baseQuery)->whereNotNull('faq_categories')->count();

        $scopeLabel = $langId !== null ? "lang_id={$langId}" : 'ALL languages';
        $this->info("Scope: {$scopeLabel}");
        $this->line("Rows with faqs: {$faqsCount}");
        $this->line("Rows with faq_categories: {$faqCategoriesCount}");
        $this->line("Total rows to update: {$totalAffected}");

        if ($totalAffected === 0) {
            $this->info('Nothing to clear.');
            return self::SUCCESS;
        }

        $perLang = (clone $affectedQuery)
            ->leftJoin('languages', 'languages.id', '=', 'category_translations.lang_id')
            ->select(
                'category_translations.lang_id',
                'languages.lang_code',
                DB::raw('COUNT(*) as total')
            )
            ->groupBy('category_translations.lang_id', 'languages.lang_code')
            ->orderBy('category_translations.lang_id')
            ->get();

        $this->newLine();
        $this->table(
            ['Lang ID', 'Lang Code', 'Rows Affected'],
            $perLang->map(fn ($row) => [$row->lang_id, $row->lang_code ?? 'unknown', $row->total])->all()
        );

        if ($this->option('dry-run')) {
            $this->warn('Dry run complete. No data was modified.');
            return self::SUCCESS;
        }

        if (!$this->option('force') && !$this->confirm("Clear both faqs and faq_categories for {$totalAffected} row(s) ({$scopeLabel})?")) {
            $this->info('Aborted. No data was modified.');
            return self::SUCCESS;
        }

        $updated = $affectedQuery->update([
            'faqs' => null,
            'faq_categories' => null,
            'updated_at' => now(),
        ]);

        $this->info("Done. Cleared faqs and faq_categories on {$updated} row(s).");

        return self::SUCCESS;
    }
}
