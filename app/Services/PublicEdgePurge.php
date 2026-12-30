<?php

namespace App\Services;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Http;

final class PublicEdgePurge
{
    private const MAX_URLS_PER_CHUNK = 30;
    private const MAX_URLS_PER_FLUSH = 90;

    // One bounded set per connection and savepoint, including query-builder imports.
    private array $pending = [];
    private array $pendingTags = [];
    private const MAX_TAGS = 100;
    // Additional exact URLs queued by targeted model observers (e.g. business edit/save).
    private array $pendingExact = [];
    // Per-request memoization to prevent duplicate locale & translation queries.
    private ?array $localesCache = null;
    private array $businessTranslationsCache = [];
    private array $categoryTranslationsCache = [];

    public function queueCategory(int $categoryId, ?string $oldSlug = null, ?string $newSlug = null, ?int $langId = null): void
    {
        if (!PublicEdgePages::isRouteBasedEnabled('category')
            && !PublicEdgePages::isRouteBasedEnabled('subcategory')) {
            return;
        }

        $locales = $this->activeLocales();
        $paths = [];
        $code = ($langId && isset($locales[$langId])) ? strtolower($locales[$langId]) : null;
        if ($code) {
            if ($oldSlug) $paths[] = '/' . $code . '/' . $oldSlug;
            if ($newSlug) $paths[] = '/' . $code . '/' . $newSlug;
            unset($this->categoryTranslationsCache[$categoryId]);
        } else {
            if (!array_key_exists($categoryId, $this->categoryTranslationsCache)) {
                $rows = [];
                try {
                    $translations = \App\Models\CategoryTranslation::select('lang_id', 'slug')
                        ->where('category_id', $categoryId)
                        ->get();
                    foreach ($translations as $tr) {
                        if (isset($locales[$tr->lang_id]) && !empty($tr->slug)) {
                            $rows[$tr->lang_id] = [
                                'locale' => strtolower($locales[$tr->lang_id]),
                                'slug' => $tr->slug,
                            ];
                        }
                    }
                } catch (\Throwable) {
                    // Fail safely; TTL bounds staleness.
                }
                $this->categoryTranslationsCache[$categoryId] = $rows;
            }
            foreach ($this->categoryTranslationsCache[$categoryId] as $entry) {
                $paths[] = '/' . $entry['locale'] . '/' . $entry['slug'];
            }
        }

        if ($paths) {
            $this->queueExact(array_values(array_unique($paths)));
        }
    }

    public function queueExact(array $paths): void
    {
        $level = 0;
        $connection = 'default';
        try {
            $connection = config('database.default', 'default');
            $level = \Illuminate\Support\Facades\DB::connection()->transactionLevel();
        } catch (\Throwable) {
            $level = 0;
        }

        foreach ($paths as $path) {
            if (!is_string($path) || !preg_match('~\A/[a-z]{2}-[a-z]{2}(?:/[a-z0-9]+(?:-[a-z0-9]+)*){0,3}\z~D', $path)) {
                continue;
            }
            $this->pendingExact[$connection][$level][$path] = true;
        }
    }

    public function queueBusiness(int $businessId, ?string $oldSlug = null, ?string $newSlug = null, ?int $langId = null): void
    {
        if (!PublicEdgePages::isRouteBasedEnabled('business') && !PublicEdgePages::inventory()) {
            return;
        }

        $locales = $this->activeLocales();
        $paths = [];

        if (PublicEdgePages::isRouteBasedEnabled('business')) {
            $code = ($langId && isset($locales[$langId])) ? strtolower($locales[$langId]) : null;
            if ($code) {
                if ($oldSlug) $paths[] = '/' . $code . '/' . $oldSlug;
                if ($newSlug) $paths[] = '/' . $code . '/' . $newSlug;
                unset($this->businessTranslationsCache[$businessId]);
            } elseif ($oldSlug || $newSlug) {
                // Unknown locale: only invalidate locales where this business actually has translations.
                $bizLocales = $this->businessTranslationLocales($businessId, $locales);
                foreach ($bizLocales as $loc) {
                    if ($oldSlug) $paths[] = '/' . $loc . '/' . $oldSlug;
                    if ($newSlug) $paths[] = '/' . $loc . '/' . $newSlug;
                }
                unset($this->businessTranslationsCache[$businessId]);
            } else {
                foreach ($this->businessTranslationSlugs($businessId, $locales) as $path) {
                    $paths[] = $path;
                }
            }
        }

        if ($paths) {
            $this->queueExact(array_values(array_unique($paths)));
        }
    }

    private function businessTranslationSlugs(int $businessId, array $locales): array
    {
        if (!array_key_exists($businessId, $this->businessTranslationsCache)) {
            $rows = [];
            try {
                $translations = \App\Models\BusinessTranslation::select('lang_id', 'slug')
                    ->where('business_id', $businessId)
                    ->get();
                foreach ($translations as $tr) {
                    if (isset($locales[$tr->lang_id]) && !empty($tr->slug)) {
                        $rows[$tr->lang_id] = [
                            'locale' => strtolower($locales[$tr->lang_id]),
                            'slug' => $tr->slug,
                        ];
                    }
                }
            } catch (\Throwable) {
                // Fail safely; TTL bounds edge staleness.
            }
            $this->businessTranslationsCache[$businessId] = $rows;
        }

        $paths = [];
        foreach ($this->businessTranslationsCache[$businessId] as $entry) {
            $paths[] = '/' . $entry['locale'] . '/' . $entry['slug'];
        }
        return $paths;
    }

    private function businessTranslationLocales(int $businessId, array $locales): array
    {
        $this->businessTranslationSlugs($businessId, $locales);
        $codes = [];
        foreach ($this->businessTranslationsCache[$businessId] as $entry) {
            $codes[] = $entry['locale'];
        }
        return array_values(array_unique($codes));
    }

    public function queueModel(\Illuminate\Database\Eloquent\Model $model): void
    {
        $connection = $model->getConnection();
        $this->queueTags($connection->getName(), $connection->transactionLevel(), PublicEdgeTags::forModel($model));
    }

    private function queueTags(string $connection, int $depth, array $tags): void
    {
        if (!$tags) return;
        $current = $this->pendingTags[$connection][$depth] ?? [];
        $this->pendingTags[$connection][$depth] = self::boundedTags($current + array_fill_keys($tags, true));
    }

    // On bulk changes collapse the largest dependency family instead of losing IDs.
    private static function boundedTags(array $tags): array
    {
        while (count($tags) > self::MAX_TAGS) {
            $families = [];
            foreach ($tags as $tag => $_) {
                $families[preg_replace('/-\d+$/D', '', $tag)][$tag] = true;
            }
            uasort($families, static fn ($a, $b) => count($b) <=> count($a));
            $family = array_key_first($families);
            $tags = array_diff_key($tags, $families[$family]);
            $tags[$family] = true;
        }
        return $tags;
    }

    public function observe(QueryExecuted $event): void
    {
        if (!preg_match('~^\s*(?:insert(?:\s+ignore)?\s+into|replace\s+into|update|delete\s+from)\s+[\x60"]?([a-z0-9_]+)~i', $event->sql, $m)) {
            return;
        }
        $table = strtolower($m[1]);
        if (config('public_pages.tag_purge') === true) {
            $this->queueTags($event->connectionName, $event->connection->transactionLevel(), PublicEdgeTags::forWrite($event, $table));
        }
        // Authentication updates the remember token on every logout.
        if ($table === 'users' && !preg_match('/\b(name|first_name|last_name|status|avatar|image|profile_picture)\b/i', $event->sql)) return;
        $groups = match (true) {
            in_array($table, ['affiliate_clicks','business_review_invitations','review_reports','review_moderation_logs'], true) => [],
            (bool) preg_match('/^(web_setting|entity_section|terms_|categor|subcategor|language|country|countries|translation|static_|setting|site_|menu|navigation|footer|header|page_|promotion|banner)/', $table) => ['*'],
            str_starts_with($table, 'polic') => ['legal'],
            $table === 'get_listed' => ['static'],
            str_contains($table, 'faq'), str_contains($table, 'discussion') =>
                ['business','business_faqs','category','subcategory','feature','home','alternatives','comparisons','pair','top','categories'],
            (bool) preg_match('/^(filter|pro_cons|business|review|rating|feature|pricing|price|affiliate|product|comparison|alternative|market|home|top_|plan|currency|currencies|service|vendor|users$)/', $table) => ['listings'],
            default => [],
        };
        if (!$groups) return;

        $paths = PublicEdgePages::inventory();
        if (config('public_pages.disclosure') === true) $paths[PublicPageCachePolicy::PILOT] = 'disclosure';

        // Do NOT expand route-based Home / Top Rated across all 117 active locales on every
        // DML write; targeted Business Detail URLs are queued via model observers, and
        // non-allowlisted listing/home pages expire within PUBLIC_EDGE_TTL.
        foreach ($paths as $path => $group) {
            if ($groups === ['*'] || in_array($group, $groups, true)
                || ($groups === ['listings'] && !in_array($group, ['legal','disclosure'], true))) {
                $this->pending[$event->connectionName][$event->connection->transactionLevel()][$path] = true;
            }
        }
    }

    private function activeLocales(): array
    {
        if ($this->localesCache !== null) {
            return $this->localesCache;
        }
        try {
            $locales = \App\Models\Language::where('status', 1)->pluck('lang_code', 'id')->all();
            if ($locales) {
                return $this->localesCache = $locales;
            }
        } catch (\Throwable) {
            // Fall back safely during bootstrap or isolated tests without languages table.
        }
        return $this->localesCache = [1 => 'en-us'];
    }

    public function boundary(TransactionCommitted|TransactionRolledBack $event): void
    {
        $name = $event->connectionName;
        $level = $event->connection->transactionLevel();
        foreach (['pending', 'pendingExact', 'pendingTags'] as $bag) {
            foreach ($this->{$bag}[$name] ?? [] as $depth => $paths) {
                if ($depth <= $level) continue;
                if ($event instanceof TransactionCommitted) {
                    $merged = ($this->{$bag}[$name][$level] ?? []) + $paths;
                    $this->{$bag}[$name][$level] = $bag === 'pendingTags' ? self::boundedTags($merged) : $merged;
                }
                unset($this->{$bag}[$name][$depth]);
            }
        }
    }

    public function flush(): void
    {
        $tags = [];
        foreach ($this->pendingTags as $name => $levels) {
            $tags += $levels[0] ?? [];
            unset($this->pendingTags[$name][0]);
        }
        if ($tags && PublicPageCachePolicy::hasPurgeCredentials()) {
            self::purge(['tags' => array_keys(self::boundedTags($tags))]);
        }

        // Targeted slugs precede ordinary inventory purges.
        $urls = [];
        foreach (['pendingExact', 'pending'] as $bag) {
            foreach ($this->{$bag} as $name => $levels) {
                $urls += $levels[0] ?? [];
                unset($this->{$bag}[$name][0]);
            }
        }
        // Reserve space only on overflow for long-lived documents affected by
        // this write. Keep exact slug purges ahead of other general entries.
        if (count($urls) > self::MAX_URLS_PER_FLUSH) {
            $documents = [];
            foreach (PublicEdgePages::inventory() as $path => $type) {
                if (isset($urls[$path]) && PublicEdgePages::ttl($type, $path) > 300) {
                    $documents[$path] = true;
                }
            }
            $urls = $documents + $urls;
        }
        if ($urls) self::send(array_keys($urls));
    }

    public static function send(array $paths): void
    {
        $allowed = PublicEdgePages::inventory();
        if (config('public_pages.disclosure') === true) $allowed[PublicPageCachePolicy::PILOT] = 'disclosure';

        $eligible = [];
        foreach (array_unique($paths) as $path) {
            if (!is_string($path)) continue;
            if (isset($allowed[$path]) || PublicEdgePages::matchPathType($path) !== null) {
                $eligible[] = 'https://localio.com' . $path;
            }
            if (count($eligible) >= self::MAX_URLS_PER_FLUSH) break;
        }
        if (!$eligible || !PublicPageCachePolicy::hasPurgeCredentials()) return;

        // Cloudflare Free plan accepts up to 30 exact URLs per purge_cache request.
        foreach (array_chunk($eligible, self::MAX_URLS_PER_CHUNK) as $chunk) {
            self::purge(['files' => $chunk]);
        }
    }

    private static function purge(array $payload): void
    {
        try {
            $result = Http::withToken(config('public_pages.purge_token'))
                ->withoutRedirecting()->connectTimeout(1)->timeout(2)
                ->post('https://api.cloudflare.com/client/v4/zones/'.config('public_pages.zone').'/purge_cache', $payload);
            if ($result->successful() && $result->json('success') === true) return;
        } catch (\Throwable) {
            // Never log headers, credentials or the response body.
        }
        logger()->warning('Public cache purge failed. Verify edge expiry.', [
            'mode' => array_key_first($payload), 'status' => isset($result) ? $result->status() : null,
        ]);
    }
}
