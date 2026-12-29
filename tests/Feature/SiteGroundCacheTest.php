<?php

namespace Tests\Feature;

use App\Http\Controllers\PublicCacheProbeController;
use App\Services\PublicPageCachePolicy;
use App\Services\SiteGroundCache;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class SiteGroundCacheTest extends TestCase
{
    private bool $enabled = true;

    public function createApplication(): Application
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->afterBootstrapping(LoadConfiguration::class, function () {
            config([
                'public_pages.siteground' => $this->enabled,
                'public_pages.probe_enabled' => true,
                'public_pages.probe_id' => str_repeat('a', 32),
                'public_pages.groups' => [],
                'public_pages.disclosure' => false,
                'session.driver' => 'array',
                'cache.default' => 'array',
            ]);
        });
        $app->make(Kernel::class)->bootstrap();
        return $app;
    }

    public function test_disabled_does_not_change_the_session_or_original_probe(): void
    {
        $this->enabled = false;
        $this->refreshApplication();
        $this->get('/refresh-csrf')->assertOk()->assertCookieMissing(SiteGroundCache::BYPASS);
        $probe = $this->get('https://localio.com'.PublicCacheProbeController::path(), ['Accept' => 'text/html']);
        $probe->assertOk()->assertHeaderMissing('Cloudflare-CDN-Cache-Control');
        self::assertSame('60', $probe->headers->getCacheControlDirective('s-maxage'));
    }

    public function test_only_synthetic_probe_can_test_the_shared_ttl(): void
    {
        $path = 'https://localio.com'.PublicCacheProbeController::path();
        $probe = $this->get($path, ['Accept' => 'text/html']);
        $probe->assertOk()->assertHeaderMissing('Set-Cookie')->assertHeader('Cloudflare-CDN-Cache-Control', 'no-store');
        self::assertSame('300', $probe->headers->getCacheControlDirective('s-maxage'));
        self::assertSame('0', $probe->headers->getCacheControlDirective('max-age'));
        self::assertTrue($probe->headers->hasCacheControlDirective('must-revalidate'));

        foreach (['Authorization', 'Cookie', 'X-Livewire', 'X-Requested-With', 'X-CSRF-TOKEN'] as $header) {
            $blocked = $this->get($path, ['Accept' => 'text/html', $header => 'present']);
            self::assertTrue($blocked->headers->hasCacheControlDirective('no-store'), $header);
        }
        self::assertTrue($this->get($path.'?page=2')->headers->hasCacheControlDirective('no-store'));
        self::assertTrue($this->head($path)->headers->hasCacheControlDirective('no-store'));
        $this->app->instance('env', 'production');
        self::assertTrue($this->get($path, ['Accept' => 'text/html'])->headers->hasCacheControlDirective('no-store'));
    }

    public function test_cloudflare_permission_never_grants_origin_storage_for_application_html(): void
    {
        $html = '<link rel="canonical" href="https://localio.com/en-us/top-rated"><title>Ranking</title>';
        $request = Request::create('https://localio.com/en-us/top-rated');
        $request->attributes->set('localio.edge', 'top');
        $request->setLaravelSession(app('session.store'));
        $response = response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cloudflare-CDN-Cache-Control' => 'public, max-age=300, must-revalidate',
        ]);
        event(new \Illuminate\Foundation\Http\Events\RequestHandled($request, $response));
        self::assertSame($html, $response->getContent());
        self::assertSame('public, max-age=300, must-revalidate', $response->headers->get('Cloudflare-CDN-Cache-Control'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
        self::assertSame([], $response->headers->getCookies());
    }

    public function test_authenticated_probe_cannot_publish_a_shared_response(): void
    {
        $this->actingAs(new GenericUser(['id' => 17]));
        $probe = $this->get('https://localio.com'.PublicCacheProbeController::path(), ['Accept' => 'text/html']);
        self::assertTrue($probe->headers->hasCacheControlDirective('no-store'));
    }

    public function test_guest_csrf_session_gets_plain_secure_marker(): void
    {
        $response = $this->get('/refresh-csrf');
        $response->assertOk()->assertHeader('Cloudflare-CDN-Cache-Control', 'no-store');
        self::assertNotEmpty(json_decode($response->getContent(), true)['token']);
        $cookie = $response->getCookie(SiteGroundCache::BYPASS, false);
        self::assertSame('1', $cookie->getValue());
        self::assertTrue($cookie->isSecure() && $cookie->isHttpOnly());
        self::assertSame('/', $cookie->getPath());
        self::assertGreaterThanOrEqual($response->getCookie(config('session.cookie'), false)->getExpiresTime(), $cookie->getExpiresTime());
    }

    public function test_session_guard_login_remember_and_logout_keep_bypass(): void
    {
        $provider = $this->createMock(UserProvider::class);
        Auth::guard()->setProvider($provider);
        Route::middleware('web')->post('/test-login', static function () {
            Auth::login(new GenericUser(['id' => 17, 'password' => 'test', 'remember_token' => 'test']), true);
            return response('signed in');
        });
        Route::middleware('web')->post('/test-logout', static function (Request $request) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return response('signed out');
        });
        $login = $this->post('/test-login')->assertOk();
        $remember = $login->getCookie(Auth::guard()->getRecallerName(), false);
        self::assertNotNull($remember);
        $marker = $login->getCookie(SiteGroundCache::BYPASS, false);
        self::assertGreaterThanOrEqual($remember->getExpiresTime(), $marker->getExpiresTime());
        $logout = $this->post('/test-logout')->assertOk();
        self::assertSame('1', $logout->getCookie(SiteGroundCache::BYPASS, false)->getValue());
        self::assertTrue($logout->headers->hasCacheControlDirective('no-store'));
        self::assertTrue(Auth::guest());
    }

    public function test_two_independent_logins_and_legacy_remember_restoration(): void
    {
        $sessions = [];
        foreach ([17, 29] as $id) {
            $this->refreshApplication();
            $user = new GenericUser(['id' => $id, 'password' => 'test', 'remember_token' => 'secret'.$id]);
            Route::middleware('web')->post('/test-register', static function () use ($user) {
                Auth::login($user, true);
                return response((string) Auth::id());
            });
            $login = $this->post('/test-register')->assertOk()->assertContent((string) $id);
            $sessions[] = session()->getId();
            $recaller = Auth::guard()->getRecallerName();
            $value = $login->getCookie($recaller, false)->getValue();
            $this->refreshApplication();
            $provider = $this->createMock(UserProvider::class);
            $provider->expects(self::once())->method('retrieveByToken')
                ->with((string) $id, 'secret'.$id)->willReturn($user);
            Auth::guard()->setProvider($provider);
            Route::middleware('web')->post('/test-return', static function () {
                return response(Auth::id().':'.(int) Auth::viaRemember());
            });
            // Simulate a browser that retained only the encrypted recaller.
            $restored = $this->call('POST', '/test-return', [], [$recaller => $value]);
            $restored->assertOk()->assertContent($id.':1');
            self::assertTrue($restored->headers->hasCacheControlDirective('no-store'));
            $marker = $restored->getCookie(SiteGroundCache::BYPASS, false);
            self::assertSame('1', $marker->getValue());
            self::assertGreaterThan(time() + 399 * 86400, $marker->getExpiresTime());
        }
        self::assertNotSame($sessions[0], $sessions[1]);
    }

    public function test_a_warm_lookup_before_php_cannot_be_secured_by_a_response_cookie(): void
    {
        // Model only the confirmed bypass and credential behavior on the same URL.
        $path = '/en-us/top-rated';
        $lookup = static function (Request $request, array $cache, int $now) {
            if ($request->cookies->get(SiteGroundCache::BYPASS) === '1') return null;
            $entry = $cache[$request->getPathInfo()] ?? null;
            return $entry && $now < $entry['until'] ? $entry['body'] : null;
        };
        $warm = [$path => ['body' => 'guest-v1', 'until' => 300]];
        foreach (['user-a', 'user-b', 'guest-session', 'remember-only', 'authorization'] as $identity) {
            $request = Request::create('https://localio.com'.$path, 'GET', [], [], [], ['HTTP_ACCEPT' => '*/*']);
            if ($identity === 'authorization') {
                $request->headers->set('Authorization', 'Bearer test');
            } else {
                $request->cookies->set($identity === 'remember-only' ? 'remember_web_test' : 'laravel_session', $identity);
            }
            self::assertFalse(PublicPageCachePolicy::anonymousHtmlRequest($request, $path, true));
            self::assertSame('guest-v1', $lookup($request, $warm, 299));
            self::assertNull($lookup($request, [], 299));
            $request->cookies->set(SiteGroundCache::BYPASS, '1');
            self::assertNull($lookup($request, $warm, 299));
        }
        $guest = Request::create('https://localio.com'.$path);
        self::assertNull($lookup(Request::create('https://localio.com/de-de/top-rated'), $warm, 1));
        // An edge purge after an update cannot remove the origin's previous version.
        self::assertSame('guest-v1', $lookup($guest, $warm, 299));
        self::assertNull($lookup($guest, $warm, 300));
        $warm[$path] = ['body' => 'guest-v2', 'until' => 600];
        self::assertSame('guest-v2', $lookup($guest, $warm, 301));
    }
}
