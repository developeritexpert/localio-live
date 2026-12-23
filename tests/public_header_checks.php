<?php

// Run with php tests/public_header_checks.php. No application database or shared cache.
use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Services\PublicHeaderData;
use App\Services\SitemapService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$path = sys_get_temp_dir().'/localio-menu-'.bin2hex(random_bytes(12));
mkdir($path, 0700);
$owner = getmypid();
register_shutdown_function(static function () use ($owner, $path) {
    if ($owner === getmypid()) {
        (new Illuminate\Filesystem\Filesystem())->deleteDirectory($path);
    }
});
config([
    'database.default' => 'isolated',
    'database.connections.isolated' => ['driver' => 'sqlite', 'database' => ':memory:'],
    'cache.default' => 'file',
    'cache.stores.file' => ['driver' => 'file', 'path' => $path, 'lock_path' => $path],
    'session.driver' => 'array',
]);
cache()->forgetDriver('file');
$app->instance(SitemapService::class, new class extends SitemapService {
    public function generateCategoriesSitemap(): array { return []; }
    public function generateCategoryBusinessSitemaps(int $categoryId): array { return []; }
    public function deleteCategoryBusinessSitemaps(int $categoryId): void {}
    public function updateIndex(): string { return ''; }
});

function checkMenu(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$db = DB::connection();
$db->statement('CREATE TABLE languages (id INTEGER PRIMARY KEY)');
$db->statement('INSERT INTO languages VALUES (1),(2)');
$db->statement('CREATE TABLE categories (id INTEGER PRIMARY KEY, parent_id INTEGER, target_category_id INTEGER, status INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)');
$db->statement('CREATE TABLE category_translations (id INTEGER PRIMARY KEY, category_id INTEGER, lang_id INTEGER, name TEXT, slug TEXT, status INTEGER DEFAULT 1, is_important INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)');
$db->statement('CREATE TABLE home_contents (meta_key TEXT, meta_value TEXT)');
$db->statement('CREATE TABLE header_contents (lang_id INTEGER, type TEXT, meta_key TEXT, meta_value TEXT)');
$db->statement('INSERT INTO categories (id,parent_id,target_category_id,status) VALUES (1,NULL,NULL,1),(2,1,3,1),(3,NULL,NULL,1),(4,1,NULL,0)');
$db->statement("INSERT INTO category_translations (category_id,lang_id,name,slug,is_important) VALUES
    (1,1,'Parent','parent',1),(1,2,'Andere','andere',1),(2,1,'Alias','own',1),
    (3,1,'Target','target',0),(4,1,'Hidden','hidden',1)");

Cache::put('other', 'keep', 600);
$en = PublicHeaderData::get(1);
$de = PublicHeaderData::get(2);
checkMenu(count($en['categories']) === 2 && count($en['sidebarCategories'][1]->subCategories) === 1, 'Visibility');
$alias = $en['sidebarCategories'][1]->subCategories[0];
checkMenu($alias->desktopTranslation->slug === 'target' && $alias->translation->slug === 'own', 'Alias URL split');
checkMenu($en['categories'][1]->targetCategory->translation->slug === 'target', 'Important alias');
checkMenu($de['categories'][0]->translation->name === 'Andere' && $de['sidebarCategories'][1]->subCategories[0]->translation === null, 'Language isolation');
checkMenu(!str_contains(serialize($en), 'App\\Models'), 'No cached models');
$db->enableQueryLog();
session(['country_id' => 99]);
$warm = PublicHeaderData::get(1);
checkMenu($db->getQueryLog() === [] && serialize($warm) === serialize($en), 'Zero warm queries and country-independent payload');
$db->disableQueryLog();
$first = PublicHeaderData::categoryUrls('en-us');
$second = PublicHeaderData::categoryUrls('en-gb');
checkMenu(str_ends_with($first('test'), '/en-us/test') && str_ends_with($second('test'), '/en-gb/test'), 'Request-local URLs');

Cache::put('layout_head_v2_1', 'old', 600);
$target = CategoryTranslation::where('category_id', 3)->firstOrFail();
$db->beginTransaction();
$target->update(['slug' => 'temporary']);
checkMenu(Cache::has('layout_head_v3_1'), 'No pre-commit invalidation');
checkMenu(PublicHeaderData::get(1)['sidebarCategories'][1]->subCategories[0]->desktopTranslation->slug === 'temporary', 'Uncached transaction read');
$db->rollBack();
checkMenu(PublicHeaderData::get(1)['sidebarCategories'][1]->subCategories[0]->desktopTranslation->slug === 'target', 'Rollback');
$db->transaction(fn () => $target->refresh()->update(['slug' => 'new-url']));
checkMenu(!Cache::has('layout_head_v2_1') && !Cache::has('layout_head_v3_1') && Cache::has('layout_head_v3_2'), 'Scoped committed invalidation');
checkMenu(PublicHeaderData::get(1)['sidebarCategories'][1]->subCategories[0]->desktopTranslation->slug === 'new-url', 'Changed target');
$target->update(['status' => 0]);
checkMenu(PublicHeaderData::get(1)['categories'][1]->targetCategory === null, 'Inactive target in important menu');
$target->delete();
checkMenu(PublicHeaderData::get(1)['sidebarCategories'][1]->subCategories[0]->desktopTranslation->slug === 'own', 'Target fallback');
$category = Category::findOrFail(2);
$category->update(['target_category_id' => 1]);
checkMenu(!Cache::has('layout_head_v3_1') && !Cache::has('layout_head_v3_2'), 'Structural changes invalidate all languages');
checkMenu(PublicHeaderData::get(1)['sidebarCategories'][1]->subCategories[0]->desktopTranslation->slug === 'parent', 'Target reassignment');
$category->update(['status' => 0]);
checkMenu(PublicHeaderData::get(1)['sidebarCategories'][1]->subCategories === [], 'Disabled child');
$category->delete();
checkMenu(!Cache::has('layout_head_v3_1'), 'Category deletion');
$child = Category::create(['parent_id' => 1, 'status' => 1]);
PublicHeaderData::get(1);
$translation = CategoryTranslation::create(['category_id' => $child->id, 'lang_id' => 1, 'name' => 'New', 'slug' => 'new', 'is_important' => 1]);
checkMenu(PublicHeaderData::get(1)['categories'][1]->translation->name === 'New', 'New translation');
$translation->update(['name' => 'Renamed', 'is_important' => 0]);
$menu = PublicHeaderData::get(1);
checkMenu(count($menu['categories']) === 1 && $menu['sidebarCategories'][1]->subCategories[0]->translation->name === 'Renamed', 'Rename and importance');
PublicHeaderData::get(2);
$translation->update(['lang_id' => 2]);
checkMenu(!Cache::has('layout_head_v3_1') && !Cache::has('layout_head_v3_2'), 'Both locales on translation move');
checkMenu(Cache::get('other') === 'keep', 'Unrelated entry preserved');

if (function_exists('pcntl_fork')) {
    DB::listen(static function ($event) use ($path) {
        if (str_contains($event->sql, 'meta_home_title') || in_array('meta_home_title', $event->bindings, true)) {
            file_put_contents($path.'/builds', 'x', FILE_APPEND | LOCK_EX);
            usleep(80000);
        }
    });
    // Expire a real file entry before five readers arrive together.
    Cache::put('layout_head_v3_1', ['expired' => true], 1);
    Illuminate\Support\Carbon::setTestNow(now()->addSeconds(2));
    $children = [];
    for ($i = 0; $i < 5; $i++) {
        $pid = pcntl_fork();
        checkMenu($pid !== -1, 'Fork');
        if ($pid === 0) {
            exit(PublicHeaderData::get(1)['categories'][0]->translation->name === 'Parent' ? 0 : 1);
        }
        $children[] = $pid;
    }
    foreach ($children as $pid) {
        pcntl_waitpid($pid, $status);
        checkMenu(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0, 'Concurrent reader');
    }
    checkMenu(file_get_contents($path.'/builds') === 'x', 'Only one concurrent builder');
    Illuminate\Support\Carbon::setTestNow();
    // An editor commits while a builder still has the pre-edit snapshot.
    PublicHeaderData::forget(1);
    $pid = pcntl_fork();
    checkMenu($pid !== -1, 'Fork editor race');
    if ($pid === 0) {
        PublicHeaderData::get(1);
        exit(0);
    }
    $deadline = microtime(true) + 3;
    while (file_get_contents($path.'/builds') !== 'xx' && microtime(true) < $deadline) {
        usleep(1000);
    }
    checkMenu(file_get_contents($path.'/builds') === 'xx', 'Builder started');
    CategoryTranslation::where('category_id', 1)->where('lang_id', 1)->firstOrFail()->update(['name' => 'Edited']);
    pcntl_waitpid($pid, $status);
    checkMenu(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0, 'Concurrent builder finished');
    checkMenu(PublicHeaderData::get(1)['categories'][0]->translation->name === 'Edited', 'Edit survives concurrent rebuild');
    echo "Concurrent rebuild passed.\n";
}
echo "Header checks passed.\n";
