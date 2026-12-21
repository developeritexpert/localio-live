<?php

// Run with PHP CLI against a local Localio database copy. Each request gets
// its own Laravel instance and all database changes are rolled back.
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit;
}

$cases = ['fallback', 'translated', 'draft', 'unpublished-translation', 'draft-local',
    'draft-same-slug', 'draft-meta', 'translated-alias', 'missing'];
$pages = ['faqs' => 'en-sc', 'reviews' => 'en-bh'];
if ($argc === 1) {
    foreach ($pages as $page => $locale) {
        foreach ($cases as $case) {
            passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__)." $page $case", $code);
            if ($code !== 0) {
                exit($code);
            }
        }
    }
    exit;
}

[, $page, $case] = $argv;
if (!isset($pages[$page]) || !in_array($case, $cases, true)) {
    exit(1);
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://localhost/'));
$kernel->bootstrap();
$mysql = config('database.connections.mysql');
if (!$app->environment('local', 'testing') || config('database.default') !== 'mysql'
    || $mysql['host'] !== '127.0.0.1' || !empty($mysql['url']) || !empty($mysql['write']) || !empty($mysql['read'])) {
    throw new RuntimeException('Requires a loopback local/test MySQL database.');
}

config(['session.driver' => 'array', 'cache.default' => 'array', 'cache.content_memcached' => false,
    'app.debug' => false, 'logging.default' => 'null']);
DB::beginTransaction();
try {
    // AppServiceProvider skips these shared variables in CLI mode.
    $languages = App\Models\Language::where('status', 1)->get();
    $app->instance('languages', $languages);
    view()->share('languages', $languages);
    view()->share('footer_countries', App\Models\Country::where('status', 1)->with('language')->get());
    $locale = $pages[$page];
    $lang = $languages->firstWhere('lang_code', $locale);
    $fallbackId = pageLanguageId(config('app.fallback_locale'));
    if (!$lang || !$fallbackId || $lang->id == $fallbackId) {
        throw new RuntimeException("Missing secondary locale $locale");
    }

    $slug = 'phase-one-'.bin2hex(random_bytes(6));
    $name = 'Fallback profile';
    if ($case !== 'missing') {
        $id = DB::table('businesses')->insertGetId([
            'created_by' => DB::table('users')->value('id'),
            'category_id' => DB::table('categories')->where('status', 1)->value('id'),
            'active_all_countries' => 1,
            'status' => $case === 'draft' ? 0 : 1,
        ]);
        $base = ['business_id' => $id, 'name' => $name, 'slug' => $slug, 'lang_id' => $fallbackId,
            'description' => 'Public overview', 'status' => $case === 'unpublished-translation' ? 0 : 1];
        DB::table('business_translations')->insert($base);
        if (in_array($case, ['translated', 'translated-alias', 'draft-local', 'draft-same-slug', 'draft-meta'], true)) {
            $draft = str_starts_with($case, 'draft-');
            $localSlug = $case === 'draft-same-slug' ? $slug : $slug.'-local';
            DB::table('business_translations')->insert(array_replace($base, [
                'status' => $draft ? 0 : 1,
                'lang_id' => $lang->id,
                'name' => $draft ? 'Hidden translation' : 'Localized profile',
                'slug' => $localSlug,
                $page.'_meta_title' => $draft ? 'Hidden title' : 'Localized title',
                $page.'_meta_description' => $draft ? 'Hidden description' : 'Localized description',
            ]));
            if (!$draft) {
                $name = 'Localized profile';
            }
            if (!in_array($case, ['draft-meta', 'translated-alias'], true)) {
                $slug = $localSlug;
            }
        }
    }

    $url = "http://localhost/$locale/$slug";
    $profile = $case === 'translated-alias' ? "http://localhost/$locale/$localSlug" : $url;
    $response = $kernel->handle(Request::create("$url/$page"));
    $expected = in_array($case, ['fallback', 'translated', 'translated-alias', 'draft-meta'], true) ? 200 : 404;
    $html = $response->getContent();
    if ($response->getStatusCode() !== $expected) {
        throw new RuntimeException("$page $case expected $expected, received ".$response->getStatusCode());
    }
    foreach (['Hidden translation', 'Hidden title', 'Hidden description'] as $private) {
        if (str_contains($html, $private)) {
            throw new RuntimeException("$page $case exposed $private");
        }
    }
    if ($expected === 200) {
        $fragments = ["$name profile", 'rel="canonical" href="'.$url.'/'.$page.'"'];
        if (str_starts_with($case, 'translated')) {
            $fragments[] = 'Localized title';
            $fragments[] = 'Localized description';
        }
        // Both the breadcrumb and the More About link must use the selected slug.
        if (substr_count($html, 'href="'.$profile.'"') < 2) {
            throw new RuntimeException("$page $case missing profile links");
        }
        foreach ($fragments as $fragment) {
            if (!str_contains($html, $fragment)) {
                throw new RuntimeException("$page $case missing $fragment");
            }
        }
    } elseif (str_contains($html, $name)) {
        throw new RuntimeException("$page $case exposed unpublished content");
    }
    echo "$page $case passed ($expected)\n";
} finally {
    DB::rollBack();
}
