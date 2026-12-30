<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessTranslation;
use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\Feature;
use App\Services\PublicEdgePages;
use App\Services\PublicEdgePurge;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Tests\TestCase;

final class PublicFallbackTest extends TestCase
{
    private const FEATURE = '/fr-fr/tools/agents/free-plan';
    private const FAQ = '/fr-fr/example/faqs';
    private const PAIR = '/fr-fr/tools-comparison/one-vs-two';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'public_pages.zone' => str_repeat('a', 32), 'public_pages.purge_token' => str_repeat('b', 32),
            'public_pages.tag_purge' => true,
            'public_pages.ttl' => 300, 'public_pages.disclosure' => false,
            'public_pages.groups' => [
                'feature' => ['enabled' => true, 'paths' => self::FEATURE],
                'business_faqs' => ['enabled' => true, 'paths' => self::FAQ],
                'pair' => ['enabled' => true, 'paths' => self::PAIR],
            ],
        ]);
    }

    private function eligible(string $path, array $data, array $attributes = [], array $state = []): bool
    {
        [$type, $action, $name] = match ($path) {
            '/fr-fr/example' => ['business', 'resolveSlug', 'User.product.product_detail'],
            self::FEATURE => ['feature', 'subCategoryFeatureDetail', 'User.category.category_detail'],
            self::FAQ => ['business_faqs', 'handleBusinessSubPage', 'User.product.business_faqs'],
            self::PAIR => ['pair', 'productComparisonSeo', 'User.product.product_comparison'],
        };
        $request = Request::create('https://localio.com'.$path, 'GET', [], [], [], ['HTTP_ACCEPT' => '*/*']);
        $route = new Route('GET', '{locale}'.substr($path, 6), ['controller' => 'Controller@'.$action, 'uses' => 'Controller@'.$action]);
        $request->setRouteResolver(fn () => $route->bind($request));
        $request->setLaravelSession(app('session.store'));
        $request->session()->put(['lang_id' => 2, 'lang_code' => 'fr-fr']);
        $request->attributes->add($attributes);
        $view = $this->createMock(View::class);
        $view->method('name')->willReturn($name);
        $view->method('getData')->willReturn($data);
        $html = '<link rel="canonical" href="https://localio.com'.$path.'"><div data-faq-id="9"></div>';
        if ($state) {
            $snapshot = ['data' => $state, 'memo' => ['name' => 'category-page', 'locale' => 'fr-fr', 'path' => $request->path()]];
            $html .= '<div wire:snapshot="'.htmlspecialchars(json_encode($snapshot), ENT_QUOTES).'"></div>';
        }
        $response = new Response($html);
        $response->original = $view;
        return PublicEdgePages::safe($request, $response, $type);
    }

    public function test_business_requires_controller_selected_published_fallback(): void
    {
        foreach (['business', 'category', 'subcategory'] as $group) {
            config(["public_pages.groups.$group" => ['enabled' => true, 'paths' => '']]);
        }
        $business = (new Business())->forceFill(['id' => 33, 'status' => 1]);
        $label = (new BusinessTranslation())->forceFill(['id' => 50, 'business_id' => 33,
            'lang_id' => 1, 'slug' => 'example', 'status' => 1, 'name' => 'Example']);
        $business->setRelation('translations', collect([$label]));
        $proof = ['edge.fallbackBusinessTranslation' => $label];
        self::assertFalse($this->eligible('/fr-fr/example', compact('business')));
        self::assertTrue($this->eligible('/fr-fr/example', compact('business'), $proof));
        $label->status = 0;
        self::assertFalse($this->eligible('/fr-fr/example', compact('business'), $proof));
        $label->status = 1;
        $label->business_id = 34;
        self::assertFalse($this->eligible('/fr-fr/example', compact('business'), $proof));
    }

    public function test_feature_requires_verified_hierarchy_content_and_unfiltered_snapshot(): void
    {
        $parent = (new Category)->forceFill(['id' => 5, 'status' => 1]);
        $parent->setRelation('translations', new CategoryTranslation(['slug' => 'tools', 'name' => 'Tools', 'status' => 1, 'lang_id' => 1]));
        $category = (new Category)->forceFill(['id' => 6, 'parent_id' => 5, 'status' => 1]);
        $category->setRelation('parent', $parent)->setRelation('translations', new CategoryTranslation([
            'slug' => 'agents', 'name' => 'Agents', 'status' => 1, 'lang_id' => 1,
        ]));
        $feature = new Feature(['id' => 7, 'category_id' => 5, 'status' => 'active']);
        $feature->setRelation('translations', collect([(object) ['lang_id' => 1, 'slug' => null, 'name' => 'Free plan']]));
        $attrs = ['edge.cards' => collect(), 'edge.feature' => $feature, 'edge.categoryTranslation' => $category->translations, 'edge.listingCategory' => $category];
        $state = ['category' => [null, ['key' => 6]], 'locked_feature_id' => 7, 'feature_slug' => 'free-plan',
            'parent_slug' => 'tools', 'slug' => 'agents', 'lang_id' => 2, 'locale' => 'fr-fr', 'page' => 1,
            'noMatchingProducts' => true, 'hasMoreProducts' => false, 'searchTerm' => '', 'isPriceFilterActive' => false, 'sortBy' => 'highest_rated']
            + array_fill_keys(['selectedOptions', 'defaultOptions', 'selectedFeatures', 'selectedRatings',
                'selectedCriteriaRatings', 'selectedSubCategories', 'optionRanges'], [[]]);
        $check = fn ($override = []) => $this->eligible(self::FEATURE, ['category' => $category], $attrs, $override + $state);
        DB::listen(fn () => self::fail('Unexpected query'));
        self::assertTrue($check());
        foreach (['noMatchingProducts' => false, 'hasMoreProducts' => true, 'selectedOptions' => [[2]], 'searchTerm' => 'private',
            'userId' => 1, 'locked_feature_id' => 8, 'selectedFeatures' => [[1]], 'page' => 2] as $key => $value) {
            self::assertFalse($check([$key => $value]));
        }
        $parent->translations->slug = 'other';
        self::assertFalse($check());
        $parent->translations->slug = 'tools';
        $feature->category_id = 90;
        self::assertFalse($check());
        $feature->category_id = 5;
        $feature->translations->push((object) ['lang_id' => 2, 'slug' => null, 'name' => 'Different']);
        self::assertFalse($check());
        $feature->translations->pop();
        config(['public_pages.groups.feature.paths' => '']);
        self::assertTrue($check());
        config(['public_pages.tag_purge' => false]);
        self::assertFalse($check());
        config(['public_pages.tag_purge' => true]);
        // Once all new local translations match, route-based eligibility resumes.
        $category->translations->lang_id = 2;
        $parent->translations->lang_id = 2;
        $feature->translations->push((object) ['lang_id' => 2, 'slug' => 'free-plan', 'name' => 'Gratuit']);
        self::assertTrue($check());
        $category->translations->status = 0;
        self::assertFalse($check());
        config(['public_pages.groups.feature.enabled' => false]);
        self::assertNull(PublicEdgePages::matchPathType(self::FEATURE));
    }

    public function test_faq_requires_published_match_and_complete_local_answers(): void
    {
        config(['public_pages.groups.business_faqs.paths' => '']);
        $business = (new Business)->forceFill(['id' => 3, 'status' => 1]);
        $translation = (new BusinessTranslation)->forceFill(['id' => 4, 'business_id' => 3, 'slug' => 'example',
            'name' => 'Example', 'status' => 1, 'lang_id' => 1]);
        $business->setRelation('translations', collect([$translation]));
        $faq = (new \App\Models\BusinessFaq)->forceFill(['id' => 9, 'business_id' => 3, 'status' => 1]);
        $faq->setRelation('translations', collect([(object) ['id' => 90, 'business_faq_id' => 9, 'lang_id' => 2, 'question' => 'Q', 'answer' => 'A']]));
        $data = ['business' => $business, 'allFaqs' => collect([$faq])];
        $check = fn () => $this->eligible(self::FAQ, $data, ['edge.fallbackBusinessTranslation' => $translation]);
        self::assertTrue($check());
        self::assertFalse($this->eligible(self::FAQ, $data));
        $translation->status = 0;
        self::assertFalse($check());
        $translation->status = 1;
        $faq->translations->first()->answer = '';
        self::assertFalse($check());
        $faq->translations->pop();
        self::assertFalse($check());
    }

    public function test_pair_needs_every_requested_local_business_in_order(): void
    {
        config(['public_pages.groups.pair.paths' => '']);
        $categoryTranslation = (new CategoryTranslation)->forceFill(['id' => 11, 'category_id' => 5, 'status' => 1, 'lang_id' => 1, 'comparison_slug' => 'tools-comparison']);
        $categoryTranslation->setRelation('category', (new Category)->forceFill(['status' => 1]));
        $businesses = collect(['one', 'two'])->map(fn ($slug, $index) => (new Business)->forceFill(['id' => 1 + $index, 'status' => 1])
            ->setRelation('translations', collect([(object) ['id' => 10 + $index, 'name' => $slug, 'slug' => $slug, 'lang_id' => 2, 'status' => 1]])));
        self::assertTrue($this->eligible(self::PAIR, compact('businesses', 'categoryTranslation')));
        $businesses->first()->translations->first()->lang_id = 1;
        self::assertFalse($this->eligible(self::PAIR, compact('businesses', 'categoryTranslation')));
        $businesses->shift();
        self::assertFalse($this->eligible(self::PAIR, compact('businesses', 'categoryTranslation')));
    }

    public function test_tag_purges_cover_translations_unpublishing_and_deletion_without_inventory(): void
    {
        Http::fake(['*' => Http::response(['success' => true])]);
        foreach (['feature','business_faqs','pair'] as $group) config(["public_pages.groups.$group.paths" => '']);
        self::assertSame([], PublicEdgePages::inventory());
        $purge = new PublicEdgePurge();
        config(['database.connections.tag_test' => ['driver' => 'sqlite','database' => ':memory:']]);
        $db = DB::connection('tag_test');
        $db->statement('create table categories (id integer, status integer)');
        $db->statement('create table feature_translations (feature_id integer, lang_id integer)');
        $db->statement('create table businesses (id integer, status integer, category_id integer)');
        $db->statement('create table business_sub_category (business_id integer, category_id integer)');
        $db->statement('create table business_translations (id integer, description text)');
        $db->table('businesses')->insert(['id' => 31, 'category_id' => 8, 'status' => 1]);
        $db->listen(function (QueryExecuted $event) use ($db, $purge) {
            if ($event->connection === $db) $purge->observe($event);
        });
        $db->beginTransaction();
        $db->table('feature_translations')->insert(['feature_id' => 7, 'lang_id' => 2]);
        $db->table('categories')->where('id', 5)->update(['status' => 0]);
        $db->table('businesses')->whereIn('id', [31, 32])->delete();
        $db->beginTransaction();
        $db->table('businesses')->where('id', 33)->delete();
        $db->rollBack();
        $purge->boundary(new TransactionRolledBack($db));
        $purge->flush();
        Http::assertNothingSent();
        $db->commit();
        $purge->boundary(new TransactionCommitted($db));
        $purge->flush();
        Http::assertSentCount(1);
        self::assertEqualsCanonicalizing(['localio-feature-7', 'localio-category-5', 'localio-business-31',
            'localio-business-32'], Http::recorded()[0][0]['tags']);

        $db->table('businesses')->whereIn('id', range(1, 120))->delete();
        $db->table('categories')->where('id', 5)->delete();
        $purge->flush();
        Http::assertSentCount(2);
        self::assertEqualsCanonicalizing(['localio-business', 'localio-category-5'], Http::recorded()[1][0]['tags']);

        $db->table('businesses')->insert(['id' => 41, 'category_id' => 8, 'status' => 1]);
        $db->table('businesses')->where('id', 41)->update(['status' => 0, 'category_id' => 16]);
        $db->table('business_sub_category')->insert(['business_id' => 42, 'category_id' => 17]);
        $db->table('business_sub_category')->where('business_id', 43)->delete();
        $db->table('business_translations')->where('id', 9)->update(['description' => 'updated']);
        $purge->flush();
        self::assertSame(0, $db->table('businesses')->where('id', 41)->value('status'));
        self::assertSame(16, $db->table('businesses')->where('id', 41)->value('category_id'));
        $request = Http::recorded()[2][0];
        self::assertTrue($request->hasHeader('Authorization', 'Bearer '.config('public_pages.purge_token')));
        self::assertSame('https://api.cloudflare.com/client/v4/zones/'.config('public_pages.zone').'/purge_cache', $request->url());
        self::assertEqualsCanonicalizing(['localio-business-41', 'localio-category-16', 'localio-category-17',
            'localio-business-42', 'localio-business-43', 'localio-bt-9'], $request['tags']);
        $business = (new Business())->newFromBuilder(['id' => 41, 'category_id' => 8]);
        $business->category_id = 16;
        $business->syncChanges();
        $modelTags = \App\Services\PublicEdgeTags::forModel($business);
        self::assertContains('localio-category-8', $modelTags);
        self::assertContains('localio-category-16', $modelTags);
        $empty = \App\Services\PublicEdgeTags::forPage([], null, [], null, [16, 17]);
        self::assertContains('localio-category-16', $empty);
    }

    public function test_translation_writes_purge_tracked_urls_after_commit_only(): void
    {
        Http::fake(['*' => Http::response(['success' => true])]);
        $purge = new PublicEdgePurge();
        config(['database.connections.fallback_test' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        $connection = DB::connection('fallback_test');
        foreach (['feature_translations', 'category_translations', 'business_translations', 'business_faq_translations'] as $table) {
            $connection->statement("create table $table (lang_id integer)");
        }
        $connection->listen(function (QueryExecuted $event) use ($connection, $purge) {
            if ($event->connection === $connection) $purge->observe($event);
        });
        $connection->getEventDispatcher()->listen([TransactionCommitted::class, TransactionRolledBack::class],
            function ($event) use ($connection, $purge) {
                if ($event->connection === $connection) $purge->boundary($event);
            });

        $connection->beginTransaction();
        $connection->table('feature_translations')->insert(['lang_id' => 2]);
        $purge->flush();
        Http::assertNothingSent();
        $connection->rollBack();
        $purge->flush();
        Http::assertNothingSent();

        foreach (['feature_translations', 'category_translations', 'business_translations', 'business_faq_translations'] as $i => $table) {
            $connection->beginTransaction();
            $connection->table($table)->insert(['lang_id' => 2]);
            $purge->flush();
            Http::assertSentCount($i);
            $connection->commit();
            $purge->flush();
        }
        $connection->table('category_translations')->update(['lang_id' => 1]);
        $purge->flush();
        $connection->table('business_faq_translations')->delete();
        $purge->flush();
        Http::assertSentCount(8);
        self::assertSame(['localio-ct'], Http::recorded()[4][0]['tags']);
        self::assertSame(['localio-answer'], Http::recorded()[6][0]['tags']);
        foreach (Http::recorded() as [$request]) {
            if (isset($request['tags'])) continue;
            self::assertEqualsCanonicalizing(array_map(fn ($path) => 'https://localio.com'.$path,
                [self::FEATURE, self::FAQ, self::PAIR]), $request['files']);
        }
    }
}

