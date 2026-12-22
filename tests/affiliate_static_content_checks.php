<?php

// Run directly. --memcached requires a disposable daemon on 127.0.0.1:11349.
use App\Http\Controllers\Admin\SitePagesController;
use App\Http\Controllers\Admin\TranslationsController;
use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$native = in_array('--memcached', $argv, true);
$path = sys_get_temp_dir().'/localio-editorial-'.bin2hex(random_bytes(12));
mkdir($path, 0700);
register_shutdown_function(fn () => (new Illuminate\Filesystem\Filesystem())->deleteDirectory($path));
config([
    'database.default' => 'isolated',
    'database.connections.isolated' => ['driver' => 'sqlite', 'database' => ':memory:'],
    'session.driver' => 'array',
    'cache.default' => 'file',
    'cache.stores.file' => ['driver' => 'file', 'path' => $path, 'lock_path' => $path],
    'cache.prefix' => basename($path),
    'cache.stores.memcached.persistent_id' => null,
    'cache.stores.memcached.sasl' => [null, null],
    'cache.stores.memcached.servers' => [['host'=>'127.0.0.1', 'port'=>11349, 'weight'=>100]],
]);
if (!$native) {
    config(['cache.stores.memcached' => ['driver'=>'array', 'serialize'=>true]]);
}
cache()->forgetDriver(['file', 'memcached']);

function checkEditorial(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$db = DB::connection();
$db->getPdo()->exec(<<<'SQL'
CREATE TABLE businesses (id INTEGER PRIMARY KEY, is_affiliate INTEGER, affiliate_link TEXT);
CREATE TABLE business_websites (id INTEGER PRIMARY KEY, business_id INTEGER, country_id INTEGER, is_affiliate INTEGER);
INSERT INTO businesses VALUES (1,0,NULL),(2,0,NULL),(3,0,NULL),(4,0,NULL),(5,0,NULL),(6,1,NULL),(7,0,'link'),(8,0,NULL);
INSERT INTO business_websites VALUES (1,1,1,0),(2,2,1,1),(3,3,1,2),(4,4,1,NULL),(5,5,1,2),(6,5,1,1);
CREATE TABLE languages (id INTEGER PRIMARY KEY, lang_code TEXT);
INSERT INTO languages VALUES (1,'en-us'),(2,'fr-fr');
CREATE TABLE static_content_keys (id INTEGER PRIMARY KEY, key TEXT UNIQUE,
 default_value TEXT CHECK(default_value <> 'reject'), created_at TEXT, updated_at TEXT);
CREATE TABLE static_content_translations (id INTEGER PRIMARY KEY, static_content_key_id INTEGER,
 lang_id INTEGER, value TEXT CHECK(value <> 'reject'), created_at TEXT, updated_at TEXT);
SQL);

$lazy = Business::orderBy('id')->get()->pluck('is_affiliate')->all();
checkEditorial($lazy === [0,1,0,0,1,1,1,0], 'Unexpected SQL affiliate result');
$db->enableQueryLog();
$loaded = Business::with('websites')->orderBy('id')->get();
checkEditorial($loaded->pluck('is_affiliate')->all() === $lazy, 'Affiliate priority mismatch');
checkEditorial(count($db->getQueryLog()) === 2, 'Unexpected per-business affiliate queries');
$db->disableQueryLog();
echo "PASS affiliate 0, 1, 2, null, duplicate rows, direct flags, links and missing websites\n";

$read = function (int $lang, string $key) use ($app) {
    $app->instance('request', Request::create('/faq'));
    session()->put('lang_id', $lang);
    return static_text($key);
};
$faq = fn ($title, $description) => (new SitePagesController())->updateLine(
    Request::create('/faqs/update-line', 'POST', compact('title', 'description'))
)->getData()->success;
$import = fn ($value, $other = null) => (new TranslationsController())->importWebsiteJson(
    Request::create('/admin-dashboard/translations/website/import-json', 'POST', [
        'json_text' => json_encode(['target_locale'=>'fr-FR', 'strings'=>[
            ['key'=>'faq_title', 'translated_val'=>$value],
            ['key'=>'faq_description', 'translated_val'=>$other],
        ]]),
    ])
);
$generation = fn () => cache()->get('static_texts_generation');
$memory = cache()->store('memcached');
$online = config('cache.stores.memcached');
cache()->put('unrelated', 'keep', 120);

foreach (['file', 'memcached', 'fallback'] as $mode) {
    config(['cache.app_data_store' => $mode === 'file' ? 'file' : 'memcached']);
    $read(1, 'faq_title');
    $read(2, 'faq_title');
    $key = 'localio:data:v1:'.hash('sha256', 'static_texts_'.$generation().'_2');
    checkEditorial($memory->has($key) === ($mode !== 'file'), 'Unexpected memory population');
    if ($mode === 'fallback') {
        if ($native) {
            config(['cache.stores.memcached.servers.0.port'=>1]);
        } else {
            cache()->extend('offline', fn () => throw new RuntimeException('Simulated outage'));
            config(['cache.stores.memcached.driver'=>'offline']);
        }
        cache()->forgetDriver('memcached');
        $read(2, 'faq_title');
        checkEditorial(request()->attributes->has('localio.memcached.offline'), 'Expected outage');
    }

    $before = $generation();
    $db->beginTransaction();
    checkEditorial($faq("Title $mode", "Description $mode"), 'FAQ write');
    checkEditorial($generation() === $before, 'Invalidated before outer commit');
    $db->commit();
    checkEditorial($read(1, 'faq_title') === "Title $mode", 'Stale title');
    checkEditorial($read(2, 'faq_description') === "Description $mode", 'Stale localized fallback');
    $before = $generation();
    checkEditorial(!$faq('Partial', 'reject') && $generation() === $before, 'Failed FAQ invalidation');
    checkEditorial($db->table('static_content_keys')->where('key','faq_title')->value('default_value') === "Title $mode", 'Partial FAQ write');

    $db->beginTransaction();
    $import('Rolled back');
    checkEditorial($generation() === $before, 'Premature translation invalidation');
    $db->rollBack();
    checkEditorial($generation() === $before, 'Invalidation on rollback');
    $db->transaction(fn () => $import("French $mode"));
    checkEditorial($read(2, 'faq_title') === "French $mode", 'Stale translation');
    checkEditorial($read(1, 'faq_title') === "Title $mode", 'Language leak');
    $before = $generation();
    $import("French $mode");
    checkEditorial($generation() === $before, 'Unchanged translation invalidated');
    try {
        $import("Saved $mode", 'reject');
        throw new RuntimeException('Expected rejected translation');
    } catch (Illuminate\Database\QueryException $e) {
        checkEditorial($read(2, 'faq_title') === "Saved $mode", 'Stale committed import row');
    }
    if ($mode === 'fallback') {
        config(['cache.stores.memcached'=>$online]);
        cache()->forgetDriver('memcached');
        checkEditorial($read(2, 'faq_title') === "Saved $mode" && !request()->attributes->has('localio.memcached.offline'), 'Stale recovery');
    }
    checkEditorial(cache()->get('unrelated') === 'keep', 'Unrelated cache entry lost');
    echo "PASS $mode FAQ, translations, commit, rollback, partial failure and cache isolation\n";
}
