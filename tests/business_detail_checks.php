<?php

// Run directly with PHP. No application bootstrap, environment file or persistent database.
use App\Models\Business;
use App\Models\Review;
use App\Services\BusinessRatingStats;
use App\Services\ReviewDisplayService;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

if (PHP_SAPI !== 'cli') {
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';

function verifyDetail(bool $passed, string $message): void
{
    if (!$passed) {
        throw new RuntimeException($message);
    }
}

$app = new Application(dirname(__DIR__));
$db = new Manager($app);
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->bootEloquent();
$app->instance('request', Request::create('/en-us/profile'));
$conn = $db->getConnection();
$conn->getPdo()->exec(<<<'SQL'
CREATE TABLE languages (id INTEGER PRIMARY KEY, lang_code, base_language_id);
INSERT INTO languages VALUES (1,'en-us',NULL),(2,'de-de',NULL);
CREATE TABLE countries (id INTEGER PRIMARY KEY);
INSERT INTO countries VALUES (1),(2);
CREATE TABLE country_languages (language_id, country_id);
INSERT INTO country_languages VALUES (1,1),(2,2);
CREATE TABLE users (id INTEGER PRIMARY KEY);
INSERT INTO users VALUES (1),(2);
CREATE TABLE reviews (id INTEGER PRIMARY KEY, business_id, user_id, status, rating REAL, source_locale, created_at, ease_of_use_rating);
CREATE TABLE review_translations (id INTEGER PRIMARY KEY, reviews_id, review_id, language_id, target_locale, status, translated_text);
CREATE TABLE review_ratings (id INTEGER PRIMARY KEY, review_id, criteria_id, rating);
CREATE TABLE category_rating_criteria (id INTEGER PRIMARY KEY, name, default_key);
INSERT INTO category_rating_criteria VALUES (1,'Features','features'),(2,'Other','features'),(3,'Ease of use',NULL);
CREATE TABLE category_pro_cons (id INTEGER PRIMARY KEY);
CREATE TABLE review_pro_cons (review_id, category_pro_con_id, created_at, updated_at);
SQL);

$conn->enableQueryLog();
for ($i = 0; $i < 50; $i++) {
    verifyDetail(getCurrentCountry() === 1, 'Wrong country');
}
verifyDetail(count($conn->getQueryLog()) === 3, 'Repeated country lookup');
$app->instance('request', Request::create('/de-de/profile'));
verifyDetail(getCurrentCountry() === 2, 'Country leaked across requests');

for ($id = 1; $id <= 80; $id++) {
    $conn->table('reviews')->insert([
        'id' => $id, 'business_id' => 1, 'user_id' => $id % 3 ?: null,
        'status' => 'published', 'rating' => 1 + $id % 5,
        'source_locale' => ['de-DE', 'en-GB', 'en-US'][$id % 3],
        'created_at' => gmdate('Y-m-d H:i:s', 1700000000 + $id), 'ease_of_use_rating' => 4,
    ]);
    $conn->table('review_translations')->insert([
        'reviews_id' => $id, 'review_id' => $id, 'language_id' => 1,
        'target_locale' => 'en-US', 'status' => 'COMPLETED', 'translated_text' => 'Translated',
    ]);
}
$context = ['bcp47' => 'en-US', 'primary' => 'en'];
$query = Review::with('translations')->where('status', 'published');
foreach (['recent', 'oldest', 'highest_rating', 'lowest_rating', 'best', 'low-to-high'] as $sort) {
    $input = $query->get();
    $conn->flushQueryLog();
    [$shown, $mine, $top] = ReviewDisplayService::detailPreview($input, $context, 1, $sort, true);
    verifyDetail(count($conn->getQueryLog()) <= 5, 'Per-review queries in preview');
    $old = ReviewDisplayService::getTieredReviews($query->get(), 'en-us', 1, $sort);
    $highlights = ReviewDisplayService::getHighlightedReviews($query->get(), 'en-us', 1, 3);
    verifyDetail($shown->modelKeys() === $old->take(10)->modelKeys(), "All tab $sort");
    verifyDetail($mine->modelKeys() === $old->where('user_id', 1)->take(10)->values()->modelKeys(), "Own tab $sort");
    verifyDetail($top->modelKeys() === $highlights->pluck('id')->all(), "Highlights $sort");
}
$translated = $query->where('source_locale', 'de-DE')->take(3)->get();
[$shown, $guest, $top] = ReviewDisplayService::detailPreview($translated, $context, null, 'recent', true);
verifyDetail($guest->count() === 3 && $shown->first()->display_text === 'Translated', 'Guest translations');
verifyDetail($shown->first()->can_toggle_original && !$top->first()->can_toggle_original, 'Highlight mutated main tab');

$conn->statement("INSERT INTO reviews VALUES (81,2,NULL,'active',5,'en-US',NULL,4),(82,1,NULL,'rejected',1,'en-US',NULL,1)");
$conn->statement('INSERT INTO review_ratings VALUES (1,1,1,4),(2,2,2,5),(3,3,2,4),(4,81,1,2),(5,82,1,1)');
$main = (new Business())->forceFill(['id' => 1]);
$alt = (new Business())->forceFill(['id' => 2, 'admin_rating' => 3]);
$alt->load('reviews');
$criteria = App\Models\CategoryRatingCriteria::orderBy('id')->get();
$approved = Review::where('status', 'published')->get();
$conn->flushQueryLog();
$stats = new BusinessRatingStats($main, collect([$alt]));
$stats->applyCriteria($criteria, $approved);
verifyDetail($criteria[0]->average_rating === 4.3 && $criteria[2]->average_rating === 4.0, 'Weighted or legacy rating');
$scores = $stats->alternative($alt);
verifyDetail($scores['features'] === 2.0 && $scores['overall'] === 3.0, 'Alternative ratings');
verifyDetail(count($conn->getQueryLog()) === 1, 'Repeated rating query');
echo "Business detail checks passed.\n";