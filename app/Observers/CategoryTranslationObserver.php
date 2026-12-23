<?php

namespace App\Observers;

use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Services\SitemapService;

class CategoryTranslationObserver
{
    /**
     * Handle the CategoryTranslation "saved" event.
     */
    public function saved(CategoryTranslation $translation): void
    {
        if ($translation->wasRecentlyCreated || $translation->wasChanged([
            'category_id', 'lang_id', 'name', 'slug', 'status', 'is_important',
        ])) {
            $this->invalidateMenu($translation);
        }

        if ($translation->wasChanged('slug') || $translation->wasChanged('status')) {
            $sitemapService = app(SitemapService::class);
            $sitemapService->generateCategoriesSitemap();

            if ($translation->category_id) {
                $sitemapService->generateCategoryBusinessSitemaps((int) $translation->category_id);
            }

            $sitemapService->updateIndex();
        }
    }

    public function deleted(CategoryTranslation $translation): void
    {
        $this->invalidateMenu($translation);
    }

    private function invalidateMenu(CategoryTranslation $translation): void
    {
        // Capture both IDs before Eloquent synchronizes the original attributes.
        $languages = array_unique(array_filter([$translation->getRawOriginal('lang_id'), $translation->lang_id]));
        $translation->getConnection()->afterCommit(static function () use ($languages) {
            foreach ($languages as $language) {
                Category::clearHeaderLayoutCache((int) $language);
            }
        });
    }
}
