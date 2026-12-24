<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\MetaTags\MetaTagController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

function failTest(string $msg): void {
    fwrite(STDERR, "FAIL: {$msg}\n");
    exit(1);
}
function check(bool $cond, string $msg): void {
    if (!$cond) failTest($msg);
}

config([
    'database.default' => 'sqlite_meta_test',
    'database.connections.sqlite_meta_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
    'cache.default' => 'array',
    'cache.app_data_store' => 'array',
]);
DB::purge('sqlite_meta_test');
DB::setDefaultConnection('sqlite_meta_test');

Schema::create('languages', function (Blueprint $t) {
    $t->id(); $t->string('name'); $t->string('lang_code'); $t->tinyInteger('status')->default(1);
});
Schema::create('static_content_keys', function (Blueprint $t) {
    $t->id(); $t->string('key'); $t->text('default_value')->nullable();
});
Schema::create('meta_tag_rules', function (Blueprint $t) {
    $t->id(); $t->string('entity_type'); $t->unsignedBigInteger('lang_id')->default(1);
    $t->integer('title_char_limit')->default(60); $t->string('title_primary')->nullable();
    $t->string('title_secondary')->nullable(); $t->string('title_tertiary')->nullable(); $t->string('title_quaternary')->nullable();
    $t->integer('description_char_limit')->default(155); $t->text('description_primary')->nullable();
    $t->text('description_secondary')->nullable(); $t->text('description_tertiary')->nullable(); $t->text('description_quaternary')->nullable();
    $t->timestamps();
});
Schema::create('categories', function (Blueprint $t) {
    $t->id(); $t->unsignedBigInteger('parent_id')->nullable(); $t->timestamps();
});
Schema::create('category_translations', function (Blueprint $t) {
    $t->id(); $t->unsignedBigInteger('category_id'); $t->unsignedBigInteger('lang_id'); $t->string('name');
    foreach (['category_cap','category_tc','category_lc','entity1_cap','entity1_lc','entities1_cap','entities1_lc',
              'entity1_short_cap','entity1_short_lc','entities1_short_cap','entities1_short_lc','entity2_cap','entity2_lc',
              'entities2_cap','entities2_lc','entity2_short_cap','entity2_short_lc','entities2_short_cap','entities2_short_lc',
              'meta_title','meta_description','faq_meta_title','faq_meta_description','discussions_meta_title','discussions_meta_description'] as $c) {
        $t->text($c)->nullable();
    }
    $t->timestamps();
});
Schema::create('businesses', function (Blueprint $t) {
    $t->id(); $t->unsignedBigInteger('category_id')->nullable(); $t->string('meta_title')->nullable(); $t->text('meta_description')->nullable(); $t->timestamps();
});
Schema::create('business_translations', function (Blueprint $t) {
    $t->id(); $t->unsignedBigInteger('business_id'); $t->unsignedBigInteger('lang_id'); $t->string('name');
    foreach (['meta_title','meta_description','alternatives_meta_title','alternatives_meta_description','faqs_meta_title','faqs_meta_description',
              'comparison_meta_title','comparison_meta_description','reviews_meta_title','reviews_meta_description','discussions_meta_title','discussions_meta_description'] as $c) {
        $t->text($c)->nullable();
    }
    $t->timestamps();
});
Schema::create('features', function (Blueprint $t) {
    $t->id(); $t->unsignedBigInteger('category_id')->nullable(); $t->tinyInteger('status')->default(1); $t->timestamps();
});
Schema::create('feature_translations', function (Blueprint $t) {
    $t->id(); $t->unsignedBigInteger('feature_id'); $t->unsignedBigInteger('lang_id'); $t->string('name');
    foreach (['feature_cap','features_tc','feature_tc','feature_lc','feature_with_lc','meta_title','meta_description'] as $c) {
        $t->text($c)->nullable();
    }
    $t->timestamps();
});
Schema::create('category_feature_contents', function (Blueprint $t) {
    $t->id(); $t->unsignedBigInteger('category_id'); $t->unsignedBigInteger('feature_id'); $t->unsignedBigInteger('lang_id');
    $t->string('meta_title')->nullable(); $t->text('meta_description')->nullable(); $t->timestamps();
});

// 1. Test index migration forward, idempotency, rollback, re-apply.
$mig = require __DIR__ . '/../database/migrations/2026_12_24_160000_add_meta_tag_admin_performance_indexes.php';
$mig->up(); $mig->up(); $mig->down(); $mig->up();
echo "PASS index migration up, idempotency, down, re-apply\n";

// Seed data: 25 parent categories, 25 businesses, 25 features (with lang_id=1 only, testing non-English lang_id=2 fallback without N+1!).
DB::table('languages')->insert([
    ['id' => 1, 'name' => 'English US', 'lang_code' => 'en-us', 'status' => 1],
    ['id' => 2, 'name' => 'German', 'lang_code' => 'de-de', 'status' => 1],
]);
for ($i = 1; $i <= 25; $i++) {
    DB::table('categories')->insert(['id' => $i, 'parent_id' => null]);
    DB::table('category_translations')->insert(['category_id' => $i, 'lang_id' => 1, 'name' => $i === 19 ? 'AlphaCat' : "Cat {$i}"]);
    DB::table('businesses')->insert(['id' => $i, 'category_id' => $i]);
    DB::table('business_translations')->insert(['business_id' => $i, 'lang_id' => 1, 'name' => $i === 22 ? 'NeedleBiz' : "Biz {$i}"]);
    DB::table('features')->insert(['id' => $i, 'category_id' => $i, 'status' => 1]);
    DB::table('feature_translations')->insert(['feature_id' => $i, 'lang_id' => 1, 'name' => $i === 15 ? 'SpecialFeat' : "Feat {$i}"]);
    if ($i % 3 === 0) {
        DB::table('category_feature_contents')->insert([
            'category_id' => $i, 'feature_id' => $i, 'lang_id' => 2, 'meta_title' => "Override {$i}", 'meta_description' => "Desc {$i}",
        ]);
    }
}

$ctrl = new MetaTagController();
$assertNoCount = static function (string $label, array $log): void {
    foreach ($log as $entry) {
        $sql = strtolower($entry['query']);
        check(!str_contains($sql, 'count(*) as aggregate'), "{$label} must NOT run pagination COUNT(*) query: {$entry['query']}");
    }
};

// 2. Test all 6 business meta-tag pages (default 10, lang_id=2 fallback zero N+1, zero COUNT(*), rolling window).
$bizMethods = [
    'businesses', 'businessAlternatives', 'businessFaqs',
    'businessCompare', 'businessReviews', 'businessDiscussions',
];
foreach ($bizMethods as $method) {
    $req = Request::create('/admin', 'GET', ['lang_id' => 2]);
    $app->instance('request', $req);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $resp = $ctrl->$method($req);
    $log = DB::getQueryLog();
    $assertNoCount($method, $log);
    $data = $resp->getData();
    check($data['businesses']->count() === 10, "{$method} default page size must be 10");
    check($data['businesses']->hasMorePages(), "{$method} must indicate more pages");
    check($data['paginationWindow']['pages'] === [1, 2, 3], "{$method} window for 25 rows should be [1,2,3], got " . json_encode($data['paginationWindow']['pages']));
    check($data['paginationWindow']['has_more_beyond'] === false, "{$method} should have no trailing ellipsis for 25 rows");
    check(count($log) <= 13, "{$method} executed too many queries (possible N+1): " . count($log));
}

// Verify page 2 returns exact IDs 11..20 and page 3 hides Next with zero COUNT(*).
$p2Req = Request::create('/admin', 'GET', ['lang_id' => 2, 'page' => 2]);
$app->instance('request', $p2Req);
DB::flushQueryLog();
$p2Data = $ctrl->businesses($p2Req)->getData();
$assertNoCount('businesses page 2', DB::getQueryLog());
check($p2Data['businesses']->pluck('id')->all() === range(11, 20), 'Page 2 must return IDs 11..20');
check($p2Data['paginationWindow']['current'] === 2 && $p2Data['paginationWindow']['has_next'] === true, 'Page 2 should have next');

$p3Req = Request::create('/admin', 'GET', ['lang_id' => 2, 'page' => 3]);
$app->instance('request', $p3Req);
DB::flushQueryLog();
$p3Data = $ctrl->businesses($p3Req)->getData();
$assertNoCount('businesses page 3', DB::getQueryLog());
check($p3Data['businesses']->pluck('id')->all() === range(21, 25), 'Page 3 must return IDs 21..25');
check($p3Data['paginationWindow']['has_next'] === false, 'Page 3 must hide Next');

// Verify per_page clamp and search
$clamped = $ctrl->businesses(Request::create('/admin', 'GET', ['lang_id' => 2, 'per_page' => 9999]))->getData();
check($clamped['perPage'] === 10 && $clamped['businesses']->count() === 10, 'Invalid per_page must clamp to 10');
$searchReq = Request::create('/admin', 'GET', ['lang_id' => 2, 'search' => 'NeedleBiz']);
$app->instance('request', $searchReq);
$searched = $ctrl->businessAlternatives($searchReq)->getData()['businesses'];
check($searched->count() === 1 && $searched->first()->id === 22, 'Server-side business search must match #22');
echo "PASS all 6 business meta-tag pages (default 10, rolling window, zero COUNT, zero N+1, search, per_page clamp)\n";

// 3. Test features page (rolling window, zero COUNT, single batch CategoryFeatureContent query).
$featReq = Request::create('/admin', 'GET', ['lang_id' => 2]);
$app->instance('request', $featReq);
DB::flushQueryLog();
$featResp = $ctrl->features($featReq);
$featLog = DB::getQueryLog();
$assertNoCount('features', $featLog);
$featData = $featResp->getData();
check($featData['features']->count() === 10, 'features default page size must be 10');
check($featData['paginationWindow']['pages'] === [1, 2, 3], 'features window should be [1,2,3]');
check(count($featLog) <= 16, 'features executed too many queries (possible N+1): ' . count($featLog));
$feat3 = $featData['features']->getCollection()->firstWhere('id', 3);
check($feat3->metaData['has_custom_title'] === true && $feat3->metaData['manual_title'] === 'Override 3', 'Preloaded CategoryFeatureContent override must apply');
$featSearchReq = Request::create('/admin', 'GET', ['lang_id' => 2, 'search' => 'SpecialFeat']);
$app->instance('request', $featSearchReq);
$featSearch = $ctrl->features($featSearchReq)->getData()['features'];
check($featSearch->count() === 1 && $featSearch->first()->id === 15, 'Feature search must match #15');
echo "PASS features page (default 10, rolling window, batch override preload, zero COUNT, search)\n";

// 4. Test all 3 category meta-tag pages (default 10, rolling window, zero COUNT, zero N+1).
foreach (['categories', 'categoriesFaqs', 'categoryDiscussions'] as $method) {
    $catReq = Request::create('/admin', 'GET', ['lang_id' => 2]);
    $app->instance('request', $catReq);
    DB::flushQueryLog();
    $catResp = $ctrl->$method($catReq);
    $catLog = DB::getQueryLog();
    $assertNoCount($method, $catLog);
    check($catResp->getData()['parentCategories']->count() === 10, "{$method} default page size must be 10");
    check($catResp->getData()['paginationWindow']['pages'] === [1, 2, 3], "{$method} window should be [1,2,3]");
    check(count($catLog) <= 14, "{$method} executed too many queries (possible N+1): " . count($catLog));
}
$catSearchReq = Request::create('/admin', 'GET', ['lang_id' => 2, 'search' => 'AlphaCat']);
$app->instance('request', $catSearchReq);
$catSearch = $ctrl->categories($catSearchReq)->getData()['parentCategories'];
check($catSearch->count() === 1 && $catSearch->first()->id === 19, 'Category search must match #19');
echo "PASS all 3 category meta-tag pages (default 10, rolling window, zero COUNT, zero N+1, search)\n";

echo "ALL META TAG OPTIMIZATION CHECKS PASSED\n";
