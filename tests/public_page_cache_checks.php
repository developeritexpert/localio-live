<?php

// In-process requests only. Run directly or via tests/public_page_cache_matrix.sh.
use App\Http\Controllers\PublicCacheProbeController as Probe;
use App\Services\PublicPageCachePolicy as Policy;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

if (PHP_SAPI !== 'cli') {
    exit;
}
function checkPilot(bool $pass, string $label): void
{
    if (!$pass) {
        throw new RuntimeException($label);
    }
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->useEnvironmentPath(sys_get_temp_dir().'/localio-no-env-'.bin2hex(random_bytes(8)));
$kernel = $app->make(Kernel::class);
$make = static fn ($uri = Policy::PILOT, $method = 'GET') => Request::create(
    'https://localio.com'.$uri, $method, [], [], [], ['HTTP_ACCEPT'=>'text/html']
);
$app->instance('request', $make());
$kernel->bootstrap();
set_exception_handler(static function (Throwable $e) { fwrite(STDERR, (string) $e.PHP_EOL); exit(1); });
config(['app.key'=>'base64:'.base64_encode(random_bytes(32)), 'session.driver'=>'array','cache.default'=>'array','cache.app_data_store'=>'file',
    'database.default'=>'isolated', 'database.connections.isolated'=>['driver'=>'sqlite','database'=>':memory:'],
    'logging.default'=>'null']);
$router = app('router');
$routes = $router->getRoutes();
$pilot = $make();
$route = $routes->match($pilot);
$pilot->setRouteResolver(fn () => $route);
checkPilot(Policy::candidateLocale($pilot) === 'en-us', 'Exact candidate route');
$middleware = $router->gatherRouteMiddleware($route);
$last = -1;
foreach ([Illuminate\Session\Middleware\StartSession::class, Illuminate\View\Middleware\ShareErrorsFromSession::class,
    App\Http\Middleware\VerifyCsrfToken::class, App\Http\Middleware\AddLocaleAutomatically::class,
    App\Http\Middleware\CaptureAdClickId::class] as $name) {
    $pos = array_search($name, $middleware, true);
    checkPilot($pos !== false && $pos > $last, "Missing or reordered $name");
    $last = $pos;
}
// Exercise the existing web middleware with the actual document controller.
// Stop at the view boundary so this test never renders the entire live layout.
$db = Illuminate\Support\Facades\DB::connection();
$db->getPdo()->exec(<<<'SQL'
CREATE TABLE languages (id INTEGER PRIMARY KEY, lang_code TEXT, status INTEGER, name TEXT);
CREATE TABLE countries (id INTEGER PRIMARY KEY);
CREATE TABLE country_languages (language_id INTEGER, country_id INTEGER);
CREATE TABLE policy_translataion (id INTEGER PRIMARY KEY, lang_id INTEGER, key TEXT, title TEXT, description TEXT);
INSERT INTO languages VALUES(1,'en-us',1,'English');
INSERT INTO countries VALUES(1);
INSERT INTO country_languages VALUES(1,1);
INSERT INTO policy_translataion VALUES(1,1,'affiliate-disclosure','Disclosure','Local test');
SQL);
$app->instance('request', $pilot);
$stateful = (new Illuminate\Pipeline\Pipeline($app))->send($pilot)->through($middleware)
    ->then(function ($request) {
        checkPilot($request->hasSession() && $request->session()->isStarted(), 'Missing session store');
        checkPilot(view()->shared('errors') instanceof Illuminate\Support\ViewErrorBag, 'Missing Blade error bag');
        checkPilot(session('lang_code') === 'en-us' && getCurrentCountry() === 1 && csrf_token(), 'Locale/CSRF');
        $view = app(App\Http\Controllers\User\TermAndConditionController::class)->affiliateDisclosure();
        checkPilot($view->getData()['document']->title === 'Disclosure', 'Pilot content');
        return response('stateful', 200, ['Content-Type'=>'text/html']);
    });
checkPilot(in_array('cookie', Policy::blockers($stateful), true)
    && in_array('private_headers', Policy::blockers($stateful), true), 'Stateful response remains private');
checkPilot($kernel->hasMiddleware(Livewire\Features\SupportDisablingBackButtonCache\DisableBackButtonCacheMiddleware::class),
    'Missing Livewire response protection');
$pilot->setUserResolver(fn () => new stdClass());
checkPilot(Policy::candidateLocale($pilot) === null, 'Authenticated');
foreach (['/', '/en-us/affiliate-disclosure/', '/fr-fr/affiliate-disclosure', '/en-us/privacy-policy',
    '/admin-dashboard','/refresh-csrf','/logout','/api/user','/livewire/update', Policy::PILOT.'?gclid=1'] as $uri) {
    checkPilot(!Policy::anonymousHtmlRequest($make($uri), Policy::PILOT), $uri);
}
foreach (['POST','HEAD','PUT','DELETE','PATCH'] as $method) {
    checkPilot(!Policy::anonymousHtmlRequest($make(Policy::PILOT, $method), Policy::PILOT), $method);
}
foreach (['Cookie'=>'any=1','Host'=>'other.invalid','Authorization'=>'Bearer example','X-Livewire'=>'true',
    'Accept'=>'application/json','X-Requested-With'=>'XMLHttpRequest','X-CSRF-TOKEN'=>'example'] as $header=>$value) {
    $request = $make();
    $request->headers->set($header, $value);
    checkPilot(!Policy::anonymousHtmlRequest($request, Policy::PILOT), $header);
}
foreach ([302,403,404,419,500] as $status) {
    checkPilot(in_array('status_or_type', Policy::blockers(response('', $status)), true), "Status $status");
}
$unsafe = response('private', 200, ['Content-Type'=>'text/html','Cache-Control'=>'private, no-store'])->cookie('example','fake');
checkPilot(Policy::blockers($unsafe) === ['cookie','private_headers'], 'Response diagnostics');
$path = Probe::path();
$enabled = ($argv[1] ?? '') === 'probe';
checkPilot(($path !== null) === $enabled && $routes->hasNamedRoute('public-cache-probe') === $enabled, 'Probe flag');
if ($enabled) {
    $request = $make($path);
    $probeRoute = $routes->match($request);
    checkPilot($probeRoute->named('public-cache-probe') && !$router->gatherRouteMiddleware($probeRoute), 'Probe isolation');
    $a = $kernel->handle($make($path));
    $b = $kernel->handle($make($path));
    checkPilot(!Policy::blockers($a) && $a->headers->getCacheControlDirective('s-maxage') == 60
        && $a->getContent() !== $b->getContent(), 'Public synthetic markers');
    foreach (['Cookie'=>'session=sample', 'Authorization'=>'Bearer sample', 'X-Livewire'=>'true'] as $header=>$value) {
        $request = $make($path);
        $request->headers->set($header, $value);
        $private = $kernel->handle($request);
        checkPilot($private->headers->hasCacheControlDirective('no-store') && !$private->headers->getCookies()
            && !str_contains($private->getContent(), 'sample'), "Private $header");
    }
    config(['public_pages.probe_enabled'=>false]);
    checkPilot($kernel->handle($make($path))->getStatusCode() === 404, 'Stale route guard');
}
echo 'PASS '.($enabled ? 'synthetic probe' : 'disabled').' '.($app->routesAreCached() ? 'cached' : 'uncached').PHP_EOL;
