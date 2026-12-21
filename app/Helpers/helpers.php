<?php

use Illuminate\Support\Facades\Cookie;
use App\Models\{Business, Category, Language, WebSetting,  CategoryTranslation, CountryLanguage, Filter, FilterOption, FilterTranslation, FilterOptionTranslation};
use App\Services\TranslationService;
use App\Models\Country;
use App\Models\Log;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Redis;
use App\Models\StaticContentKey;
use App\Services\AssetManager;
use App\Services\PublicReferenceData;

function getCurrentLocale($type = "lang_code")
{
    if ($type == "lang_code") {
        if (Cookie::get('lang_code_v2')) {
            $langcode = Cookie::get('lang_code_v2');
        } elseif (Session::get('lang_code')) {
            $langcode = Session::get('lang_code');
        } else {
            $langcode = "en-us";
        }
        return $langcode;
    } else if ($type == "lang_id") {
        if (Cookie::get('lang_id_v2')) {
            $lang_id = Cookie::get('lang_id_v2');
        } elseif (Session::get('lang_id')) {
            $lang_id = Session::get('lang_id');
        } else {
            $lang_id = 1;
        }
        return $lang_id;
    }
}


/**
 * Get currently selected language code for Admin Content pages.
 * Priority: Session -> Redis (safe try-catch) -> Current Locale -> 'en-us'
 */
function getAdminLangCode()
{
    if (Session::has('admin_lang_code') && !empty(Session::get('admin_lang_code'))) {
        return Session::get('admin_lang_code');
    }

    try {
        if (class_exists(Redis::class)) {
            $redisCode = Redis::get('admin_lang_code');
            if (!empty($redisCode)) {
                Session::put('admin_lang_code', $redisCode);
                return $redisCode;
            }
        }
    } catch (\Throwable $e) {
        // Silently catch Redis connection/server errors
    }

    return getCurrentLocale('lang_code') ?: 'en-us';
}

/**
 * Get currently selected language ID for Admin Content pages.
 * Priority: Session -> Redis (safe try-catch) -> Language DB lookup -> Current Language ID -> 1
 */
function getAdminLangId()
{
    if (Session::has('admin_lang_id') && !empty(Session::get('admin_lang_id'))) {
        return (int) Session::get('admin_lang_id');
    }

    try {
        if (class_exists(Redis::class)) {
            $redisId = Redis::get('admin_lang_id');
            if (!empty($redisId)) {
                Session::put('admin_lang_id', (int) $redisId);
                return (int) $redisId;
            }
        }
    } catch (\Throwable $e) {
        // Silently catch Redis connection/server errors
    }

    $code = getAdminLangCode();
    $lang = Language::where('lang_code', $code)->first();
    if ($lang) {
        Session::put('admin_lang_id', (int) $lang->id);
        return (int) $lang->id;
    }

    return (int) (getCurrentLanguageID() ?: 1);
}

/**
 * Set selected language for Admin Content pages.
 * Stores in Session and safely syncs to Redis if available.
 */
function setAdminLanguage($langCode, $langId)
{
    Session::put('admin_lang_code', $langCode);
    Session::put('admin_lang_id', (int) $langId);

    try {
        if (class_exists(Redis::class)) {
            Redis::set('admin_lang_code', $langCode);
            Redis::set('admin_lang_id', (int) $langId);
        }
    } catch (\Throwable $e) {
        // Silently catch Redis connection/server errors
    }
}

// Only reuse lookups within a single page request. Never share locale data across users.
function pageLookup(string $key, Closure $resolve)
{
    if (!app()->bound('request') || !request()->isMethod('GET')) {
        return $resolve();
    }

    $attributes = request()->attributes;
    $key = 'localio.lookup.' . $key;
    if (!$attributes->has($key)) {
        $attributes->set($key, $resolve());
    }

    return $attributes->get($key);
}

function getCurrentCountry()
{
    $langId = getCurrentLanguageID();

    return pageLookup("country.$langId", function () use ($langId) {
        if (app()->bound(PublicReferenceData::class)) {
            return app(PublicReferenceData::class)->countryId($langId);
        }
        $countryId = CountryLanguage::where('language_id', $langId)->value('country_id');
        return $countryId ? Country::whereKey($countryId)->value('id') : null;
    });
}

function pageLanguage(?string $code): ?Language
{
    return app(PublicReferenceData::class)->language($code);
}

function pageLanguageId(string $code)
{
    if (app()->bound(PublicReferenceData::class)) {
        return pageLookup("language.$code", fn() => pageLanguage($code)?->id);
    }
    return pageLookup("language.$code", fn() => Language::where('lang_code', $code)->value('id'));
}

function getLanguageRole()
{
    $locale = Cookie::get('lang_code', config('app.locale'));
    $siteLanguage = pageLanguage($locale);
    if ($siteLanguage && $siteLanguage->primary !== 1) {
        return $siteLanguage->lang_code;
    } else {
        return 'global';
    }
}
function getCurrentLanguageID()
{
    try {
        $routeLocale = request()->segment(1);
        if (!empty($routeLocale) && strlen($routeLocale) >= 2 && strlen($routeLocale) <= 10) {
            $routeLang = pageLanguageId($routeLocale);
            if ($routeLang) {
                return $routeLang;
            }
        }
    } catch (\Throwable $e) {}

    if (Cookie::get('lang_code_v2')) {
        $langcode = Cookie::get('lang_code_v2');
    } elseif (Session::get('lang_code')) {
        $langcode = Session::get('lang_code');
    } else {
        $langcode = "en-us";
    }

    try {
        $siteLanguage = pageLanguageId($langcode);
        if ($siteLanguage) {
            return $siteLanguage;
        }
    } catch (\Throwable $e) {
        return 1;
    }

    return 1;
}

function getSiteFavicon($lang_id = null)
{
    try {
        if (!$lang_id) {
            $lang_id = getCurrentLanguageID();
        }

        $favicon = \App\Models\HeaderContent::where([['lang_id', $lang_id], ['type', 'file']])
            ->where('meta_key', 'favicon_icon')
            ->pluck('meta_value', 'meta_key')
            ->first();

        if (empty($favicon)) {
            $favicon = \App\Models\HeaderContent::where('meta_key', 'favicon_icon')
                ->where('type', 'file')
                ->whereNotNull('meta_value')
                ->value('meta_value');
        }

        if (empty($favicon) || !file_exists(public_path($favicon))) {
            return 'front/img/icon.svg';
        }

        return $favicon;
    } catch (\Throwable $e) {
        return 'front/img/icon.svg';
    }
}
function getCurrentSiteLanguage()
{
    $locale = Cookie::get('lang_code', config('app.locale'));
    try {
        return pageLanguage($locale);
    } catch (\Throwable $e) {
        return null;
    }
}

function formatInr($amount)
{
    // Ensure the amount is a number
    $amount = (float) $amount;

    // Remove the decimals (if any)
    $amount = floor($amount);

    // Convert the amount to a string for manipulation
    $amount = (string) $amount;

    // Get the length of the amount
    $length = strlen($amount);

    // If the length is more than 3, start formatting from the 4th digit
    if ($length > 3) {
        // Split the last 3 digits
        $lastThree = substr($amount, -3);

        // Get the remaining part
        $remaining = substr($amount, 0, $length - 3);

        // Format the remaining part by adding commas every 2 digits
        $remaining = preg_replace('/(?<=\d)(?=(\d{2})+(?!\d))/', ',', $remaining);

        // Combine the two parts
        $formattedAmount = $remaining . ',' . $lastThree;
    } else {
        $formattedAmount = $amount;
    }

    return $formattedAmount;
}


function website_translator($logoName, $lang_code)
{
    if ($logoName == "") {
        return "";
    }
    try {
        $translationService = app(TranslationService::class);
        $translatedLogoName = $translationService->translate($logoName, $lang_code);
        // dd($translatedLogoName);
        return $translatedLogoName;
    } catch (\Exception $e) {
        saveLog('Language Translation Eroor', 'helpers', $e->getMessage());
    }
}


// function website_translator($text, $lang_code)
// {
//     if (empty($text)) {
//         return "";
//     }

//     try {
//         $translationService = app(\App\Services\TranslationService::class);
//         $translated = $translationService->translate($text, $lang_code);

//         \Log::info("Text: {$text} | Lang: {$lang_code} | Translated: {$translated}");

//         return $translated;
//     } catch (\Exception $e) {
//         saveLog('Language Translation Error', 'helpers', $e->getMessage());
//         return "";
//     }
// }




function saveLog($fileName = null, $message = null, $name = null, $payload = [], $isShowAdmin = false, $sentMail = false, $status = 'active')
{
    return Log::create([
        'file_name' => $fileName,
        'message' => $message,
        'name' => $name,
        'payload' => json_encode($payload),
        'is_show_admin' => $isShowAdmin,
        'sent_mail' => $sentMail,
        'status' => $status,
    ]);
}


function getLanguages($codes = false)
{
    try {
        return app(PublicReferenceData::class)->languages();
    } catch (\Throwable $e) {
        return collect();
    }
}


function getWebSetting($key, $value = false)
{
    $cacheKey = 'web_settings';
    $webSettings = Cache::get($cacheKey);
    if (!$webSettings) {
        $webSettings = WebSetting::all()->keyBy('key');
        Cache::put($cacheKey, $webSettings, now()->addDays(7));
    }

    if ($value) {
        if (isset($webSettings[$key])) {
            return $webSettings[$key]->value;
        } else {
            return null;
        }
    }

    return $webSettings;
}

function changeUserLanguage($lang_id = 1)
{


    if (isset($languages[$lang_id])) {
    }
}
function storePrefrences($data)
{
    $sessionTimeInDays = getWebSetting('USER_SESSION_LOGOUT_TIME', true);
    if (!$sessionTimeInDays) {
        $sessionTimeInDays = 30;
    }
    $minutes = $sessionTimeInDays * 24 * 60;
    Cookie::queue('userDetails', json_encode($data), $minutes);
    Session::put('userDetails', $data);
}


function detectLocation($request, $ip = null)         //($ip = null,Request $request)
{
    if (!$ip) {
        $ip = $request->ip();
    }

    $cacheKey = 'userDetails';
    $userDetails = Session::get('userDetails');

    if ($userDetails) {
        return $userDetails;
    }

    $userDetails = [
        'lang_code' => 'en-us',
        'lang_name' => 'United States - English',
        'lang_id' => 33,
    ];

    storePrefrences($userDetails);
    return $userDetails;
}


function getUserPrefrences()
{
    $lang_code = getCurrentLocale();
    $language_id = Language::where('lang_code', $lang_code)->value('id');
    $lang_data = [
        'lang_id' => $language_id,
    ];
    Session::put('lang_data', $lang_data);
    return $lang_data;
}
function getBusinessesWithStartingPrice($businesses)
{

    $unitConversionToMonthly = [
        'day' => 30,
        'week' => 4.3,
        'month' => 1,
        'quarter' => 1 / 3,
        'year' => 1 / 12,
        'one_time' => 0, // or set to a high number to ignore
    ];

    $countryId = getCurrentCountry(); // Assuming this helper returns the current country ID

    if (is_array($businesses)) {
        $businesses = Business::whereIn('id', $businesses)
            ->with(['products' => function ($query) use ($countryId) {
                $query->with('prices')
                    ->where(function ($q) use ($countryId) {
                        $q->where('active_all_countries', 1)
                            ->orWhere(function ($subQuery) use ($countryId) {
                                $subQuery->where('active_all_countries', 0)
                                    ->whereHas('countries', function ($countryQuery) use ($countryId) {
                                        $countryQuery->where('country_id', $countryId);
                                    });
                            });
                    });
            }])
            ->get();
    } elseif ($businesses instanceof \Illuminate\Database\Eloquent\Builder) {
        $businesses = $businesses->with(['products' => function ($query) use ($countryId) {
            $query->with('prices')
                ->where(function ($q) use ($countryId) {
                    $q->where('active_all_countries', 1)
                        ->orWhere(function ($subQuery) use ($countryId) {
                            $subQuery->where('active_all_countries', 0)
                                ->whereHas('countries', function ($countryQuery) use ($countryId) {
                                    $countryQuery->where('country_id', $countryId);
                                });
                        });
                });
        }])->get();
    } elseif ($businesses instanceof Business) {
        $businesses = collect([
            $businesses->load(['products' => function ($query) use ($countryId) {
                $query->with('prices')
                    ->where(function ($q) use ($countryId) {
                        $q->where('active_all_countries', 1)
                            ->orWhere(function ($subQuery) use ($countryId) {
                                $subQuery->where('active_all_countries', 0)
                                    ->whereHas('countries', function ($countryQuery) use ($countryId) {
                                        $countryQuery->where('country_id', $countryId);
                                    });
                            });
                    });
            }])
        ]);
    } elseif ($businesses instanceof \Illuminate\Support\Collection || $businesses instanceof \Illuminate\Database\Eloquent\Collection) {
        if (method_exists($businesses, 'loadMissing')) {
            $businesses->loadMissing(['products' => function ($query) use ($countryId) {
                $query->with('prices')
                    ->where(function ($q) use ($countryId) {
                        $q->where('active_all_countries', 1)
                            ->orWhere(function ($subQuery) use ($countryId) {
                                $subQuery->where('active_all_countries', 0)
                                    ->whereHas('countries', function ($countryQuery) use ($countryId) {
                                        $countryQuery->where('country_id', $countryId);
                                    });
                            });
                    });
            }]);
        } else {
            $businesses->each(function($b) use ($countryId) {
                if ($b instanceof \App\Models\Business) {
                    $b->loadMissing(['products' => function ($query) use ($countryId) {
                        $query->with('prices')
                            ->where(function ($q) use ($countryId) {
                                $q->where('active_all_countries', 1)
                                    ->orWhere(function ($subQuery) use ($countryId) {
                                        $subQuery->where('active_all_countries', 0)
                                            ->whereHas('countries', function ($countryQuery) use ($countryId) {
                                                $countryQuery->where('country_id', $countryId);
                                            });
                                    });
                            });
                    }]);
                }
            });
        }
    } else {
        return [];
    }
    $now = now();
    $result = [];

    foreach ($businesses as $business) {
        $lowest = null;

        foreach ($business->products as $product) {
            foreach ($product->prices as $price) {
                $effectivePrice = null;
                $type = 'base';
                $currency = $price->currency;
                $timeUnit = $price->time_unit;
                $additional_info = $price->additional_info;
                if ($price->discount_price && (!$price->discount_expiration_date || $price->discount_expiration_date >= $now)) {
                    $effectivePrice = $price->discount_price;
                    $timeUnit = $price->discount_time_units ?? $price->time_unit;
                    $type = 'discount';
                } elseif ($price->renewal_price) {
                    $effectivePrice = $price->renewal_price;
                    $timeUnit = $price->renewal_time_units ?? $price->time_unit;
                    $type = 'renewal';
                } else {
                    $effectivePrice = $price->price;
                    $timeUnit = $price->time_unit;
                }

                // Normalize to monthly price
                $monthlyEquivalent = $effectivePrice * $unitConversionToMonthly[$timeUnit];

                if (is_null($lowest) || $monthlyEquivalent < $lowest['normalized_price']) {
                    $lowest = [
                        'amount' => $effectivePrice,
                        'currency' => $currency,
                        'time_unit' => $timeUnit,
                        'price_type' => $type,
                        'product_id' => $product->id,
                        'normalized_price' => $monthlyEquivalent,
                        'additional_info' => $additional_info
                    ];
                }
            }
        }

        $result[] = [
            'business' => $business,
            'starting_price' => $lowest,
        ];
    }

    return $result;
}
// The normal store owns expiry and invalidation. Memcached is an optional
// read-through layer only for public, rebuildable data.
function publicContentCache(string $key, int $seconds, Closure $load)
{
    $useMemory = app()->bound('config') && config('cache.content_memcached', false);
    $memory = null;
    if ($useMemory) {
        try {
            $memory = cache()->store('memcached');
            $value = $memory->get($key);
            if ($value !== null) {
                return $value;
            }
        } catch (\Throwable $e) {
            $memory = null;
        }
    }

    $value = cache()->remember($key, $seconds, $load);
    if ($memory !== null) {
        try {
            $memory->put($key, $value, min(60, $seconds));
        } catch (\Throwable $e) {
            // A cache outage must not fail a public page or repeat the query.
        }
    }

    return $value;
}

function invalidateStaticTexts(): void
{
    // Existing dictionaries expire naturally. A new generation also refreshes
    // languages which fall back to a changed default value.
    cache()->forget('static_texts_all');
    cache()->forget('static_texts_generation');
    if (app()->bound('request')) {
        request()->attributes->remove('localio.lookup.static_texts_generation');
    }
}

function static_text($key, $replace = [])
{
    $langId = (int) session('lang_id', 1);
    $generation = pageLookup('static_texts_generation', fn() => cache()->rememberForever(
        'static_texts_generation', fn() => bin2hex(random_bytes(12))
    ));
    $cacheKey = "static_texts_{$generation}_{$langId}";
    $all = pageLookup($cacheKey, fn() => publicContentCache($cacheKey, 21600, function () use ($langId) {
        $query = StaticContentKey::query()->select('id', 'key', 'default_value');
        if ($langId !== 1) {
            $query->with(['translations' => fn($q) => $q->where('lang_id', $langId)
                ->select('static_content_key_id', 'value')]);
        }

        $texts = [];
        foreach ($query->get() as $content) {
            $texts[$content->key] = $langId === 1
                ? $content->default_value
                : ($content->translations->first()?->value ?? $content->default_value);
        }
        return $texts;
    }));

    if (!array_key_exists($key, $all)) {
        return '';
    }
    $text = $all[$key];

    if (!empty($replace) && is_array($replace)) {
        foreach ($replace as $placeholder => $val) {
            $text = str_replace(
                ['[' . trim($placeholder, '[]:') . ']', ':' . trim($placeholder, '[]:'), '{' . trim($placeholder, '{}:') . '}', $placeholder],
                $val,
                $text
            );
        }
    }

    return $text;
}

function get_recommend_question($businessName = null)
{
    $bName = trim($businessName ?: 'this business');
    $q = static_text('do_you_recommend_question');

    if (empty($q)) {
        return "Do you recommend {$bName}?";
    }

    // If placeholder [business], :business, or {business} is used
    if (str_contains($q, '[business]') || str_contains($q, ':business') || str_contains($q, '{business}')) {
        return str_replace(['[business]', ':business', '{business}'], $bName, $q);
    }

    // If inadvertently set to legacy full question "Do you recommend this business?"
    if (rtrim(trim($q), '?') === 'Do you recommend this business') {
        return "Do you recommend {$bName}?";
    }

    // If already contains the business name
    if (str_contains($q, $bName)) {
        return rtrim(trim($q), '?') . '?';
    }

    // Standard prefix (e.g., "Do you recommend" -> "Do you recommend Business?")
    return rtrim(trim($q), '? ') . " {$bName}?";
}



function web_setting($key = null, $value = false, $type = null, $modelRef = null)
{
    $response = null;

    if ($type) {
        $query = WebSetting::where('type', $type);

        if ($modelRef) {
            $query->where('model_ref', $modelRef); // ✅ Filter by model_ref
        }

        $response = $query->pluck('value', 'key')->toArray();
        return $response;
    }


    if ($key != null && $value) {
        $setting = WebSetting::where('key', $key)->first();
        if ($setting) {
            $response = $setting->value;
        }
    } elseif ($key != null) {
        $response = WebSetting::where('key', $key)->first();
    } else {
        $response = WebSetting::pluck('value', 'key')->toArray();
    }
    return $response;
}

function dimage()
{
    $setting = \App\Models\WebSetting::where('key', 'user_default_image')->first();
    return $setting && $setting->value ? asset($setting->value) : asset('default/user.png');
}

function dashboardDefaultImage()
{
    $setting = WebSetting::where('key', 'user_dashboard_default_page_image')->first();
    return $setting && $setting->value ? asset($setting->value) : asset('default/dashboard-page.svg');
}

function media_fetch($path, $default = null)
{
    $manager = new AssetManager(); // You can pass basePath/publicUrl if needed
    return $manager->get($path, $default);
}


if (!function_exists('format_meta_text')) {
    function format_meta_text($text, $default = '')
    {
        if (empty($text)) {
            $text = $default;
        }
        if (empty($text)) {
            return '';
        }
        // Decode HTML entities if needed and strip HTML tags
        $clean = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
        $clean = trim($clean);
        $currentYear = date('Y');

        // Replace all common year placeholders and raw blade/template tags
        $placeholders = [
            '[year]',
            '{year}',
            '%%year%%',
            '%%currentyear%%',
            '[current_year]',
            '{current_year}',
            '%%current_year%%',
            '{{ now()->year }}',
            '{{now()->year}}',
            '{{ now()->format(\'Y\') }}',
            '{{ now()->format("Y") }}',
            '{{ date(\'Y\') }}',
            '{{ date("Y") }}',
            '{{date(\'Y\')}}',
            '{{date("Y")}}',
            '{{ year }}',
            '{{year}}',
            '[YEAR]',
            '{YEAR}'
        ];
        return str_ireplace($placeholders, $currentYear, $clean);
    }
}

if (!function_exists('get_rating_label')) {
    function get_rating_label($rating)
    {
        $r = floatval($rating);
        if ($r <= 0) {
            return '';
        }

        $tExcellent = floatval(static_text('rating_threshold_excellent') ?: 4.5);
        $tGreat = floatval(static_text('rating_threshold_great') ?: 4.0);
        $tGood = floatval(static_text('rating_threshold_good') ?: 3.0);
        $tSatisfactory = floatval(static_text('rating_threshold_satisfactory') ?: 2.0);
        $tPoor = floatval(static_text('rating_threshold_poor') ?: 1.0);

        if ($r >= $tExcellent) {
            return static_text('rating_label_excellent') ?: 'Excellent';
        } elseif ($r >= $tGreat) {
            return static_text('rating_label_great') ?: 'Great';
        } elseif ($r >= $tGood) {
            return static_text('rating_label_good') ?: 'Good';
        } elseif ($r >= $tSatisfactory) {
            return static_text('rating_label_satisfactory') ?: 'Satisfactory';
        } elseif ($r >= $tPoor) {
            return static_text('rating_label_poor') ?: 'Poor';
        }

        return '';
    }




    if (!function_exists('formatRating')) {
        function formatRating($rating, $decimals = 1)
        {
            if ($rating === null || $rating === '') {
                return '0';
            }

            $langId = getCurrentLanguageID();

            $separator = pageLookup("rating_separator.$langId", function () use ($langId) {
                if (app()->bound(PublicReferenceData::class)) {
                    $data = app(PublicReferenceData::class);
                    $language = $data->languages()->find($langId);
                    if ($language) {
                        return $data->country($language->country_id)?->rating_separator ?? '.';
                    }
                }
                return Language::with('country')->find($langId)?->country?->rating_separator ?? '.';
            });

            return number_format(
                (float) $rating,
                $decimals,
                $separator,
                ''
            );
        }
    }
}
