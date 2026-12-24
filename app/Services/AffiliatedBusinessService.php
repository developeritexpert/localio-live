<?php

namespace App\Services;

use App\Models\Business;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class AffiliatedBusinessService
{
    public const CACHE_GENERATION = 'localio:affiliated:v1';
    public const DEFAULT_PRIORITY = 10;
    public const MIN_PRIORITY = 1;
    public const MAX_PRIORITY = 10;
    public const CACHE_TTL_SECONDS = 900;

    /**
     * Columns on `businesses` whose changes affect affiliated recommendations.
     */
    public const RANKING_ATTRIBUTES = [
        'is_affiliate',
        'affiliate_priority',
        'status',
        'category_id',
        'active_all_countries',
        'affiliate_link',
    ];

    /**
     * Invalidate only the affiliated-business recommendation cache generation.
     * Never clears editorial, reference, or global caches.
     */
    public static function invalidate(): void
    {
        cache()->forget(self::CACHE_GENERATION);
        if (app()->bound('request')) {
            request()->attributes->remove('localio.lookup.' . self::CACHE_GENERATION);
        }
    }

    /**
     * Versioned cache helper backed by PublicDataCache (Memcached + file lock).
     * Bypasses caching inside active DB transactions so uncommitted edits are never published.
     */
    public static function remember(string $key, int $seconds, Closure $load)
    {
        if (DB::transactionLevel() > 0) {
            return $load();
        }

        $resolver = static fn () => cache()->rememberForever(
            self::CACHE_GENERATION,
            static fn () => bin2hex(random_bytes(12))
        );

        $generation = function_exists('pageLookup')
            ? pageLookup(self::CACHE_GENERATION, $resolver)
            : $resolver();

        return PublicDataCache::remember("affiliated:{$generation}:{$key}", $seconds, $load);
    }

    /**
     * Select up to $limit affiliated businesses for a category/subcategory page:
     *   1. Must be published (status = 1), strictly affiliated (businesses.is_affiliate = 1),
     *      frontend-visible in $langId, and eligible for $countryId.
     *   2. Primary category/subcategory matches first; secondary subcategory matches fill remaining slots.
     *   3. Ranked within each tier by affiliate_priority ASC (1 = highest, 10 = lowest),
     *      then display_rating DESC, approved_reviews_count DESC, id ASC.
     */
    public static function recommendedForCategory(
        int $categoryId,
        int $langId,
        int $countryId,
        int $limit = 3
    ): Collection {
        $limit = max(0, min($limit, 12));
        if ($categoryId <= 0 || $limit === 0) {
            return new Collection();
        }

        $langId = $langId > 0 ? $langId : 1;
        $countryId = max(0, $countryId);
        $cacheKey = "cat:{$categoryId}:lang:{$langId}:country:{$countryId}:limit:{$limit}";

        return self::remember(
            $cacheKey,
            self::CACHE_TTL_SECONDS,
            static fn () => self::loadRecommendedForCategory($categoryId, $langId, $countryId, $limit)
        );
    }

    private static function loadRecommendedForCategory(
        int $categoryId,
        int $langId,
        int $countryId,
        int $limit
    ): Collection {
        $primaryIds = self::rankTierIds(
            self::baseEligibleQuery($langId, $countryId)
                ->where('businesses.category_id', $categoryId),
            $limit
        );

        $selectedIds = $primaryIds;
        $remaining = $limit - count($selectedIds);

        if ($remaining > 0) {
            $secondaryIds = self::rankTierIds(
                self::baseEligibleQuery($langId, $countryId)
                    ->whereExists(function ($sub) use ($categoryId) {
                        $sub->selectRaw('1')
                            ->from('business_sub_category as bsc')
                            ->whereColumn('bsc.business_id', 'businesses.id')
                            ->where('bsc.category_id', $categoryId);
                    })
                    ->when($selectedIds !== [], fn ($q) => $q->whereNotIn('businesses.id', $selectedIds)),
                $remaining
            );

            $selectedIds = array_merge($selectedIds, $secondaryIds);
        }

        if ($selectedIds === []) {
            return new Collection();
        }

        $langIds = array_values(array_unique([$langId, 1]));

        $hydrated = Business::select([
            'businesses.id',
            'businesses.category_id',
            'businesses.status',
            'businesses.is_affiliate',
            'businesses.affiliate_priority',
            'businesses.affiliate_link',
            'businesses.permanent_url',
            'businesses.active_all_countries',
            'businesses.icon_id',
            'businesses.admin_rating',
        ])
            ->whereIntegerInRaw('businesses.id', $selectedIds)
            ->with([
                'translations' => fn ($q) => $q
                    ->select('id', 'business_id', 'lang_id', 'name', 'slug')
                    ->whereIn('lang_id', $langIds),
                'websites' => fn ($q) => $q
                    ->select('id', 'business_id', 'country_id', 'website_url', 'is_affiliate', 'status'),
            ])
            ->withCount(['reviews as approved_reviews_count' => fn ($q) => $q->whereIn('status', ['published', 'active'])])
            ->withAvg(['reviews as average_rating' => fn ($q) => $q->whereIn('status', ['published', 'active'])], 'rating')
            ->get()
            ->keyBy('id');

        // Preserve exact tier + priority ordering after hydration.
        $ordered = new Collection();
        foreach ($selectedIds as $id) {
            if ($hydrated->has($id)) {
                $ordered->push($hydrated->get($id));
            }
        }

        return $ordered;
    }

    private static function baseEligibleQuery(int $langId, int $countryId)
    {
        return Business::select([
            'businesses.id',
            'businesses.affiliate_priority',
            'businesses.admin_rating',
        ])
            ->where('businesses.status', 1)
            ->where('businesses.is_affiliate', 1)
            ->frontendVisible($langId)
            ->where(function ($q) use ($countryId) {
                $q->where('businesses.active_all_countries', 1);
                if ($countryId > 0) {
                    $q->orWhereExists(function ($sub) use ($countryId) {
                        $sub->selectRaw('1')
                            ->from('business_country as bc')
                            ->whereColumn('bc.business_id', 'businesses.id')
                            ->where('bc.country_id', $countryId);
                    });
                }
            });
    }

    /**
     * Rank compact candidate rows in a single tier by:
     *   priority ASC -> display_rating DESC -> approved_reviews_count DESC -> id ASC
     */
    private static function rankTierIds($query, int $limit): array
    {
        $rows = $query
            ->withCount(['reviews as approved_reviews_count' => fn ($q) => $q->whereIn('status', ['published', 'active'])])
            ->withAvg(['reviews as average_rating' => fn ($q) => $q->whereIn('status', ['published', 'active'])], 'rating')
            ->toBase()
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $ratingModel = new Business();
        $candidates = [];
        foreach ($rows as $row) {
            $ratingModel->setRawAttributes((array) $row);
            $rawPriority = isset($row->affiliate_priority) ? (int) $row->affiliate_priority : self::DEFAULT_PRIORITY;
            $priority = ($rawPriority >= self::MIN_PRIORITY && $rawPriority <= self::MAX_PRIORITY)
                ? $rawPriority
                : self::DEFAULT_PRIORITY;

            $candidates[] = [
                'id' => (int) $row->id,
                'priority' => $priority,
                'rating' => $ratingModel->display_rating ?? -1.0,
                'reviews' => (int) ($row->approved_reviews_count ?? 0),
            ];
        }

        usort($candidates, static function (array $a, array $b): int {
            if ($a['priority'] !== $b['priority']) {
                return $a['priority'] <=> $b['priority'];
            }
            if ($a['rating'] != $b['rating']) {
                return $b['rating'] <=> $a['rating'];
            }
            if ($a['reviews'] !== $b['reviews']) {
                return $b['reviews'] <=> $a['reviews'];
            }

            return $a['id'] <=> $b['id'];
        });

        return array_column(array_slice($candidates, 0, $limit), 'id');
    }
}
