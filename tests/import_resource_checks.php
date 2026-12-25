<?php

use App\Http\Controllers\Admin\ContentGenerationController;
use App\Services\BatchZipImportService;
use App\Services\BusinessImportQueue;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Log;

if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__.'/../vendor/autoload.php';

function verifyImport(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
}

$storage = sys_get_temp_dir().'/localio-import-check-'.bin2hex(random_bytes(10));
mkdir($storage.'/app', 0700, true);
register_shutdown_function(fn() => (new Illuminate\Filesystem\Filesystem())->deleteDirectory($storage));
$app = new Application(dirname(__DIR__));
$app->useStoragePath($storage);
Facade::setFacadeApplication($app);
$app->instance('session', collect());
$db = new Manager($app);
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true]);
$db->bootEloquent();
$app->instance('db', $db->getDatabaseManager());
$app->instance('db.schema', $db->getConnection()->getSchemaBuilder());
Log::swap(new class extends Psr\Log\AbstractLogger { public function log($level, $message, array $context = []): void { if (isset($context["exception"]) && $context["exception"]->getMessage() !== "simulated interruption") throw $context["exception"]; } });
$migration = require __DIR__.'/../database/migrations/2026_12_21_120000_create_business_imports.php';
$migration->up();
DB::unprepared(<<<'SQL'
CREATE TABLE businesses (id INTEGER PRIMARY KEY, status INTEGER, category_id INTEGER, permanent_url TEXT,
 admin_business_url TEXT, is_affiliate INTEGER, affiliate_priority INTEGER DEFAULT 10, affiliate_link TEXT, created_by INTEGER, active_all_countries INTEGER,
 created_at TEXT, updated_at TEXT);
CREATE TABLE business_translations (id INTEGER PRIMARY KEY, business_id INTEGER, lang_id INTEGER, name TEXT,
 slug TEXT, status INTEGER, glance_option_3 TEXT, glance_option_4 TEXT, short_description TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE categories (id INTEGER PRIMARY KEY, parent_id INTEGER);
CREATE TABLE business_sub_category (business_id INTEGER, category_id INTEGER);
CREATE TABLE business_languages (business_id INTEGER, language_id INTEGER);
CREATE TABLE ai_content_queue (id INTEGER PRIMARY KEY, resource_type TEXT, resource_id INTEGER,
 content_field TEXT, status TEXT, updated_at TEXT);
SQL);
$queue = new BusinessImportQueue();
$controller = new ContentGenerationController();
$items = array_map(fn ($id) => ['name' => 'Entry '.$id], range(1, 12));
$id = $queue->enqueue($items, 42, null, false);
verifyImport($id === $queue->enqueue($items, 42, null, false), 'repeat submission');
$job = fn () => DB::table('business_imports')->find($id);
$queue->runNext($controller);
verifyImport($job()->processed === 10 && $job()->status === 'queued', 'first checkpoint');
verifyImport(DB::table('businesses')->where('created_by', 42)->where('status', 0)->count() === 10, 'draft ownership');
$failure = new class extends ContentGenerationController {
    public function importBusinessRows(array $decoded, ?int $defaultCategoryId, bool $updateExisting, int $userId, int $offset = 0): array
    {
        DB::table('businesses')->insert(['created_by' => 999]);
        throw new RuntimeException('simulated interruption');
    }
};
$queue->runNext($failure);
verifyImport(DB::table('businesses')->count() === 10 && $job()->attempts === 1, 'rollback');
$queue->runNext($controller);
verifyImport($job()->created === 12 && $job()->status === 'completed', 'resume');
verifyImport(DB::table('business_import_chunks')->count() === 0, 'payload cleanup');
$items[0]['short_description'] = 'Changed';
$queue->enqueue([$items[0], null], 42, null, true);
$queue->runNext($controller);
verifyImport(DB::table('business_translations')->where('business_id', 1)->value('short_description') === 'Changed', 'update');
$queue->enqueue([$items[0], $items[1]], 42, null, false);
$queue->runNext($controller);
verifyImport(DB::table('business_imports')->orderByDesc('id')->value('skipped') === 2, 'skip duplicates');
$bad = $queue->enqueue($items, 42, null, false);
foreach (range(1, 3) as $attempt) {
    $queue->runNext($failure);
}
verifyImport(DB::table('business_imports')->find($bad)->status === 'failed' && !$queue->runNext($controller), 'bounded retries');
DB::table('business_imports')->where('id', $bad)->delete();
verifyImport(!DB::table('business_import_chunks')->exists(), 'cascade delete');
echo "Business queue checks passed\n";

DB::unprepared(<<<'SQL'
INSERT INTO ai_content_queue (resource_id,resource_type,content_field,status,updated_at) VALUES
(1,'business','usps','pending','2026-01-01'),
(2,'business','usps','processing','2026-01-01'),
(2,'business','rating','failed','2026-01-01'),
(3,'business','rating','pending','2026-01-01'),
(3,'business','rating','completed','2026-01-01');
SQL);
$method = new ReflectionMethod($controller, 'submittableBusinesses');
$eligible = $method->invoke($controller, Illuminate\Http\Request::create('/'))->orderBy('id')->pluck('id')->all();
verifyImport($eligible === DB::table('businesses')->where('id', '>', 3)->orderBy('id')->pluck('id')->all(), 'only never-submitted businesses are pending');
$work = app(App\Services\BatchWorkQueue::class);
$taskId = $work->enqueue(42, 'create', [4, 5], ['size' => 1, 'fields' => ['usps']]);
$remaining = $method->invoke($controller, Illuminate\Http\Request::create('/'))->orderBy('id')->pluck('id')->all();
verifyImport($remaining === array_values(array_diff($eligible, [4, 5])), 'queued manual submissions excluded before batch creation');
$work->action(42, $taskId, 'cancel');
verifyImport($work->pendingCreationIds() === [], 'cancelled submissions released');
echo "Dashboard checks passed\n";

$zips = new BatchZipImportService();
$handler = new class extends ContentGenerationController {
    public array $seen = [];
    public function processSingleBatchResultJson(string $rawJson, ?App\Models\AiBatchJob $job = null, ?string $filename = null): array
    {
        $this->seen[] = $filename;
        return ['success' => $rawJson === '{}', 'job_id' => $filename === '10.json' ? 2 : 1];
    }
};
$app->instance(ContentGenerationController::class, $handler);
$file = $storage.'/bulk.zip';
$zip = new ZipArchive();
$zip->open($file, ZipArchive::CREATE);
foreach (range(0, 11) as $i) {
    $zip->addFromString("$i.json", $i === 11 ? 'invalid' : '{}');
}
$zip->close();
$zips->initializeZipImportFromPath('imp_1', $file, 'bulk.zip', 42);
$zips->initializeZipImportFromPath('imp_2', $file, 'bulk.zip', 42);
verifyImport($zips->processAllQueued() === 1 && count($handler->seen) === 10, 'one ZIP slice');
verifyImport($zips->getStatus('imp_1')['status'] === 'queued' && !$zips->getStatus('imp_2')['processed_files'], 'ZIP waiting');
$final = $zips->processImport('imp_1');
verifyImport($final['status'] === 'completed' && $final['failed_files'] === 1 && $final['applied_files'] === 11 &&
    $final['jobs_affected'] === 2 && count(array_unique($handler->seen)) === 12, 'ZIP resume and counters');
$zips->processImport('imp_1');
verifyImport(count($handler->seen) === 12, 'no replay');
echo "ZIP checks passed\n";

$command = new App\Console\Commands\ProcessBatchResultZip();
$command->setLaravel($app);
$tester = new Symfony\Component\Console\Tester\CommandTester($command);
$lock = fopen($storage.'/app/content-import.lock', 'c+');
flock($lock, LOCK_EX);
verifyImport($tester->execute([]) === 0 && count($handler->seen) === 12, 'global lock');
fclose($lock);
$queue->enqueue([['name' => 'Worker A'], ['name' => 'Worker B']], 42, null, false);
verifyImport($tester->execute([]) === 0 && str_contains($tester->getDisplay(), 'business slice'), 'scheduled JSON');
verifyImport($tester->execute([]) === 0 && str_contains($tester->getDisplay(), 'zip slice'), 'scheduled ZIP');
verifyImport($zips->getStatus('imp_2')['processed_files'] === 10, 'scheduled slice limit');
verifyImport($tester->execute(['--cleanup' => true]) === 0 && $zips->getStatus('imp_2')['status'] === 'queued', 'retain pending work');
echo "Scheduler checks passed\n";

$app['config']['cache.app_data_store'] = 'memcached';
$cache = new class extends Illuminate\Cache\Repository {
    public bool $broken = false;
    public $fast;
    public function __construct() {
        parent::__construct(new Illuminate\Cache\ArrayStore());
        $this->fast = new Illuminate\Cache\Repository(new Illuminate\Cache\ArrayStore());
    }
    public function store($name) {
        if ($this->broken) {
            throw new RuntimeException('Unavailable');
        }
        return $this->fast;
    }
};
$app->instance('cache', $cache);
$loads = 0;
$load = function () use (&$loads) { return ['calls' => ++$loads]; };
verifyImport(publicContentCache('dictionary', 120, $load) === ['calls' => 1], 'fill cache');
verifyImport($cache->fast->has('localio:data:v1:'.hash('sha256', 'dictionary')), 'fast store was populated');
$cache->broken = true;
verifyImport(publicContentCache('dictionary', 120, $load) === ['calls' => 1], 'normal store fallback');
verifyImport(publicContentCache('next', 120, $load) === ['calls' => 2], 'unavailable store loads once');
echo "Content cache fallback checks passed\n";

$app->instance('auth', new class { public function id() { return 42; } });
$app->instance('redirect', new class {
    public function route(...$args) { return $this; }
    public function back(...$args) { return $this; }
    public $key; public function with($key, $value) { $this->key = $key; return $this; }
});
$jsonRequest = fn ($data) => Illuminate\Http\Request::create('/import', 'POST', ['json_data' => $data]);
verifyImport($controller->importJson($jsonRequest('invalid'))->key === 'error', 'reject broken JSON');
verifyImport($controller->importJson($jsonRequest('{"businesses":[{"name":"Immediate"}]}'))->key === 'success', 'single record');
verifyImport(DB::table('business_translations')->where('name', 'Immediate')->exists(), 'single record committed');
verifyImport($controller->importJson($jsonRequest("{\"name\":\"A\"}\n{\"name\":\"B\"}"))->key === 'success', 'JSONL queued');
verifyImport(!DB::table('business_translations')->where('name', 'A')->exists(), 'no synchronous bulk writes');
$queue->runNext($controller);
verifyImport(DB::table('business_translations')->whereIn('name', ['A','B'])->count() === 2, 'JSONL applied');
echo "Upload endpoint checks passed\n";

DB::unprepared(<<<'SQL'
CREATE TABLE web_settings (id INTEGER PRIMARY KEY, "key" TEXT, value TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE business_websites (id INTEGER PRIMARY KEY, business_id INTEGER, website_url TEXT);
CREATE TABLE ai_batch_jobs (id INTEGER PRIMARY KEY, provider TEXT, batch_id TEXT, prompt_type TEXT,
 status TEXT, submitted_at TEXT, total_items INTEGER, input_payload TEXT, created_at TEXT, updated_at TEXT);
ALTER TABLE ai_content_queue ADD COLUMN batch_job_id INTEGER;
ALTER TABLE ai_content_queue ADD COLUMN created_at TEXT;
ALTER TABLE ai_content_queue ADD COLUMN openai_request_id TEXT;
SQL);
$request = new class extends Illuminate\Http\Request {
    public function validate($rules) { return $this->all(); }
};
$request->merge(['business_ids' => [1, 2, 3], 'batch_size' => 2, 'fields' => ['rating', 'usps'], 'provider' => 'manual']);
verifyImport($controller->submitBatch($request)->key === 'success', 'manual submission');
verifyImport(DB::table('ai_batch_jobs')->count() === 2, 'manual job count');
verifyImport(DB::table('ai_content_queue')->whereNotNull('batch_job_id')->count() === 6, 'manual item count');
echo "Manual batch checks passed\n";

$retryDir = $zips->getImportDir('imp_retry');
mkdir($retryDir.'/chunks', 0700, true);
$bytes = file_get_contents($file);
file_put_contents($retryDir.'/chunks/0.part', substr($bytes, 0, 60));
$start = fn () => $zips->assembleAndStart('imp_retry', 'retry.zip', 2, 42);
try {
    $start();
    throw new RuntimeException('Missing ZIP chunk was accepted');
} catch (InvalidArgumentException $e) {
    verifyImport(is_file($retryDir.'/chunks/0.part') && !$zips->getStatus('imp_retry'), 'retain chunks');
}
file_put_contents($retryDir.'/chunks/1.part', substr($bytes, 60));
$initial = $start();
verifyImport($start() === $initial && file_get_contents($retryDir.'/archive.zip') === $bytes, 'retry keeps archive');
$partial = $zips->processImport('imp_retry');
verifyImport($start() === $partial && $partial['processed_files'] === 10, 'retry keeps checkpoint');
$completed = $zips->processImport('imp_retry');
verifyImport($start() === $completed && $completed['processed_files'] === 12, 'retry keeps completion');
$zips->initializeZipImportFromPath('imp_empty', $file, 'empty.zip', 42);
file_put_contents($zips->getImportDir('imp_empty').'/archive.zip', '');
verifyImport($zips->processImport('imp_empty')['status'] === 'failed', 'truncated ZIP fails');
$zips->initializeZipImportFromPath('imp_count', $file, 'count.zip', 42);
$path = $zips->getImportDir('imp_count').'/status.json';
$expected = $zips->getStatus('imp_count');
$expected['total_files']++;
file_put_contents($path, json_encode($expected));
$zips->processImport('imp_count');
verifyImport($zips->processImport('imp_count')['status'] === 'failed', 'incomplete ZIP fails');
echo "ZIP retry, missing chunk and damage checks passed\n";

$mixed = "\n{\"name\":\"First valid\"}\r\n{bad}\r\n{\"name\":\"Second valid\"}";
verifyImport($controller->importJson($jsonRequest($mixed))->key === 'warning', 'mixed JSONL warning');
$queue->runNext($controller);
$mixedJob = DB::table('business_imports')->orderByDesc('id')->first();
verifyImport($mixedJob->total === 3 && $mixedJob->processed === 3 && $mixedJob->created === 2 &&
    $mixedJob->skipped === 1 && str_contains($mixedJob->skip_examples, 'line 3 '), 'mixed JSONL counts and original line');
verifyImport($controller->importJson($jsonRequest("{bad}\n[]"))->key === 'error', 'no valid JSONL');
verifyImport($controller->importJson($jsonRequest("[\n{\"name\":\"Do not import\"}\n{bad}]"))->key === 'error', 'reject malformed array');
verifyImport(!$queue->runNext($controller), 'no partial array queued');
echo "JSONL error reporting checks passed\n";
$migration->down();
