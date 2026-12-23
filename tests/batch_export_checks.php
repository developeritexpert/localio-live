<?php

// Standalone SQLite + private temp files only. No application database or env.
use App\Http\Controllers\Admin\ContentGenerationController;
use App\Services\BatchWorkQueue;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;

if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../vendor/autoload.php';
function checkExport(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
}
function refused(callable $action): void
{
    try { $action(); } catch (DomainException $e) { return; }
    throw new RuntimeException('Expected rejection');
}

$storage = sys_get_temp_dir().'/localio-export-'.bin2hex(random_bytes(10));
mkdir($storage.'/app', 0700, true);
register_shutdown_function(fn () => (new Illuminate\Filesystem\Filesystem())->deleteDirectory($storage));
$app = new Application(dirname(__DIR__));
$app->useStoragePath($storage);
Facade::setFacadeApplication($app);
$app->instance("session", collect());
$app->instance(Illuminate\Contracts\Debug\ExceptionHandler::class, new class { public function report($e) { throw $e; } });
$db = new Manager($app);
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->bootEloquent();
$app->instance('db', $db->getDatabaseManager());
DB::unprepared(<<<'SQL'
CREATE TABLE features (id INTEGER PRIMARY KEY, category_id INTEGER);
CREATE TABLE feature_translations (feature_id INTEGER, lang_id INTEGER, name TEXT);
INSERT INTO features VALUES (1,2);
INSERT INTO feature_translations VALUES (1,1,'Feature name');
CREATE TABLE businesses (id INTEGER PRIMARY KEY, category_id INTEGER, permanent_url TEXT);
CREATE TABLE business_translations (business_id INTEGER, lang_id INTEGER, name TEXT);
CREATE TABLE business_websites (business_id INTEGER, website_url TEXT);
CREATE TABLE categories (id INTEGER PRIMARY KEY, parent_id INTEGER);
CREATE TABLE category_translations (category_id INTEGER, lang_id INTEGER, name TEXT);
CREATE TABLE ai_batch_jobs (id INTEGER PRIMARY KEY, provider TEXT, batch_id TEXT, prompt_type TEXT,
 status TEXT, submitted_at TEXT, total_items INTEGER, input_payload TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE ai_content_queue (batch_job_id INTEGER, resource_type TEXT, resource_id INTEGER,
 content_field TEXT, openai_request_id TEXT, status TEXT, created_at TEXT, updated_at TEXT);
CREATE INDEX queue_batch ON ai_content_queue(batch_job_id);
INSERT INTO categories VALUES (1,NULL),(2,1);
INSERT INTO category_translations VALUES (1,1,'Parent'),(2,1,'Child');
WITH RECURSIVE seq(id) AS (SELECT 1 UNION ALL SELECT id+1 FROM seq WHERE id<5000)
INSERT INTO businesses SELECT id,2,'https://example.test/'||id FROM seq;
INSERT INTO business_translations SELECT id,1,'Business '||id FROM businesses;
SQL);
$controller = new ContentGenerationController();
$work = new BatchWorkQueue();
$jobs = fn () => DB::table('ai_batch_jobs');
$ids = range(1, 5000);
$options = ['size' => 1, 'fields' => ['rating', 'usps']];
$create = $work->enqueue(7, 'create', $ids, $options);
checkExport($create === $work->enqueue(7, 'create', $ids, $options), 'Duplicate creation');
refused(fn () => $work->enqueue(8, 'create', $ids, $options));
checkExport(!$work->history(8), 'Private history');
$run = function () use ($work, $controller) {
    $start = hrtime(true);
    checkExport($work->runNext($controller), 'Worker has work');
    return (hrtime(true) - $start) / 1e6;
};
$command = new App\Console\Commands\ProcessBatchResultZip();
$command->setLaravel($app);
$tester = new Symfony\Component\Console\Tester\CommandTester($command);
$handle = fopen($storage.'/app/content-import.lock','c+');
flock($handle, LOCK_EX);
fwrite($handle,'business');
checkExport($tester->execute([]) === 0 && !$jobs()->count(), 'Shared scheduler lock');
fclose($handle);
checkExport($tester->execute([]) === 0 && str_contains($tester->getDisplay(),'work slice'), 'Scheduled task processed');
checkExport($jobs()->count() === 50, 'Creation bounded');
$controller->createManualSlice(range(1,25), 1, $options['fields'], $create.':0');
checkExport($jobs()->count() === 50, 'Idempotent after commit');
for ($i=1; $i<100; $i++) $run();
checkExport($jobs()->count() === 5000 && DB::table('ai_content_queue')->count() === 10000, 'All jobs and fields');
checkExport($work->canDownloadDirectly(range(1,25)) && !$work->canDownloadDirectly(range(1,26)), 'Small direct limit');
$export = $work->enqueue(7, 'export', array_reverse($ids), ['mode' => 'pending']);
refused(fn () => $work->download(7,$export,1));
$times = [];
for ($i=0; $i<100; $i++) {
    $times[] = $run();
    if (!$i) file_put_contents("$storage/app/batch_work/$export.spool", 'interrupted', FILE_APPEND);
}
$final = $run();
checkExport($jobs()->where('status','pending')->count() === 5000, 'No premature status changes');
refused(fn () => $work->download(8,$export,1));
checkExport($work->enqueue(7, 'export', $ids, ['mode'=>'pending']) === $export, 'Reuse ready pending task');
$path = $work->download(7,$export,1);
$imports = new App\Services\BatchZipImportService();
$info = $imports->initializeZipImportFromPath('imp_export', $path, 'export.zip', 7);
checkExport($info['total_files'] === 5000, 'Upload archive validation');

checkExport($path === $work->download(7,$export,1) && !$work->runNext($controller), 'Reuse file without regeneration');
checkExport($jobs()->where('status','processing')->count() === 5000, 'Download transition');
$app->instance('auth', new class { public function id() { return 7; } });
$app->instance(Illuminate\Contracts\Routing\ResponseFactory::class, new class {
    public function download($file, $name, $headers) {
        return new Symfony\Component\HttpFoundation\BinaryFileResponse($file,200,$headers);
    }
    public function json($data, $status, $headers) {
        return new Illuminate\Http\JsonResponse($data, $status, $headers);
    }
});
$req = Illuminate\Http\Request::create('/', 'POST', ['status'=>'all']);
$response = $controller->batchWorkAction($req, $work, $export, 'download');
checkExport($response->headers->hasCacheControlDirective('private')
    && $response->headers->hasCacheControlDirective('no-store'), 'Private ZIP response');
checkExport($controller->getBulkBatchPayloads($req, $work)->getStatusCode() === 413, 'Large direct blocked');
$small = $controller->getBulkBatchPayloads(Illuminate\Http\Request::create('/', 'POST', ['ids'=>'1,2']), $work);
checkExport($small->getData()->count === 2, 'Small direct supported');
$zip = new ZipArchive();
checkExport($zip->open($path) === true && $zip->numFiles === 5000, 'ZIP entry count');
for ($i=0; $i<5000; $i++) {
    $data = json_decode($zip->getFromIndex($i),true,512,JSON_THROW_ON_ERROR);
    $biz = $data['businesses'][0];
    checkExport($biz['business_id'] === 5000-$i && $biz['parent_category_name'] === 'Parent'
        && $biz['primary_subcategory_name'] === 'Child' && $biz['business_name'] === 'Business '.(5000-$i)
        && $biz['business_url'] === 'https://example.test/'.(5000-$i)
        && $data['batch_id'] === 'BATCH-MANUAL-'.pathinfo($zip->getNameIndex($i),PATHINFO_FILENAME), 'JSON content and order');
}
$zip->close();
$work->action(7,$export,'delete');
checkExport(!file_exists($path) && $jobs()->count() === 5000, 'Delete only artifact');
$cancel = $work->enqueue(7,'export',[1],['mode'=>'all']);
$work->action(7,$cancel,'cancel');
checkExport(!$work->runNext($controller), 'Cancel');
$jobs()->whereIn('id',[1,2])->update(['batch_id'=>'BATCH-MANUAL-SAME','status'=>'pending']);
$all = $work->enqueue(7,'export',[2,1],['mode'=>'all']);
$run();
$run();
$zip->open($work->download(7,$all,1));
checkExport($zip->getNameIndex(1) === 'SAME_2.json' && $jobs()->where('status','pending')->count() === 2, 'Collision and all-mode status');
$zip->close();
$missing = $work->enqueue(7,'export',[5001],['mode'=>'selected']);
$run();
$controller->createManualSlice([1,2,3],2,['rating']);
$work->action(7,$missing,'retry');
$run();
$run();
checkExport(is_file($work->download(7,$missing,1)) && $jobs()->count() === 5002, 'Retry and grouping');
printf("PASS 5000 jobs, 100 export slices, %.1f ms max slice, %.1f ms ZIP finalization, %.1f MiB peak\n",
    max($times), $final, memory_get_peak_usage(true)/1048576);

$jobId = $jobs()->insertGetId(['provider'=>'manual','status'=>'pending','batch_id'=>'BATCH-FEAT-MANUAL-EXAMPLE','prompt_type'=>'feature:header']);
DB::table('ai_content_queue')->insert(['batch_job_id'=>$jobId,'resource_type'=>'category_feature','resource_id'=>1]);
$parts = $work->enqueue(7,'export',range(1,$jobId),['mode'=>'selected']);
for ($i=0; $i<110 && $work->runNext($controller); $i++) {}
$zip->open($work->download(7,$parts,1));
checkExport($zip->numFiles === 5000 && $zip->getNameIndex(0) === 'EXAMPLE.json', 'First part');
checkExport(json_decode($zip->getFromIndex(0),true)['features'][0]['feature_name'] === 'Feature name', 'Feature export');
$zip->close();
checkExport($jobs()->where('id',1)->value('status') === 'pending', 'Independent part status');
$zip->open($work->download(7,$parts,2));
checkExport($zip->numFiles === 3, 'Second part');
$zip->close();
refused(fn () => $work->download(7,$parts,3));
$manifest = "$storage/app/batch_work/$parts.json";
$meta = json_decode(file_get_contents($manifest),true);
$meta['updated'] = time() - 49 * 3600;
file_put_contents($manifest,json_encode($meta));
refused(fn () => $work->download(7,$parts,1));
$work->cleanup();
checkExport(!file_exists($manifest) && !glob("$storage/app/batch_work/$parts.*"), 'Expiration and cleanup');
$selection = new ReflectionMethod($controller, 'exportSelection');
foreach ([['ids'=>'bad'],['ids'=>[]],['ids'=>'1,999999'],['status'=>'unknown']] as $params) {
    refused(fn () => $selection->invoke($controller,Illuminate\Http\Request::create('/', 'POST', $params)));
}
echo "PASS upload validation, multipart, features, expiration and invalid requests\n";

$app->instance('redirect', new class {
    public function back(...$args) { return $this; }
    public function route(...$args) { return $this; }
    public function with($key, $message) { return $key; }
});
DB::statement('CREATE TABLE web_settings (id INTEGER PRIMARY KEY, "key" TEXT, value TEXT, created_at TEXT, updated_at TEXT)');
$request = new class extends Illuminate\Http\Request {
    public function validate($rules) { return $this->all(); }
};
$request->merge(['business_ids'=>range(1,51),'batch_size'=>10,'provider'=>'manual','fields'=>['usps']]);
checkExport($controller->submitBatch($request) === 'success' && $jobs()->count() === 5003, 'Large submission deferred');
while ($work->runNext($controller)) {}
$counts = $jobs()->where('id','>',5003)->orderBy('id')->pluck('total_items')->all();
checkExport($counts === [10,10,10,10,10,1], 'Grouping preserved across slices');
checkExport($controller->deleteBatchJob(App\Models\AiBatchJob::find(5004)) === 'success', 'Delete single batch');
$bulk = Illuminate\Http\Request::create('/', 'POST', ['ids'=>'5005,5006']);
checkExport($controller->bulkDeleteBatchJobs($bulk) === 'success' && $jobs()->count() === 5006
    && !DB::table('ai_content_queue')->whereBetween('batch_job_id',[5004,5006])->exists(), 'Bulk deletion and related rows');
echo "PASS deferred controller submission, grouping, single and bulk deletion\n";
