<?php

// php tests/public_page_cache_diagnostics_checks.php -- local, isolated, no external traffic.
use App\Services\PublicPageCachePolicy as Policy;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__.'/../vendor/autoload.php';

function assertDiag(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
}

function bootIsolatedApp(bool $diagnostics): array
{
    $dir = sys_get_temp_dir().'/localio-diag-'.bin2hex(random_bytes(8));
    mkdir($dir.'/logs', 0700, true);
    mkdir($dir.'/cache', 0700, true);
    register_shutdown_function(static fn () => (new Illuminate\Filesystem\Filesystem)->deleteDirectory($dir));

    $app = require __DIR__.'/../bootstrap/app.php';
    $app->useEnvironmentPath($dir);
    $app->useStoragePath($dir);
    assertDiag(!$app->configurationIsCached(), 'Use an isolated config path');

    $secretToken = 'synthetic-secret-purge-token-1234567890';
    $secretZone = str_repeat('b', 32);

    $app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, static function ($app) use ($dir, $diagnostics, $secretToken, $secretZone) {
        assertDiag(config('public_pages.diagnostics') === false, 'Diagnostics must default to false');
        foreach (config('public_pages.groups') as $name => $group) {
            assertDiag(($group['enabled'] ?? false) === false, "Group {$name} must default to false");
            assertDiag(($group['paths'] ?? '') === '', "Group {$name} paths must default to empty");
        }
        $app->instance('env', 'local');
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'app.debug' => false,
            'logging.default' => 'single',
            'logging.channels.single.path' => $dir.'/logs/laravel.log',
            'public_pages.disclosure' => true,
            'public_pages.diagnostics' => $diagnostics,
            'public_pages.zone' => $secretZone,
            'public_pages.purge_token' => $secretToken,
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
    $app->instance('request', Request::create('https://localio.com'.Policy::PILOT));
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

    $app['router']->getRoutes()->getByName('privacy-policy')?->uses(static fn () => response('privacy'));
    $app['router']->getRoutes()->getByName('affiliate-disclosure')->uses(static function () {
        if (auth()->check()) {
            return response('user-'.auth()->id());
        }
        return response('name="csrf-token" content="" window.userId = null; window.userId = null; window.userTrackToken = null; data-csrf="" name="_token" value="" '.
            str_repeat('wire:snapshot="&quot;name&quot;:&quot;header-search-bar&quot;" ', 2));
    });

    return [$app, $kernel, $dir, $secretToken, $secretZone];
}

function sendPilotRequest($app, $kernel, string $uri, string $method = 'GET', array $cookies = [], array $server = [], array $headers = [])
{
    Auth::forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app['cookie']->flushQueuedCookies();

    $request = Request::create('https://localio.com'.$uri, $method, [], $cookies, [], ['HTTP_ACCEPT' => 'text/html']);
    foreach ($server as $key => $value) {
        $request->server->set($key, $value);
    }
    foreach ($headers as $name => $value) {
        $request->headers->set($name, $value);
    }

    $response = $kernel->handle($request);
    assertDiag($response->status() !== 500, 'Unexpected HTTP 500: '.substr((string) $response->exception, 0, 280));
    return [$request, $response];
}

function parseDiagEntries(string $logPath): array
{
    if (!is_file($logPath)) {
        return [];
    }
    $entries = [];
    foreach (file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $pos = strpos($line, 'Public page pilot diagnostic ');
        if ($pos === false) {
            continue;
        }
        $json = substr($line, $pos + strlen('Public page pilot diagnostic '));
        $decoded = json_decode($json, true);
        assertDiag(is_array($decoded), 'Diagnostic log entry must be valid JSON');
        $entries[] = $decoded;
    }
    return $entries;
}

set_exception_handler(static function (Throwable $e): void {
    fwrite(STDERR, (string) $e.PHP_EOL);
    exit(1);
});

// 1. Diagnostics disabled by default: zero logs, zero diag attribute, caching still works.
[$appOff, $kernelOff, $dirOff] = bootIsolatedApp(false);
[$reqOff, $resOff] = sendPilotRequest($appOff, $kernelOff, Policy::PILOT);
assertDiag($resOff->status() === 200, 'Disabled mode HTTP 200');
assertDiag(!$resOff->headers->getCookies(), 'Disabled mode stateless');
assertDiag(str_starts_with($resOff->headers->get('Cloudflare-CDN-Cache-Control', ''), 'public,'), 'Disabled mode public edge header');
assertDiag(!$reqOff->attributes->has('localio.edge_diag'), 'Disabled mode sets no diag attribute');
assertDiag(parseDiagEntries($dirOff.'/logs/laravel.log') === [], 'Disabled mode writes no diag logs');
echo "PASS disabled by default and clean pilot eligibility\n";

// 2. Diagnostics enabled: exact scope, reason codes, no sensitive leaks, rate cap.
[$appOn, $kernelOn, $dirOn, $secretToken, $secretZone] = bootIsolatedApp(true);
$logPath = $dirOn.'/logs/laravel.log';

// Non-pilot path and POST must not emit diagnostics or consume budget.
sendPilotRequest($appOn, $kernelOn, '/en-us/privacy-policy');
sendPilotRequest($appOn, $kernelOn, Policy::PILOT, 'POST');
assertDiag(parseDiagEntries($logPath) === [], 'Scope restricted to GET/HEAD on exact pilot URL');

// Case A: clean anonymous GET succeeds with no diagnostic headers in HTTP response.
[$reqClean, $resClean] = sendPilotRequest($appOn, $kernelOn, Policy::PILOT);
assertDiag(str_starts_with($resClean->headers->get('Cloudflare-CDN-Cache-Control', ''), 'public,'), 'Clean diagnostic request stays public');
assertDiag(!$resClean->headers->getCookies(), 'Clean diagnostic request emits no cookies');
assertDiag(!str_contains((string) $resClean->getContent(), 'Public page pilot diagnostic'), 'No diag content in body');
foreach (array_keys($resClean->headers->all()) as $headerName) {
    assertDiag(!str_contains(strtolower($headerName), 'diag'), 'No diag response header');
}
$entries = parseDiagEntries($logPath);
assertDiag(count($entries) === 1, 'Clean request logged once');
assertDiag($entries[0]['candidate'] === true && $entries[0]['reasons'] === [] && $entries[0]['finalize']['cf_cdn_cache_control_public'] === true, 'Clean diag entry accurate');

// Case B: simulated Apache /public prefix rewrite on SERVER REQUEST_URI with SCRIPT_NAME=/public/index.php.
[$reqRewrite, $resRewrite] = sendPilotRequest($appOn, $kernelOn, Policy::PILOT, 'GET', [], [
    'SCRIPT_NAME' => '/public/index.php',
    'SCRIPT_FILENAME' => '/home/u/public_html/public/index.php',
    'PHP_SELF' => '/public/index.php',
    'REQUEST_URI' => '/public'.Policy::PILOT,
]);
assertDiag($resRewrite->status() === 200, 'Rewrite mismatch hits pilot route');
assertDiag($resRewrite->headers->get('Cloudflare-CDN-Cache-Control') === 'no-store', 'Rewrite mismatch stays private');
assertDiag(count($resRewrite->headers->getCookies()) === 2, 'Fallback emits 2 cookies');
$entries = parseDiagEntries($logPath);
assertDiag(count($entries) === 2, 'Rewrite request logged');
assertDiag(in_array('server_request_uri_mismatch', $entries[1]['reasons'], true), 'Reports server_request_uri_mismatch');
assertDiag(in_array('server_request_uri_public_prefix', $entries[1]['reasons'], true), 'Reports server_request_uri_public_prefix');
assertDiag(in_array('eligibility_marker_missing', $entries[1]['reasons'], true), 'Reports eligibility_marker_missing');
assertDiag($entries[1]['middleware']['server_request_uri_matches_path'] === false, 'Boolean check false for server REQUEST_URI');
assertDiag($entries[1]['middleware']['server_request_uri_has_public_prefix'] === true, 'Boolean check true for /public prefix');

// Case C: reverse-proxy headers, query string, cookie, auth header, invalid purge token.
config(['public_pages.purge_token' => '']);
$secretCookie = 'SECRET_COOKIE_VALUE_98765';
$secretBearer = 'SECRET_BEARER_TOKEN_54321';
$secretHost = 'secret-origin.internal.invalid';
$secretCsrf = 'SECRET_CSRF_VALUE_11111';
[$reqDirty, $resDirty] = sendPilotRequest(
    $appOn,
    $kernelOn,
    Policy::PILOT,
    'GET',
    ['laravel_session' => $secretCookie],
    ['QUERY_STRING' => 'secret_q=66666'],
    [
        'Cookie' => 'laravel_session='.$secretCookie,
        'Authorization' => 'Bearer '.$secretBearer,
        'X-Forwarded-Host' => $secretHost,
        'Content-Type' => 'text/plain',
        'X-CSRF-TOKEN' => $secretCsrf,
    ]
);
assertDiag($resDirty->headers->get('Cloudflare-CDN-Cache-Control') === 'no-store', 'Dirty request stays private');
$entries = parseDiagEntries($logPath);
assertDiag(count($entries) === 3, 'Dirty request logged');
foreach ([
    'query_string_not_empty',
    'request_cookies_present',
    'cookie_header_present',
    'authorization_header_present',
    'x_forwarded_host_header_present',
    'content_type_header_present',
    'x_csrf_token_header_present',
    'purge_credentials_invalid',
    'candidate_locale_rejected',
] as $expectedReason) {
    assertDiag(in_array($expectedReason, $entries[2]['reasons'], true), "Missing expected reason: {$expectedReason}");
}
assertDiag($entries[2]['finalize']['purge_credentials_valid'] === false, 'Purge credential boolean false');

// Ensure no sensitive values appear anywhere in the log file.
$rawLog = file_get_contents($logPath);
foreach ([$secretToken, $secretZone, $secretCookie, $secretBearer, $secretHost, $secretCsrf, 'secret_q=66666', '/public/en-us/affiliate-disclosure'] as $needle) {
    assertDiag(!str_contains($rawLog, $needle), "Sensitive value leaked into log: {$needle}");
}
echo "PASS reason codes, scope restriction, and zero sensitive leaks\n";

// Case D: consistency between anonymousHtmlRequest() and diagnosePilotRequest()
$consistencyChecks = [
    ['server' => ['REQUEST_URI' => '/public'.Policy::PILOT], 'headers' => []],
    ['server' => ['QUERY_STRING' => 'a=1'], 'headers' => []],
    ['server' => [], 'headers' => ['X-Forwarded-Host' => 'evil.test']],
    ['server' => [], 'headers' => ['X-Original-URL' => '/other']],
    ['server' => [], 'headers' => ['X-Rewrite-URL' => '/other']],
    ['server' => [], 'headers' => ['X-Forwarded-Prefix' => '/sub']],
    ['server' => [], 'headers' => ['X-Original-Host' => 'evil.test']],
    ['server' => [], 'headers' => ['X-HTTP-Method' => 'POST']],
    ['server' => [], 'headers' => ['X-Method-Override' => 'DELETE']],
    ['server' => [], 'headers' => ['HX-Request' => 'true']],
    ['server' => [], 'headers' => ['Turbo-Frame' => 'main']],
    ['server' => [], 'headers' => ['X-Requested-With' => 'custom']],
    ['server' => [], 'headers' => ['Content-Type' => 'application/json']],
    ['server' => [], 'headers' => ['Accept' => 'application/json']],
];
foreach ($consistencyChecks as $idx => $spec) {
    $req = Request::create('https://localio.com'.Policy::PILOT, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']);
    foreach ($spec['server'] as $key => $value) {
        $req->server->set($key, $value);
    }
    foreach ($spec['headers'] as $name => $value) {
        $req->headers->set($name, $value);
    }
    $route = $appOn['router']->getRoutes()->match($req);
    $req->setRouteResolver(static fn () => $route);
    $diag = Policy::diagnosePilotRequest($req, false, false, true);
    assertDiag(Policy::anonymousHtmlRequest($req, Policy::PILOT) === false, "Expected anonymousHtmlRequest false for case {$idx}");
    assertDiag($diag['reasons'] !== [], "Expected non-empty reasons for case {$idx}");
}
echo "PASS consistency between anonymousHtmlRequest and diagnosePilotRequest\n";

// Case E: bounded per-window rate cap (5 per 60s window) and total cap (20).
config(['public_pages.purge_token' => $secretToken]);
for ($i = 0; $i < 6; $i++) {
    sendPilotRequest($appOn, $kernelOn, Policy::PILOT);
}
assertDiag(count(parseDiagEntries($logPath)) === 5, 'Per-window rate cap must stop at 5 entries');

$stateDir = $dirOn.'/cap-test';
mkdir($stateDir.'/logs', 0700, true);
$stateFile = $stateDir.'/logs/.public-page-cache-diag.json';
file_put_contents($stateFile, json_encode(['window_start' => time() - 120, 'window_count' => 0, 'total_count' => 20]));
assertDiag(Policy::shouldLogDiagnostic($stateDir) === false, 'Total cap must stop at 20 entries');
assertDiag(Policy::shouldLogDiagnostic($dirOn.'/missing-dir') === false, 'Missing dir must fail closed');
echo "PASS bounded per-window cap, total cap, and fail-closed storage check\n";

// Case F: existing session before DisclosureSession reports existing_session / started / non-empty.
$existingReq = Request::create('https://localio.com'.Policy::PILOT, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']);
$existingRoute = $appOn['router']->getRoutes()->match($existingReq);
$existingReq->setRouteResolver(static fn () => $existingRoute);
$existingDiag = Policy::diagnosePilotRequest($existingReq, true, true, false);
foreach (['existing_session', 'session_started_before_middleware', 'session_not_empty_before_middleware'] as $expectedReason) {
    assertDiag(in_array($expectedReason, $existingDiag['reasons'], true), "Missing session reason: {$expectedReason}");
}
echo "PASS existing session diagnostic reasons\n";

// Case G: config & route cache compatibility check is also run via tests/public_page_cache_matrix.sh.
assertDiag(Policy::shouldLogDiagnostic($dirOn) === false, 'Rate cap still active after earlier requests');
echo "PASS all diagnostic checks completed\n";
