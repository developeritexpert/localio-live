<?php

// Run only on the purpose-built, socket-only instance described in docs/ai-database.md.
use App\Http\Controllers\Admin\ContentGenerationController;
use App\Models\AiBatchJob;
use App\Models\AiContentQueue;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\DatabasePresenceVerifier;
use Illuminate\Validation\Factory;
use Illuminate\Validation\Rule;

function checkAi(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--disposable') exit(2);
$dir = $argv[2] ?? '';
checkAi((bool) preg_match('~\A/tmp/localio-ai-[a-zA-Z0-9]{10}\z~', $dir)
    && realpath($dir) === $dir && (fileperms($dir) & 077) === 0
    && realpath($dir.'/mysql.sock') === $dir.'/mysql.sock'
    && filetype($dir.'/mysql.sock') === 'socket', 'Private disposable instance required');
require __DIR__.'/../vendor/autoload.php';
$app = new Application(dirname(__DIR__));
$app->useStoragePath($dir.'/storage');
$app->useEnvironmentPath($dir);
Facade::setFacadeApplication($app);
$manager = new Manager($app);
$main = 'localio_phase1_main_test';
$ai = 'localio_phase1_ai_test';
$manager->addConnection([
    'driver'=>'mysql', 'unix_socket'=>$dir.'/mysql.sock', 'database'=>$main,
    'username'=>'phase1_test', 'password'=>'', 'prefix'=>'', 'charset'=>'utf8mb4',
    'collation'=>'utf8mb4_unicode_ci',
], 'mysql');
$app['config']['database.default'] = 'mysql';
$manager->bootEloquent();
$app->instance('db', $manager->getDatabaseManager());
$db = $manager->getConnection('mysql');
$identity = $db->selectOne('SELECT DATABASE() AS dbname, @@datadir AS directory, @@skip_networking AS isolated, CURRENT_USER() AS account');
checkAi($identity->dbname === $main && $identity->directory === $dir.'/data/'
    && (int)$identity->isolated === 1 && $identity->account === 'phase1_test@localhost', 'Wrong server');
foreach ([$main,$ai] as $schema) {
    checkAi(!$db->select("SHOW TABLES FROM `$schema`"), 'Requires two empty schemas');
}

$configure = static function ($value) use ($app) {
    $app['config']['database.ai_database'] = $value;
};
checkAi((new AiBatchJob)->getTable() === 'ai_batch_jobs', 'Unset legacy');
foreach ([false,true,42,[], ' ', "name\n", 'db.table','a-b','`bad`',str_repeat('x',65)] as $bad) {
    $configure($bad);
    foreach ([AiBatchJob::class,AiContentQueue::class] as $class) {
        try { (new $class)->getTable(); throw new RuntimeException('Invalid name accepted'); }
        catch (InvalidArgumentException $expected) {}
    }
}
$configure('');
checkAi((new AiContentQueue)->getTable() === 'ai_content_queue','Explicit empty');

$db->statement('CREATE TABLE businesses (id BIGINT PRIMARY KEY, status INT) ENGINE=InnoDB');
$db->statement('CREATE TABLE ai_prompts (id BIGINT PRIMARY KEY) ENGINE=InnoDB');
$db->statement('INSERT INTO ai_prompts VALUES (3)');
$db->statement('INSERT INTO businesses VALUES (1,1),(2,1)');
foreach ([$main,$ai] as $schema) {
    $db->statement("CREATE TABLE `$schema`.ai_batch_jobs (
        id BIGINT AUTO_INCREMENT PRIMARY KEY, batch_id VARCHAR(64), prompt_type VARCHAR(64),
        status VARCHAR(20), created_at DATETIME, updated_at DATETIME) ENGINE=InnoDB");
    $db->statement("CREATE TABLE `$schema`.ai_content_queue (
        id BIGINT AUTO_INCREMENT PRIMARY KEY, batch_job_id BIGINT NULL, prompt_id BIGINT,
        resource_id BIGINT, resource_type VARCHAR(32), content_field VARCHAR(64),
        status VARCHAR(20), created_at DATETIME, updated_at DATETIME,
        FOREIGN KEY(batch_job_id) REFERENCES `$schema`.ai_batch_jobs(id) ON DELETE SET NULL) ENGINE=InnoDB");
}
$validator = new Factory(new Translator(new ArrayLoader(), 'en'));
$validator->setPresenceVerifier(new DatabasePresenceVerifier($manager->getDatabaseManager()));
$valid = fn ($id) => $validator->make(['batch_id'=>$id], [
    'batch_id'=>['nullable',Rule::exists(AiBatchJob::class,'id')],
])->passes();
$controller = new ContentGenerationController();
$states = new ReflectionMethod($controller, 'businessQueueStates');
$list = new ReflectionMethod($controller, 'submittableBusinesses');
$counts = [];
foreach ([1=>null,2=>$ai] as $number=>$schema) {
    $configure($schema);
    $id = 100*$number;
    $prefix = $schema ? $schema.'.' : '';
    $job = new AiBatchJob();
    checkAi($job->getConnection() === $db && $job->getTable() === $prefix.'ai_batch_jobs', 'Table and connection');
    checkAi((clone $job)->setTable('assigned')->getTable() === $prefix.'assigned','Assigned table');
    checkAi((clone $job)->setTable('explicit.jobs')->getTable() === 'explicit.jobs','Qualified assignment');
    $db->flushQueryLog();
    $db->enableQueryLog();
    $job->id = $id;
    $job->fill(['prompt_type'=>'review_moderation','batch_id'=>'mock-'.$id,'status'=>'processing'])->save();
    $item = $job->queueItems()->create(['prompt_id'=>3,'resource_id'=>$number,
        'resource_type'=>'business','content_field'=>'rating','status'=>'pending']);
    checkAi($valid($id) && !$valid(300-$id) && $valid(null), 'Presence verifier');
    $bound = (new AiBatchJob)->resolveRouteBinding($id);
    checkAi($bound->getTable() === $job->getTable() && $bound->fresh()->id === $id, 'Hydration');
    $child = (new AiContentQueue)->resolveRouteBinding($item->id);
    checkAi($child->batchJob->id === $id && $child->prompt->id === 3,'Relations');
    checkAi(AiBatchJob::withCount('queueItems')->findOrFail($id)->queue_items_count == 1,'Qualified count');
    checkAi($states->invoke($controller) === [$number=>'processing'], 'Raw queue states');
    $eligible = $list->invoke($controller, Request::create('/'))->pluck('businesses.id')->map(fn($n)=>(int)$n)->all();
    checkAi($eligible === [3-$number], 'Submission subquery');
    $db->beginTransaction();
    $locked = AiBatchJob::lockForUpdate()->findOrFail($id);
    // Independent test client only. Verify a concurrent writer cannot claim this job.
    $peer = new PDO("mysql:unix_socket=$dir/mysql.sock;dbname=$main", 'phase1_test', '',
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $peer->beginTransaction();
    try {
        $peer->query("SELECT id FROM {$prefix}ai_batch_jobs WHERE id=$id FOR UPDATE NOWAIT");
        throw new RuntimeException('Concurrent claim succeeded');
    } catch (PDOException $e) {
        checkAi($e->errorInfo[1] === 3572, 'Expected MySQL 8 NOWAIT lock error');
    }
    $peer->rollBack();
    unset($peer);
    $locked->update(['status'=>'completed']);
    $item->update(['status'=>'completed']);
    $db->table('businesses')->where('id',$number)->update(['status'=>0]);
    $db->rollBack();
    checkAi($job->fresh()->status === 'processing' && $item->fresh()->status === 'pending'
        && $db->table('businesses')->where('id',$number)->value('status') == 1, 'Atomic rollback');
    $db->transaction(function () use ($job,$db,$number) {
        $job->update(['status'=>'completed']);
        $db->table('businesses')->where('id',$number)->update(['status'=>2]);
    });
    checkAi($job->fresh()->status === 'completed' &&
        $db->table('businesses')->where('id',$number)->value('status') == 2, 'Commit');
    $other = AiBatchJob::create(['status'=>'pending']);
    $dependent = $other->queueItems()->create(['status'=>'pending']);
    $other->delete();
    checkAi($dependent->fresh()->batch_job_id === null, 'FK set null');
    $dependent->delete();
    $counts[] = count($db->getQueryLog());
    $db->disableQueryLog();
}
checkAi($counts[0] === $counts[1],'Query count changed');
$configure('localio_phase1_forbidden');
try { AiBatchJob::find(100); throw new RuntimeException('Silent fallback'); }
catch (QueryException $e) { checkAi(in_array($e->errorInfo[1],[1044,1049,1142,1146],true),'Unexpected error'); }
echo "PASS legacy and split, {$counts[0]} queries each\n";
