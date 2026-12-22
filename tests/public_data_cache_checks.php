<?php

// Standalone. Pass --memcached only with a disposable local daemon on 127.0.0.1:11349.
use App\Models\ContentTemplate;
use App\Services\ContentTemplateService;
use App\Services\PublicDataCache as Data;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$real = in_array('--memcached', $argv, true);
$path = sys_get_temp_dir().'/localio-data-test-'.bin2hex(random_bytes(12));
mkdir($path, 0700);
register_shutdown_function(fn () => (new Illuminate\Filesystem\Filesystem())->deleteDirectory($path));
config([
    'database.default' => 'isolated',
    'database.connections.isolated' => ['driver' => 'sqlite', 'database' => ':memory:'],
    'cache.default' => 'file',
    'cache.stores.file' => ['driver' => 'file', 'path' => $path, 'lock_path' => $path],
    'cache.app_data_store' => 'file',
    'cache.prefix' => basename($path),
    'cache.stores.memcached.persistent_id' => null,
    'cache.stores.memcached.sasl' => [null, null],
    'cache.stores.memcached.servers' => [['host' => '127.0.0.1', 'port' => 11349, 'weight' => 100]],
]);
if (!$real) {
    config(['cache.stores.memcached' => ['driver' => 'array', 'serialize' => true]]);
}
cache()->forgetDriver(['file', 'memcached']);
$app->instance('request', Request::create('/en-us/test'));
function verifyData($ok, $label) {
    if (!$ok) {
        throw new RuntimeException($label);
    }
}

$key = fn ($name) => 'localio:data:v1:'.hash('sha256', $name);
$count = 0;
$load = function () use (&$count) { return ++$count; };
$limiter = new RateLimiter(cache()->store());
$limiter->hit('login:test', 120);
$mutex = cache()->lock('framework/schedule-test', 120);
verifyData($mutex->get(), 'file mutex');
verifyData(Data::remember('a', 30, $load) === 1, 'cold file');
config(['cache.app_data_store' => 'memcached']);
$memory = cache()->store('memcached');
verifyData(Data::remember('a', 30, $load) === 1 && $memory->has($key('a')), 'promote file');
verifyData(cache()->getDefaultDriver() === 'file' && $limiter->attempts('login:test') === 1
    && !cache()->lock('framework/schedule-test', 120)->get(), 'rate counter and scheduler lock');
$mutex->release();
cache()->forget($key('a'));
verifyData(Data::remember('a', 30, $load) === 1 && $count === 1, 'memory hit');
verifyData(Data::remember('b', 30, $load) === 2, 'memory miss');
config(['cache.app_data_store' => 'file']);
verifyData(Data::remember('b', 30, $load) === 2, 'file rollback');
config(['cache.app_data_store' => 'memcached']);
Carbon::setTestNow(now()->addSeconds(31));
verifyData(Data::remember('b', 30, $load) === 3, 'expired in both stores');
Carbon::setTestNow();

foreach (['en:us:1:red', 'en:ca:1:red', 'fr:ca:1:red', 'en:us:2:red', 'en:us:1:blue'] as $variant) {
    Data::remember($variant, 30, fn () => $variant);
    verifyData(Data::remember($variant, 30, fn () => false) === $variant, 'variant '.$variant);
}
Data::remember('large', 30, fn () => str_repeat('x', 750000));
verifyData(!$memory->has($key('large')) && cache()->has($key('large')), 'large file-only value');
$busy = cache()->lock($key('busy').':fill', 10);
verifyData($busy->get(), 'simulate concurrent fill');
$start = hrtime(true);
verifyData(Data::remember('busy', 30, fn () => 'uncached') === 'uncached'
    && hrtime(true) - $start < 1500000000 && !cache()->has($key('busy')), 'bounded contention without overwrite');
$busy->release();
$attempts = 0;
try {
    Data::remember('error', 30, function () use (&$attempts) {
        ++$attempts;
        throw new LogicException('query failed');
    });
    throw new RuntimeException('exception lost');
} catch (LogicException $e) {
    verifyData($attempts === 1 && $e->getMessage() === 'query failed', 'loader executes once');
}
verifyData(Data::remember('error', 30, fn () => 'ok') === 'ok' && $memory->has($key('error')), 'released lock');
$db = DB::connection();
$db->getPdo()->exec(<<<'SQL'
CREATE TABLE content_templates (id INTEGER PRIMARY KEY, field_key, lang_id INTEGER, option_number INTEGER,
 section_group, is_active INTEGER, headline, created_at, updated_at);
CREATE TABLE content_template_assignments (id INTEGER PRIMARY KEY, entity_type, entity_id INTEGER,
 field_key, lang_id INTEGER, template_id INTEGER);
SQL);
$resolve = fn ($id, $lang) => ContentTemplateService::getTemplateForResolution('category', $id, 'header_intro', $lang, 'category')?->headline;
$fields = ['field_key'=>'header_intro', 'section_group'=>'category', 'is_active'=>1, 'option_number'=>1];
verifyData($resolve(1, 2) === null, 'empty default');
$en = ContentTemplate::create($fields + ['lang_id'=>1, 'headline'=>'English']);
verifyData($resolve(1, 2) === 'English', 'fallback after creation');
$fr = ContentTemplate::create($fields + ['lang_id'=>2, 'headline'=>'French']);
verifyData($resolve(1, 2) === 'French' && $resolve(1, 1) === 'English', 'language priority');
$db->beginTransaction();
$fr->update(['headline'=>'Uncommitted']);
verifyData($resolve(1, 2) === 'Uncommitted', 'transaction bypass');
$db->rollBack();
verifyData($resolve(1, 2) === 'French', 'rollback isolation');
$fr->refresh();
$db->transaction(fn () => $fr->update(['headline'=>'Updated']));
verifyData($resolve(1, 2) === 'Updated', 'commit invalidation');
$db->table('content_template_assignments')->insert(['entity_type'=>'category','entity_id'=>2,
    'lang_id'=>2,'field_key'=>'header_intro','template_id'=>$en->id]);
verifyData($resolve(2, 2) === 'English' && $resolve(1, 2) === 'Updated', 'entity overrides default');
$fr->delete();
verifyData($resolve(1, 2) === 'English', 'delete invalidation');
if ($real) {
    // A closed loopback port exercises the native client's non-throwing failure path.
    config(['cache.stores.memcached.servers.0.port' => 1]);
    cache()->forgetDriver('memcached');
    verifyData(Data::remember('error', 30, $load) === 'ok' && request()->attributes->get('localio.memcached.offline'), 'outage');
    verifyData(Data::remember('outage', 30, $load) === 4 && Data::remember('outage', 30, $load) === 4, 'offline file fallback');
}
echo "Public data cache checks passed (".($real ? 'loopback' : 'simulated').").\n";
