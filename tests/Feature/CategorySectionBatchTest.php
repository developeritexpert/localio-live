<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\TranslationsController;
use App\Models\Category;
use App\Models\EntitySectionTranslation as Section;
use App\Models\TranslationBatch as Batch;
use App\Services\CategorySectionBatch as Jobs;
use App\Services\ContentTemplateService as Templates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CategorySectionBatchTest extends TestCase
{
    private TranslationsController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'matrix_test', 'database.connections.matrix_test'=>['driver'=>'sqlite','database'=>':memory:']]);
        $this->controller = app(TranslationsController::class);
        (require database_path('migrations/2026_10_27_120000_create_entity_section_translations_table.php'))->up();
        DB::statement('create table translation_batches (id integer primary key, openai_batch_id text, type text, model text, status text, request_count integer, successful_count integer, completed_at text, created_at text, updated_at text)');
        DB::statement('create table categories (id integer primary key, parent_id integer, status integer)');
        DB::statement('create table category_translations (id integer primary key, category_id integer, lang_id integer, name text, slug text)');
        DB::statement('create table bcp47_languages (id integer primary key, code text, name text, status integer)');
        DB::statement('create table languages (id integer primary key, lang_code text, base_language_id integer, status integer)');
        DB::statement('create table content_templates (id integer primary key, lang_id integer, section_group text, option_number integer, field_key text, is_active integer, headline text, subtext text)');
        DB::statement('create table content_template_assignments (entity_id integer, entity_type text, lang_id integer, field_key text, template_id integer)');
        DB::statement('create table static_content_keys (id integer primary key, key text)');
        DB::statement("insert into categories values (1,null,1),(2,1,1),(3,null,0)");
        DB::statement("insert into category_translations values (1,1,1,'Web hosting','hosting'),(2,2,2,'Autre','autre'),(3,2,1,'Agents','agents'),(4,3,1,'Inactive','inactive')");
        DB::statement("insert into bcp47_languages values (1,'en-US','English',1),(2,'fr-FR','French',1),(3,'es-ES','Spanish',1),(4,'it-IT','Italian',0)");
        DB::statement("insert into languages values (1,'en-us',1,1),(2,'fr-fr',2,1),(3,'es-es',3,1),(4,'it-it',4,1),(5,'tr-tr',2,1)");
        DB::statement("insert into content_templates values (1,1,'category',1,'top_10',1,'Top [category]','Guide')");
    }

    private function source(int $id, string $key = 'top_10'): Section
    {
        return Section::create(['entity_type'=>'category','entity_id'=>$id,'lang_id'=>1,'field_key'=>$key,
            'section_group'=>'category','source_hash'=>'hash','source_headline'=>"Title $id",'status'=>'completed']);
    }

    private function matrix(array $query = []): array
    {
        $request = Request::create('/admin-dashboard/translations/templates', 'GET', $query);
        $this->app->instance('request', $request);
        return $this->controller->templates($request)->getData();
    }

    public function test_partial_source_preparation_search_filter_and_pagination(): void
    {
        $this->source(1);
        $data = $this->matrix();
        self::assertSame(['Category: Web hosting','Subcategory: Agents'], array_column($data['matrix'],'entity_title'));
        self::assertTrue($data['matrix'][1]['prepare']);
        self::assertSame([3=>'es-ES',2=>'fr-FR'], $data['targets']);
        self::assertGreaterThan(0, Templates::prepareCategorySources([2]));
        self::assertSame(0, Templates::prepareCategorySources([2]));
        self::assertSame('Title 1', Section::find(1)->source_headline);
        for ($i=0; $i<26; $i++) $this->source(2, 'demo_'.$i);
        $data = $this->matrix(['search'=>'demo_', 'category_id'=>2,'section_group'=>'category','page'=>2]);
        self::assertSame(26, $data['items']->total());
        self::assertCount(1, $data['matrix']);
        self::assertStringContainsString('/en-us/agents', $data['matrix'][0]['page_url']);
        self::assertGreaterThan(0, $this->matrix(['search'=>'Agents'])['items']->total());
        self::assertSame(0, $this->matrix(['search'=>'Inactive'])['items']->total());
    }

    public function test_selection_duplicate_protection_and_completion(): void
    {
        $ids = [$this->source(1)->id, $this->source(2)->id];
        $request = Request::create('/', 'POST', ['sections'=>[$ids[0]],'target_locales'=>['fr-FR']]);
        $this->controller->submitCategoryBatch($request);
        self::assertSame(1, Batch::first()->request_count);
        self::assertSame('batched', $this->matrix(['category_id'=>1])['matrix'][0]['locales']['fr-FR']['status']);
        self::assertSame(3, Jobs::create($ids, [2,3]));
        self::assertSame(0, Jobs::create($ids, [2,3]));
        self::assertSame(2, Batch::count());
        $job = Batch::first();
        $json = $this->controller->downloadBatchJson($job)->getData(true);
        $upload = fn ($data) => $this->controller->uploadBatchResult(Request::create('/', 'POST', ['result_text'=>json_encode($data)]));
        $upload($json);
        self::assertSame('waiting', $job->fresh()->status);
        $json['translations'][0]['translated_headline'] = 'Titre';
        $upload($json);
        self::assertSame('completed', $job->fresh()->status);
        self::assertSame('Titre', Templates::resolveCategorySection(Category::find(1),'top_10',2)['headline']);
        $json['translations'][0]['translated_headline'] = 'Overwrite';
        $upload($json);
        Jobs::remove($job->id);
        self::assertSame(0, Jobs::create([$ids[0]],[2]));
        self::assertSame('Titre', Section::where('lang_id',2)->where('entity_id',1)->value('translated_headline'));
        Jobs::remove(Batch::first()->id);
        self::assertSame(3, Jobs::create($ids, [2,3]));
    }

    public function test_bounded_groups_and_stale_results_are_atomic(): void
    {
        $ids = [];
        for ($i=0; $i<15; $i++) $ids[] = $this->source(1,'field_'.$i)->id;
        Jobs::create($ids,[2,3]);
        self::assertSame([25,5], Batch::orderBy('id')->pluck('request_count')->all());
        $job = Batch::first();
        $codes = [2=>'fr-FR',3=>'es-ES'];
        $items = Jobs::payload($job,$codes)['translations'];
        foreach ($items as &$item) $item['translated_headline'] = 'Example';
        unset($item);
        Section::whereKey($ids[10])->update(['source_headline'=>'Changed']);
        try {
            Jobs::complete($job->id,$items,$codes);
            self::fail('Stale source accepted');
        } catch (ValidationException $e) {
            self::assertSame(0, Section::whereNotNull('translated_headline')->count());
        }
    }

    public function test_invalid_and_duplicate_results_leave_job_retryable(): void
    {
        $source = $this->source(2);
        $data = ['sections'=>[$source->id], 'target_locales'=>['es-ES','fr-FR']];
        $this->controller->submitCategoryBatch(Request::create('/', 'POST', $data));
        $batch = Batch::first();
        $payload = $this->controller->downloadBatchJson($batch)->getData(true);
        self::assertSame(2, count($payload['translations']));
        $payload['translations'][0]['translated_headline'] = 'Título';
        $payload['translations'][1] = $payload['translations'][0];
        foreach (['{', json_encode($payload), json_encode(['batch_id'=>999] + $payload)] as $text) {
            $response = $this->controller->uploadBatchResult(Request::create('/', 'POST', [
                'batch_id'=>$batch->id, 'result_text'=>$text,
            ]));
            self::assertTrue($response->getSession()->has('error'));
            self::assertSame('waiting', $batch->fresh()->status);
            self::assertSame(0, Section::whereNotNull('translated_headline')->count());
        }
        $this->expectException(ValidationException::class);
        $this->controller->submitCategoryBatch(Request::create('/', 'POST', [
            'sections'=>array_fill(0, 26, $source->id), 'target_locales'=>['es-ES'],
        ]));
    }

    public function test_legacy_category_json_does_not_replace_saved_or_reserved_text(): void
    {
        $source = $this->source(1);
        $payload = ['target_locale'=>'fr-FR','strings'=>[['entity_type'=>'category', 'entity_id'=>1,
            'field_key'=>'top_10', 'english_headline'=>'Title 1', 'translated_headline'=>'Titre']]];
        $import = fn ($data) => $this->controller->importTemplatesJson(Request::create('/', 'POST', ['json_text'=>json_encode($data)]));
        $import($payload);
        $payload['strings'][0]['translated_headline'] = 'Overwrite';
        $import($payload);
        self::assertSame('Titre', Section::where('lang_id', 2)->value('translated_headline'));
        self::assertSame(1, Jobs::create([$source->id], [2,3]));
        $payload['target_locale'] = 'es-ES';
        $import($payload);
        self::assertNull(Section::where('lang_id', 3)->value('translated_headline'));
        self::assertSame('batched', Section::where('lang_id', 3)->value('status'));
    }

    public function test_unsupported_source_and_business_isolation(): void
    {
        $biz = Batch::create(['type'=>'business_translation','status'=>'waiting','request_count'=>1]);
        $row = Section::create(['entity_type'=>'business','entity_id'=>1,'lang_id'=>2,'field_key'=>'description','batch_id'=>$biz->id]);
        $request = Request::create('/', 'POST', ['sections'=>[$row->id],'target_locales'=>['en-US']]);
        $this->controller->submitCategoryBatch($request);
        self::assertSame(1, Batch::count());
        self::assertSame('biz_1_description_fr-FR', $this->controller->downloadBatchJson($biz)->getData(true)['items'][0]['custom_id']);
        $this->expectException(ValidationException::class);
        Jobs::create([$row->id],[2]);
    }
}
