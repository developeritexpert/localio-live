<?php

// Standalone check. No application tables or live cache connections are used.
use App\Http\Controllers\User\ViewController;
use App\Models\Business;
use App\Models\Category;
use App\Models\Language;
use App\Services\PublicReferenceData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config([
    'database.default' => 'threads_test',
    'database.connections.threads_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
    'cache.default' => 'array', 'cache.app_data_store' => 'file', 'session.driver' => 'array',
]);
$app->instance('request', Request::create('/fr-fr/example/discussions'));
$app->instance(PublicReferenceData::class, new class extends PublicReferenceData {
    public function language(?string $code): ?Language
    {
        return (new Language())->forceFill(['id' => 2, 'discussions_slug' => 'discuter']);
    }
});
request()->attributes->set('localio.lookup.country.2', 7);
DB::unprepared(<<<'SQL'
CREATE TABLE businesses (id INTEGER PRIMARY KEY, category_id INTEGER, status INTEGER, active_all_countries INTEGER);
CREATE TABLE business_translations (id INTEGER PRIMARY KEY, business_id INTEGER, lang_id INTEGER, slug TEXT, description TEXT, short_description TEXT);
CREATE TABLE countries (id INTEGER PRIMARY KEY);
CREATE TABLE business_country (business_id INTEGER, country_id INTEGER);
CREATE TABLE business_discussions (id INTEGER PRIMARY KEY, business_id INTEGER, category_id INTEGER, is_top_rated INTEGER, status TEXT, title TEXT, created_at TEXT);
CREATE TABLE business_discussion_comments (id INTEGER PRIMARY KEY, business_discussion_id INTEGER, status TEXT, created_at TEXT);
INSERT INTO businesses VALUES (1,51,1,1),(2,51,1,0),(3,51,1,1),(4,51,0,1),(5,11,1,1),(6,51,1,0),(7,51,1,1);
INSERT INTO countries VALUES (7),(8);
INSERT INTO business_country VALUES (2,7),(6,8);
INSERT INTO business_translations SELECT id,id,1,'peer-'||id,'public',NULL FROM businesses WHERE id<>7;
INSERT INTO business_translations VALUES (20,2,2,'localise','texte',NULL),(21,2,2,'second','texte',NULL);
INSERT INTO business_discussions VALUES
(1,2,NULL,0,'active','Older','2026-01-01'),
(2,3,NULL,0,'active','Fallback','2026-01-02'),
(3,NULL,51,0,'active','Category','2026-01-03'),
(4,2,NULL,0,'active','Localized','2026-01-04'),
(5,1,51,0,'active','Self','2026-01-05'),
(6,4,NULL,0,'active','Hidden','2026-01-06'),
(7,5,NULL,0,'active','Wrong category','2026-01-07'),
(8,6,NULL,0,'active','Wrong country','2026-01-08'),
(9,7,NULL,0,'active','Missing content','2026-01-09'),
(10,2,NULL,0,'pending','Pending','2026-01-10'),
(11,2,NULL,1,'active','Top rated','2026-01-11'),
(12,NULL,11,0,'active','Parent only','2026-01-12');
INSERT INTO business_discussion_comments VALUES
(1,4,'active','2026-01-10'),(2,4,'active','2026-01-11'),(3,4,'pending','2026-01-12');
SQL);

function checkThread($ok, $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$category = (new Category())->forceFill(['id' => 51, 'status' => 1])
    ->setRelation('translation', (object) ['name' => 'Jeux', 'slug' => 'jeux']);
$business = (new Business())->forceFill(['id' => 1])->setRelation('category', $category);
$controller = app(ViewController::class);
$method = new ReflectionMethod($controller, 'relatedDiscussions');
$fetch = fn () => $method->invoke($controller, $business, 2, 'fr-fr');
DB::enableQueryLog();
$rows = $fetch();
checkThread(count(DB::getQueryLog()) === 1, 'Expected a single related query');
checkThread($rows->pluck('id')->all() === [4,3,2], 'Visibility, uniqueness, primary category and limit');
checkThread($rows[0]->replies === 2 && $rows[0]->last_activity === '2026-01-11', 'Active reply aggregates');
checkThread($rows[1]->replies === 0 && $rows[1]->last_activity === '2026-01-03', 'No replies');
foreach (['localise','jeux','peer-3'] as $i => $slug) {
    $id = $rows[$i]->id;
    checkThread(str_ends_with($rows[$i]->url, "/fr-fr/$slug/discuter?discussion=$id#discussion-$id"), 'Localized thread link');
}
DB::table('business_discussions')->where('id', 4)->update(['status' => 'hidden']);
checkThread($fetch()->pluck('id')->all() === [3,2,1], 'Moderation must take effect immediately');
DB::table('business_discussions')->whereIn('id', [1,2,3])->delete();
checkThread($fetch()->isEmpty(), 'No eligible threads');
echo "Related discussion checks passed\n";
