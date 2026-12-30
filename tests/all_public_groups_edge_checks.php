<?php

// php tests/all_public_groups_edge_checks.php -- isolated local test, no .env, no external traffic.
use App\Services\PublicEdgePages as Pages;
use App\Services\PublicEdgePurge;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../vendor/autoload.php';

function assertAll(bool $cond, string $label): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
}

$dir = sys_get_temp_dir() . '/all-edge-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
register_shutdown_function(fn () => (new Illuminate\Filesystem\Filesystem)->deleteDirectory($dir));

$app = require __DIR__ . '/../bootstrap/app.php';
$app->useEnvironmentPath($dir);
$app->useStoragePath($dir);
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function ($app) use ($dir) {
    $app->instance('env', 'local');
    // Every group must default to false.
    foreach (Pages::ROUTE_BASED_GROUPS as $g) {
        assertAll(config("public_pages.groups.{$g}.enabled") === false, "Group {$g} must default to false");
    }
    config([
        'app.key' => 'base64:' . base64_encode(random_bytes(32)),
        'app.debug' => false,
        'logging.default' => 'null',
        'public_pages.zone' => str_repeat('c', 32),
        'public_pages.purge_token' => 'simulated-all-groups-token-123456',
        'public_pages.ttl' => 300, // Verify 300s is supported
        'database.default' => 'sqlite',
        'database.connections.sqlite.database' => ':memory:',
        'database.connections.sqlite.url' => null,
        'session.driver' => 'file',
        'session.files' => $dir,
        'cache.default' => 'array',
        'view.compiled' => $dir,
    ]);
});

$kernel = $app->make(Kernel::class);
$base = 'https://localio.com';
$app->instance('request', Request::create($base));
$kernel->bootstrap();
Http::preventStrayRequests();
Http::fake(['https://api.cloudflare.com/*' => Http::response(['success' => true], 200)]);

assertAll(Pages::ttl() === 300, 'TTL 300 must be accepted');
config(['public_pages.ttl' => 301]);
assertAll(Pages::ttl() === null, 'TTL > 300 must be rejected');
config(['public_pages.ttl' => 300]);

$makeReq = static function (string $path, string $action, array $headers = []) use ($base): Request {
    $req = Request::create($base . $path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']);
    foreach ($headers as $k => $v) $req->headers->set($k, $v);
    $route = new Route('GET', '{locale}/{rest?}', ['controller' => 'Controller@' . $action, 'uses' => 'Controller@' . $action]);
    $route->where('rest', '.*')->bind($req);
    $req->setRouteResolver(fn () => $route);
    return $req;
};

// Enable ALL 15 groups and verify route matching across multiple locales, 3-/4-/5-level URLs, pagination.
foreach (Pages::ROUTE_BASED_GROUPS as $g) {
    config(["public_pages.groups.{$g}" => ['enabled' => true, 'paths' => '']]);
}

$positiveCases = [
    ['/en-us', 'home', 'home'],
    ['/de-de', 'home', 'home'],
    ['/en-us/top-rated', 'topRatedProduct', 'top'],
    ['/en-us/top-rated/2', 'topRatedProduct', 'top'],
    ['/en-us/top-rated/web-hosting', 'topRatedProduct', 'top'],
    ['/en-us/top-rated/web-hosting/2', 'topRatedProduct', 'top'],
    ['/en-us/categories', 'index', 'categories'],
    ['/en-us/web-hosting', 'resolveSlug', 'business'], // polymorphic; safe() resolves category/subcategory
    ['/en-us/web-hosting/2', 'categoryDetail', 'category'],
    ['/en-us/web-hosting/free-ssl', 'handleBusinessSubPage', 'feature'],
    ['/en-us/web-hosting/free-ssl/2', 'categoryFeaturePage', 'feature'],
    ['/en-us/web-hosting/vps-hosting/ssd-storage', 'subCategoryFeatureDetail', 'feature'],
    ['/en-us/web-hosting/vps-hosting/ssd-storage/2', 'subCategoryFeatureDetail', 'feature'],
    ['/pt-br/hostgator/alternatives', 'handleBusinessSubPage', 'alternatives'],
    ['/pt-br/hostgator/alternatives/2', 'businessAlternatives', 'alternatives'],
    ['/it-it/hostgator/comparisons', 'allBusinessComparisons', 'comparisons'],
    ['/en-us/web-hosting-comparison/hostgator-vs-bluehost', 'productComparisonSeo', 'pair'],
    ['/en-us/privacy-policy', 'privacyPolicy', 'legal'],
    ['/en-us/terms-of-service', 'termsCondtion', 'legal'],
    ['/en-us/cookie-policy', 'cookiePolicy', 'legal'],
    ['/en-us/community-guidelines', 'communityGuidelines', 'legal'],
    ['/en-us/copyright-dmca-policy', 'copyrightDmcaPolicy', 'legal'],
    ['/en-us/legal-notice', 'legalNotice', 'legal'],
    ['/en-us/hostgator/faqs', 'handleBusinessSubPage', 'business_faqs'],
    ['/en-us/hostgator/reviews', 'handleBusinessSubPage', 'reviews'],
    ['/en-us/hostgator/discussions', 'handleBusinessSubPage', 'discussions'],
    ['/en-us/about-localio', 'whoWeAre', 'static'],
    ['/en-us/help-center', 'helpCenter', 'static'],
    ['/en-us/blog', 'blog', 'static'],
    ['/en-us/expert-guides', 'expertGuide', 'static'],
    ['/en-us/expert-guides/hosting/best-shared', 'expertGuideArticle', 'static'],
    ['/en-us/vendor-get-listed', 'vendorGetListed', 'static'],
    ['/en-us/vendor-how-it-works', 'vendorHowItWork', 'static'],
    ['/en-us/vendor-help', 'vendorHelp', 'static'],
];

foreach ($positiveCases as [$path, $action, $expected]) {
    $actual = Pages::candidate($makeReq($path, $action));
    assertAll($actual === $expected, "Expected {$expected} for {$path} ({$action}), got " . var_export($actual, true));
}

// Excluded / unsafe / malformed URLs MUST return null
$negativeCases = [
    ['/en-us/login', 'index'],
    ['/en-us/sign-in', 'index'],
    ['/en-us/register', 'index'],
    ['/en-us/admin-dashboard', 'index'],
    ['/en-us/user-dashboard', 'userAccount'],
    ['/en-us/vendor-overview', 'dash'],
    ['/en-us/go/hostgator', 'goBusiness'],
    ['/en-us/site-search', 'index'],
    ['/en-us/claim-business', 'index'],
    ['/en-us/write-review', 'writeReviewPage'],
    ['/en-us/refresh-csrf', 'index'],
    ['/en-us/hostgator/pricing', 'businessPricing'],
    ['/en-us/hostgator/plans-pricing', 'businessPricing'],
    ['/en-us/top-rated/faqs', 'topRatedFaq'],
    ['/en-us/top-rated/discussions', 'topRatedDiscussions'],
    ['/en-us/affiliate-disclosure', 'affiliateDisclosure'], // pilot handled separately
    ['/en-us/UPPERCASE', 'resolveSlug'],
    ['/en-us/trailing/', 'resolveSlug'],
    ['/en-us/has%20space', 'resolveSlug'],
    ['/en-us/a/b/c/d/e/f', 'resolveSlug'],
    ['/en-us/12345', 'resolveSlug'],
];

foreach ($negativeCases as [$path, $action]) {
    assertAll(Pages::candidate($makeReq($path, $action)) === null, "Unsafe/excluded URL must NOT qualify: {$path}");
}

// Private headers & query string bypass
assertAll(Pages::candidate($makeReq('/en-us/web-hosting/free-ssl', 'handleBusinessSubPage', ['Cookie' => 'laravel_session=1'])) === null, 'Cookie bypass on feature');
assertAll(Pages::candidate($makeReq('/en-us/web-hosting/free-ssl', 'handleBusinessSubPage', ['Authorization' => 'Bearer x'])) === null, 'Auth bypass on feature');
assertAll(Pages::candidate($makeReq('/en-us/web-hosting/free-ssl', 'handleBusinessSubPage', ['X-Forwarded-Host' => 'evil.test'])) === null, 'Bad XFH bypass on feature');

// Targeted category purge + memoization across 117 locales
DB::statement('create table languages (id integer primary key, lang_code text, status integer)');
DB::statement('create table category_translations (id integer primary key, category_id integer, lang_id integer, slug text)');
DB::table('languages')->insert([
    ['id' => 1, 'lang_code' => 'en-us', 'status' => 1],
    ['id' => 2, 'lang_code' => 'de-de', 'status' => 1],
]);
DB::table('category_translations')->insert([
    ['id' => 1, 'category_id' => 7, 'lang_id' => 1, 'slug' => 'web-hosting'],
    ['id' => 2, 'category_id' => 7, 'lang_id' => 2, 'slug' => 'webhosting'],
]);

$purge = new PublicEdgePurge();
DB::flushQueryLog();
DB::enableQueryLog();
$purge->queueCategory(7);
$purge->queueCategory(7);
$catQ = count(array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'category_translations')));
assertAll($catQ === 1, "category_translations must be memoized (1 query), got {$catQ}");
$purge->flush();
$files = Http::recorded()->last()[0]['files'];
assertAll(in_array($base . '/en-us/web-hosting', $files, true) && in_array($base . '/de-de/webhosting', $files, true),
    'Category purge must include both localized slugs');

// Benchmark candidate() overhead (1,000 calls on 4-level feature route)
$sampleReq = $makeReq('/en-us/web-hosting/vps-hosting/ssd-storage', 'subCategoryFeatureDetail');
$t0 = hrtime(true);
for ($i = 0; $i < 1000; $i++) {
    Pages::candidate($sampleReq);
}
$elapsedMs = (hrtime(true) - $t0) / 1e6;

// --- Actual response validation tests (safe()) ---
$buildHtml = static function (string $path, array $widgets = []): string {
    $snaps = '';
    foreach ($widgets as $w) {
        $snaps .= 'wire:snapshot="' . htmlspecialchars(json_encode($w), ENT_QUOTES) . '" ';
    }
    return '<link rel="canonical" href="https://localio.com' . $path . '">'
        . '<meta name="csrf-token" content="">'
        . 'window.userId = null; window.userId = null; window.userTrackToken = null; '
        . 'data-csrf="" name="_token" value="" ' . $snaps;
};
$prepReq = static function (string $path, string $action, array $attrs = []) use ($makeReq): Request {
    $r = $makeReq($path, $action);
    $r->setLaravelSession(session()->driver());
    $r->session()->put(['lang_id' => 1, 'lang_code' => 'en-us']);
    app()->setLocale('en-us');
    foreach ($attrs as $k => $v) $r->attributes->set($k, $v);
    return $r;
};
$mkCat = static function (string $slug, ?int $parentId = null, int $status = 1, int $tStatus = 1, int $langId = 1) {
    $c = new App\Models\Category();
    $c->id = $parentId ? 2 : 1;
    $c->parent_id = $parentId;
    $c->status = $status;
    $c->target_category_id = null;
    $c->setRelation('translations', (new App\Models\CategoryTranslation)->forceFill([
        'id' => $c->id, 'name' => $slug, 'slug' => $slug, 'status' => $tStatus, 'lang_id' => $langId,
    ]));
    return $c;
};
$mkFeat = static function (string $slug, string $status = 'active', int $langId = 1) {
    $f = new App\Models\Feature();
    $f->id = 3;
    $f->category_id = 1;
    $f->status = $status;
    $f->setRelation('translations', collect([(object) ['slug' => $slug, 'name' => $slug, 'lang_id' => $langId]]));
    return $f;
};
$mkBiz = static function (string $slug, int $status = 1, int $tStatus = 1, int $langId = 1) {
    $b = new App\Models\Business();
    $b->id = 4;
    $b->status = $status;
    $b->setRelation('translations', collect([(object) ['id' => 4, 'name' => $slug, 'slug' => $slug, 'status' => $tStatus, 'lang_id' => $langId]]));
    return $b;
};
$mkRes = static function (string $path, string $viewName, array $data = [], array $widgets = []) use ($buildHtml): Illuminate\Http\Response {
    $res = new Illuminate\Http\Response($buildHtml($path, $widgets), 200, ['Content-Type' => 'text/html']);
    $res->original = view()->make($viewName, $data);
    return $res;
};

// Only explicitly inventoried, purge-covered documents get the longer TTL.
$legal = '/en-us/privacy-policy';
$static = '/en-us/vendor-get-listed';
config([
    'public_pages.groups.legal.paths' => $legal,
    'public_pages.groups.static.paths' => $static.',/en-us/vendor-help',
    'public_pages.document_ttls.static' => '3600',
    'public_pages.document_ttls.legal' => 900,
]);
assertAll(Pages::ttl('legal', '/de-de/privacy-policy') === 300, 'Unlisted locale stays short');
assertAll(Pages::ttl('static', '/en-us/vendor-help') === 300, 'Unreviewed document stays short');
foreach (Pages::ROUTE_BASED_GROUPS as $group) {
    if (in_array($group, ['legal', 'static'], true)) continue;
    assertAll(Pages::ttl($group, '/en-us/example') === 300, "$group must stay short");
}
foreach ([true, 0, -1, '3601', '300.5', null] as $bad) {
    config(['public_pages.document_ttls.static' => $bad]);
    assertAll(Pages::ttl('static', $static) === 300, 'Bad override falls back to base');
}
config(['public_pages.document_ttls.static' => 3600]);
foreach ([[$legal, 'privacyPolicy', 'legal', 'User.terms_condition.legal_page', 900],
          [$static, 'vendorGetListed', 'static', 'Vendor.vendor_get_listed', 3600]] as [$path, $action, $group, $view, $ttl]) {
    $req = $prepReq($path, $action, ['localio.edge' => $group]);
    $header = ['memo' => ['path' => $req->path(), 'locale' => 'en-us', 'name' => 'header-search-bar'], 'data' => []];
    $res = $mkRes($path, $view, [], [$header, $header]);
    $policy = new App\Services\PublicPageCachePolicy();
    $policy->finalizeDisclosure(new Illuminate\Foundation\Http\Events\RequestHandled($req, $res));
    assertAll($res->headers->get('Cloudflare-CDN-Cache-Control') === "public, max-age=$ttl, must-revalidate", "Shared expiry for $path");
    assertAll($res->headers->hasCacheControlDirective('private') && $res->headers->hasCacheControlDirective('no-store'), 'Browser stays private');
    // Model an edge consuming the CDN policy rather than the private browser header.
    $edge = new Symfony\Component\HttpFoundation\Response('old', 200, [
        'Cache-Control' => $res->headers->get('Cloudflare-CDN-Cache-Control'),
        'Age' => (string) ($ttl - 1),
    ]);
    assertAll($edge->isFresh(), 'Fresh just before expiration');
    $edge->headers->set('Age', (string) $ttl);
    assertAll(!$edge->isFresh(), 'Expired at the advertised TTL');
    $req->headers->set('Cookie', 'cf_clearance=example');
    $policy->finalizeDisclosure(new Illuminate\Foundation\Http\Events\RequestHandled($req, $res));
    assertAll($res->headers->get('Cloudflare-CDN-Cache-Control') === 'no-store', 'Cookie blocks long TTL');
}

DB::statement('create table policy_translataion (title text)');
DB::statement('create table get_listed (title text)');
foreach (['policy_translataion', 'get_listed'] as $table) DB::table($table)->insert(['title' => 'old']);
$documents = new PublicEdgePurge();
DB::listen(fn ($event) => $documents->observe($event));
foreach (['policy_translataion' => $legal, 'get_listed' => $static] as $table => $path) {
    $before = count(Http::recorded());
    DB::beginTransaction();
    DB::table($table)->update(['title' => 'draft']);
    DB::rollBack();
    $documents->boundary(new Illuminate\Database\Events\TransactionRolledBack(DB::connection()));
    $documents->flush();
    assertAll(count(Http::recorded()) === $before, 'Rollback must not purge');

    DB::beginTransaction();
    DB::table($table)->update(['title' => 'published']);
    DB::commit();
    $documents->boundary(new Illuminate\Database\Events\TransactionCommitted(DB::connection()));
    $documents->flush();
    $files = Http::recorded()->last()[0]['files'];
    assertAll(count(Http::recorded()) === $before + 1 && in_array($base.$path, $files, true), "Committed $table purges $path");
    assertAll(!in_array($base.($path === $legal ? $static : $legal), $files, true), 'Unrelated group preserved');
}
$documents->queueExact(array_map(fn ($i) => "/en-us/example-$i", range(1, 95)));
DB::table('get_listed')->update(['title' => 'updated']);
$before = count(Http::recorded());
$documents->flush();
$batches = Http::recorded()->slice($before);
assertAll($batches->count() === 3 && in_array($base.$static, $batches->first()[0]['files'], true), 'Long TTL survives the 90 URL limit');
config(['public_pages.groups.legal.paths' => '', 'public_pages.groups.static.paths' => '']);

// 1. Feature response validation MUST fail closed when edge.feature is missing/inactive/wrong slug/wrong hierarchy
$fPath = '/en-us/web-hosting/free-ssl';
$fView = 'User.category.category_detail';
$featureResponse = static function ($path, $category, $feature, $page = 1) use ($mkRes, $prepReq, $mkBiz, $fView) {
    $child = $page === 2;
    $request = $prepReq($path, $child ? 'subCategoryFeatureDetail' : 'handleBusinessSubPage', [
        'edge.listingCategory' => $category, 'edge.feature' => $feature, 'edge.cards' => collect([$mkBiz('example')]),
    ]);
    $state = [
        'page' => $page, 'category' => [null, ['key' => $category->id]], 'locked_feature_id' => 3,
        'slug' => $child ? 'vps-hosting' : 'web-hosting', 'parent_slug' => $child ? 'web-hosting' : null,
        'feature_slug' => $child ? 'ssd-storage' : 'free-ssl', 'locale' => 'en-us', 'lang_id' => 1,
        'noMatchingProducts' => false, 'searchTerm' => '', 'isPriceFilterActive' => false, 'sortBy' => 'highest_rated',
    ] + array_fill_keys(['selectedOptions', 'defaultOptions', 'selectedFeatures', 'selectedRatings',
        'selectedCriteriaRatings', 'selectedSubCategories', 'optionRanges'], [[]]);
    $snap = ['memo' => ['path' => ltrim($path, '/'), 'locale' => 'en-us', 'name' => 'category-page'], 'data' => $state];
    return Pages::safe($request, $mkRes($path, $fView, compact('category', 'page'), [$snap]), 'feature');
};
$parent = $mkCat('web-hosting');
assertAll($featureResponse($fPath, $parent, $mkFeat('free-ssl')), 'Valid feature passes safe()');
assertAll(!$featureResponse($fPath, $parent, null), 'Missing feature');
assertAll(!$featureResponse($fPath, $parent, $mkFeat('free-ssl', 'inactive')), 'Inactive feature');
assertAll(!$featureResponse($fPath, $parent, $mkFeat('free-ssl', 'active', 2)), 'Wrong feature language');
$subFPath = '/en-us/web-hosting/vps-hosting/ssd-storage/2';
assertAll(!$featureResponse($subFPath, $mkCat('vps-hosting'), $mkFeat('ssd-storage'), 2), 'Missing parent');
$sub = $mkCat('vps-hosting', 1)->setRelation('parent', $parent);
assertAll($featureResponse($subFPath, $sub, $mkFeat('ssd-storage'), 2), 'Valid paginated subcategory feature');

// 2. Business FAQs, Reviews, Discussions explicit entity + translation validation
$faqPath = '/en-us/hostgator/faqs';
$faq = (new App\Models\BusinessFaq)->forceFill(['id' => 9, 'business_id' => 4, 'status' => 1]);
$faq->setRelation('translations', collect([(object) ['id' => 90, 'business_faq_id' => 9, 'lang_id' => 1, 'question' => 'Q', 'answer' => 'A']]));
$faqResponse = $mkRes($faqPath, 'User.product.business_faqs', ['business' => $mkBiz('hostgator'), 'allFaqs' => collect([$faq])]);
$faqView = $faqResponse->original;
$faqResponse->setContent($faqResponse->getContent().'<div data-faq-id="9"></div>');
$faqResponse->original = $faqView;
assertAll(Pages::safe($prepReq($faqPath, 'handleBusinessSubPage'), $faqResponse, 'business_faqs'), 'Valid business FAQ passes');
assertAll(Pages::safe($prepReq($faqPath, 'handleBusinessSubPage'), $mkRes($faqPath, 'User.product.business_faqs', []), 'business_faqs') === false, 'Missing business entity on FAQ fails closed');
assertAll(Pages::safe($prepReq($faqPath, 'handleBusinessSubPage'), $mkRes($faqPath, 'User.product.business_faqs', ['business' => $mkBiz('hostgator', 0)]), 'business_faqs') === false, 'Unpublished business on FAQ fails closed');
$revPath = '/en-us/hostgator/reviews';
assertAll(Pages::safe($prepReq($revPath, 'handleBusinessSubPage'), $mkRes($revPath, 'User.review.user_review2', ['business' => $mkBiz('hostgator')]), 'reviews') === true, 'Valid business reviews passes');
assertAll(Pages::safe($prepReq($revPath, 'handleBusinessSubPage'), $mkRes($revPath, 'User.review.user_review2', ['business' => $mkBiz('hostgator', 1, 0)]), 'reviews') === false, 'Unpublished translation on reviews fails closed');
$discPath = '/en-us/web-hosting/discussions';
assertAll(Pages::safe($prepReq($discPath, 'handleBusinessSubPage'), $mkRes($discPath, 'User.category.category_discussions', ['category' => $mkCat('web-hosting')]), 'discussions') === true, 'Valid category discussions passes');
assertAll(Pages::safe($prepReq($discPath, 'handleBusinessSubPage'), $mkRes($discPath, 'User.category.category_discussions', ['category' => $mkCat('web-hosting', null, 1, 1, 2)]), 'discussions') === false, 'Wrong-locale category discussions fails closed');
// User-specific interaction state in Livewire snapshot must block caching
$dirtySnap = ['memo' => ['path' => 'en-us/hostgator/reviews', 'locale' => 'en-us', 'name' => 'wishlist'], 'data' => ['isInWishlist' => true]];
assertAll(Pages::safe($prepReq($revPath, 'handleBusinessSubPage'), $mkRes($revPath, 'User.review.user_review2', ['business' => $mkBiz('hostgator')], [$dirtySnap]), 'reviews') === false, 'User-specific wishlist state MUST block caching');

// 3. Polymorphic independent flag matrix (category/subcategory pagination & disabled group preserves normal session)
DB::statement('create table categories (id integer primary key, parent_id integer)');
DB::table('categories')->insert([['id' => 7, 'parent_id' => null], ['id' => 8, 'parent_id' => 7]]);
DB::table('category_translations')->insert(['id' => 3, 'category_id' => 8, 'lang_id' => 1, 'slug' => 'vps-hosting']);
config(['public_pages.groups.category.enabled' => false, 'public_pages.groups.subcategory.enabled' => true, 'public_pages.groups.business.enabled' => false]);
assertAll(Pages::candidate($makeReq('/en-us/web-hosting', 'resolveSlug')) === null, 'Parent category stays null (normal session) when only subcategory enabled');
assertAll(Pages::candidate($makeReq('/en-us/web-hosting/2', 'categoryDetail')) === null, 'Parent category pagination stays null when only subcategory enabled');
assertAll(Pages::candidate($makeReq('/en-us/vps-hosting', 'resolveSlug')) === 'subcategory', 'Subcategory qualifies when subcategory enabled');
assertAll(Pages::candidate($makeReq('/en-us/vps-hosting/2', 'categoryDetail')) === 'subcategory', 'Subcategory pagination qualifies when subcategory enabled');
assertAll(Pages::candidate($makeReq('/en-us/some-biz', 'resolveSlug')) === null, 'Business stays null when business disabled');

printf("PASS all 15 public groups + response safety + polymorphic matrix (1000x candidate() = %.2f ms / %.4f ms per req)\n", $elapsedMs, $elapsedMs / 1000);
