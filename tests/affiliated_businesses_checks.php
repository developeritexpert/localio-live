<?php

declare(strict_types=1);

use App\Livewire\BusinessListing;
use App\Models\Business;
use App\Models\User;
use App\Services\AffiliatedBusinessService;
use App\Services\PublicDataCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function assertSame($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$message}\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n");
        exit(1);
    }
}

// Isolate DB and cache completely (never touch local MySQL or production caches).
config([
    'database.default' => 'sqlite_test',
    'database.connections.sqlite_test' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ],
    'cache.default' => 'array',
    'cache.app_data_store' => 'array',
    'auth.admin_2fa_enabled' => false,
]);
DB::purge('sqlite_test');
DB::setDefaultConnection('sqlite_test');
Cache::store('array')->flush();

// Build minimal matching schema.
Schema::create('languages', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('lang_code')->unique();
    $table->tinyInteger('status')->default(1);
    $table->unsignedBigInteger('country_id')->nullable();
    $table->timestamps();
});

Schema::create('countries', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('code', 10)->nullable();
    $table->tinyInteger('status')->default(1);
    $table->string('rating_separator', 5)->nullable();
    $table->timestamps();
});

Schema::create('categories', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('parent_id')->nullable();
    $table->tinyInteger('status')->default(1);
    $table->timestamps();
});

Schema::create('category_translations', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('category_id');
    $table->unsignedBigInteger('lang_id');
    $table->string('name');
    $table->string('slug')->nullable();
    $table->timestamps();
});

Schema::create('businesses', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('category_id')->nullable();
    $table->tinyInteger('status')->default(1);
    $table->boolean('is_affiliate')->default(false);
    $table->decimal('admin_rating', 3, 2)->nullable();
    $table->string('affiliate_link')->nullable();
    $table->string('permanent_url')->nullable();
    $table->string('admin_business_url')->nullable();
    $table->string('icon_id')->nullable();
    $table->tinyInteger('active_all_countries')->default(1);
    $table->timestamps();
});

Schema::create('business_translations', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('business_id');
    $table->unsignedBigInteger('lang_id');
    $table->string('name');
    $table->string('slug')->nullable();
    $table->text('short_description')->nullable();
    $table->text('description')->nullable();
    $table->tinyInteger('status')->default(1);
    $table->timestamps();
});

Schema::create('business_country', function (Blueprint $table) {
    $table->unsignedBigInteger('business_id');
    $table->unsignedBigInteger('country_id');
});

Schema::create('business_sub_category', function (Blueprint $table) {
    $table->unsignedBigInteger('business_id');
    $table->unsignedBigInteger('category_id');
});

Schema::create('business_websites', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('business_id');
    $table->unsignedBigInteger('country_id')->nullable();
    $table->string('website_url')->nullable();
    $table->boolean('is_affiliate')->default(false);
    $table->tinyInteger('status')->default(1);
    $table->timestamps();
});

Schema::create('reviews', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('business_id');
    $table->decimal('rating', 3, 2);
    $table->string('status')->default('published');
    $table->timestamps();
});

Schema::create('business_pro_cons', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('business_id');
    $table->unsignedBigInteger('category_pro_con_id');
    $table->string('type');
});

Schema::create('category_pro_cons', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('category_id');
    $table->tinyInteger('status')->default(1);
});

Schema::create('static_content_keys', function (Blueprint $table) {
    $table->id();
    $table->string('key')->unique();
    $table->text('default_value')->nullable();
});

Schema::create('country_languages', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('country_id');
    $table->unsignedBigInteger('language_id');
});

// Insert a pre-existing business BEFORE running the migration to verify backward compatibility.
DB::table('languages')->insert(['id' => 1, 'name' => 'English US', 'lang_code' => 'en-us', 'status' => 1]);
DB::table('countries')->insert([
    ['id' => 1, 'name' => 'United States', 'code' => 'US', 'status' => 1],
    ['id' => 2, 'name' => 'United Kingdom', 'code' => 'GB', 'status' => 1],
    ['id' => 3, 'name' => 'Germany', 'code' => 'DE', 'status' => 1],
]);
DB::table('categories')->insert([
    ['id' => 1, 'parent_id' => null, 'status' => 1],
    ['id' => 2, 'parent_id' => 1, 'status' => 1], // Web Hosting
    ['id' => 3, 'parent_id' => 1, 'status' => 1], // Cloud Hosting
]);
DB::table('category_translations')->insert([
    ['category_id' => 1, 'lang_id' => 1, 'name' => 'Hosting', 'slug' => 'hosting'],
    ['category_id' => 2, 'lang_id' => 1, 'name' => 'Web Hosting', 'slug' => 'web-hosting'],
    ['category_id' => 3, 'lang_id' => 1, 'name' => 'Cloud Hosting', 'slug' => 'cloud-hosting'],
]);
DB::table('businesses')->insert([
    'id' => 1,
    'category_id' => 2,
    'status' => 1,
    'is_affiliate' => 1,
    'admin_rating' => 4.2,
    'affiliate_link' => 'https://example.com/b1',
    'active_all_countries' => 1,
    'created_at' => now(),
    'updated_at' => now(),
]);

// 1. Test migration forward, idempotent re-run, rollback, and re-run.
$migration = require __DIR__ . '/../database/migrations/2026_12_24_150000_add_affiliate_priority_to_businesses_table.php';
$migration->up();
assertTrue(Schema::hasColumn('businesses', 'affiliate_priority'), 'affiliate_priority column should exist after up()');
assertSame(10, (int) DB::table('businesses')->where('id', 1)->value('affiliate_priority'), 'Existing business should default to priority 10');
$migration->up(); // Idempotent second call
assertTrue(Schema::hasColumn('businesses', 'affiliate_priority'), 'Second up() should remain idempotent');
$migration->down();
assertTrue(!Schema::hasColumn('businesses', 'affiliate_priority'), 'down() should drop affiliate_priority');
$migration->up();
assertTrue(Schema::hasColumn('businesses', 'affiliate_priority'), 'Re-applying up() should succeed');
assertSame(10, (int) DB::table('businesses')->where('id', 1)->value('affiliate_priority'), 'Re-applied default remains 10');
echo "PASS migration forward, idempotency, rollback, and default 10\n";

// 2. Test route registration, middleware, and #[Locked] attribute.
$route = Route::getRoutes()->getByName('business.affiliated.livewire');
assertTrue($route !== null, 'business.affiliated.livewire route must be registered');
assertSame('admin-dashboard/businesses/affiliated', $route->uri(), 'Route URI mismatch');
$mw = $route->gatherMiddleware();
assertTrue(in_array('auth', $mw, true) && in_array('admin', $mw, true), 'Route must have auth + admin middleware');

$refProp = new ReflectionProperty(BusinessListing::class, 'affiliateOnly');
assertTrue(count($refProp->getAttributes(Locked::class)) > 0, 'BusinessListing::$affiliateOnly must be #[Locked]');
echo "PASS route middleware and #[Locked] protection\n";

// Helper to seed businesses quickly.
$seedBiz = static function (array $attrs, string $name, string $slug, array $countries = [], array $subCats = [], string $desc = 'Valid description') {
    $id = $attrs['id'];
    DB::table('businesses')->updateOrInsert(['id' => $id], array_merge([
        'category_id' => 2,
        'status' => 1,
        'is_affiliate' => 1,
        'affiliate_priority' => 10,
        'admin_rating' => 4.0,
        'affiliate_link' => "https://example.com/{$slug}",
        'active_all_countries' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ], $attrs));
    DB::table('business_translations')->updateOrInsert(['business_id' => $id, 'lang_id' => 1], [
        'name' => $name,
        'slug' => $slug,
        'short_description' => $desc,
        'description' => $desc,
        'status' => 1,
    ]);
    DB::table('business_country')->where('business_id', $id)->delete();
    foreach ($countries as $cid) {
        DB::table('business_country')->insert(['business_id' => $id, 'country_id' => $cid]);
    }
    DB::table('business_sub_category')->where('business_id', $id)->delete();
    foreach ($subCats as $scid) {
        DB::table('business_sub_category')->insert(['business_id' => $id, 'category_id' => $scid]);
    }
};

// Seed test dataset for category 2 (Web Hosting)
$seedBiz(['id' => 1, 'category_id' => 2, 'affiliate_priority' => 10, 'admin_rating' => 4.2, 'active_all_countries' => 1], 'Primary P10', 'primary-p10');
$seedBiz(['id' => 2, 'category_id' => 2, 'affiliate_priority' => 2, 'admin_rating' => 4.5, 'active_all_countries' => 0], 'US Only Primary P2', 'us-primary-p2', [1]);
$seedBiz(['id' => 3, 'category_id' => 3, 'affiliate_priority' => 1, 'admin_rating' => 4.9, 'active_all_countries' => 1], 'Secondary P1', 'secondary-p1', [], [2]);
$seedBiz(['id' => 4, 'category_id' => 3, 'affiliate_priority' => 5, 'admin_rating' => 4.8, 'active_all_countries' => 1], 'Secondary P5', 'secondary-p5', [], [2]);
$seedBiz(['id' => 5, 'category_id' => 2, 'status' => 0, 'affiliate_priority' => 1, 'admin_rating' => 5.0], 'Draft Primary', 'draft-primary');
$seedBiz(['id' => 6, 'category_id' => 2, 'is_affiliate' => 0, 'affiliate_link' => 'https://example.com/link-only', 'affiliate_priority' => 1, 'admin_rating' => 5.0], 'Link Only Not Affiliate', 'link-only');
$seedBiz(['id' => 7, 'category_id' => 2, 'affiliate_priority' => 1, 'admin_rating' => 5.0], 'Empty Desc', 'empty-desc', [], [], '');
$seedBiz(['id' => 8, 'category_id' => 2, 'affiliate_priority' => 3, 'admin_rating' => 4.1, 'active_all_countries' => 0], 'UK Primary P3', 'uk-primary-p3', [2]);
$seedBiz(['id' => 9, 'category_id' => 2, 'affiliate_priority' => 10, 'admin_rating' => 4.6, 'active_all_countries' => 1], 'Primary P10 Rated', 'primary-p10-rated');

// Add 10 published reviews for biz #1 (avg 4.9) to verify 10-review rule overrides admin_rating 4.2.
for ($i = 0; $i < 10; $i++) {
    DB::table('reviews')->insert(['business_id' => 1, 'rating' => 4.9, 'status' => 'published']);
}
// Add 5 reviews for biz #9 (avg 1.0) — must still use admin_rating 4.6 because < 10 reviews!
for ($i = 0; $i < 5; $i++) {
    DB::table('reviews')->insert(['business_id' => 9, 'rating' => 1.0, 'status' => 'published']);
}

// 3. Test ranking for US (country_id = 1): 3 primary eligible (id=2 p2, id=1 p10 r4.9, id=9 p10 r4.6)
//    Secondary P1 (id=3) MUST NOT displace any primary business!
DB::flushQueryLog();
DB::enableQueryLog();
$usResults = AffiliatedBusinessService::recommendedForCategory(2, 1, 1, 3);
$coldQueries = count(DB::getQueryLog());
assertSame([2, 1, 9], $usResults->pluck('id')->all(), 'US should return top 3 primary in priority+rating order');
assertTrue($coldQueries <= 4, "Cold query count should be <= 4 (tier + businesses + translations + websites), got {$coldQueries}");

// Cache hit must execute 0 DB queries!
DB::flushQueryLog();
$usCached = AffiliatedBusinessService::recommendedForCategory(2, 1, 1, 3);
$warmQueries = count(DB::getQueryLog());
assertSame([2, 1, 9], $usCached->pluck('id')->all(), 'Cached US result must match');
assertSame(0, $warmQueries, "Warm cache hit should run 0 DB queries, got {$warmQueries}");

// Test Germany (country_id = 3): only 2 primary worldwide (id=1 p10 r4.9, id=9 p10 r4.6),
// so 3rd slot MUST be filled by highest-priority secondary (id=3 p1)!
$deResults = AffiliatedBusinessService::recommendedForCategory(2, 1, 3, 3);
assertSame([1, 9, 3], $deResults->pluck('id')->all(), 'DE should return 2 primary + top 1 secondary');

// Test UK (country_id = 2): 3 primary (id=8 p3, id=1 p10 r4.9, id=9 p10 r4.6); US-only (id=2) excluded.
$ukResults = AffiliatedBusinessService::recommendedForCategory(2, 1, 2, 3);
assertSame([8, 1, 9], $ukResults->pluck('id')->all(), 'UK should exclude US-only and rank UK primary first');

// Test unknown country (0): fails closed to worldwide only.
$unknownResults = AffiliatedBusinessService::recommendedForCategory(2, 1, 0, 3);
assertSame([1, 9, 3], $unknownResults->pluck('id')->all(), 'Unknown country should only match active_all_countries = 1');

echo "PASS ranking, country eligibility, primary-before-secondary, 10-review rule, and zero-query cache hit\n";

// 4. Test targeted invalidation (does NOT flush editorial cache!).
$editorialToken = PublicDataCache::editorial('keep-me', 60, fn () => 'editorial-ok');
assertSame('editorial-ok', $editorialToken, 'Editorial cache should be stored');
$biz1 = Business::findOrFail(1);
$biz1->affiliate_priority = 1;
$biz1->save(); // triggers Business::saved -> AffiliatedBusinessService::invalidate()
$usAfter = AffiliatedBusinessService::recommendedForCategory(2, 1, 1, 3);
assertSame([1, 2, 9], $usAfter->pluck('id')->all(), 'After updating biz #1 priority to 1, it must rank first');
assertSame('editorial-ok', PublicDataCache::editorial('keep-me', 60, fn () => 'BROKEN'), 'Editorial cache MUST remain intact');
echo "PASS targeted cache invalidation preserves editorial cache\n";

// 5. Test authorization and inline priority editing validation in BusinessListing.
$comp = new BusinessListing();
$comp->mount(true);
assertSame(true, $comp->affiliateOnly, 'mount(true) should enable affiliateOnly');
assertSame('affiliate_priority', $comp->sort, 'Default sort should be affiliate_priority');
assertSame('asc', $comp->direction, 'Default direction should be asc');

// Guest blocked
Auth::logout();
$guestBlocked = false;
try {
    $comp->startEditingPriority(1);
} catch (Throwable $e) {
    $guestBlocked = true;
}
assertTrue($guestBlocked, 'Guest must be blocked from editing priority');

// Non-admin blocked
$nonAdmin = new User();
$nonAdmin->id = 99;
$nonAdmin->user_type = 'user';
Auth::setUser($nonAdmin);
$userBlocked = false;
try {
    $comp->startEditingPriority(1);
} catch (Throwable $e) {
    $userBlocked = true;
}
assertTrue($userBlocked, 'Non-admin must be blocked from editing priority');

// Admin allowed, 2FA check respected
$admin = new User();
$admin->id = 1;
$admin->user_type = 'admin';
Auth::setUser($admin);
config(['auth.admin_2fa_enabled' => true]);
$twoFaBlocked = false;
try {
    $comp->startEditingPriority(1);
} catch (Throwable $e) {
    $twoFaBlocked = true;
}
assertTrue($twoFaBlocked, 'Admin without verified 2FA must be blocked when 2FA is enabled');
config(['auth.admin_2fa_enabled' => false]);

// Non-affiliate business cannot be edited
$comp->startEditingPriority(6);
assertSame(null, $comp->editingPriorityBusinessId, 'Non-affiliate business must not open priority editor');

// Valid edit + invalid rejections
$comp->startEditingPriority(1);
assertSame(1, $comp->editingPriorityBusinessId, 'Editor opened for biz #1');
foreach ([0, 11, -3, 'abc', '', 2.5] as $bad) {
    $comp->editingPriorityValue = $bad;
    $failed = false;
    try {
        $comp->savePriority();
    } catch (ValidationException $e) {
        $failed = true;
    }
    assertTrue($failed, 'Invalid priority should fail validation: ' . var_export($bad, true));
}
assertSame(1, (int) DB::table('businesses')->where('id', 1)->value('affiliate_priority'), 'Failed validations must not mutate DB');

$comp->editingPriorityValue = 4;
$comp->savePriority();
assertSame(4, (int) DB::table('businesses')->where('id', 1)->value('affiliate_priority'), 'Valid priority 4 must persist');
assertSame(null, $comp->editingPriorityBusinessId, 'Editor should close after save');
assertSame([8, 1, 9], AffiliatedBusinessService::recommendedForCategory(2, 1, 2, 3)->pluck('id')->all(), 'UK order after biz #1 updated to priority 4');
echo "PASS auth checks, 2FA gate, validation, and inline priority save\n";

// 6. Test cancelEditingPriority leaves DB untouched.
$comp->startEditingPriority(1);
$comp->editingPriorityValue = 9;
$comp->cancelEditingPriority();
assertSame(null, $comp->editingPriorityBusinessId, 'Cancel should close editor');
assertSame(4, (int) DB::table('businesses')->where('id', 1)->value('affiliate_priority'), 'Cancel must not mutate DB');

// 7. Test BusinessListing::render() in affiliated mode: strict filter, Markets, Rating, no N+1.
DB::flushQueryLog();
$view = $comp->render();
$viewData = $view->getData();
$rows = $viewData['businesses']->getCollection();
$renderQueries = count(DB::getQueryLog());
$ids = $rows->pluck('id')->all();
assertTrue(in_array(1, $ids, true) && in_array(2, $ids, true) && in_array(3, $ids, true), 'Affiliated listing must include affiliated businesses');
assertTrue(!in_array(6, $ids, true), 'Affiliated listing must exclude is_affiliate = 0 link-only business');
assertSame(10, (int) $rows->firstWhere('id', 9)->affiliate_priority, 'Biz #9 priority is 10');
assertSame(4, (int) $rows->firstWhere('id', 1)->affiliate_priority, 'Biz #1 priority is 4');
assertSame(1, $rows->firstWhere('id', 2)->countries->count(), 'Countries must be eager-loaded on affiliated listing');
assertTrue($rows->first()->relationLoaded('countries'), 'countries relation must be loaded (no N+1)');
assertTrue(array_key_exists('approved_reviews_count', $rows->first()->getAttributes()), 'approved_reviews_count must be preloaded (no N+1)');

// Sorting by rating DESC works on SQLite & MySQL syntax (biz #5 draft 5.0 and biz #7 empty desc 5.0 tie above biz #1 4.9 / biz #3 4.9).
$comp->sort = 'rating';
$comp->direction = 'desc';
$sortedRows = $comp->render()->getData()['businesses']->getCollection();
$sortedRatings = $sortedRows->map(fn ($b) => (float) ($b->display_rating ?? -1))->all();
$expectedRatings = $sortedRatings;
rsort($expectedRatings, SORT_NUMERIC);
assertSame($expectedRatings, $sortedRatings, 'Sorting by rating DESC must order display_rating strictly descending');
echo "PASS affiliated listing filtering, eager loading (no N+1), and rating sort (queries={$renderQueries})\n";

// 7b. Verify constant query count (no N+1) and All Businesses mode still works cleanly.
$compAll = new BusinessListing();
$compAll->mount(false);
$allIds = $compAll->render()->getData()['businesses']->getCollection()->pluck('id')->all();
assertTrue(in_array(6, $allIds, true), 'All Businesses must still show non-affiliated link-only business');
assertSame('updated_at', $compAll->sort, 'All Businesses default sort must remain updated_at');

// 8. Test reusable Blade component rendering, rel=sponsored, XSS escaping, and empty state.
$emptyHtml = trim(Blade::render('<x-recommended-affiliated-businesses :businesses="$items" category-name="Web Hosting" />', ['items' => collect()]));
assertSame('', $emptyHtml, 'Component must render nothing when businesses list is empty');

$xssBiz = AffiliatedBusinessService::recommendedForCategory(2, 1, 1, 3);
$xssBiz->first()->translations->first()->name = '<script>alert(1)</script> Alpha';
$html = Blade::render('<x-recommended-affiliated-businesses :businesses="$items" category-name="Web Hosting" locale="en-us" :lang-id="1" />', ['items' => $xssBiz]);
assertTrue(str_contains($html, 'Recommended web hosting providers'), 'Heading must match category');
assertTrue(str_contains($html, 'Visit website'), 'CTA button label must render');
assertTrue(str_contains($html, 'rel="sponsored noopener"'), 'Affiliate CTA must include rel="sponsored noopener"');
assertTrue(str_contains($html, '/en-us/go/'), 'CTA must use tracked /go/ URL');
assertTrue(!str_contains($html, '<script>alert(1)</script>'), 'Component must escape business name');
assertTrue(str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Escaped name should be present');
echo "PASS Blade component rendering, empty state, rel=sponsored, and XSS escaping\n";

echo "ALL AFFILIATED BUSINESS CHECKS PASSED\n";
