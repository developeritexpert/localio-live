<?php

namespace App\Services;

use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\HomeContent;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

final class PublicHeaderData
{
    // Only language-dependent data belongs here. URLs, active state, country
    // settings and authenticated content must stay outside this cache.
    public static function get(int $language): array
    {
        if ((new Category)->getConnection()->transactionLevel() > 0) {
            return self::build($language);
        }

        $key = "layout_head_v4_{$language}";
        $data = Cache::get($key);
        if ($data !== null) {
            return $data;
        }

        try {
            return Cache::lock($key.':build', 30)->block(3, static fn () =>
                Cache::remember($key, 600, static fn () => self::build($language))
            );
        } catch (LockTimeoutException) {
            // Never publish an unlocked rebuild after a slow or failed builder.
            return Cache::get($key) ?? self::build($language);
        }
    }

    public static function forget(int $language): void
    {
        Cache::forget("layout_head_v2_{$language}");
        Cache::forget("layout_head_v3_{$language}");
        $key = "layout_head_v4_{$language}";
        // Serialize invalidation with publication so an older build cannot
        // overwrite the invalidation after an editor commits.
        Cache::lock($key.':build', 30)->block(31, static fn () => Cache::forget($key));
    }

    private static function build(int $language): array
    {
        $favicon = function_exists('getSiteFavicon') ? getSiteFavicon($language) : 'front/img/icon.svg';
        $rawMetaTitle = HomeContent::where('meta_key', 'meta_home_title')->value('meta_value') ?? 'How to find the Best Product';
        $rawMetaDescription = HomeContent::where('meta_key', 'Meta_home_description')->value('meta_value')
            ?? HomeContent::where('meta_key', 'meta_home_description')->value('meta_value') ?? 'Default Description';

        // Preserve the original parent and child query order, including parents
        // with no children. Only the child query filters category status.
        $parents = Category::onlyParents()
            ->whereHas('translation', fn ($q) => $q->where('lang_id', $language))
            ->toBase()->pluck('id');
        $children = Category::whereIntegerInRaw('parent_id', $parents)->where('status', 1)
            ->toBase()->get(['id', 'parent_id', 'target_category_id']);
        $important = Category::headerImportantQuery($language)
            ->toBase()->get(['id', 'target_category_id']);

        $ids = $parents->concat($children->pluck('id'))->concat($children->pluck('target_category_id'))
            ->concat($important->pluck('id'))->concat($important->pluck('target_category_id'))
            ->filter()->unique();
        $translations = CategoryTranslation::where('lang_id', $language)
            ->whereHas('category')
            ->whereIntegerInRaw('category_id', $ids)
            ->toBase()->get(['category_id', 'name', 'slug', 'status', 'is_important'])
            ->groupBy('category_id');

        $categories = [];
        foreach ($important as $category) {
            $own = $translations->get($category->id)?->first(fn ($t) => (int) $t->status === 1 && (int) $t->is_important === 1);
            $target = $translations->get($category->target_category_id)?->firstWhere('status', 1);
            $categories[] = (object) [
                'translation' => $own,
                'target_category_id' => $category->target_category_id,
                'targetCategory' => $target ? (object) ['translation' => $target] : null,
            ];
        }

        $sidebarCategories = [];
        foreach ($parents as $id) {
            $sidebarCategories[$id] = (object) [
                'id' => $id, 'translation' => $translations->get($id)?->first(), 'subCategories' => [],
            ];
        }
        foreach ($children as $child) {
            $own = $translations->get($child->id)?->first();
            $target = $translations->get($child->target_category_id)?->first();
            // Mobile uses only the original translation. Desktop follows the
            // target URL but retains the original name when available.
            $sidebarCategories[$child->parent_id]->subCategories[] = (object) [
                'translation' => $own,
                'desktopTranslation' => $target ?? $own,
            ];
        }

        foreach ($sidebarCategories as $parent) {
            usort($parent->subCategories, static function ($a, $b) {
                $nameA = $a->translation->name ?? $a->desktopTranslation->name ?? '';
                $nameB = $b->translation->name ?? $b->desktopTranslation->name ?? '';
                return strnatcasecmp($nameA, $nameB);
            });
        }
        uasort($sidebarCategories, static function ($a, $b) {
            return strnatcasecmp($a->translation->name ?? '', $b->translation->name ?? '');
        });

        return compact('favicon', 'categories', 'sidebarCategories', 'rawMetaTitle', 'rawMetaDescription');
    }

    public static function categoryUrls(string $locale): \Closure
    {
        $urls = [];
        return static function ($slug) use (&$urls, $locale) {
            return $urls[$slug] ??= route('category.detail', ['locale' => $locale, 'slug' => $slug]);
        };
    }
}
