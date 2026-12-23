<?php

// Standalone regression checks. No environment file or live database is loaded.
use App\Livewire\CategorySidebar;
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
CREATE TABLE categories (id INTEGER PRIMARY KEY, parent_id INTEGER, status INTEGER);
CREATE TABLE businesses (id INTEGER PRIMARY KEY, category_id INTEGER, admin_rating REAL, status INTEGER DEFAULT 1,
    active_all_countries INTEGER DEFAULT 1, is_affiliate INTEGER DEFAULT 0, affiliate_link TEXT, icon_id INTEGER);
CREATE TABLE business_sub_category (business_id INTEGER, category_id INTEGER);
CREATE TABLE business_websites (business_id INTEGER, is_affiliate INTEGER);
CREATE TABLE reviews (business_id INTEGER, rating REAL, status TEXT);
CREATE TABLE business_languages (business_id INTEGER, language_id INTEGER);
CREATE TABLE languages (id INTEGER);
CREATE TABLE countries (id INTEGER);
CREATE TABLE business_country (business_id INTEGER, country_id INTEGER);
CREATE TABLE business_translations (id INTEGER PRIMARY KEY, business_id INTEGER, lang_id INTEGER, name TEXT, slug TEXT);
INSERT INTO languages VALUES (1),(2);
INSERT INTO countries VALUES (1),(2);
INSERT INTO categories VALUES (1,NULL,1),(2,1,1),(3,1,1),(4,NULL,1),(5,1,0);
INSERT INTO businesses (id, category_id, admin_rating) VALUES
    (1,2,5),(2,2,5),(3,2,5),(4,2,4),(5,2,4),(6,3,1),(7,1,NULL),
    (8,2,1),(9,2,2),(10,1,3),(11,1,5),(12,1,5),(13,1,5),(14,1,5),(15,5,5);
INSERT INTO business_sub_category VALUES (10,2),(10,3),(10,3);
INSERT INTO business_websites VALUES (1,2),(2,NULL),(3,0),(8,0),(8,1);
UPDATE businesses SET is_affiliate=1 WHERE id>=10;
UPDATE businesses SET affiliate_link='link' WHERE id=9;
UPDATE businesses SET status=0 WHERE id=11;
UPDATE businesses SET active_all_countries=0 WHERE id=12;
INSERT INTO business_country VALUES (12,2);
INSERT INTO business_languages SELECT id, CASE WHEN id=13 THEN 2 ELSE 1 END FROM businesses;
INSERT INTO business_translations SELECT id,id,1,CASE WHEN id=14 THEN '' ELSE 'test' END,'slug' FROM businesses;
INSERT INTO reviews VALUES (2,1,'published');
SQL);

function expectSame($actual, $expected): void
{
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode(compact('actual', 'expected')));
    }
}

$sidebar = new CategorySidebar();
$method = new ReflectionMethod($sidebar, 'withTopBusinesses');
$cards = function ($country = 1, $language = 1) use ($sidebar, $method) {
    $boxes = App\Models\Category::whereIn('id', [1, 4])->orderBy('id')->get();
    $method->invoke($sidebar, $boxes, $language, $country);
    expectSame($boxes[1]->top_businesses->all(), []);
    return $boxes[0]->top_businesses;
};

// Lower-ranked child and direct picks survive the first round over higher-rated siblings.
expectSame($cards()->pluck('id')->all(), [10,9,8,1,6,7]);
expectSame($cards(2)->pluck('id')->all(), [12,10,9,8,1,6]);
expectSame($cards(1, 2)->all(), []);
foreach ([2 => 9, 6 => 10, 7 => 11] as $id => $count) {
    for ($i = 0; $i < $count; $i++) {
        $conn->table('reviews')->insert(['business_id' => $id, 'rating' => 4, 'status' => 'active']);
    }
}
$result = $cards();
expectSame($result->pluck('id')->all(), [10,9,8,2,7,6]);
expectSame($result->pluck('display_rating')->all(), [3.0,2.0,1.0,5.0,4.0,4.0]);
expectSame($result->pluck('approved_reviews_count')->all(), [0,0,0,9,11,10]);
echo "All Categories ranking and eligibility passed.\n";
