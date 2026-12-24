<?php

// php tests/forwarded_host_cache_checks.php -- local, isolated, no .env, no external traffic.
use App\Services\PublicEdgePages as Pages;
use App\Services\PublicPageCachePolicy as Policy;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__.'/../vendor/autoload.php';

function assertFHost(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
}

$dir = sys_get_temp_dir().'/localio-fhost-'.bin2hex(random_bytes(8));
mkdir($dir.'/logs', 0700, true);
mkdir($dir.'/cache', 0700, true);
register_shutdown_function(static fn () => (new Illuminate\Filesystem\Filesystem)->deleteDirectory($dir));

$app = require __DIR__.'/../bootstrap/app.php';
$app->useEnvironmentPath($dir);
$app->useStoragePath($dir);
assertFHost(!$app->configurationIsCached(), 'Use an isolated config path');

$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, static function ($app) use ($dir) {
    assertFHost(config('public_pages.diagnostics') === false, 'Diagnostics must remain disabled by default');
    foreach (config('public_pages.groups') as $name => $group) {
        assertFHost(($group['enabled'] ?? false) === false, "Group {$name} must remain disabled");
        assertFHost(($group['paths'] ?? '') === '', "Group {$name} paths must remain empty");
    }
    $app->instance('env', 'local');
    config([
        'app.key' => 'base64:'.base64_encode(random_bytes(32)),
        'app.debug' => false,
        'logging.default' => 'null',
        'public_pages.disclosure' => true,
        'public_pages.diagnostics' => false,
        'public_pages.zone' => str_repeat('a', 32),
        'public_pages.purge_token' => 'simulated-purge-token-for-local-testing',
        'database.default' => 'sqlite',
        'database.connections.sqlite.database' => ':memory:',
        'database.connections.sqlite.url' => null,
        'session.driver' => 'file',
        'session.files' => $dir,
        'session.lottery' => [0, 100],
        'cache.default' => 'array',
        'cache.app_data_store' => 'file',
        'cache.stores.file.path' => $dir.'/cache',
        'view.compiled' => $dir,
    ]);
});

$kernel = $app->make(Kernel::class);
$base = 'https://localio.com';
$app->instance('request', Request::create($base.Policy::PILOT));
$kernel->bootstrap();
set_exception_handler(static function (Throwable $e): void {
    fwrite(STDERR, (string) $e.PHP_EOL);
    exit(1);
});

DB::connection()->getPdo()->exec(<<<'SQL'
CREATE TABLE languages (id INTEGER PRIMARY KEY, lang_code TEXT, name TEXT, status INTEGER);
CREATE TABLE countries (id INTEGER PRIMARY KEY);
CREATE TABLE country_languages (language_id INTEGER, country_id INTEGER);
INSERT INTO languages VALUES (1,'en-us','English',1);
INSERT INTO countries VALUES (1);
INSERT INTO country_languages VALUES (1,1);
SQL);

$app['router']->getRoutes()->getByName('affiliate-disclosure')->uses(static function (Request $request) {
    if (auth()->check()) {
        return response('user-'.auth()->id());
    }
    return response(
        'host='.$request->getHost().'|url='.url(Policy::PILOT).'|'
        .'name="csrf-token" content="" window.userId = null; window.userId = null; window.userTrackToken = null; data-csrf="" name="_token" value="" '
        .str_repeat('wire:snapshot="&quot;name&quot;:&quot;header-search-bar&quot;" ', 2)
    );
});

$send = static function (string $uri = Policy::PILOT, array $headers = [], array $cookies = [], string $scheme = 'https', ?string $hostOverride = null) use ($app, $kernel) {
    Auth::forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app['cookie']->flushQueuedCookies();

    $request = Request::create($scheme.'://'.($hostOverride ?? 'localio.com').$uri, 'GET', [], $cookies, [], ['HTTP_ACCEPT' => 'text/html']);
    foreach ($headers as $name => $value) {
        $request->headers->set($name, $value);
    }

    $response = $kernel->handle($request);
    assertFHost($response->status() !== 500, 'Unexpected HTTP 500: '.substr((string) $response->exception, 0, 280));
    return [$request, $response];
};

$edgeHeader = 'Cloudflare-CDN-Cache-Control';

// 1. Anonymous disclosure without X-Forwarded-Host.
[$reqNoHeader, $resNoHeader] = $send();
assertFHost($resNoHeader->status() === 200, 'No XFH status 200');
assertFHost(!$resNoHeader->headers->getCookies() && !$resNoHeader->headers->has('Set-Cookie'), 'No XFH emits no cookies');
assertFHost($resNoHeader->headers->get($edgeHeader) === 'public, max-age=60, must-revalidate', 'No XFH public edge header');
assertFHost(str_contains($resNoHeader->getContent(), 'name="csrf-token" content=""'), 'No XFH empty csrf meta');
assertFHost(str_contains($resNoHeader->getContent(), 'data-csrf="" name="_token" value=""'), 'No XFH empty csrf inputs');

// 2. Anonymous disclosure with single exact canonical X-Forwarded-Host.
[$reqCanonical, $resCanonical] = $send(Policy::PILOT, ['X-Forwarded-Host' => 'localio.com']);
assertFHost($resCanonical->status() === 200, 'Canonical XFH status 200');
assertFHost(!$resCanonical->headers->getCookies() && !$resCanonical->headers->has('Set-Cookie'), 'Canonical XFH emits no cookies');
assertFHost($resCanonical->headers->get($edgeHeader) === 'public, max-age=60, must-revalidate', 'Canonical XFH public edge header');
assertFHost($resCanonical->getContent() === $resNoHeader->getContent(), 'Canonical XFH produces identical HTML');
assertFHost($reqCanonical->getHost() === 'localio.com', 'Canonical XFH host remains localio.com');

$canonicalDiag = Policy::diagnosePilotRequest($reqCanonical, false, false, true);
assertFHost($canonicalDiag['checks']['x_forwarded_host_present'] === true, 'Diag reports XFH present');
assertFHost($canonicalDiag['checks']['x_forwarded_host_valid'] === true, 'Diag reports XFH valid');
assertFHost($canonicalDiag['checks']['x_forwarded_host_exact_canonical'] === true, 'Diag reports XFH exact canonical');
assertFHost($canonicalDiag['checks']['forbidden_headers_absent'] === true, 'Diag reports no forbidden headers');
assertFHost($canonicalDiag['reasons'] === [], 'Diag reports zero reasons for canonical XFH');
echo "PASS anonymous disclosure with and without canonical X-Forwarded-Host\n";

// 3. Malicious, noncanonical, empty, whitespace, CRLF, and malformed values must stay rejected.
$rejectedValues = [
    'evil.test',
    'www.localio.com',
    'evil.localio.com',
    'localio.com.evil.test',
    'https://localio.com',
    'localio.com/',
    'localio.com.',
    'LOCALIO.COM',
    'Localio.com',
    'localio.com:443',
    'localio.com:80',
    '',
    ' ',
    ' localio.com',
    'localio.com ',
    "localio.com\r\n",
    "localio.com\0",
    'localio.com, localio.com',
    'localio.com, evil.test',
    'evil.test, localio.com',
    ['localio.com', 'evil.test'],
    ['localio.com', 'localio.com'],
];
foreach ($rejectedValues as $index => $value) {
    [$reqBad, $resBad] = $send(Policy::PILOT, ['X-Forwarded-Host' => $value]);
    assertFHost($resBad->headers->get($edgeHeader) === 'no-store', "Rejected XFH case {$index} must be no-store");
    assertFHost($reqBad->attributes->has('localio.edge') === false, "Rejected XFH case {$index} must not set localio.edge");
    assertFHost(count($resBad->headers->getCookies()) === 2, "Rejected XFH case {$index} falls back to normal session cookies");
    assertFHost($reqBad->getHost() === 'localio.com', "Rejected XFH case {$index} cannot alter resolved host");
    assertFHost(!str_contains($resBad->getContent(), 'evil.test'), "Rejected XFH case {$index} cannot contaminate HTML");
}
echo "PASS malicious, noncanonical, empty, malformed, and multiple X-Forwarded-Host rejections\n";

// 4. Safe diagnostic booleans for edge X-Forwarded-Host shapes.
$makePilotReq = static function ($value) use ($app) {
    $req = Request::create('https://localio.com'.Policy::PILOT, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']);
    $req->headers->set('X-Forwarded-Host', $value);
    $route = $app['router']->getRoutes()->match($req);
    $req->setRouteResolver(static fn () => $route);
    return $req;
};
$emptyDiag = Policy::diagnosePilotRequest($makePilotReq(''), false, false, true);
assertFHost($emptyDiag['checks']['x_forwarded_host_empty'] === true, 'Diag detects empty XFH');
assertFHost(in_array('x_forwarded_host_empty', $emptyDiag['reasons'], true), 'Diag empty reason');

$commaDiag = Policy::diagnosePilotRequest($makePilotReq('localio.com, evil.test'), false, false, true);
assertFHost($commaDiag['checks']['x_forwarded_host_has_comma'] === true, 'Diag detects comma XFH');
assertFHost(in_array('x_forwarded_host_has_comma', $commaDiag['reasons'], true), 'Diag comma reason');

$portDiag = Policy::diagnosePilotRequest($makePilotReq('localio.com:443'), false, false, true);
assertFHost($portDiag['checks']['x_forwarded_host_has_port'] === true, 'Diag detects port XFH');
assertFHost(in_array('x_forwarded_host_has_port', $portDiag['reasons'], true), 'Diag port reason');

$caseDiag = Policy::diagnosePilotRequest($makePilotReq('LOCALIO.COM'), false, false, true);
assertFHost($caseDiag['checks']['x_forwarded_host_exact_canonical'] === false, 'Diag rejects uppercase exact');
assertFHost($caseDiag['checks']['x_forwarded_host_case_insensitive_canonical'] === true, 'Diag notes case-insensitive match');

$multiDiag = Policy::diagnosePilotRequest($makePilotReq(['localio.com', 'evil.test']), false, false, true);
assertFHost($multiDiag['checks']['x_forwarded_host_single'] === false, 'Diag detects multiple XFH headers');
assertFHost(in_array('x_forwarded_host_multiple_values', $multiDiag['reasons'], true), 'Diag multiple reason');
assertFHost(!str_contains(json_encode($multiDiag), 'evil.test'), 'Diag leaks no raw XFH value');
echo "PASS safe boolean diagnostics for X-Forwarded-Host shapes\n";

// 5. Host mismatch, non-HTTPS, cookies, auth, query string, and other forbidden headers still bypass with canonical XFH.
foreach (['other.test', 'localio.com:443', 'www.localio.com'] as $badHost) {
    [, $res] = $send(Policy::PILOT, ['X-Forwarded-Host' => 'localio.com'], [], 'https', $badHost);
    assertFHost($res->headers->get($edgeHeader) !== 'public, max-age=60, must-revalidate', "Host mismatch {$badHost} bypassed");
}
[, $resHttp] = $send(Policy::PILOT, ['X-Forwarded-Host' => 'localio.com'], [], 'http');
assertFHost($resHttp->headers->get($edgeHeader) === 'no-store', 'HTTP with canonical XFH stays private');

[, $resQuery] = $send(Policy::PILOT.'?utm_source=test', ['X-Forwarded-Host' => 'localio.com']);
assertFHost($resQuery->headers->get($edgeHeader) === 'no-store', 'Query string with canonical XFH stays private');

[, $resCookie] = $send(Policy::PILOT, ['X-Forwarded-Host' => 'localio.com', 'Cookie' => 'laravel_session=synthetic'], ['laravel_session' => 'synthetic']);
assertFHost($resCookie->headers->get($edgeHeader) === 'no-store', 'Cookie with canonical XFH stays private');

foreach ([
    'Authorization' => 'Bearer synthetic',
    'Proxy-Authorization' => 'Basic synthetic',
    'X-Livewire' => 'true',
    'X-Livewire-Navigate' => 'true',
    'X-Requested-With' => 'custom',
    'Content-Type' => 'text/plain',
    'X-Original-URL' => '/other',
    'X-Rewrite-URL' => '/other',
    'X-Forwarded-Prefix' => '/sub',
    'X-Original-Host' => 'localio.com',
    'X-HTTP-Method' => 'GET',
    'X-Method-Override' => 'GET',
    'HX-Request' => 'true',
    'Turbo-Frame' => 'main',
    'X-Inertia' => 'true',
    'X-PJAX' => 'true',
    'Range' => 'bytes=0-1',
    'X-HTTP-Method-Override' => 'GET',
    'X-CSRF-TOKEN' => 'synthetic',
    'X-XSRF-TOKEN' => 'synthetic',
] as $header => $value) {
    [, $resForbidden] = $send(Policy::PILOT, ['X-Forwarded-Host' => 'localio.com', $header => $value]);
    assertFHost($resForbidden->headers->get($edgeHeader) === 'no-store', "Forbidden header {$header} must still bypass");
}
$authReq = $makePilotReq('localio.com');
$authReq->setUserResolver(static fn () => (object) ['id' => 1]);
assertFHost(Policy::candidateLocale($authReq) === null, 'Authenticated user with canonical XFH stays bypassed');
echo "PASS host mismatch, HTTP, query, cookie, auth, and forbidden-header bypasses\n";

// 6. All 11 public edge page groups honor the exact same canonical X-Forwarded-Host rule.
$cases = [
    'business' => ['gamehoster', 'resolveSlug'],
    'category' => ['web-hosting', 'resolveSlug'],
    'subcategory' => ['game-server-hosting', 'resolveSlug'],
    'categories' => ['categories', 'index'],
    'feature' => ['web-hosting/ddos-protection', 'handleBusinessSubPage'],
    'top' => ['top-rated', 'topRatedProduct'],
    'alternatives' => ['gamehoster/alternatives', 'handleBusinessSubPage'],
    'comparisons' => ['gamehoster/comparisons', 'allBusinessComparisons'],
    'pair' => ['game-server-hosting-comparison/gamehoster-vs-greybull', 'productComparisonSeo'],
    'home' => ['', 'home'],
    'legal' => ['privacy-policy', 'privacyPolicy'],
];
foreach ($cases as $type => [$slug, $action]) {
    $path = rtrim('/en-us/'.$slug, '/');
    $route = new Route('GET', '{locale}/{rest?}', ['controller' => 'Controller@'.$action, 'uses' => 'Controller@'.$action]);
    $req = Request::create($base.$path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']);
    $route->where('rest', '.*')->bind($req);
    $req->setRouteResolver(static fn () => $route);
    config(['public_pages.groups' => [$type => ['enabled' => true, 'paths' => $path]]]);

    $req->headers->set('X-Forwarded-Host', 'localio.com');
    assertFHost(Pages::candidate($req) === $type, "Edge group {$type} accepts canonical XFH");

    foreach (['evil.test', '', 'localio.com:443', 'localio.com, evil.test', ['localio.com', 'evil.test']] as $bad) {
        $req->headers->set('X-Forwarded-Host', $bad);
        assertFHost(Pages::candidate($req) === null, "Edge group {$type} rejects bad XFH");
    }
}
echo "PASS all 11 public edge page groups enforce strict canonical X-Forwarded-Host\n";
