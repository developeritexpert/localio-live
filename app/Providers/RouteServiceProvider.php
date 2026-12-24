<?php

namespace App\Providers;

use App\Http\Controllers\PublicCacheProbeController;
use App\Services\PublicPageCachePolicy;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';
    public const ADMIN = '/admin-dashboard';


    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        if (config('public_pages.disclosure') === true || \App\Services\PublicEdgePages::inventory()) {
            // Keep Laravel's middleware priority and cache resolver for session locks.
            $this->app->singleton(\Illuminate\Session\Middleware\StartSession::class,
                static fn ($app) => new \App\Http\Middleware\DisclosureSession(
                    $app->make(\Illuminate\Session\SessionManager::class),
                    static fn () => $app->make(\Illuminate\Contracts\Cache\Factory::class)
                ));
            $this->app['events']->listen(RequestHandled::class, [PublicPageCachePolicy::class, 'finalizeDisclosure']);
        }

        if (\App\Services\PublicEdgePages::inventory()) {
            $purge = new \App\Services\PublicEdgePurge();
            $this->app['events']->listen(\Illuminate\Database\Events\QueryExecuted::class, fn ($event) => $purge->observe($event));
            $this->app['events']->listen([
                \Illuminate\Database\Events\TransactionCommitted::class,
                \Illuminate\Database\Events\TransactionRolledBack::class,
            ], fn ($event) => $purge->boundary($event));
            $this->app->terminating(fn () => $purge->flush());
        }

        if (config('public_pages.disclosure') === true) {
            foreach (['saved', 'deleted'] as $event) {
                \App\Models\PolicyTranslation::$event(static function ($document) {
                    if (in_array('affiliate-disclosure', [$document->key, $document->getOriginal('key')], true)) {
                        $document->getConnection()->afterCommit([PublicPageCachePolicy::class, 'purgeDisclosure']);
                    }
                });
            }
        }

        if (config('public_pages.diagnostics') === true) {
            $this->app['events']->listen(RequestHandled::class, static function (RequestHandled $event) {
                if ($event->request->getPathInfo() === PublicPageCachePolicy::PILOT && random_int(1, 100) === 1) {
                    logger()->info('Public page pilot', [
                        'candidate' => PublicPageCachePolicy::candidateLocale($event->request) !== null,
                        'blockers' => PublicPageCachePolicy::blockers($event->response),
                    ]);
                }
            });
        }

        $this->routes(function () {
            // This synthetic endpoint alone runs outside the web group.
            if ($path = PublicCacheProbeController::path()) {
                Route::get($path, PublicCacheProbeController::class)->name('public-cache-probe');
            }

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
