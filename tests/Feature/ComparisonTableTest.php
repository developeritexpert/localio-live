<?php

namespace Tests\Feature;

use App\Services\ComparisonTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ComparisonTableTest extends TestCase
{
    public function test_fragment_budget_is_shared_and_rejects_before_feature_sql(): void
    {
        config(['cache.default'=>'array']);
        $table = new ComparisonTable;
        $pair = collect([(object)['id'=>1,'category_id'=>7]]);
        for ($i = 0; $i < 60; $i++) {
            $request = Request::create('/?comparison_search=x&start=0');
            $request->server->set('REMOTE_ADDR', '192.0.2.45');
            $request->headers->set('X-Requested-With','XMLHttpRequest');
            $this->app->instance('request', $request);
            // Four compared businesses leave no picker slots and require no DB.
            $this->assertSame(200, $table->render(collect(array_fill(0, 4, $pair->first())), 1)->status());
        }
        $request = Request::create('/?comparison_group=Support&start=10');
        $request->server->set('REMOTE_ADDR', '192.0.2.45');
        $this->app->instance('request', $request);
        $response = $table->render($pair, 1);
        $this->assertSame(429, $response->status());
        $this->assertTrue($response->headers->has('Retry-After'));
    }

    public function test_localized_feature_batches_are_bounded_private_and_stable(): void
    {
        config(['database.default'=>'comparison', 'database.connections.comparison'=>[
            'driver'=>'sqlite', 'database'=>':memory:',
        ]]);
        DB::unprepared("
            create table features (id integer primary key, category_id int, status text, group_key text, key_priority int);
            create table feature_translations (feature_id int, lang_id int, name text, key_priority int);
            create table business_feature (business_id int, feature_id int);
            create table business_offer_products (id int, business_id int, sort_order int);
            create table business_offer_plans (id int, business_product_id int, sort_order int);
            create table business_offer_plan_features (business_plan_id int, feature_id int, sort_order int);
            insert into business_feature values (2,11);
            insert into feature_translations values (11,2,'Fonction & test',1),(11,1,'English',1);
            insert into features values (252,7,'inactive','Plans',99),(253,8,'active','Plans',99);
        ");
        DB::table('features')->insert(array_map(fn ($id) => [
            'id'=>$id, 'category_id'=>7, 'status'=>'active', 'group_key'=>'Plans', 'key_priority'=>200-$id,
        ], range(1,251)));
        $pair = collect([(object)['id'=>1,'category_id'=>7], (object)['id'=>2,'category_id'=>7]]);
        $fetch = function ($link) use ($pair) {
            $request = Request::create('/fr-fr/comparaison/a-vs-b'.$link);
            $request->headers->set('X-Requested-With','XMLHttpRequest');
            $this->app->instance('request', $request);
            return (new ComparisonTable)->render($pair, 2);
        };
        $response = $fetch(ComparisonTable::link('Key features',10));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $page = $response->getData(true);
        $this->assertSame(ComparisonTable::BATCH, substr_count($page['html'], 'comp-feat-row'));
        $this->assertStringContainsString('Fonction &amp; test', $page['html']);
        $this->assertStringNotContainsString('English', $page['html']);
        $this->assertSame(1, substr_count($page['html'], 'fa-check'));
        $last = $fetch($page['next'])->getData(true);
        $this->assertNull($last['next']);
        $this->assertSame(1, substr_count($last['html'], 'comp-feat-row'));
        $this->assertStringContainsString('Feature #251', $last['html']);
    }
}
