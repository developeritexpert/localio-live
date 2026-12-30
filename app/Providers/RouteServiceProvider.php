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

        if (config('public_pages.disclosure') === true || \App\Services\PublicEdgePages::hasEnabledGroup()) {
            // Keep Laravel's middleware priority and cache resolver for session locks.
            $this->app->singleton(\Illuminate\Session\Middleware\StartSession::class,
                static fn ($app) => new \App\Http\Middleware\DisclosureSession(
                    $app->make(\Illuminate\Session\SessionManager::class),
                    static fn () => $app->make(\Illuminate\Contracts\Cache\Factory::class)
                ));
            $this->app['events']->listen(RequestHandled::class, [PublicPageCachePolicy::class, 'finalizeDisclosure']);
        }

        // Inspect final cookies after EncryptCookies, StartSession and the edge policy.
        if (config('public_pages.siteground') === true) {
            $this->app['events']->listen(RequestHandled::class, \App\Services\SiteGroundCache::class);
        }

        if (\App\Services\PublicEdgePages::hasEnabledGroup()) {
            $purge = new \App\Services\PublicEdgePurge();
            $this->app['events']->listen(\Illuminate\Database\Events\QueryExecuted::class, fn ($event) => $purge->observe($event));
            $this->app['events']->listen([
                \Illuminate\Database\Events\TransactionCommitted::class,
                \Illuminate\Database\Events\TransactionRolledBack::class,
            ], fn ($event) => $purge->boundary($event));
            $this->app->terminating(fn () => $purge->flush());

            if (config('public_pages.tag_purge') === true) {
                $this->app['events']->listen('translation.category-sections.completed', static function (array $ids) use ($purge) {
                    foreach ($ids as $id) {
                        $purge->queueModel((new \App\Models\Category())->newFromBuilder(['id' => $id]));
                    }
                });

                foreach ([
                    \App\Models\Business::class, \App\Models\BusinessTranslation::class,
                    \App\Models\Category::class, \App\Models\CategoryTranslation::class,
                    \App\Models\Feature::class, \App\Models\FeatureTransalte::class,
                    \App\Models\BusinessFaq::class, \App\Models\BusinessFaqTranslation::class,
                ] as $model) {
                    $model::deleted([$purge, 'queueModel']);
                    $model::saved(static function ($item) use ($purge) {
                        if ($item->wasRecentlyCreated
                            || (str_ends_with($item->getTable(), '_translations') && array_diff(array_keys($item->getChanges()), ['updated_at']))
                            || $item->wasChanged([
                            'status', 'slug', 'comparison_slug', 'target_category_id', 'parent_id',
                            'business_id', 'category_id', 'feature_id', 'lang_id', 'name', 'faqs', 'question', 'answer',
                        ])) $purge->queueModel($item);
                    });
                }
            }

            if (\App\Services\PublicEdgePages::isRouteBasedEnabled('business')
                || \App\Services\PublicEdgePages::isRouteBasedEnabled('alternatives')
                || \App\Services\PublicEdgePages::isRouteBasedEnabled('comparisons')
                || \App\Services\PublicEdgePages::isRouteBasedEnabled('business_faqs')
                || \App\Services\PublicEdgePages::isRouteBasedEnabled('reviews')
                || \App\Services\PublicEdgePages::isRouteBasedEnabled('discussions')) {
                foreach (['saved', 'deleted'] as $event) {
                    \App\Models\Business::$event(static fn ($model) => $purge->queueBusiness((int) $model->id));
                    \App\Models\BusinessTranslation::$event(static fn ($model) => $purge->queueBusiness(
                        (int) $model->business_id,
                        $model->getOriginal('slug'),
                        $model->slug,
                        $model->lang_id ? (int) $model->lang_id : null
                    ));
                    \App\Models\Review::$event(static function ($model) use ($purge) {
                        if ($model->business_id) $purge->queueBusiness((int) $model->business_id);
                    });
                    \App\Models\BusinessFaq::$event(static function ($model) use ($purge) {
                        if ($model->business_id) $purge->queueBusiness((int) $model->business_id);
                    });
                }
            }

            if (\App\Services\PublicEdgePages::isRouteBasedEnabled('category')
                || \App\Services\PublicEdgePages::isRouteBasedEnabled('subcategory')) {
                foreach (['saved', 'deleted'] as $event) {
                    \App\Models\Category::$event(static fn ($model) => $purge->queueCategory((int) $model->id));
                    \App\Models\CategoryTranslation::$event(static fn ($model) => $purge->queueCategory(
                        (int) $model->category_id,
                        $model->getOriginal('slug'),
                        $model->slug,
                        $model->lang_id ? (int) $model->lang_id : null
                    ));
                }
            }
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
            $storagePath = $this->app->storagePath();
            $this->app['events']->listen(RequestHandled::class, static function (RequestHandled $event) use ($storagePath) {
                try {
                    $request = $event->request;
                    if ($request->getPathInfo() !== PublicPageCachePolicy::PILOT
                        || !in_array($request->getRealMethod(), ['GET', 'HEAD'], true)
                        || !PublicPageCachePolicy::shouldLogDiagnostic($storagePath)) {
                        return;
                    }

                    $middleware = $request->attributes->get('localio.edge_diag');
                    $finalize = PublicPageCachePolicy::diagnosePilotFinal($request, $event->response);
                    $reasons = array_values(array_unique(array_merge(
                        is_array($middleware) ? ($middleware['reasons'] ?? []) : ['diagnostic_middleware_missing'],
                        $finalize['reasons']
                    )));

                    logger()->warning('Public page pilot diagnostic', [
                        'candidate' => is_array($middleware) ? ($middleware['checks']['candidate_locale_ok'] ?? false) : false,
                        'middleware_ran' => is_array($middleware),
                        'blockers' => $finalize['blockers'],
                        'reasons' => $reasons,
                        'middleware' => is_array($middleware) ? $middleware['checks'] : null,
                        'finalize' => $finalize['checks'],
                    ]);
                } catch (\Throwable) {
                    // Temporary diagnostics must never affect production responses.
                }
            });
        }

        $this->routes(function () {
            // No web session, locale redirect or API throttle. Only echo a bounded probe ID.
            Route::get('/healthz', static function (Request $request) {
                $probe = $request->query('probe');
                $body = is_string($probe) && preg_match('/\A[a-f0-9]{32}\z/', $probe)
                    ? 'ok:'.$probe : 'ok';

                return response($body, 200, [
                    'Content-Type' => 'text/plain; charset=UTF-8',
                    'Cache-Control' => 'no-store',
                    'Cloudflare-CDN-Cache-Control' => 'no-store',
                    'X-Robots-Tag' => 'noindex',
                ]);
            })->name('healthz');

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
