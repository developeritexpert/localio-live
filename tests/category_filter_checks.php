<?php

// Run with php tests/category_filter_checks.php. Uses only an in-memory database.
use App\Livewire\CategoryPage;
use App\Models\Category;
use App\Models\Filter;
use App\Models\FilterOption;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;

if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__.'/../vendor/autoload.php';

$db = new Manager();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->bootEloquent();
$app = $db->getContainer();
$app::setInstance($app);
Facade::setFacadeApplication($app);
$app->instance('db', $db->getDatabaseManager());
$app->instance('session', collect());
$app->instance('cache', new Illuminate\Cache\Repository(new Illuminate\Cache\ArrayStore()));
$app->instance('request', Request::create('/en-us/example'));
$conn = $db->getConnection();
$conn->getPdo()->exec(<<<'SQL'
CREATE TABLE businesses (id INTEGER PRIMARY KEY,category_id INTEGER,admin_rating REAL,is_affiliate INTEGER,affiliate_link TEXT,status INTEGER DEFAULT 1, active_all_countries INTEGER DEFAULT 1);
CREATE TABLE categories (id INTEGER PRIMARY KEY, parent_id INTEGER, target_category_id INTEGER);
CREATE TABLE business_translations (business_id INTEGER, lang_id INTEGER, name TEXT, description TEXT, short_description TEXT);
CREATE TABLE business_websites (business_id INTEGER, is_affiliate INTEGER);
CREATE TABLE business_usps (business_id INTEGER, sort_order INTEGER);
CREATE TABLE languages (id INTEGER);
CREATE TABLE business_languages (business_id INTEGER,language_id INTEGER);
CREATE TABLE countries (id INTEGER);
CREATE TABLE business_country (business_id INTEGER,country_id INTEGER);
CREATE TABLE business_sub_category (business_id INTEGER,category_id INTEGER);
CREATE TABLE features (id INTEGER, category_id INTEGER, status TEXT);
CREATE TABLE feature_translations (id INTEGER PRIMARY KEY,feature_id INTEGER,lang_id INTEGER,name TEXT);
CREATE TABLE business_feature (business_id INTEGER,feature_id INTEGER);
CREATE TABLE reviews (id INTEGER PRIMARY KEY,business_id INTEGER,status TEXT,rating REAL,recommend INTEGER);
CREATE TABLE review_translations (reviews_id INTEGER,language_id INTEGER);
CREATE TABLE review_ratings (review_id INTEGER,criteria_id INTEGER,rating REAL);
CREATE TABLE products (id INTEGER PRIMARY KEY, active_all_countries INTEGER,active_all_subcategories INTEGER);
CREATE TABLE business_product (business_id INTEGER,product_id INTEGER);
CREATE TABLE product_prices (product_id INTEGER,price REAL,renewal_price REAL,discount_price REAL,discount_expiration_date TEXT);
CREATE TABLE product_countries (product_id INTEGER,country_id INTEGER);
CREATE TABLE category_products (product_id INTEGER,category_id INTEGER);
CREATE TABLE product_filter_options (product_id INTEGER,filter_id INTEGER,filter_option_id INTEGER);
INSERT INTO categories VALUES (1,NULL,NULL),(2,1,NULL),(3,1,NULL),(4,1,2);
INSERT INTO businesses (id,category_id,admin_rating,is_affiliate) VALUES (1,1,4,1),(2,2,3,0),(3,3,5,0);
INSERT INTO business_websites VALUES (2,1);
INSERT INTO business_translations VALUES (1,1,'Zulu','text',NULL),(2,1,'Alpha','text',NULL),(3,1,'Bravo','text',NULL);
INSERT INTO reviews VALUES (1,1,'active',2,1),(2,2,'published',3,0),(3,2,'active',4,1),(4,2,'failed',5,1);
INSERT INTO review_translations SELECT id,1 FROM reviews;
INSERT INTO review_ratings VALUES (1,6,5),(2,6,2);
INSERT INTO features VALUES (7,1,'active'),(8,1,'active'),(9,2,'active'),(10,3,'active'),
    (11,1,'inactive'),(12,1,'active'),(13,1,'active');
INSERT INTO feature_translations (feature_id,lang_id,name) VALUES
    (7,1,'Storage'),(7,2,'Stockage'),(8,1,'Hosting'),(9,1,'Child'),(10,1,'Sibling'),
    (11,1,'Disabled'),(12,1,'  STORAGE  '),(13,1,'   ');
INSERT INTO business_feature VALUES (1,7),(2,8);
INSERT INTO products VALUES (1,1,1),(2,1,1),(3,1,1),(4,1,1),(5,0,1);
INSERT INTO business_product VALUES (1,1),(2,2),(3,3),(1,4),(2,5);
INSERT INTO product_prices VALUES (1,40,30,NULL,NULL),(2,50,NULL,10,'2099-01-01'),(3,1,NULL,NULL,NULL),(5,2,NULL,NULL,NULL);
INSERT INTO product_filter_options VALUES (1,11,101),(2,11,101),(4,12,102),(2,12,102),(5,12,103),(2,13,104);
SQL);

function verifyCategory($actual, $expected): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(json_encode(compact('expected', 'actual')));
    }
}

$page = new CategoryPage();
$page->category = Category::find(1);
$page->slug = 'example';
$page->locale = 'en-us';
$page->isParentCategory = true;
$page->subCategories = Category::where('parent_id', 1)->get();
$page->filters = new Collection();
foreach ([11 => 'checkbox', 12 => 'dropdown', 13 => 'slider'] as $id => $type) {
    $filter = (new Filter())->forceFill(['id' => $id]);
    $options = new Collection();
    foreach ([11 => [101],12 => [102,103],13 => [104,105]][$id] as $index => $option) {
        $options->push((new FilterOption())->forceFill([
            'id' => $option, 'name' => 'option', 'min_value' => $index * 10, 'max_value' => $index * 10 + 9,
        ])->setRelation('translations', new Collection()));
    }
    $page->filters->push($filter->setRelation('options', $options));
    $page->activeFilters[$id] = ['type' => $type, 'options' => []];
}
$state = new ReflectionMethod($page, 'applyListingState');
$ids = function ($params) use ($page, $state) {
    $state->invoke($page, $params, 1);
    return $page->getProductsProperty()->pluck('id')->all();
};
foreach ([
    'highest_rated' => [1,2,3], 'most_reviewed' => [2,1,3], 'most_recommended' => [1,2,3],
    'name_a_z' => [2,3,1], 'name_z_a' => [1,3,2], 'price_low_high' => [2,1,3], 'price_high_low' => [1,2,3],
] as $sort => $expected) {
    verifyCategory($ids(['sortBy' => $sort]), $expected);
}
verifyCategory($ids(['selectedRatings' => [4]]), [1,3]);
verifyCategory($ids(['selectedCriteriaRatings' => [6 => 4]]), [1]);
verifyCategory($ids(['selectedSubCategories' => [4]]), [2]);
verifyCategory(array_column($page->getAvailableFeaturesProperty(), 'name'), ['Hosting','Storage']);
verifyCategory($ids(['selectedFeatures' => [7]]), [1]);
$conn->insert('INSERT INTO business_feature VALUES (2,12),(1,10)');
verifyCategory($ids(['selectedFeatures' => [7,12]]), [1,2]);
verifyCategory($page->selectedFeatures, ['7']);
verifyCategory($ids(['selectedFeatures' => [9,10,11]]), [1,2,3]);
verifyCategory($page->selectedFeatures, []);
verifyCategory($ids(['selectedOptions' => [101,102]]), [2]);
verifyCategory($ids(['selectedOptions' => [103]]), []);
verifyCategory($ids(['optionRanges' => [13 => [0,5]]]), [2]);
verifyCategory($ids(['minPrice' => 20, 'maxPrice' => 35]), [1]);
verifyCategory($ids(['searchTerm' => 'Alp']), [2]);
verifyCategory($ids(['selectedSubCategories' => [2], 'selectedFeatures' => [8], 'selectedRatings' => [3],
    'selectedOptions' => [101,102], 'maxPrice' => 15, 'sortBy' => 'most_reviewed']), [2]);
parse_str(parse_url($page->getCleanUrl(2), PHP_URL_QUERY), $params);
verifyCategory($ids($params), [2]);
$page->isParentCategory = false;
$page->category = Category::find(2);
$page->loadAvailableFeatures();
verifyCategory(array_column($page->getAvailableFeaturesProperty(), 'name'), ['Child','Hosting','Storage']);
$page->lang_id = 2;
$page->loadAvailableFeatures();
verifyCategory(array_column($page->getAvailableFeaturesProperty(), 'name'), ['Child','Hosting','Stockage','STORAGE']);
$page->lang_id = 1;
verifyCategory($ids(['selectedOptions' => [101,102]]), [2]);
echo "Category filter and sort checks passed\n";
