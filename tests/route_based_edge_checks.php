<?php

// php tests/route_based_edge_checks.php -- isolated local test, no .env, no external traffic.
use App\Services\PublicEdgePages as Pages;
use App\Services\PublicEdgePurge;
use App\Services\PublicPageCachePolicy as Policy;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../vendor/autoload.php';

function assertRouteEdge(bool $cond, string $label): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
}

$dir = sys_get_temp_dir() . '/route-edge-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
register_shutdown_function(fn () => (new Illuminate\Filesystem\Filesystem)->deleteDirectory($dir));

$app = require __DIR__ . '/../bootstrap/app.php';
$app->useEnvironmentPath($dir);
$app->useStoragePath($dir);
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function ($app) use ($dir) {
    $app->instance('env', 'local');
    // Defaults must all be false.
    foreach (['home', 'top', 'business'] as $g) {
        assertRouteEdge(config("public_pages.groups.{$g}.enabled") === false, "Group {$g} must default to false");
    }
    assertRouteEdge(config('public_pages.disclosure') === false, 'disclosure must default to false');

    config([
        'app.key' => 'base64:' . base64_encode(random_bytes(32)),
        'app.debug' => false,
        'logging.default' => 'null',
        'public_pages.zone' => str_repeat('b', 32),
        'public_pages.purge_token' => 'simulated-route-purge-token-12345',
        'public_pages.ttl' => 60,
        'database.default' => 'sqlite',
        'database.connections.sqlite.database' => ':memory:',
        'database.connections.sqlite.url' => null,
        'session.driver' => 'file',
        'session.files' => $dir,
        'session.lottery' => [0, 100],
        'cache.default' => 'array',
        'cache.app_data_store' => 'file',
        'cache.stores.file.path' => $dir . '/cache',
        'view.compiled' => $dir,
    ]);
});

$kernel = $app->make(Kernel::class);
$base = 'https://localio.com';
$app->instance('request', Request::create($base));
$kernel->bootstrap();
Http::preventStrayRequests();
Http::fake(['https://api.cloudflare.com/*' => Http::response(['success' => true], 200)]);

$makeReq = static function (string $path, string $action, array $headers = []) use ($base): Request {
    $req = Request::create($base . $path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']);
    foreach ($headers as $k => $v) {
        $req->headers->set($k, $v);
    }
    $route = new Route('GET', '{locale}/{rest?}', ['controller' => 'Controller@' . $action, 'uses' => 'Controller@' . $action]);
    $route->where('rest', '.*')->bind($req);
    $req->setRouteResolver(fn () => $route);
    return $req;
};

// 1. All disabled by default -> null
assertRouteEdge(Pages::hasEnabledGroup() === false, 'No group enabled by default');
assertRouteEdge(Pages::candidate($makeReq('/en-us', 'home')) === null, 'Home disabled by default');
assertRouteEdge(Pages::candidate($makeReq('/en-us/top-rated', 'topRatedProduct')) === null, 'Top Rated disabled by default');
assertRouteEdge(Pages::candidate($makeReq('/en-us/brand-new-business', 'resolveSlug')) === null, 'Business disabled by default');

// 2. Enable independently: home only
config(['public_pages.groups.home' => ['enabled' => true, 'paths' => '']]);
assertRouteEdge(Pages::hasEnabledGroup() === true, 'Home enabled');
assertRouteEdge(Pages::candidate($makeReq('/en-us', 'home')) === 'home', 'en-us home qualifies without allowlist');
assertRouteEdge(Pages::candidate($makeReq('/de-de', 'home')) === 'home', 'de-de home qualifies without allowlist');
assertRouteEdge(Pages::candidate($makeReq('/en-us/top-rated', 'topRatedProduct')) === null, 'Top still disabled');
assertRouteEdge(Pages::candidate($makeReq('/en-us/new-biz', 'resolveSlug')) === null, 'Business still disabled');

// 3. Enable top independently
config(['public_pages.groups.top' => ['enabled' => true, 'paths' => '']]);
assertRouteEdge(Pages::candidate($makeReq('/en-us/top-rated', 'topRatedProduct')) === 'top', 'top-rated qualifies');
assertRouteEdge(Pages::candidate($makeReq('/en-us/top-rated/web-hosting', 'topRatedProduct')) === 'top', 'top-rated category qualifies');
assertRouteEdge(Pages::candidate($makeReq('/en-us/top-rated/web-hosting/2', 'topRatedProduct')) === 'top', 'top-rated category page qualifies');
assertRouteEdge(Pages::candidate($makeReq('/en-us/top-rated/2', 'topRatedProduct')) === 'top', 'top-rated page qualifies');
assertRouteEdge(Pages::candidate($makeReq('/en-us/top-rated/wrong', 'resolveSlug')) === null, 'Wrong controller rejected for top');

// Create categories + category_translations tables to verify polymorphic category vs business handling
DB::statement('create table categories (id integer primary key, parent_id integer)');
DB::statement('insert into categories values (10, null)');
DB::statement('create table category_translations (id integer primary key, category_id integer, lang_id integer, slug text)');
DB::statement('insert into category_translations values (1, 10, 1, "web-hosting")');

// 4. Enable business independently (no *_PATHS allowlist!)
config(['public_pages.groups.business' => ['enabled' => true, 'paths' => '']]);
assertRouteEdge(Pages::candidate($makeReq('/en-us/brand-new-business-2026', 'resolveSlug')) === 'business', 'New business auto-qualifies');
assertRouteEdge(Pages::candidate($makeReq('/de-de/hostgator', 'resolveSlug')) === 'business', 'Localized business auto-qualifies');
assertRouteEdge(Pages::candidate($makeReq('/en-us/web-hosting', 'resolveSlug')) === null, 'Category slug MUST return null so normal session handling runs');

// Reserved slugs & invalid shapes must NEVER qualify as business
foreach (['categories', 'affiliate-disclosure', 'privacy-policy', 'login', 'register', 'admin-dashboard', 'api', 'go', '12345'] as $reserved) {
    assertRouteEdge(Pages::candidate($makeReq('/en-us/' . $reserved, 'resolveSlug')) === null, "Reserved/invalid {$reserved} rejected");
}
// Remaining 8 groups stay disabled
assertRouteEdge(Pages::candidate($makeReq('/en-us/categories', 'index')) === null, 'Categories group stays disabled');
assertRouteEdge(Pages::candidate($makeReq('/en-us/hostgator/alternatives', 'handleBusinessSubPage')) === null, 'Alternatives stays disabled');
assertRouteEdge(Pages::candidate($makeReq('/en-us/web-hosting-comparison/a-vs-b', 'productComparisonSeo')) === null, 'Pair stays disabled');

// 5. Security preservation: cookies, auth, bad X-Forwarded-Host, valid canonical X-Forwarded-Host
assertRouteEdge(Pages::candidate($makeReq('/en-us/new-biz', 'resolveSlug', ['X-Forwarded-Host' => 'localio.com'])) === 'business', 'Exact canonical X-Forwarded-Host allowed');
assertRouteEdge(Pages::candidate($makeReq('/en-us/new-biz', 'resolveSlug', ['X-Forwarded-Host' => 'evil.test'])) === null, 'Noncanonical X-Forwarded-Host rejected');
assertRouteEdge(Pages::candidate($makeReq('/en-us/new-biz', 'resolveSlug', ['Cookie' => 'laravel_session=abc'])) === null, 'Cookie bypassed');
assertRouteEdge(Pages::candidate($makeReq('/en-us/new-biz', 'resolveSlug', ['Authorization' => 'Bearer tok'])) === null, 'Auth bypassed');

// 6. Polymorphic category URL hitting resolveSlug MUST fail closed in finalizeDisclosure()
$catReq = $makeReq('/en-us/web-hosting', 'resolveSlug');
$catReq->setLaravelSession(session()->driver());
$catReq->session()->put(['lang_id' => 1, 'lang_code' => 'en-us']);
app()->setLocale('en-us');
$catReq->attributes->set('localio.edge', 'business');
$catView = view('User.category.category_detail');
$catRes = new Response('<html></html>', 200, ['Content-Type' => 'text/html']);
$catRes->original = $catView;
(new Policy)->finalizeDisclosure(new RequestHandled($catReq, $catRes));
assertRouteEdge($catRes->headers->get('Cloudflare-CDN-Cache-Control') === 'no-store', 'Category view MUST fail closed to no-store');

// 7. Chunked Cloudflare purge (<= 30 per request, capped at 90 per flush)
$manyPaths = [];
for ($i = 1; $i <= 110; $i++) {
    $manyPaths[] = "/en-us/biz-{$i}";
}
PublicEdgePurge::send($manyPaths);
$recorded = Http::recorded();
assertRouteEdge(count($recorded) === 3, 'Expected 3 chunked Cloudflare API calls (90 max / 30 chunk), got ' . count($recorded));
foreach ($recorded as [$req]) {
    assertRouteEdge(count($req['files']) === 30, 'Each chunk must be <= 30 URLs');
}

// 8. 117-locale scalability regression test:
//    - Targeted Business Detail URLs (old + new slug) MUST be prioritized before general listing URLs.
//    - Home / Top Rated MUST NOT fan out across all 117 locales on a business/review/FAQ edit.
//    - Locale & translation queries are memoized per request (no duplicate DB queries).
//    - Transaction rollback discards queued targeted URLs cleanly.
DB::statement('create table languages (id integer primary key, lang_code text, status integer)');
DB::statement('create table business_translations (id integer primary key, business_id integer, lang_id integer, slug text)');
$langRows = [];
for ($i = 1; $i <= 117; $i++) {
    $a = chr(97 + intdiv($i - 1, 26) % 26);
    $b = chr(97 + ($i - 1) % 26);
    $code = $i === 1 ? 'en-us' : ($i === 2 ? 'de-de' : "{$a}{$b}-us");
    $langRows[] = ['id' => $i, 'lang_code' => $code, 'status' => 1];
}
DB::table('languages')->insert($langRows);
DB::table('business_translations')->insert([
    ['id' => 1, 'business_id' => 42, 'lang_id' => 1, 'slug' => 'acme-host'],
    ['id' => 2, 'business_id' => 42, 'lang_id' => 2, 'slug' => 'acme-host-de'],
]);

// Measure duplicate query prevention
$purge117 = new PublicEdgePurge();
DB::flushQueryLog();
DB::enableQueryLog();
$purge117->queueBusiness(42);
$purge117->queueBusiness(42); // duplicate call in same request must reuse cache
$purge117->queueBusiness(42, 'old-acme', 'new-acme', 1);
$queryLog = DB::getQueryLog();
$langQueries = count(array_filter($queryLog, fn ($q) => str_contains($q['query'], 'languages')));
$btQueries = count(array_filter($queryLog, fn ($q) => str_contains($q['query'], 'business_translations')));
assertRouteEdge($langQueries === 1, "languages table must be queried only once per request, got {$langQueries}");
assertRouteEdge($btQueries === 1, "business_translations must be queried only once per business per request, got {$btQueries}");

// Verify rollback discards queued targeted URLs
DB::beginTransaction();
$purge117->queueBusiness(42, 'rolled-back-slug', null, 1);
$purge117->boundary(new Illuminate\Database\Events\TransactionRolledBack(DB::connection()));
DB::rollBack();

// Seed 100 general listing URLs into pending via reflection-free approach: use send capture after flush.
$beforeCount = count(Http::recorded());
$purge117->flush();
$after = array_slice(Http::recorded()->all(), $beforeCount);
assertRouteEdge(count($after) === 1, 'Single business edit across 117 locales must send only 1 Cloudflare request, got ' . count($after));
$purgedFiles = $after[0][0]['files'];
assertRouteEdge(count($purgedFiles) === 4, 'Expected exactly 4 targeted URLs (2 current + old/new en-us), got ' . count($purgedFiles));
assertRouteEdge(in_array($base . '/en-us/acme-host', $purgedFiles, true), 'en-us business URL purged');
assertRouteEdge(in_array($base . '/de-de/acme-host-de', $purgedFiles, true), 'de-de business URL purged');
assertRouteEdge(in_array($base . '/en-us/old-acme', $purgedFiles, true), 'old slug purged');
assertRouteEdge(in_array($base . '/en-us/new-acme', $purgedFiles, true), 'new slug purged');
assertRouteEdge(!in_array($base . '/en-us/rolled-back-slug', $purgedFiles, true), 'rolled-back slug must NOT be purged');
assertRouteEdge(!in_array($base . '/en-us', $purgedFiles, true), 'Home must NOT fan out on business edit');
assertRouteEdge(!in_array($base . '/en-us/top-rated', $purgedFiles, true), 'Top Rated must NOT fan out on business edit');

// Prove pendingExact ALWAYS precedes pending even when pending has 100+ items
$purgeOrder = new PublicEdgePurge();
$refPending = new ReflectionProperty(PublicEdgePurge::class, 'pending');
$refPending->setAccessible(true);
$bulkPending = [];
for ($i = 1; $i <= 100; $i++) {
    $bulkPending["/en-us/listing-{$i}"] = true;
}
$refPending->setValue($purgeOrder, ['sqlite' => [0 => $bulkPending]]);
$purgeOrder->queueBusiness(42, 'priority-old', 'priority-new', 1);
$beforeOrder = count(Http::recorded());
$purgeOrder->flush();
$orderRecorded = array_slice(Http::recorded()->all(), $beforeOrder);
$firstChunk = $orderRecorded[0][0]['files'];
assertRouteEdge($firstChunk[0] === $base . '/en-us/priority-old' && $firstChunk[1] === $base . '/en-us/priority-new',
    'Targeted Business Detail URLs must appear at index 0..1 ahead of general listing URLs');

echo "PASS route-based Home, Top Rated, Business Detail (independent flags, auto-qualify, reserved slugs, security, polymorphic fail-closed, chunked purge, 117-locale priority & memoization)\n";
