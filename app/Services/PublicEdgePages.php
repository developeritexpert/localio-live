<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

final class PublicEdgePages
{
    // Both the action and its resolved view must match: several slug routes are polymorphic.
    private const TYPES = [
        'business' => [['resolveSlug'], ['User.product.product_detail'], ['wishlist', 'add-review']],
        'category' => [['resolveSlug', 'categoryDetail'], ['User.category.category_detail'], ['category-page', 'wishlist', 'compare-products', 'compare-bar']],
        'subcategory' => [['resolveSlug', 'categoryDetail'], ['User.category.category_detail'], ['category-page', 'wishlist', 'compare-products', 'compare-bar']],
        'feature' => [['handleBusinessSubPage', 'categoryFeaturePage', 'subCategoryFeatureDetail'], ['User.category.category_detail'], ['category-page', 'wishlist', 'compare-products', 'compare-bar']],
        'categories' => [['index'], ['User.category.index'], ['category-sidebar', 'latest-reviews']],
        'top' => [['topRatedProduct'], ['User.product.top_rated_product'], ['top-rated-product', 'wishlist', 'compare-products', 'compare-bar']],
        'alternatives' => [['handleBusinessSubPage', 'businessAlternatives'], ['User.product.business_alternatives'], ['business-alternatives', 'wishlist', 'compare-products', 'compare-bar']],
        'comparisons' => [['allBusinessComparisons', 'handleBusinessSubPage'], ['User.product.all_comparisons'], ['wishlist']],
        'pair' => [['productComparisonSeo'], ['User.product.product_comparison'], []],
        'home' => [['home'], ['User.home.index'], ['search-bar', 'latest-reviews']],
        'legal' => [['privacyPolicy', 'termsCondtion', 'cookiePolicy', 'communityGuidelines', 'copyrightDmcaPolicy', 'legalNotice'], ['User.terms_condition.legal_page'], []],
        'business_faqs' => [['handleBusinessSubPage', 'businessFaqs'], ['User.product.business_faqs', 'User.category.category_faqs'], ['wishlist']],
        'reviews' => [['handleBusinessSubPage', 'allReview'], ['User.review.user_review2'], ['wishlist', 'add-review']],
        'discussions' => [['handleBusinessSubPage', 'businessDiscussions', 'categoryDiscussions'], ['User.product.business_discussions', 'User.category.category_discussions'], ['community-discussion', 'wishlist']],
        'static' => [['whoWeAre', 'helpCenter', 'blog', 'expertGuide', 'expertGuideCategory', 'expertGuideArticle', 'vendorGetListed', 'vendorHowItWork', 'vendorHelp'], ['Vendor.vendor_get_listed', 'Vendor.vendor_how_it_work', 'Vendor.vendor_help'], []],
    ];

    // All groups that support scalable route-based caching without manual URL lists.
    public const ROUTE_BASED_GROUPS = [
        'home', 'top', 'business',
        'category', 'subcategory', 'feature', 'categories',
        'alternatives', 'comparisons', 'pair', 'legal',
        'business_faqs', 'reviews', 'discussions', 'static',
    ];

    private const LEGAL_SEGMENTS = [
        'privacy-policy', 'terms-of-service', 'cookie-policy',
        'community-guidelines', 'copyright-dmca-policy', 'legal-notice',
    ];

    private const STATIC_SEGMENTS = [
        'about-localio', 'help-center', 'blog', 'expert-guides',
        'vendor-get-listed', 'vendor-how-it-works', 'vendor-help',
    ];

    // Non-business / non-category top-level slugs reserved under /{locale}/{slug}.
    private const RESERVED_SINGLE_SEGMENTS = [
        'categories', 'top-rated', 'privacy-policy', 'affiliate-disclosure',
        'terms-and-conditions', 'terms-of-service', 'cookie-policy', 'community-guidelines',
        'copyright-dmca-policy', 'legal-notice', 'disclaimer', 'login', 'sign-in', 'register',
        'logout', 'recover-password', 'otp-confirm', 'new-password', 'admin', 'admin-dashboard',
        'vendor', 'vendor-register', 'vendor-get-listed', 'vendor-how-it-works', 'vendor-help',
        'user', 'user-dashboard', 'dashboard', 'reviewer', 'api', 'go', 'wishlist', 'reviews',
        'discussions', 'faqs', 'faq', 'search', 'site-search', 'contact', 'about', 'about-localio',
        'help-center', 'blog', 'expert-guides', 'claim', 'claim-business', 'claim-business-search',
        'write-review', 'product-comparison', 'exclusive-businesses-deals', 'questions-answers',
        'sitemap', 'robots', 'home', 'profile', 'settings', 'account', 'refresh-csrf',
    ];

    private const SUBPAGE_ACTIONS = [
        'reviews' => 'reviews',
        'discussions' => 'discussions',
        'discussion' => 'discussions',
        'faqs' => 'business_faqs',
        'faq' => 'business_faqs',
        'alternatives' => 'alternatives',
        'comparisons' => 'comparisons',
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
     * falling back to the legacy exact-URL inventory for explicit allowlists.
     */
    public static function matchPathType(string $path): ?string
    {
        if ($path === PublicPageCachePolicy::PILOT || strlen($path) > 200) {
            return null;
        }

        $inventoryType = self::inventory()[$path] ?? null;
        if ($inventoryType !== null) {
            return $inventoryType;
        }

        return self::routeType($path);
    }

    private static function routeType(string $path): ?string
    {
        // Canonical lowercase path shape only (supports up to 4 segments after locale: /{loc}/{cat}/{sub}/{feat}/{page}).
        if (!preg_match('~\A/[a-z]{2}-[a-z]{2}(?:/[a-z0-9]+(?:-[a-z0-9]+)*){0,4}\z~D', $path)) {
            return null;
        }

        $parts = explode('/', substr($path, 1));
        $count = count($parts);
        $seg1 = $parts[1] ?? '';
        $seg2 = $parts[2] ?? '';
        $seg3 = $parts[3] ?? '';
        $seg4 = $parts[4] ?? '';

        // 1. Homepage: /{locale}
        if ($count === 1) {
            return self::isRouteBasedEnabled('home') ? 'home' : null;
        }

        // 2. All Categories: /{locale}/categories
        if ($count === 2 && $seg1 === 'categories') {
            return self::isRouteBasedEnabled('categories') ? 'categories' : null;
        }

        // 3. Static legal pages: /{locale}/{legal_slug}
        if ($count === 2 && in_array($seg1, self::LEGAL_SEGMENTS, true)) {
            return self::isRouteBasedEnabled('legal') ? 'legal' : null;
        }

        // 4. Static editorial/vendor info pages: /{locale}/{static_slug}[/...]
        if (in_array($seg1, self::STATIC_SEGMENTS, true)) {
            if ($seg1 === 'expert-guides' && $count <= 4) {
                return self::isRouteBasedEnabled('static') ? 'static' : null;
            }
            if ($count === 2) {
                return self::isRouteBasedEnabled('static') ? 'static' : null;
            }
            return null;
        }

        // 5. Top Rated: /{locale}/top-rated[/{cat|page}][/{page}]
        if ($seg1 === 'top-rated' && $count >= 2 && $count <= 4) {
            if (in_array($seg2, ['faq', 'faqs', 'discussion', 'discussions'], true)) {
                return null;
            }
            return self::isRouteBasedEnabled('top') ? 'top' : null;
        }

        // Exclude known private/system prefixes under any segment count
        if (in_array($seg1, self::RESERVED_SINGLE_SEGMENTS, true)) {
            return null;
        }

        // 6. Two segments after locale: /{locale}/{slug}
        if ($count === 2) {
            if (ctype_digit($seg1)) {
                return null;
            }
            if (self::isRouteBasedEnabled('business')) return 'business';
            if (self::isRouteBasedEnabled('category')) return 'category';
            if (self::isRouteBasedEnabled('subcategory')) return 'subcategory';
            return null;
        }

        // 7. Three segments: /{locale}/{slug}/{seg2}
        if ($count === 3) {
            if (ctype_digit($seg1)) return null;

            // Numeric category pagination: /{locale}/{slug}/{page}
            if (ctype_digit($seg2)) {
                if (self::isRouteBasedEnabled('category')) return 'category';
                if (self::isRouteBasedEnabled('subcategory')) return 'subcategory';
                return null;
            }

            // A vs B Comparison: /{locale}/{comparison_slug}/{a-vs-b}
            if (str_contains($seg2, '-vs-')) {
                return self::isRouteBasedEnabled('pair') ? 'pair' : null;
            }

            // Known business/category subpages (alternatives, comparisons, reviews, faqs, discussions)
            if (isset(self::SUBPAGE_ACTIONS[$seg2])) {
                $target = self::SUBPAGE_ACTIONS[$seg2];
                return self::isRouteBasedEnabled($target) ? $target : null;
            }

            // Exclude pricing / plans explicitly (frequently volatile or interactive)
            if (in_array($seg2, ['pricing', 'plans', 'plans-pricing'], true)) {
                return null;
            }

            // Feature page: /{locale}/{category}/{feature}
            return self::isRouteBasedEnabled('feature') ? 'feature' : null;
        }

        // 8. Four segments: /{locale}/{seg1}/{seg2}/{seg3}
        if ($count === 4) {
            if (ctype_digit($seg1)) return null;

            // Business alternatives numeric pagination: /{locale}/{biz}/alternatives/{page}
            if ($seg2 === 'alternatives' && ctype_digit($seg3)) {
                return self::isRouteBasedEnabled('alternatives') ? 'alternatives' : null;
            }

            // Category feature numeric pagination: /{locale}/{cat}/{feat}/{page}
            if (ctype_digit($seg3) && !in_array($seg2, ['pricing', 'plans', 'plans-pricing', 'reviews', 'discussions', 'faqs', 'faq', 'comparisons'], true)) {
                return self::isRouteBasedEnabled('feature') ? 'feature' : null;
            }

            // 3-segment subcategory feature detail: /{locale}/{cat}/{sub}/{feat}
            if (!ctype_digit($seg3) && !str_contains($seg3, '-vs-')) {
                return self::isRouteBasedEnabled('feature') ? 'feature' : null;
            }

            return null;
        }

        // 9. Five segments: /{locale}/{cat}/{sub}/{feat}/{page}
        if ($count === 5 && !ctype_digit($seg1) && ctype_digit($seg4)) {
            return self::isRouteBasedEnabled('feature') ? 'feature' : null;
        }

        return null;
    }

    // Legacy bounded exact-URL inventory (kept intact for backward compatibility).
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
                if (!preg_match('~\A/[a-z]{2}-[a-z]{2}(?:/[a-z0-9]+(?:-[a-z0-9]+)*){0,3}\z~D', $path)
                    || strlen($path) > 200 || isset($paths[$path]) || count($paths) >= 20
                    || $path === PublicPageCachePolicy::PILOT) return [];
                $parts = explode('/', substr($path, 1));
                $valid = match ($type) {
                    'home' => count($parts) === 1,
                    'categories' => count($parts) === 2 && $parts[1] === 'categories',
                    'legal' => count($parts) === 2 && $parts[1] === 'privacy-policy',
                    'top' => ($parts[1] ?? '') === 'top-rated' && !isset($parts[2]),
                    'alternatives', 'comparisons' => ($parts[2] ?? '') === $type,
                    'pair' => count($parts) === 3 && str_contains($parts[2], '-vs-'),
                    'business_faqs' => count($parts) === 3 && self::routeType($path) === $type,
                    'feature' => in_array(count($parts), [3, 4], true) && !ctype_digit(end($parts))
                        && self::routeType($path) === $type,
                    default => count($parts) === 2 && !ctype_digit($parts[1]),
                };
                if (!$valid) return [];
                $paths[$path] = $type;
            }
        }
        return $paths;
    }

    public static function ttl(?string $type = null, ?string $path = null): ?int
    {
        $ttl = filter_var(config('public_pages.ttl'), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 300]]);
        if ($ttl === false || is_bool(config('public_pages.ttl'))) return null;

        // Only exact inventory entries receive generic write invalidation. Never
        // infer coverage from the initial business/category slug classification.
        $slug = match ($type) {
            'static' => 'vendor-get-listed',
            'legal' => 'privacy-policy',
            default => null,
        };
        if (!$slug || !$path || !str_ends_with($path, '/'.$slug)
            || (self::inventory()[$path] ?? null) !== $type) return $ttl;

        $override = config("public_pages.document_ttls.$type");
        if (!is_int($override) && !is_string($override)) return $ttl;
        $seconds = filter_var($override, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 3600]]);
        return $seconds === false ? $ttl : $seconds;
    }

    public static function candidate(Request $request): ?string
    {
        $path = $request->getPathInfo();
        $type = self::matchPathType($path);
        $action = $request->route()?->getActionMethod();
        if (!$type || !$action || !self::ttl() || !PublicPageCachePolicy::hasPurgeCredentials()
            || !preg_match('~\A[A-Za-z0-9_.-]{20,256}\z~D', config('public_pages.purge_token'))
            || !preg_match('~\A(?:text/html(?:,|\z)|\*/\*\z)~i', $request->headers->get('Accept', ''))
            || !PublicPageCachePolicy::anonymousHtmlRequest($request, $path, allowWildcard: true)
            || !in_array($action, self::TYPES[$type][0], true)
            || $request->route('locale') !== $request->segment(1)
            || $request->getBaseUrl() !== '' || $request->user()) return null;

        // Polymorphic /{locale}/{slug}[/{page}]: resolve exact enabled group BEFORE StartSession
        // so disabled groups always retain normal Laravel session handling.
        if (in_array($type, ['business', 'category', 'subcategory'], true)
            && !isset(self::inventory()[$path])) {
            $isPaginatedCat = $request->segment(3) !== null && ctype_digit($request->segment(3));
            $allThreeEnabled = self::isRouteBasedEnabled('business')
                && self::isRouteBasedEnabled('category')
                && self::isRouteBasedEnabled('subcategory');
            $bothCatEnabled = self::isRouteBasedEnabled('category')
                && self::isRouteBasedEnabled('subcategory');

            if ($isPaginatedCat) {
                if (!$bothCatEnabled) {
                    $catGroup = self::resolveCategoryGroupBySlug($request->segment(2));
                    if (!$catGroup || !self::isRouteBasedEnabled($catGroup)) {
                        return null;
                    }
                    $type = $catGroup;
                }
            } elseif (!$allThreeEnabled) {
                $catGroup = self::resolveCategoryGroupBySlug($request->segment(2));
                if ($catGroup === false) {
                    // DB lookup failed: fail closed to normal session handling.
                    return null;
                }
                if ($catGroup !== null) {
                    if (!self::isRouteBasedEnabled($catGroup)) {
                        return null;
                    }
                    $type = $catGroup;
                } elseif (!self::isRouteBasedEnabled('business')) {
                    return null;
                } else {
                    $type = 'business';
                }
            }
        }

        return $type;
    }

    /**
     * Return 'category' (parent), 'subcategory' (child), null (not a category),
     * or false (lookup failure — caller must fail closed).
     */
    private static function resolveCategoryGroupBySlug(?string $slug): string|false|null
    {
        if (!$slug || !app()->bound('db')) {
            return null;
        }
        try {
            $row = \Illuminate\Support\Facades\DB::table('category_translations as ct')
                ->join('categories as c', 'c.id', '=', 'ct.category_id')
                ->where('ct.slug', $slug)
                ->select('c.parent_id')
                ->first();
            if (!$row) {
                return null;
            }
            return $row->parent_id ? 'subcategory' : 'category';
        } catch (\Throwable) {
            return false;
        }
    }

    public static function safe(Request $request, Response $response, string $type): bool
    {
        try {
            return self::matchesGuestView($request, $response, $type);
        } catch (\Throwable) {
            return false;
        }
    }

    private static function completeFaqs($faqs, int $businessId, int $lang, string $html): bool
    {
        if (!$faqs || $faqs->isEmpty()) return false;
        preg_match_all('/data-faq-id="([0-9]+)"/', $html, $items);
        $rendered = array_flip($items[1]);
        foreach ($faqs as $faq) {
            if ((int) $faq->business_id !== $businessId || (int) $faq->status !== 1
                || !isset($rendered[$faq->id]) || !$faq->relationLoaded('translations')) return false;
            $answer = $faq->translations->first();
            if (!$answer || (int) $answer->business_faq_id !== (int) $faq->id
                || (int) $answer->lang_id !== $lang || blank($answer->question)
                || blank(strip_tags($answer->answer ?? ''))) return false;
        }
        return count($rendered) === $faqs->count();
    }

    private static function matchesGuestView(Request $request, Response $response, string $type): bool
    {
        $view = $response->getOriginalContent();
        $lang = $request->session()->get('lang_id');
        if (!$view instanceof View
            || $request->session()->get('lang_code') !== $request->segment(1)
            || !$lang) return false;

        $viewName = $view->name();
        // Resolve exact effective group for polymorphic routes (resolveSlug / handleBusinessSubPage).
        $effectiveType = $type;
        if (!in_array($viewName, self::TYPES[$type][1], true)) {
            $resolved = null;
            if ($type === 'business' && $viewName === 'User.category.category_detail') {
                $cat = $view->getData()['category'] ?? $request->attributes->get('edge.category');
                $resolved = ($cat && $cat->parent_id) ? 'subcategory' : 'category';
            }
            if (!$resolved || !self::isRouteBasedEnabled($resolved)) {
                return false;
            }
            $effectiveType = $resolved;
        }

        if ($type !== self::candidate($request)) return false;

        $data = $view->getData();
        $tagged = config('public_pages.tag_purge') === true;
        $tracked = $tagged || (self::inventory()[$request->getPathInfo()] ?? null) === $effectiveType;
        $listingPage = in_array($effectiveType, ['category', 'subcategory', 'feature'], true);
        $listing = $request->attributes->get('edge.listingCategory');
        $cards = $request->attributes->get('edge.cards');
        $hasPublishedBusiness = static function ($business) use ($lang, $request): bool {
            return $business
                && (int) $business->status === 1
                && $business->relationLoaded('translations')
                && $business->translations->contains(fn ($t) => (int) $t->lang_id === (int) $lang
                    && $t->slug === $request->segment(2)
                    && (int) $t->status === 1);
        };
        $hasPublishedCategory = static function ($category, ?string $expectedSlug = null) use ($lang, $tracked, $effectiveType): bool {
            if (!$category || !$category->relationLoaded('translations') || (int) $category->status !== 1
                || $category->target_category_id) {
                return false;
            }
            $tr = $category->translations;
            $fallback = $tracked && in_array($effectiveType, ['category', 'subcategory', 'feature'], true)
                && (int) $tr?->lang_id === 1;
            if (!$tr || ($effectiveType === 'feature' && blank($tr->name)) || (int) $tr->status !== 1 || (!$fallback && (int) $tr->lang_id !== (int) $lang)) {
                return false;
            }
            return $expectedSlug === null || $tr->slug === $expectedSlug;
        };

        if ($effectiveType === 'pair') {
            $translation = $data['categoryTranslation'] ?? null;
            $slugs = explode('-vs-', $request->segment(3));
            if (count($slugs) < 2 || count($slugs) > 4 || !$translation || (int) $translation->status !== 1
                || $translation->comparison_slug !== $request->segment(2)
                || count($slugs) !== count(array_unique($slugs)) || count($slugs) !== count($data['businesses'] ?? [])) return false;
            if ((int) $translation->lang_id !== (int) $lang) {
                if (!$tracked || (int) $translation->lang_id !== 1 || !$translation->relationLoaded('category')
                    || !$translation->category || (int) $translation->category->status !== 1
                    || $translation->category->target_category_id) return false;
            }
            foreach ($data['businesses']->values() as $index => $business) {
                $entry = $business->relationLoaded('translations') ? $business->translations->first() : null;
                if (!$entry || blank($entry->name) || (int) $business->status !== 1 || (int) $entry->status !== 1
                    || (int) $entry->lang_id !== (int) $lang || $entry->slug !== $slugs[$index]) return false;
            }
        }
        if (in_array($effectiveType, ['business', 'alternatives', 'comparisons', 'reviews'], true)) {
            $business = $data['business'] ?? null;
            if (!$hasPublishedBusiness($business)) {
                $match = $request->attributes->get('edge.fallbackBusinessTranslation');
                if (!$tagged || $effectiveType !== 'business' || !$match || !$business
                    || !$business->relationLoaded('translations') || $business->translations->first() !== $match
                    || $business->translations->where('lang_id', 1)->count() !== 1
                    || $business->translations->contains('lang_id', $lang)
                    || (int) $match->lang_id !== 1 || (int) $match->status !== 1 || (int) $business->status !== 1
                    || (int) $match->business_id !== (int) $business->id || blank($match->name)
                    || $match->slug !== $request->segment(2)) return false;
            }
        }
        if (in_array($effectiveType, ['business_faqs', 'discussions'], true)) {
            $isCategoryOwned = in_array($viewName, ['User.category.category_faqs', 'User.category.category_discussions'], true);
            if ($isCategoryOwned) {
                $cat = $data['category'] ?? $request->attributes->get('edge.category');
                if ($effectiveType === 'business_faqs' && $tagged) {
                    $translation = $data['categoryTranslation'] ?? null;
                    if (!$cat || !$translation || (int) $cat->status !== 1 || $cat->target_category_id
                        || (int) $translation->category_id !== (int) $cat->id || (int) $translation->status !== 1
                        || !in_array((int) $translation->lang_id, [(int) $lang, 1], true)
                        || $translation->slug !== $request->segment(2) || empty($data['faqs'])) return false;
                    if ($cat->parent_id) {
                        $parent = $data['parentCategory'] ?? null;
                        $label = $data['parentTrans'] ?? null;
                        if (!$parent || !$label || (int) $parent->id !== (int) $cat->parent_id
                            || (int) $parent->status !== 1 || $parent->target_category_id
                            || (int) $label->category_id !== (int) $parent->id || (int) $label->status !== 1
                            || !in_array((int) $label->lang_id, [(int) $lang, 1], true)) return false;
                    }
                    foreach ($data['faqs'] as $faq) {
                        if (blank($faq['question'] ?? null) || blank(strip_tags($faq['answer'] ?? ''))) return false;
                    }
                } elseif (!$hasPublishedCategory($cat, $request->segment(2))) return false;
            } else {
                $business = $data['business'] ?? null;
                if ($effectiveType === 'business_faqs' && (!$business
                    || !self::completeFaqs($data['allFaqs'] ?? null, $business->id, $lang, $response->getContent()))) return false;
                if (!$hasPublishedBusiness($business)) {
                    $match = $request->attributes->get('edge.fallbackBusinessTranslation');
                    if (!$tracked || $effectiveType !== 'business_faqs' || !$match || !$business
                        || (int) $business->status !== 1 || !$business->relationLoaded('translations')
                        || $business->translations->count() !== 1 || !$business->translations->first()->is($match)
                        || (int) $match->business_id !== (int) $business->id || (int) $match->status !== 1
                        || $match->slug !== $request->segment(2) || blank($match->name)) return false;
                }
            }
        }
        if (in_array($effectiveType, ['category', 'subcategory'], true)) {
            $category = $data['category'] ?? $request->attributes->get('edge.category');
            if ($tagged) {
                $translation = $request->attributes->get('edge.categoryTranslation');
                if (!$listing || !$category || !$category->is($listing) || !$translation
                    || !$hasPublishedCategory($listing, $request->segment(2))
                    || !$translation->is($listing->translations) || (int) $translation->status !== 1
                    || blank($translation->name) || $translation->slug !== $request->segment(2)) return false;
                if ($listing->parent_id && (!$listing->relationLoaded('parent')
                    || !$hasPublishedCategory($listing->parent))) return false;
            } elseif (!$hasPublishedCategory($category, $request->segment(2))) return false;
            if ((bool) $category->parent_id !== ($effectiveType === 'subcategory')) return false;
        }
        if ($effectiveType === 'feature') {
            $category = $data['category'] ?? $request->attributes->get('edge.category');
            $seg3 = $request->segment(3);
            $seg4 = $request->segment(4);
            // 4-segment /{loc}/{cat}/{sub}/{feat} or 5-segment /{loc}/{cat}/{sub}/{feat}/{page}
            $isSubcatFeature = $seg4 !== null && !ctype_digit($seg4);
            $expectedCatSlug = $isSubcatFeature ? $seg3 : $request->segment(2);
            $expectedFeatSlug = $isSubcatFeature ? $seg4 : $seg3;

            if (!$expectedCatSlug || !$expectedFeatSlug || ctype_digit($expectedFeatSlug)) return false;
            if (!$category || !$listing || !$category->is($listing)
                || !$hasPublishedCategory($listing, $expectedCatSlug)) return false;
            $translation = $request->attributes->get('edge.categoryTranslation')
                ?? ($category->relationLoaded('translations') ? $category->translations : null);
            if (!$translation || !$translation->is($listing->translations) || (int) $translation->status !== 1
                || $translation->slug !== $expectedCatSlug) return false;
            if ($isSubcatFeature) {
                if (!$listing->parent_id || !$listing->relationLoaded('parent')
                    || !$hasPublishedCategory($listing->parent, $request->segment(2))
                    || $listing->parent->parent_id) return false;
            }

            // findBySlug can also resolve a global or fuzzy match. Never publish that result.
            $feature = $request->attributes->get('edge.feature');
            if (!$feature || $feature->status !== 'active' || !$feature->relationLoaded('translations')
                || !in_array((int) $feature->category_id, array_filter([(int) $listing->id, (int) $listing->parent_id]), true)) return false;
            $label = $feature->translations->firstWhere('lang_id', $lang)
                ?? ($tracked ? $feature->translations->firstWhere('lang_id', 1) : null);
            if (!$label || blank($label->name)
                || ($label->slug ?: \Illuminate\Support\Str::slug($label->name)) !== $expectedFeatSlug) return false;
        }
        $verifyListing = $effectiveType === 'feature' || ($listingPage && $tagged);
        $verifiedListing = false;
        if ($verifyListing && $tagged) {
            if (!$cards || $cards->count() > 10) return false;
            foreach ($cards as $card) {
                $entry = $card->relationLoaded('translations') ? $card->translations->first() : null;
                if (!$entry || (int) $card->status !== 1 || (int) $entry->status !== 1 || blank($entry->name)
                    || !in_array((int) $entry->lang_id, [(int) $lang, 1], true)) return false;
            }
        }

        $html = $response->getContent();
        if (!str_contains($html, '<link rel="canonical" href="https://localio.com' . $request->getPathInfo() . '">')
            || preg_match('~(?:name="(?:_token|csrf-token)" (?:value|content)|data-csrf)="[^"]~i', $html) !== 0
            || str_contains($html, 'const signedIn = true;') || str_contains($html, 'wire:poll')
            || preg_match_all('~wire:snapshot="([^"]+)"~', $html, $matches) !== substr_count($html, 'wire:snapshot=')) return false;

        $allowedWidgets = array_merge(['header-search-bar'], self::TYPES[$effectiveType][2]);
        foreach ($matches[1] as $encoded) {
            $snapshot = json_decode(html_entity_decode($encoded, ENT_QUOTES, 'UTF-8'), true, 64);
            $memo = $snapshot['memo'] ?? [];
            $state = $snapshot['data'] ?? [];
            if (!empty($memo['errors']) || ($memo['locale'] ?? '') !== $request->segment(1)
                || ($memo['path'] ?? '') !== $request->path() || !is_array($state)) return false;
            $widget = $memo['name'] ?? '';
            if ($widget === 'category-page' && $verifyListing) {
                $empty = $tagged && $cards->isEmpty();
                if ($verifiedListing || ($state['noMatchingProducts'] ?? null) !== $empty
                    || ($empty && (($state['page'] ?? null) !== 1 || ($state['hasMoreProducts'] ?? null) !== false
                        || $request->segment($effectiveType === 'feature' ? ($isSubcatFeature ? 5 : 4) : 3) !== null))
                    || ($state['locked_feature_id'] ?? null) !== ($feature->id ?? null)
                    || ($state['category'][1]['key'] ?? null) !== $listing->id
                    || ($state['feature_slug'] ?? null) !== ($expectedFeatSlug ?? null)
                    || ($state['slug'] ?? null) !== ($expectedCatSlug ?? $request->segment(2))
                    || ($state['locale'] ?? null) !== $request->segment(1)
                    || ($state['lang_id'] ?? null) !== (int) $lang
                    || ($state['searchTerm'] ?? null) !== '' || ($state['isPriceFilterActive'] ?? null) !== false
                    || ($state['sortBy'] ?? null) !== 'highest_rated'
                    || !is_array($state['selectedOptions'][0] ?? null)
                    || array_map('strval', $state['selectedOptions'][0]) !== array_map('strval', $state['defaultOptions'][0] ?? [])
                    || ($state['page'] ?? null) !== (int) ($data['page'] ?? 1)
                    || ($state['parent_slug'] ?? null) !== (!empty($isSubcatFeature) ? $request->segment(2) : null)) return false;
                foreach (['selectedFeatures', 'selectedRatings', 'selectedCriteriaRatings', 'selectedSubCategories', 'optionRanges'] as $field) {
                    if (($state[$field][0] ?? null) !== []) return false;
                }
                $verifiedListing = true;
            } elseif ($widget === 'top-rated-more' && $effectiveType === 'top') {
                // Only the initial, unfiltered continuation for the locale's ranking.
                $fields = ['langId', 'perPage', 'nextPage', 'startRank', 'cursor', 'categorySlug',
                    'selectedCategoryId', 'selectedSubcategoryId', 'searchTerm', 'selectedRatings', 'selectedOptions',
                    'minPrice', 'maxPrice', 'isPriceFilterActive', 'sortBy', 'seenIds', 'chunkIds', 'localeCode',
                    'loaded', 'hasMore', 'nextCursor'];
                if (count($state) !== count($fields) || array_diff_key($state, array_flip($fields))
                    || $state['hasMore'] !== false || $state['nextCursor'] !== null || $state['minPrice'] !== 0
                    || $request->segment(3) !== null || ($state['langId'] ?? null) !== (int) $lang
                    || ($state['localeCode'] ?? null) !== $request->segment(1)
                    || ($state['loaded'] ?? null) !== false || ($state['nextPage'] ?? null) !== 2
                    || ($state['searchTerm'] ?? null) !== '' || ($state['categorySlug'] ?? null) !== null
                    || ($state['selectedCategoryId'] ?? null) !== '' || ($state['selectedSubcategoryId'] ?? null) !== ''
                    || ($state['sortBy'] ?? null) !== 'highest_rated' || ($state['isPriceFilterActive'] ?? null) !== false
                    || ($state['selectedRatings'][0] ?? null) !== [] || ($state['selectedOptions'][0] ?? null) !== []
                    || ($state['chunkIds'][0] ?? null) !== []) return false;
            } elseif ($widget === 'add-review' && $effectiveType === 'business_faqs' && $viewName === 'User.product.business_faqs') {
                // Reject even a closed modal if any draft or selection survived.
                if (count($state) !== 18 || ($state['show'] ?? null) !== false || ($state['step'] ?? null) !== 1
                    || ($state['proLimit'] ?? null) !== 30 || ($state['conLimit'] ?? null) !== 30) return false;
                foreach (['businessId', 'businessName', 'businessIcon', 'recommend', 'title2', 'comment', 'reviewId'] as $field) {
                    if (!array_key_exists($field, $state) || $state[$field] !== null) return false;
                }
                foreach (['criteria', 'criteriaRatings', 'categoryIds', 'selectedPros', 'selectedCons'] as $field) {
                    if (($state[$field][0] ?? null) !== []) return false;
                }
                if (($state['proSearch'] ?? null) !== '' || ($state['conSearch'] ?? null) !== '') return false;
            } elseif (!in_array($widget, $allowedWidgets, true)) {
                return false;
            }
            foreach (['isInWishlist', 'isInCompare', 'reviewId', 'show', 'query', 'searched', 'userId', 'user_id', 'token'] as $key) {
                if (!empty($state[$key])) return false;
            }
            foreach (['comparedProducts', 'comparedProductIds'] as $key) {
                if (isset($state[$key]) && ($state[$key][0] ?? null) !== []) return false;
            }
        }
        if ($verifyListing && !$verifiedListing) return false;
        if ($tagged && ($listingPage || in_array($effectiveType, ['business', 'business_faqs', 'pair'], true))) {
            $tags = PublicEdgeTags::forPage($data, $listing, $cards, $feature ?? null,
                $request->attributes->get('edge.listingIds', []));
            if (!$tags) return false;
            $request->attributes->set('edge.tags', $tags);
        }
        return true;
    }
}
