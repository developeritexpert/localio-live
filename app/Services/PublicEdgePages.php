<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

final class PublicEdgePages
{
    // Both the action and its resolved view must match: the slug routes are polymorphic.
    private const TYPES = [
        'business' => ['resolveSlug','User.product.product_detail',['wishlist','add-review']],
        'category' => ['resolveSlug','User.category.category_detail',['category-page','wishlist','compare-products','compare-bar']],
        'subcategory' => ['resolveSlug','User.category.category_detail',['category-page','wishlist','compare-products','compare-bar']],
        'feature' => ['handleBusinessSubPage','User.category.category_detail',['category-page','wishlist','compare-products','compare-bar']],
        'categories' => ['index','User.category.index',['category-sidebar','latest-reviews']],
        'top' => ['topRatedProduct','User.product.top_rated_product',['top-rated-product','wishlist','compare-products','compare-bar']],
        'alternatives' => ['handleBusinessSubPage','User.product.business_alternatives',['business-alternatives','wishlist','compare-products','compare-bar']],
        'comparisons' => ['allBusinessComparisons','User.product.all_comparisons',['wishlist']],
        'pair' => ['productComparisonSeo','User.product.product_comparison',[]],
        'home' => ['home','User.home.index',['search-bar','latest-reviews']],
        'legal' => ['privacyPolicy','User.terms_condition.legal_page',[]],
    ];

    // Groups that qualify automatically by validated route + view without manual path allowlists.
    public const ROUTE_BASED_GROUPS = ['home', 'top', 'business'];

    // Non-business top-level slugs reserved under /{locale}/{slug}.
    private const RESERVED_SINGLE_SEGMENTS = [
        'categories', 'top-rated', 'privacy-policy', 'affiliate-disclosure',
        'terms-and-conditions', 'cookie-policy', 'disclaimer', 'login', 'register',
        'logout', 'admin', 'admin-dashboard', 'vendor', 'user', 'dashboard',
        'api', 'go', 'wishlist', 'reviews', 'discussions', 'faqs', 'faq',
        'search', 'contact', 'about', 'claim', 'claim-business', 'sitemap',
        'robots', 'home', 'profile', 'settings', 'account',
    ];

    public static function isRouteBasedEnabled(string $type): bool
    {
        if (!in_array($type, self::ROUTE_BASED_GROUPS, true)) {
            return false;
        }
        $group = config("public_pages.groups.{$type}", []);
        return ($group['enabled'] ?? false) === true;
    }

    public static function hasEnabledGroup(): bool
    {
        foreach (self::ROUTE_BASED_GROUPS as $type) {
            if (self::isRouteBasedEnabled($type)) {
                return true;
            }
        }
        return self::inventory() !== [];
    }

    /**
     * Resolve candidate caching group from validated route-based rules first,
     * falling back to the legacy exact-URL inventory for the remaining 8 groups.
     */
    public static function matchPathType(string $path): ?string
    {
        if ($path === PublicPageCachePolicy::PILOT || strlen($path) > 200) {
            return null;
        }

        // Exact-URL inventory always takes precedence for remaining groups or explicit allowlists.
        $inventoryType = self::inventory()[$path] ?? null;
        if ($inventoryType !== null) {
            return $inventoryType;
        }

        // Validate canonical lowercase path shape (no trailing slash, no query, no encoded chars).
        if (!preg_match('~\A/[a-z]{2}-[a-z]{2}(?:/[a-z0-9]+(?:-[a-z0-9]+)*){0,3}\z~D', $path)) {
            return null;
        }

        $parts = explode('/', substr($path, 1));
        $count = count($parts);

        if ($count === 1 && self::isRouteBasedEnabled('home')) {
            return 'home';
        }

        if (($parts[1] ?? '') === 'top-rated' && $count >= 2 && $count <= 4 && self::isRouteBasedEnabled('top')) {
            return 'top';
        }

        if ($count === 2
            && !ctype_digit($parts[1])
            && !in_array($parts[1], self::RESERVED_SINGLE_SEGMENTS, true)
            && self::isRouteBasedEnabled('business')) {
            return 'business';
        }

        return null;
    }

    // One bounded inventory for legacy exact-URL groups. Route-based groups use matchPathType().
    public static function inventory(): array
    {
        $paths = [];
        foreach (config('public_pages.groups', []) as $type => $group) {
            if (($group['enabled'] ?? false) !== true || !isset(self::TYPES[$type])) continue;
            $rawPaths = $group['paths'] ?? '';
            if (!is_string($rawPaths)) return [];
            if (trim($rawPaths) === '') {
                continue;
            }
            foreach (explode(',', $rawPaths) as $path) {
                $path = trim($path);
                if (!preg_match('~\A/[a-z]{2}-[a-z]{2}(?:/[a-z0-9]+(?:-[a-z0-9]+)*){0,2}\z~D', $path)
                    || strlen($path)>200 || isset($paths[$path]) || count($paths)>=20
                    || $path === PublicPageCachePolicy::PILOT) return [];
                $parts = explode('/', substr($path, 1));
                $valid = match ($type) {
                    'home' => count($parts)===1,
                    'categories' => count($parts)===2 && $parts[1]==='categories',
                    'legal' => count($parts)===2 && $parts[1]==='privacy-policy',
                    'top' => ($parts[1] ?? '')==='top-rated' && !isset($parts[2]),
                    'alternatives','comparisons' => ($parts[2] ?? '')===$type,
                    'pair' => count($parts) === 3 && str_contains($parts[2], '-vs-'),
                    'feature' => count($parts)===3 && !in_array($parts[2], ['reviews','discussions','faqs','faq','pricing','plans','alternatives','comparisons'],true),
                    default => count($parts)===2 && !ctype_digit($parts[1]),
                };
                if (!$valid) return [];
                $paths[$path]=$type;
            }
        }
        return $paths;
    }

    public static function ttl(): ?int
    {
        $ttl = filter_var(config('public_pages.ttl'), FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>1,'max_range'=>300]]);
        return $ttl === false || is_bool(config('public_pages.ttl')) ? null : $ttl;
    }

    public static function candidate(Request $request): ?string
    {
        $path = $request->getPathInfo();
        $type = self::matchPathType($path);
        if (!$type || !self::ttl() || !PublicPageCachePolicy::hasPurgeCredentials()
            || !preg_match('~\A[A-Za-z0-9_.-]{20,256}\z~D', config('public_pages.purge_token'))
            || !preg_match('~^text/html(?:,|$)~i', $request->headers->get('Accept', ''))
            || !PublicPageCachePolicy::anonymousHtmlRequest($request, $path)
            || $request->route()?->getActionMethod() !== self::TYPES[$type][0]
            || $request->route('locale') !== $request->segment(1)
            || $request->getBaseUrl() !== '' || $request->user()) return null;

        // Polymorphic /{locale}/{slug}: keep normal session handling for categories
        // when business is matched via route-based rules (not an explicit exact-URL allowlist).
        if ($type === 'business'
            && !isset(self::inventory()[$path])
            && self::isRouteBasedEnabled('business')
            && !self::isRouteBasedEnabled('category')
            && self::isCategorySlug($request->segment(2))) {
            return null;
        }

        return $type;
    }

    private static function isCategorySlug(?string $slug): bool
    {
        if (!$slug || !app()->bound('db')) {
            return false;
        }
        try {
            return \Illuminate\Support\Facades\DB::table('category_translations')
                ->where('slug', $slug)
                ->exists();
        } catch (\Throwable) {
            // If lookup fails on an unseeded/unavailable DB, fail closed to normal session handling.
            return true;
        }
    }

    public static function safe(Request $request, Response $response, string $type): bool
    {
        try {
            return self::matchesGuestView($request, $response, $type);
        } catch (\Throwable) {
            // An unexpected view shape must not turn a rendered page into HTTP 500.
            return false;
        }
    }

    private static function matchesGuestView(Request $request, Response $response, string $type): bool
    {
        $view = $response->getOriginalContent();
        $lang = $request->session()->get('lang_id');
        if ($type !== self::candidate($request) || !$view instanceof View
            || $view->name() !== self::TYPES[$type][1]
            || $request->session()->get('lang_code') !== $request->segment(1)
            || !$lang) return false;

        $data = $view->getData();
        if ($type === 'pair') {
            $translation = $data['categoryTranslation'] ?? null;
            $slugs = explode('-vs-', $request->segment(3));
            if (!$translation || (int)$translation->lang_id !== (int)$lang || (int)$translation->status !== 1
                || $translation->comparison_slug !== $request->segment(2)
                || count($slugs) !== count(array_unique($slugs)) || count($slugs) !== count($data['businesses'] ?? [])) return false;
            foreach ($data['businesses']->values() as $index => $business) {
                $entry = $business->relationLoaded('translations') ? $business->translations->first() : null;
                if (!$entry || (int)$business->status !== 1 || (int)$entry->status !== 1
                    || (int)$entry->lang_id !== (int)$lang || $entry->slug !== $slugs[$index]) return false;
            }
        }
        if (in_array($type,['business','alternatives','comparisons'],true)) {
            $business = $data['business'] ?? null;
            if (!$business || (int)$business->status !== 1 || !$business->relationLoaded('translations')
                || !$business->translations->contains(fn($t) => (int)$t->lang_id === (int)$lang
                    && $t->slug === $request->segment(2) && (int)$t->status === 1)) return false;
        }
        if (in_array($type,['category','subcategory','feature'],true)) {
            $category = $data['category'] ?? $request->attributes->get('edge.category');
            if (!$category || !$category->relationLoaded('translations') || (int)$category->status !== 1
                || $category->target_category_id || ($type !== 'feature' && (bool)$category->parent_id !== ($type === 'subcategory'))) return false;
            $translation = $category->translations;
            if (!$translation || (int)$translation->status !== 1 || (int)$translation->lang_id !== (int)$lang
                || $translation->slug !== $request->segment(2)) return false;
            if ($type === 'feature') {
                $feature = $request->attributes->get('edge.feature');
                if (!$feature || $feature->status !== 'active' || !$feature->relationLoaded('translations')
                    || !$feature->translations->contains(fn ($t) => (int)$t->lang_id === (int)$lang
                        && ($t->slug ?: \Illuminate\Support\Str::slug($t->name)) === $request->segment(3))) return false;
            }
        }

        $html = $response->getContent();
        if (!str_contains($html, '<link rel="canonical" href="https://localio.com'.$request->getPathInfo().'">')
            || preg_match('~(?:name="(?:_token|csrf-token)" (?:value|content)|data-csrf)="[^"]~i', $html) !== 0
            || str_contains($html,'const signedIn = true;') || str_contains($html,'wire:poll')
            || preg_match_all('~wire:snapshot="([^"]+)"~', $html, $matches) !== substr_count($html,'wire:snapshot=')) return false;

        foreach ($matches[1] as $encoded) {
            $snapshot = json_decode(html_entity_decode($encoded, ENT_QUOTES, 'UTF-8'),true,64);
            $memo = $snapshot['memo'] ?? [];
            $state = $snapshot['data'] ?? [];
            if (!in_array($memo['name'] ?? '', ['header-search-bar',...self::TYPES[$type][2]],true)
                || !empty($memo['errors']) || ($memo['locale'] ?? '') !== $request->segment(1)
                || ($memo['path'] ?? '') !== $request->path() || !is_array($state)) return false;
            foreach (['isInWishlist','isInCompare','reviewId','show','query','searched','userId','user_id','token'] as $key) {
                if (!empty($state[$key])) return false;
            }
            foreach (['comparedProducts','comparedProductIds'] as $key) {
                if (isset($state[$key]) && ($state[$key][0] ?? null) !== []) return false;
            }
        }
        return true;
    }
}
