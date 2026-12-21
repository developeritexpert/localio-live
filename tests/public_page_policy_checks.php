<?php

// Standalone local regression checks. No migrations or persistent test data.
use App\Http\Middleware\VerifyCsrfToken;
use App\Services\PublicPageCachePolicy;
use App\Services\PublicReferenceData;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://localhost/'));
$kernel->bootstrap();
$db = config('database.connections.mysql');
if (!$app->environment('local', 'testing') || config('database.default') !== 'mysql'
    || $db['host'] !== '127.0.0.1' || !empty($db['url']) || !empty($db['read']) || !empty($db['write'])) {
    throw new RuntimeException('Requires a loopback local/test MySQL database.');
}

set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
});

$count = 0;
$check = function ($ok, $label) use (&$count) {
    if (!$ok) {
        throw new RuntimeException($label);
    }
    $count++;
};
$check(config('cache.public_page_candidates') === false, 'Expected default flag off');
config(['app.url' => 'http://localhost', 'session.driver' => 'array', 'cache.default' => 'array',
    'cache.content_memcached' => false, 'app.debug' => false, 'logging.default' => 'null']);

DB::beginTransaction();
try {
    $ref = app(PublicReferenceData::class);
    $languages = $ref->languages();
    $app->instance('languages', $languages);
    view()->share(['languages' => $languages, 'footer_countries' => $ref->footerCountries()]);
    $key = PublicPageCachePolicy::ATTRIBUTE;
    $policy = app(PublicPageCachePolicy::class);
    $requestFor = function ($path = '/en-us/privacy-policy') use ($app) {
        $request = Request::create('http://localhost'.$path);
        $route = $app['router']->getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);
        return $request;
    };
    $us = $languages->firstWhere('lang_code', 'en-us');
    $other = $languages->first(fn ($lang) => $lang->id !== $us->id
        && $ref->countryId($lang->id) && $ref->countryId($lang->id) !== $ref->countryId($us->id));
    $check($other !== null, 'Requires a second mapped locale');
    $unmapped = clone $us;
    $unmapped->id = -1;
    $first = $requestFor();
    $policy->inspect($first, $us);
    $check(!$first->attributes->has($key), 'Disabled policy');

    config(['cache.public_page_candidates' => true]);
    foreach (['privacy-policy', 'Terms-of-service', 'legal-notice', 'community-guidelines',
        'cookie-policy', 'affiliate-disclosure', 'copyright-dmca-policy'] as $path) {
        $r = $requestFor('/en-us/'.$path);
        $policy->inspect($r, $us);
        $check($r->attributes->has($key) && !$r->hasSession(), "Stateless candidate $path");
    }
    $policy->inspect($first, $us);
    $inactive = clone $us;
    $inactive->status = 0;
    $r = $requestFor();
    $policy->inspect($r, $inactive);
    $check(!$r->attributes->has($key), 'Inactive locale');
    $r = $requestFor();
    $policy->inspect($r, $unmapped);
    $check(!$r->attributes->has($key), 'No country mapping');
    $second = $requestFor('/'.$other->lang_code.'/privacy-policy');
    $policy->inspect($second, $other);
    foreach ([[$first, $us], [$second, $other]] as [$r, $lang]) {
        $ctx = $r->attributes->get($key);
        $check($ctx && $ctx['lang_code'] === $lang->lang_code && $ctx['lang_id'] === $lang->id
            && $ctx['country_id'] === $ref->countryId($lang->id), 'Isolated URL language and country');
    }
    $policy->inspect($second, $us);
    $check(!$second->attributes->has($key), 'Mismatched locale must clear previous match');
    foreach (['/en-us', '/en-us/login', '/en-us/top-rated', '/refresh-csrf', '/en-us/privacy-policy?gclid=1',
        '/en-us/privacy-policy?page=2'] as $path) {
        $r = $requestFor($path);
        $policy->inspect($r, $us);
        $check(!$r->attributes->has($key), "Excluded $path");
    }
    foreach (['Authorization' => 'Bearer example', 'Cookie' => 'laravel_session=opaque',
        'X-Livewire' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json',
        'Host' => 'other.invalid'] as $header => $value) {
        $r = $requestFor();
        $r->headers->set($header, $value);
        $policy->inspect($r, $us);
        $check(!$r->attributes->has($key), "Excluded $header");
    }
    foreach (['POST', 'HEAD', 'PUT', 'DELETE'] as $method) {
        $r = $requestFor();
        $r->setMethod($method);
        $policy->inspect($r, $us);
        $check(!$r->attributes->has($key), "Excluded $method");
    }
    $r = $requestFor();
    $r->cookies->set('remember_web', 'opaque');
    $policy->inspect($r, $us);
    $check(!$r->attributes->has($key), 'Remember cookie');
    $r = $requestFor();
    $r->setUserResolver(fn () => new App\Models\User());
    $policy->inspect($r, $us);
    $check(!$r->attributes->has($key), 'Authenticated user without cookies');

    $session = new Store('local_test', new ArraySessionHandler(120));
    $session->start();
    $session->put('compared_products', [1]);
    $r = $requestFor();
    $r->setLaravelSession($session);
    $before = $session->all();
    $policy->inspect($r, $us);
    $check(!$r->attributes->has($key) && $session->all() === $before, 'Session preserved and excluded');

    // Laravel skips CSRF checks in testing mode. Exercise the real middleware in local mode.
    $app->instance('env', 'local');
    $csrf = app(VerifyCsrfToken::class);
    foreach ([null, 'invalid', $session->token()] as $token) {
        $post = Request::create('/en-us/login', 'POST', ['_token' => $token]);
        $post->setLaravelSession($session);
        try {
            $csrf->handle($post, fn () => response('OK'));
            $accepted = true;
        } catch (TokenMismatchException $e) {
            $accepted = false;
        }
        $check($accepted === ($token === $session->token()), 'CSRF protection');
    }

    // Actual legal-page GET through the unchanged kernel, including Livewire.
    $r = Request::create('http://localhost/en-us/privacy-policy');
    $response = $kernel->handle($r);
    $check($response->getStatusCode() === 200, 'Legal page HTTP '.$response->getStatusCode());
    $check($r->attributes->has($key), 'Candidate recorded by locale middleware');
    $check($r->session()->get('lang_code') === 'en-us', 'Existing locale session retained');
    $cookies = array_map(fn ($c) => $c->getName(), $response->headers->getCookies());
    $check(in_array(config('session.cookie'), $cookies) && in_array('XSRF-TOKEN', $cookies), 'Web cookies retained');
    $check($response->headers->hasCacheControlDirective('private')
        && $response->headers->hasCacheControlDirective('no-store')
        && !$response->headers->hasCacheControlDirective('public'), 'Private, no-store retained');
    echo "$count checks passed\n";
} finally {
    DB::rollBack();
}
