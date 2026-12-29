<?php

namespace Tests\Feature;

use App\Livewire\CategoryFaqsForm;
use App\Models\CategoryTranslation;
use App\Services\CategoryFaqImport;
use App\Services\FaqRatings;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

final class CategoryFaqImportTest extends TestCase
{
    private const ORIGINAL = ['question' => 'Existing?', 'answer' => '<p>Original</p>', 'category' => 'Basics'];

    public function createApplication(): Application
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->afterBootstrapping(LoadConfiguration::class, static function () {
            config([
                'public_pages.groups' => [
                    'category' => ['enabled' => true],
                    'subcategory' => ['enabled' => true],
                ],
                'public_pages.zone' => str_repeat('a', 32),
                'public_pages.purge_token' => 'test-only-cloudflare-token',
                'public_pages.siteground' => false,
                'public_pages.disclosure' => false,
            ]);
        });
        $app->make(Kernel::class)->bootstrap();
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['https://api.cloudflare.com/*' => Http::response(['success' => true])]);
        Queue::fake();
        config([
            'database.default' => 'faq_test',
            'database.connections.faq_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'session.driver' => 'array',
            'auth.admin_2fa_enabled' => false,
        ]);
        $this->actingAs(new GenericUser(['id' => 9, 'user_type' => 'admin']));
        DB::statement('create table languages (id integer primary key, lang_code text, status integer)');
        DB::statement("insert into languages values (1,'en-us',1),(2,'de-de',1)");
        DB::statement('create table categories (id integer primary key, parent_id integer)');
        DB::statement('insert into categories values (7,null),(8,7)');
        DB::statement('create table category_translations (id integer primary key, category_id integer, lang_id integer,
            faqs text, faq_categories text, slug text, faq_meta_title text, created_at text, updated_at text)');
        foreach ([[7, 1], [8, 1], [7, 2]] as [$id, $language]) {
            DB::table('category_translations')->insert([
                'category_id' => $id, 'lang_id' => $language, 'slug' => 'slug-'.$id,
                'faqs' => json_encode([self::ORIGINAL]), 'faq_categories' => '["Basics"]', 'faq_meta_title' => 'Original SEO',
            ]);
        }
    }

    private function editor(int $id = 7)
    {
        return Livewire::test(CategoryFaqsForm::class, ['categoryId' => $id]);
    }

    public function test_categories_and_children_append_only_and_reimport_without_writes(): void
    {
        $json = json_encode([
            ['question' => ' existing? ', 'answer' => 'Changed', 'category' => 'Unused'],
            ['question' => 'New question?', 'answer' => '<p>First</p>', 'category' => ' basics '],
            ['question' => 'NEW   QUESTION?', 'answer' => 'Second'],
            ['category' => 'Pricing', 'question' => 'Cost?', 'answer' => 'Free'],
            ['question' => 'Another?', 'answer' => 'Answer'],
        ]);
        $saves = 0;
        CategoryTranslation::saved(function () use (&$saves) { $saves++; });
        foreach ([7, 8] as $id) {
            $form = $this->editor($id)->assertSee('Choose a JSON file');
            $form->set('json_data', $json)->call('uploadJsonFaqs')->assertSee('Added 3 FAQs')
                ->assertSet('faqCategories', ['Basics', 'Pricing'])->assertSet('json_data', '');
            $form->set('json_data', $json)->call('uploadJsonFaqs')->assertSee('Added 0 FAQs');
            $row = CategoryTranslation::where('category_id', $id)->where('lang_id', 1)->firstOrFail();
            $faqs = json_decode($row->faqs, true);
            self::assertCount(4, $faqs);
            self::assertSame(self::ORIGINAL, $faqs[0]);
            self::assertSame(FaqRatings::jsonKey('category', $id, 1, self::ORIGINAL), FaqRatings::jsonKey('category', $id, 1, $faqs[0]));
            self::assertSame('<p>First</p>', $faqs[1]['answer']);
            self::assertSame('Basics', $faqs[1]['category']);
            self::assertSame('General', $faqs[3]['category']);
            self::assertSame('Original SEO', $row->faq_meta_title);
        }
        self::assertSame(2, $saves);
        self::assertSame([
            ['https://localio.com/en-us/slug-7'], ['https://localio.com/en-us/slug-8'],
        ], Http::recorded()->map(fn ($pair) => $pair[0]['files'])->all());
        self::assertSame(json_encode([self::ORIGINAL]), CategoryTranslation::where('lang_id', 2)->value('faqs'));
        Queue::assertNothingPushed();
    }

    public function test_invalid_batches_are_atomic_and_bounded(): void
    {
        $form = $this->editor();
        $valid = ['question' => 'Valid?', 'answer' => 'Yes'];
        foreach ([
            ['[', 'Invalid JSON'], ['{}', 'JSON array'], ['[]', 'JSON array'],
            [json_encode([$valid, ['question' => 'No answer']]), 'FAQ 2: answer'],
            [json_encode([['question' => [], 'answer' => 'test']]), 'FAQ 1: question'],
            [json_encode([['category' => null] + $valid]), 'FAQ 1: category'],
            [json_encode([['answer' => '<img src=x onerror=alert(1)>'] + $valid]), 'FAQ 1:'],
            [json_encode([['answer' => '<p> </p>'] + $valid]), 'FAQ 1:'],
            [json_encode([['question' => str_repeat('q', 501)] + $valid]), 'FAQ 1: question'],
            [json_encode(array_fill(0, 501, $valid)), '1 to 500'],
            [str_repeat('x', CategoryFaqImport::MAX_BYTES + 1), '256 KiB'],
        ] as [$json, $message]) {
            $form->set('json_data', $json)->call('uploadJsonFaqs')->assertSee($message);
        }
        self::assertCount(0, Http::recorded());
        self::assertSame(json_encode([self::ORIGINAL]), CategoryTranslation::first()->faqs);
        Queue::assertNothingPushed();
    }

    public function test_concurrent_import_and_manual_edits_preserve_the_latest_data(): void
    {
        $first = $this->editor();
        $second = $this->editor();
        $stale = $this->editor();
        $first->set('json_data', '[{"question":"Q1","answer":"A1"}]')->call('uploadJsonFaqs');
        $second->set('json_data', '[{"question":"Q2","answer":"A2"}]')->call('uploadJsonFaqs')
            ->assertSet('faqs.1.question', 'Q1')->assertSet('faqs.2.question', 'Q2');
        $stale->call('deleteFAQ', 0)->assertSee('FAQs changed in another tab');
        $second->call('editFAQ', 2)->set('faqAnswer', 'Edited')->call('updateFAQ')
            ->assertSet('faqs.2.answer', 'Edited')->call('deleteFAQ', 1)->assertSet('faqs.1.question', 'Q2');
        self::assertCount(2, json_decode(CategoryTranslation::first()->faqs));
    }

    public function test_selected_language_and_manual_faq_management(): void
    {
        session(['lang_code' => 'de-de']);
        $this->editor()->assertSet('lang_id', 2)
            ->set('json_data', '[{"question":"Hilfe?","answer":"Ja."}]')->call('uploadJsonFaqs')
            ->set('newCategoryName', 'Weitere')->call('addFaqCategory')
            ->set('faqCategoryId', 'Weitere')->set('faqQuestion', 'Frage?')->set('faqAnswer', 'Antwort.')
            ->call('addFAQ')->assertSet('faqs.2.category', 'Weitere')
            ->call('deleteFaqCategory', 1)->assertSet('faqs.2.category', 'General');
        self::assertSame(json_encode([self::ORIGINAL]), CategoryTranslation::where('id', 1)->value('faqs'));
        self::assertCount(3, json_decode(CategoryTranslation::where('id', 3)->value('faqs')));
    }

    public function test_import_requires_admin_authorization(): void
    {
        $this->actingAs(new GenericUser(['id' => 10, 'user_type' => 'user']));
        $this->editor()->set('json_data', '[{"question":"Q","answer":"A"}]')
            ->call('uploadJsonFaqs')->assertForbidden();
        self::assertCount(0, Http::recorded());
    }

    public function test_missing_or_corrupt_translation_is_not_replaced(): void
    {
        $json = '[{"question":"Q","answer":"A"}]';
        $this->editor(99)->set('json_data', $json)->call('uploadJsonFaqs')->assertSee('Create this category translation');
        DB::table('category_translations')->where('id', 1)->update(['faqs' => '{']);
        $this->editor()->set('json_data', $json)->call('uploadJsonFaqs')->assertSee('Existing FAQ data is invalid');
        self::assertSame('{', CategoryTranslation::first()->faqs);
        self::assertSame(3, CategoryTranslation::count());
    }
}
