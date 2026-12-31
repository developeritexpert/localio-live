<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ContentGenerationController;
use App\Http\Controllers\Admin\TranslationsController;
use App\Models\EntitySectionTranslation as Section;
use App\Models\TranslationBatch as Batch;
use App\Services\BatchWorkQueue;
use App\Services\CategorySectionBatch;
use App\Services\TranslationBatchFiles as Files;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

final class TranslationBatchFilesTest extends TestCase
{
    private string $dir;
    private BatchWorkQueue $queue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/translation-test-'.bin2hex(random_bytes(10));
        mkdir($this->dir.'/app', 0700, true);
        $this->app->useStoragePath($this->dir);
        config(['database.default'=>'bulk_test', 'database.connections.bulk_test'=>['driver'=>'sqlite','database'=>':memory:']]);
        $this->queue = new BatchWorkQueue();
        (require database_path('migrations/2026_10_27_120000_create_entity_section_translations_table.php'))->up();
        DB::unprepared(<<<'SQL'
            create table translation_batches(id integer primary key,type text,model text,openai_batch_id text,status text,request_count integer,successful_count integer,failed_count integer,completed_at text,created_at text,updated_at text);
            create table business_imports(id integer primary key,status text,updated_at text);
            create table bcp47_languages(id integer primary key,code text,status integer);
            create table languages(id integer primary key,lang_code text,status integer);
            create table categories(id integer primary key,status integer);
            create table category_translations(id integer primary key,category_id integer,lang_id integer);
            insert into bcp47_languages values(1,'en-US',1),(2,'fr-FR',1);
            insert into languages values(1,'en-us',1),(2,'fr-fr',1);
            insert into categories values(1,1);
            insert into category_translations values(1,1,1);
            SQL);
    }

    protected function tearDown(): void
    {
        if (isset($this->dir)) (new \Illuminate\Filesystem\Filesystem())->deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function seedJobs(int $jobs, int $size = 1): array
    {
        for ($i = 0; $i < $jobs; $i++) {
            $job = Batch::create(['type'=>CategorySectionBatch::TYPE,'status'=>'waiting','request_count'=>$size]);
            $rows = [];
            for ($j=0; $j<$size; $j++) {
                $row = ['entity_id'=>1,'entity_type'=>'category','field_key'=>"key_{$job->id}_$j",'source_headline'=>"Test $i $j",'source_hash'=>'abc'];
                $rows[] = $row + ['lang_id'=>1,'status'=>'completed','batch_id'=>null];
                $rows[] = $row + ['lang_id'=>2,'status'=>'batched','batch_id'=>$job->id];
            }
            Section::insert($rows);
        }
        return Batch::pluck('id')->all();
    }

    private function batchResult(int $id): string
    {
        $data = app(TranslationsController::class)->downloadBatchJson(Batch::findOrFail($id))->getData(true);
        foreach ($data['translations'] as &$row) $row['translated_headline'] = 'Traduit';
        return json_encode($data);
    }

    private function archive(array $entries): UploadedFile
    {
        $path = $this->dir.'/'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive();
        self::assertTrue($zip->open($path, ZipArchive::CREATE));
        foreach ($entries as $name => $data) $zip->addFromString($name, $data);
        $zip->close();
        return new UploadedFile($path, 'results.zip', 'application/zip', null, true);
    }

    private function next(): void
    {
        self::assertTrue($this->queue->runNext(app(ContentGenerationController::class)));
    }

    private function task(string $id): array
    {
        return collect($this->queue->history(7, true))->firstWhere('id', $id);
    }

    public function test_owner_scheduler_download_zip_and_cleanup(): void
    {
        $ids = $this->seedJobs(3);
        $id = $this->queue->enqueue(7,'translation-export',$ids,['mode'=>'all']);
        self::assertSame($id, $this->queue->enqueue(7,'translation-export',array_reverse($ids),['mode'=>'all']));
        self::assertSame([], $this->queue->history(7));
        self::assertSame([], $this->queue->history(8,true));
        $lock = fopen(storage_path('app/content-import.lock'),'c+');
        flock($lock, LOCK_EX);
        Artisan::call('batch-results:process');
        self::assertSame(0, $this->task($id)['done']);
        fclose($lock);
        self::assertSame(0, Artisan::call('batch-results:process'));
        self::assertSame('finalizing', $this->task($id)['status']);
        $this->next();
        $zip = new ZipArchive();
        $path = $this->queue->download(7, $id, 1);
        self::assertTrue($zip->open($path));
        self::assertSame(3, $zip->numFiles);
        self::assertSame(2, json_decode($zip->getFromName('localio_category_translation_2.json'), true)['batch_id']);
        $zip->close();
        try {
            $this->queue->download(8, $id, 1);
            self::fail('Not owned');
        } catch (\DomainException) {}
        $file = storage_path("app/batch_work/$id.json");
        $manifest = json_decode(file_get_contents($file),true);
        $manifest['updated'] -= 49*3600;
        file_put_contents($file,json_encode($manifest));
        $this->queue->cleanup();
        self::assertFileDoesNotExist($path);
    }

    public function test_partial_upload_retry_and_replay(): void
    {
        $this->seedJobs(2);
        $one = $this->batchResult(1);
        $two = $this->batchResult(2);
        $files = [UploadedFile::fake()->createWithContent('one.json',$one),
            UploadedFile::fake()->createWithContent('bad.json','{')];
        $id = Files::stage($this->queue,7,$files);
        self::assertSame(0, Batch::where('status','completed')->count());
        $this->next();
        self::assertSame('partial', $this->task($id)['status']);
        self::assertSame([1], $this->task($id)['results']['completed']);
        self::assertStringContainsString('bad.json', $this->task($id)['results']['failed'][0]);
        $retry = Files::stage($this->queue,7,[$this->archive(['one.json'=>str_replace('Traduit','Overwrite',$one),'two.json'=>$two])]);
        $this->next();
        self::assertSame([2],$this->task($retry)['results']['completed']);
        self::assertSame(2,Section::where('translated_headline','Traduit')->count());
        self::assertEmpty(glob(storage_path('app/batch_work/*.input*')));
    }

    public function test_unsafe_zip_is_rejected_before_any_write(): void
    {
        $this->seedJobs(1);
        try {
            Files::stage($this->queue, 7, [str_repeat('x',Files::JSON_LIMIT + 1)]);
            self::fail('Oversized JSON was accepted.');
        } catch (\DomainException $e) {
            self::assertEmpty($this->queue->history(7, true));
        }
        foreach (['../bad.json'=>'{}','huge.json'=>str_repeat('a',1048577),'bomb.json'=>str_repeat('x',200000),'nested.zip'=>'test'] as $name=>$body) {
            $id = Files::stage($this->queue,7,[$this->archive(['good.json'=>$this->batchResult(1),$name=>$body])]);
            $this->next();
            self::assertSame('failed', $this->task($id)['status']);
            self::assertSame('waiting', Batch::first()->status);
        }
    }

    public function test_business_and_review_jobs_use_only_their_reserved_rows(): void
    {
        DB::unprepared(<<<'SQL'
            create table business_translations(id integer primary key,business_id integer,lang_id integer,name text,description text,created_at text,updated_at text);
            insert into business_translations values(1,5,1,'Example','Source',null,null);
            create table reviews(id integer primary key,lang_id integer,status text);
            create table review_translations(id integer primary key,reviews_id integer,language_id integer,batch_id integer,openai_custom_id text,status text,source_locale text,target_locale text,title text,description text,translated_title text,translated_text text,translated_at text,updated_at text,created_at text);
            insert into reviews values(8,1,'published');
            insert into review_translations(id,reviews_id,language_id,title,description,status) values(1,8,1,'Good','Very good','ORIGINAL');
            insert into review_translations(id,reviews_id,language_id,batch_id,openai_custom_id,target_locale,status) values(2,8,2,2,'review_8_fr-FR','fr-FR','BATCHED');
            SQL);
        Batch::create(['type'=>'business_translation','status'=>'waiting','request_count'=>1]);
        Batch::create(['type'=>'reviews','status'=>'waiting','request_count'=>1]);
        Section::create(['entity_id'=>5,'entity_type'=>'business','lang_id'=>2,'field_key'=>'description',
            'source_subtext'=>'Source','source_hash'=>hash('sha256','Source'),'batch_id'=>1,'status'=>'batched']);
        $files = new Files();
        [$entries] = $files->export(['ids'=>[2,1],'cursor'=>0],250);
        $review = $entries[0][1];
        $business = $entries[1][1];
        self::assertSame('Very good',$review['requests'][0]['review_text']);
        $review['requests'][0]['translated_text'] = 'Très bien';
        $review['requests'][0]['translated_title'] = 'Bien';
        $business['items'][0]['translated_text'] = 'Exemple';
        $bad = $business;
        $bad['items'][0]['target_locale'] = 'es-ES';
        $id = Files::stage($this->queue, 7,[json_encode($bad),json_encode($review)]);
        $this->next();
        self::assertSame([2],$this->task($id)['results']['completed']);
        self::assertSame('Très bien',DB::table('review_translations')->where('id',2)->value('translated_text'));
        self::assertSame(1,DB::table('business_translations')->count());
        $retry = Files::stage($this->queue, 7,[json_encode($business)]);
        $this->next();
        self::assertSame('completed',$this->task($retry)['status']);
        self::assertSame('Exemple',DB::table('business_translations')->where('lang_id',2)->value('description'));
    }

    public function test_controller_selection_all_and_multiple_files(): void
    {
        $this->actingAs((new \App\Models\User())->forceFill(['id'=>7, 'user_type'=>'admin']));
        $controller = app(TranslationsController::class);
        $this->seedJobs(23);
        Batch::whereKey(3)->update(['status'=>'completed']);
        $submit = fn ($data) => $controller->bulkDownload(\Illuminate\Http\Request::create('/','POST',$data), $this->queue);
        $submit(['selection'=>'selected','ids'=>[1,3]]);
        self::assertEmpty($this->queue->history(7,true));
        foreach ([[1],[1,2]] as $ids) {
            $submit(['selection'=>'selected','ids'=>$ids]);
            $task = $this->queue->history(7,true)[0];
            self::assertSame(count($ids), $task['total']);
            $this->queue->action(7, $task['id'], 'cancel');
            $this->queue->action(7, $task['id'], 'delete');
        }
        $submit(['selection'=>'all','type'=>CategorySectionBatch::TYPE]);
        self::assertSame(22,$this->queue->history(7,true)[0]['total']);
        $this->next();
        $this->next();
        $uploads = fn () => [UploadedFile::fake()->createWithContent('first.json',$this->batchResult(1)),
            UploadedFile::fake()->createWithContent('second.json',$this->batchResult(2))];
        foreach ([1,2] as $attempt) {
            $request = \Illuminate\Http\Request::create('/', 'POST', [], [], ['files'=>$uploads()]);
            $controller->bulkUpload($request, $this->queue);
        }
        self::assertCount(2,$this->queue->history(7,true));
        $this->next();
        self::assertSame(3,Batch::where('status','completed')->count());
        foreach (['Admin.translations.batch-jobs','Admin.content-generation.batch-work','admin_layout.master'] as $view) {
            $blade = file_get_contents(app('view')->getFinder()->find($view));
            token_get_all(app('blade.compiler')->compileString($blade), TOKEN_PARSE);
        }
    }

    public function test_navigation_and_bulk_routes_require_admin(): void
    {
        $this->actingAs((new \App\Models\User())->forceFill(['id'=>9, 'user_type'=>'user']));
        $response = app(\App\Http\Middleware\AdminCheck::class)->handle(
            \Illuminate\Http\Request::create('/admin-dashboard/translations/batch-jobs', 'POST'),
            fn () => self::fail('Non-admin reached a transfer action')
        );
        self::assertTrue($response->isRedirect());
        $sidebar = file_get_contents(resource_path('views/admin_layout/master.blade.php'));
        self::assertSame(1,substr_count($sidebar,"route('translations.batch-jobs')"));
        self::assertLessThan(strpos($sidebar,"route('translations.businesses')"),strpos($sidebar,"route('translations.batch-jobs')"));
        foreach (['translations.batch-jobs.bulk-upload','translations.batch-jobs.bulk-download',
            'translations.batch-jobs.download','content-gen.batch-jobs.work'] as $name) {
            $route = app('router')->getRoutes()->getByName($name);
            self::assertContains('auth',$route->middleware());
            self::assertContains('admin',$route->middleware());
        }
    }

    public function test_bounded_work_and_progress(): void
    {
        $ids = $this->seedJobs(40,25);
        $entries = [];
        foreach ($ids as $id) $entries["$id.json"] = $this->batchResult($id);
        $zip = $this->archive($entries);
        unset($entries);
        $sql = 0;
        DB::listen(function () use (&$sql) { $sql++; });
        foreach (['export','import'] as $kind) {
            $id = $kind === 'export' ? $this->queue->enqueue(7,'translation-export',$ids,['mode'=>'all'])
                : Files::stage($this->queue,7,[$zip]);
            $cpu = static function () {
                $u = getrusage();
                return ($u['ru_utime.tv_sec']+$u['ru_stime.tv_sec'])*1000+($u['ru_utime.tv_usec']+$u['ru_stime.tv_usec'])/1000;
            };
            $slices = 0;
            $max = 0;
            $sql = 0;
            if (function_exists('memory_reset_peak_usage')) memory_reset_peak_usage();
            $start = $cpu();
            do {
                $before = $this->task($id)['done'];
                $slice = $cpu();
                $this->next();
                $max = max($max,$cpu()-$slice);
                $task = $this->task($id);
                self::assertLessThanOrEqual(10, $task['done']-$before);
                self::assertLessThan(45,++$slices);
            } while (in_array($task['status'], ['queued','running','finalizing']));
            self::assertSame($kind === 'export' ? 'ready' : 'completed', $task['status']);
            if (getenv('BATCH_METRICS')) printf("%s %d slices CPU %.1f ms max %.1f ms peak %.1f MiB SQL %d\n",
                $kind,$slices,$cpu()-$start,$max,memory_get_peak_usage(true)/1048576,$sql);
        }
    }
}
