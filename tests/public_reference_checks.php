<?php

// Standalone integration check using in-memory SQLite, a temporary file cache and simulated Memcached.
use App\Models\Country;
use App\Models\CountryLanguage;
use App\Models\Language;
use App\Services\PublicReferenceData;
use App\Services\SeoService;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$cachePath = sys_get_temp_dir().'/localio-reference-'.bin2hex(random_bytes(12));
mkdir($cachePath, 0700);
register_shutdown_function(fn () => (new Illuminate\Filesystem\Filesystem())->deleteDirectory($cachePath));
config([
    'database.default' => 'reference_test',
    'database.connections.reference_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
    'cache.default' => 'reference_local',
    'cache.stores.reference_local' => ['driver' => 'file', 'path' => $cachePath],
    'cache.stores.memcached' => ['driver' => 'test_memory'],
    'cache.app_data_store' => 'memcached',
    'session.driver' => 'array',
]);

function checkReference(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$memory = new class(true) extends ArrayStore {
    public bool $down = false;
    public int $hits = 0;
    public function get($key)
    {
        if ($this->down) {
            throw new RuntimeException('Simulated cache outage');
        }
        $value = parent::get($key);
        if ($value !== null) {
            ++$this->hits;
        }
        return $value;
    }
};
cache()->extend('test_memory', fn () => new Repository($memory));
cache()->forgetDriver('memcached');
$db = DB::connection();
$db->getPdo()->exec(<<<'SQL'
CREATE TABLE languages (id INTEGER PRIMARY KEY, lang_code, name, country_id INTEGER, status INTEGER, html_lang, created_at, updated_at);
CREATE TABLE countries (id INTEGER PRIMARY KEY, name, status INTEGER, rating_separator, show_disclaimer, created_at, updated_at);
CREATE TABLE country_languages (id INTEGER PRIMARY KEY, language_id INTEGER, country_id INTEGER, created_at, updated_at);
INSERT INTO languages VALUES (1,'en-us','English',1,1,'en-US',NULL,NULL),(2,'fr-fr','French',2,1,'fr-FR',NULL,NULL);
INSERT INTO countries VALUES (1,'United States',1,'.',0,NULL,NULL),(2,'France',1,',',1,NULL,NULL);
INSERT INTO country_languages VALUES(1,1,1,NULL,NULL),(2,2,2,NULL,NULL);
SQL);
$newRequest = function ($locale) use ($app) {
    $app->forgetInstance(PublicReferenceData::class);
    $app->instance('request', Request::create("/$locale/seo"));
    Illuminate\Support\Facades\Request::clearResolvedInstance('request');
    return app(PublicReferenceData::class);
};
$read = function ($data) {
    checkReference(pageLanguageId('en-us') === 1 && getCurrentCountry() === 1, 'Wrong locale mapping');
    checkReference(getLanguages()->count() === 2 && pageLanguage('fr-fr')->id === 2, 'Languages');
    checkReference($data->footerCountries()->find(2)->language->lang_code === 'fr-fr', 'Footer relationship');
    checkReference(formatRating(4.5) === '4.5', 'Rating');
    checkReference(array_column(SeoService::getHreflangLinks(), 'hreflang') === ['en-us', 'fr-fr', 'x-default'], 'SEO');
};
$db->enableQueryLog();
$read($newRequest('en-us'));
$cold = count($db->getQueryLog());
$read(app(PublicReferenceData::class));
checkReference(count($db->getQueryLog()) === $cold, 'Repeated reference query');
$db->flushQueryLog();
$read($newRequest('en-us'));
checkReference(!$db->getQueryLog() && $memory->hits > 0, 'Warm cache miss');
$memory->down = true;
$read($newRequest('en-us'));
checkReference(!$db->getQueryLog(), 'Local fallback miss');
echo "Reference queries cold $cold, repeated 0, warm 0, warm during outage 0\n";

$data = $newRequest('fr-fr');
checkReference(getCurrentCountry() === 2 && formatRating(4.5) === '4,5', 'Locale crossover');
$fr = Country::findOrFail(2);
$fr->update(['name' => 'Edited', 'rating_separator' => '.', 'show_disclaimer' => 0]);
checkReference(formatRating(4.5) === '4.5' && $data->country(2)->name === 'Edited', 'Stale country');
$memory->down = false;
$data = $newRequest('fr-fr');
checkReference($data->country(2)->name === 'Edited' && !$data->country(2)->show_disclaimer, 'Stale memory after recovery');
$db->beginTransaction();
Language::findOrFail(2)->update(['name' => 'Uncommitted']);
checkReference(pageLanguage('fr-fr')->name === 'Uncommitted', 'Transaction read');
$db->rollBack();
checkReference(pageLanguage('fr-fr')->name === 'French', 'Rollback leak');
$db->transaction(fn () => Language::findOrFail(2)->update(['lang_code' => 'fr-be', 'html_lang' => 'fr-BE']));
checkReference(pageLanguageId('fr-fr') === null && pageLanguageId('fr-be') === 2, 'Stale language code');
checkReference($data->country(2)->language->lang_code === 'fr-be', 'Stale relation');
checkReference(SeoService::getHreflangLinks()[1]['hreflang'] === 'fr-be', 'Stale SEO');
$data = $newRequest('fr-be');
checkReference(getCurrentCountry() === 2, 'Mapping');
$mapping = CountryLanguage::findOrFail(2);
$mapping->country_id = 1;
$mapping->save();
checkReference(getCurrentCountry() === 1, 'Stale mapping');
$mapping->delete();
checkReference(getCurrentCountry() === null, 'Deleted mapping');
Language::findOrFail(2)->update(['status' => 0]);
checkReference(getLanguages()->count() === 1, 'Disabled language');
$fr->update(['status' => 0]);
checkReference($data->footerCountries()->count() === 1, 'Disabled country');
Language::findOrFail(2)->delete();
$fr->delete();
checkReference(pageLanguage('fr-be') === null && !$data->country(2), 'Deletion');
$new = Country::create(['name'=>'Canada','status'=>1]);
Language::create(['lang_code'=>'en-ca','country_id'=>$new->id,'name'=>'Canada','status'=>1]);
checkReference($data->footerCountries()->find($new->id)->language->lang_code === 'en-ca', 'Creation');
config(['cache.app_data_store' => 'file']);
$data = $newRequest('en-us');
checkReference(getCurrentCountry() === 1 && $data->footerCountries()->find($new->id)->name === 'Canada', 'File-only lookup');
$db->flushQueryLog();
$data = $newRequest('en-us');
checkReference(getCurrentCountry() === 1 && $data->footerCountries()->find($new->id)->name === 'Canada' && !$db->getQueryLog(), 'File-only warm lookup');
echo "File-only cold and warm checks passed\n";
echo "Locale isolation, SEO, CRUD, mapping, commit/rollback and recovery passed\n";
