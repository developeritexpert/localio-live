<?php

namespace App\Providers;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use App\View\Components\FaqSection;
use Illuminate\Support\Facades\Blade;
use App\Services\PublicReferenceData;
use App\Models\Language;
use App\Models\Country;
use App\Models\CountryLanguage;
use Illuminate\Database\Eloquent\Relations\Relation;


class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(\App\Services\InterestTracker::class);
        $this->app->scoped(PublicReferenceData::class);

    }

    public function boot(Request $request )
    {
        if (config('app.env') === 'production' || $this->app->environment('production')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }
        \Illuminate\Pagination\Paginator::useBootstrapFour();
        Relation::morphMap([
            'product' => \App\Models\Product::class,
            'category' => \App\Models\Category::class,
        ]);

        if (! $this->app->runningInConsole()) {
            ini_set('max_execution_time', 120);
        }
        Blade::component('faq-section', FaqSection::class);
        Schema::defaultStringLength(191);

        $invalidate = static function ($model) {
            $model->getConnection()->afterCommit(static function () {
                app(PublicReferenceData::class)->invalidate();
                if (app()->bound('request')) {
                    $attributes = request()->attributes;
                    foreach (array_keys($attributes->all()) as $key) {
                        if (preg_match('/^localio\.lookup\.(language|country|rating_separator)\./', $key)) {
                            $attributes->remove($key);
                        }
                    }
                }
                if (app()->bound('languages')) {
                    $languages = getLanguages();
                    app()->instance('languages', $languages);
                    View::share('languages', $languages);
                }
            });
        };
        foreach ([Language::class, Country::class, CountryLanguage::class] as $model) {
            $model::saved($invalidate);
            $model::deleted($invalidate);
        }

        $invalidateEditorial = static function ($model) {
            $model->getConnection()->afterCommit(static fn () => \App\Services\PublicDataCache::invalidateEditorial());
        };
        foreach ([
            \App\Models\ContentTemplate::class, \App\Models\HeaderContent::class,
            \App\Models\FooterContent::class, \App\Models\LearnMoreContent::class,
            \App\Models\TopProductContent::class, \App\Models\CategoryPageContent::class,
        ] as $model) {
            $model::saved($invalidateEditorial);
            $model::deleted($invalidateEditorial);
        }

        $invalidateAffiliated = static function ($model, bool $force = false) {
            if (!$force && !$model->wasRecentlyCreated && !$model->wasChanged(\App\Services\AffiliatedBusinessService::RANKING_ATTRIBUTES)) {
                return;
            }
            $model->getConnection()->afterCommit(
                static fn () => \App\Services\AffiliatedBusinessService::invalidate()
            );
        };
        \App\Models\Business::saved(static fn ($model) => $invalidateAffiliated($model, false));
        \App\Models\Business::deleted(static fn ($model) => $invalidateAffiliated($model, true));

        if ($this->app->runningInConsole() || $request->getPathInfo() === '/healthz') {
            return;
        }

        $languages = getLanguages();
        View::share('languages', $languages);
        app()->instance('languages', $languages);

        // API and background requests do not render a country picker.
        View::composer(['user_layout.master', 'user_dashboard_layout.master'], static function ($view) {
            try {
                $countries = app(PublicReferenceData::class)->footerCountries();
            } catch (\Throwable $e) {
                $countries = collect();
            }
            $view->with('footer_countries', $countries);
        });
    }
}
