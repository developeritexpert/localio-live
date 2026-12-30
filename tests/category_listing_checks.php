<?php

// Standalone regression checks. No environment file or live database is loaded.
use App\Livewire\CategoryPage;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\Facade;

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__.'/../vendor/autoload.php';

$db = new Manager();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->bootEloquent();
$app = $db->getContainer();
$app->instance('db', $db->getDatabaseManager());
$app->instance('session', collect());
$app::setInstance($app);
Facade::setFacadeApplication($app);
$conn = $db->getConnection();
$conn->getPdo()->exec(<<<'SQL'
CREATE TABLE businesses (id INTEGER PRIMARY KEY, category_id INTEGER, status INTEGER, active_all_countries INTEGER);
CREATE TABLE business_translations (business_id INTEGER, lang_id INTEGER, description TEXT, short_description TEXT);
CREATE TABLE categories (id INTEGER PRIMARY KEY, parent_id INTEGER);
CREATE TABLE business_sub_category (business_id INTEGER, category_id INTEGER);
CREATE TABLE business_languages (business_id INTEGER, language_id INTEGER);
CREATE TABLE languages (id INTEGER);
CREATE TABLE countries (id INTEGER);
CREATE TABLE business_country (business_id INTEGER, country_id INTEGER);
CREATE TABLE category_feature_contents (category_id INTEGER, feature_id INTEGER, lang_id INTEGER, description TEXT);
INSERT INTO categories VALUES (1,NULL),(2,1),(3,1);
INSERT INTO businesses VALUES (1,1,1,1),(2,2,1,1),(3,NULL,1,1),(4,3,0,1),(5,3,1,0);
INSERT INTO business_translations SELECT id,1,'visible',NULL FROM businesses;
INSERT INTO business_sub_category VALUES (1,2),(2,2),(2,3),(3,3);
INSERT INTO countries VALUES (8);
INSERT INTO business_country VALUES (5,8);
SQL);

$page = new CategoryPage();
$method = new ReflectionMethod($page, 'listingCounts');
$counts = fn ($country = 1, $language = 1) => $method->invoke($page, 1, [1,2,3], $language, $country);
function same($actual, $expected): void {
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode(compact('actual', 'expected')));
    }
}
same($counts(), [2 => 2, 3 => 3]);
same($counts(8), [2 => 2, 3 => 4]);
same($counts(8, 2), [2 => 0, 3 => 0]);
$conn->update('UPDATE businesses SET status=1 WHERE id=4');
same($counts(), [2 => 2, 3 => 4]);
$conn->delete('DELETE FROM business_sub_category WHERE business_id=2 AND category_id=3');
same($counts(), [2 => 2, 3 => 3]);
$page->category = (object) ['id' => 2, 'parent_id' => 1];
$page->locked_feature_id = 7;
$content = fn () => $page->getFeatureContentProperty()?->description;
same($content(), null);
$conn->insert("INSERT INTO category_feature_contents VALUES (1,7,1,'parent'),(2,7,2,'other')");
same($content(), 'parent');
$conn->insert("INSERT INTO category_feature_contents VALUES (2,7,1,'child')");
same($content(), 'child');
$conn->update("UPDATE category_feature_contents SET description='' WHERE category_id=2 AND lang_id=1");
same($content(), '');
$conn->delete('DELETE FROM category_feature_contents WHERE category_id=2');
same($content(), 'parent');
echo "Category checks passed\n";

$app->instance('cache', new Illuminate\Cache\Repository(new Illuminate\Cache\ArrayStore()));
$app->instance('request', Illuminate\Http\Request::create('/en-us/test'));
$conn->getPdo()->exec(<<<'SQL'
CREATE TABLE static_content_keys (id INTEGER PRIMARY KEY, "key" TEXT, default_value TEXT);
CREATE TABLE static_content_translations (static_content_key_id INTEGER, lang_id INTEGER, value TEXT);
INSERT INTO static_content_keys VALUES (1,'title','Hello [name]'),(2,'label','Default');
INSERT INTO static_content_translations VALUES (1,2,'Hola :name'),(2,2,'');
SQL);
$app['session']->put('lang_id', 1);
same(static_text('title', ['name' => 'A']), 'Hello A');
$app['session']->put('lang_id', 2);
same(static_text('title', ['name' => 'B']), 'Hola B');
same(static_text('label'), '');
same(static_text('missing'), '');
$app['session']->put('lang_id', 3);
same(static_text('label'), 'Default');
$conn->enableQueryLog();
$app->instance('request', Illuminate\Http\Request::create('/fr-fr/next'));
same(static_text('label'), 'Default');
same(count($conn->getQueryLog()), 0);
$conn->update("UPDATE static_content_keys SET default_value='Edited' WHERE id=2");
invalidateStaticTexts();
same(static_text('label'), 'Edited');
$conn->delete('DELETE FROM static_content_translations WHERE lang_id=2');
invalidateStaticTexts();
$app->instance('request', Illuminate\Http\Request::create('/es-es/next'));
$app['session']->put('lang_id', 2);
same(static_text('label'), 'Edited');
echo "Translation cache checks passed\n";

// Simulate separate PHP requests with the installed client and a shared file-store substitute.
$app['config']['database.redis.client'] = 'predis';
App\Services\InterestTracker::resetBackoffState();
$store = new Illuminate\Cache\Repository(new Illuminate\Cache\ArrayStore());
Illuminate\Support\Facades\Cache::swap(new class($store) {
    public function __construct(private $store) {}
    public function store($name) {
        same($name, 'file');
        return $this->store;
    }
});
Illuminate\Support\Facades\Log::swap(new Psr\Log\NullLogger());
$redis = new class {
    public int $calls = 0;
    public function connection() { return $this; }
    public function set($key, $value, $unit, $ttl, $mode) {
        same([$value, $unit, $ttl, $mode], [1, 'EX', 300, 'NX']);
        if (++$this->calls === 1) {
            throw new RuntimeException('getaddrinfo failed');
        }
        return $this->calls === 2;
    }
    public function lpush(...$args) {}
    public function expire(...$args) {}
};
Illuminate\Support\Facades\Redis::swap($redis);
$conn->statement('CREATE TABLE user_activities (id INTEGER PRIMARY KEY, user_id INTEGER, session_id TEXT, activity_type TEXT, product_id INTEGER, category_id INTEGER, business_id INTEGER, duration INTEGER, metadata TEXT, created_at TEXT, updated_at TEXT)');
$track = function () {
    App\Services\InterestTracker::resetBackoffState();
    return (new App\Services\InterestTracker())->trackActivity(null, 'session', ['type' => 'view', 'business_id' => 1]);
};
same($track(), false);
same($track(), false);
same($redis->calls, 1);
Illuminate\Support\Carbon::setTestNow(now()->addSeconds(61));
$track();
$track();
same($redis->calls, 3);
same($conn->table('user_activities')->count(), 1);
Illuminate\Support\Carbon::setTestNow();
echo "Tracking outage, recovery and deduplication checks passed\n";
