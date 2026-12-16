<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ContentGenerationController;
use App\Http\Middleware\AdminCheck;
use App\Livewire\BusinessEdit;
use App\Livewire\BusinessListing;
use App\Models\AiBatchJob;
use App\Models\AiContentQueue;
use App\Models\Business;
use App\Models\BusinessTranslation;
use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class SecondaryCategorySubcategoryOnlyTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([AdminCheck::class]);
        $admin = User::where('user_type', 'admin')->first() ?? User::first();
        if ($admin) {
            $this->actingAs($admin)->withSession(['admin_2fa_verified' => true]);
        }
    }

    private function makeCat(string $name, ?int $parentId = null): Category
    {
        $cat = Category::create([
            'status'      => 1,
            'is_parent'   => $parentId ? 0 : 1,
            'parent_id'   => $parentId,
            'category_id' => $parentId,
        ]);
        CategoryTranslation::create([
            'category_id' => $cat->id,
            'lang_id'     => 1,
            'name'        => $name,
            'slug'        => strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name)) . '-' . uniqid(),
        ]);

        return $cat;
    }

    private function makeBiz(string $name, ?int $categoryId = null): Business
    {
        $biz = Business::create([
            'status'               => 1,
            'created_by'           => auth()->id() ?? 1,
            'active_all_countries' => 1,
            'category_id'          => $categoryId,
        ]);
        BusinessTranslation::create([
            'business_id'       => $biz->id,
            'lang_id'           => 1,
            'name'              => $name,
            'slug'              => strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name)) . '-' . uniqid(),
            'status'            => 1,
            'short_description' => 'Test summary for ' . $name,
        ]);

        return $biz;
    }

    public function test_existing_parent_category_in_pivot_is_automatically_hidden_on_model_and_listing(): void
    {
        $uid = strtoupper(substr(uniqid(), -6));
        $parentA = $this->makeCat('QA Parent Alpha ' . $uid, null);
        $parentB = $this->makeCat('QA Parent Wrong ' . $uid, null);
        $subA = $this->makeCat('QA Sub One ' . $uid, $parentA->id);
        $subB = $this->makeCat('QA Sub Two ' . $uid, $parentB->id);

        $biz = $this->makeBiz('QA Existing Pivot Biz ' . $uid, $subA->id);

        // Simulate legacy/wrong database state where a parent category sits in business_sub_category
        DB::table('business_sub_category')->insert([
            ['business_id' => $biz->id, 'category_id' => $parentB->id],
            ['business_id' => $biz->id, 'category_id' => $subB->id],
        ]);

        $fresh = Business::with('subCategories.translations')->find($biz->id);
        $this->assertEquals([$subB->id], $fresh->subCategories->pluck('id')->all());

        $listingHtml = Livewire::test(BusinessListing::class)->html();
        $this->assertStringContainsString('QA Sub Two ' . $uid, $listingHtml);
        $this->assertStringNotContainsString('QA Parent Wrong ' . $uid, $listingHtml);
    }

    public function test_apply_categories_and_batch_json_filter_out_parent_secondary_categories(): void
    {
        $uid = strtoupper(substr(uniqid(), -6));
        $parentA = $this->makeCat('QA Parent A ' . $uid, null);
        $parentB = $this->makeCat('QA Parent B ' . $uid, null);
        $subPrimary = $this->makeCat('QA Pri Sub ' . $uid, $parentA->id);
        $subSecondary = $this->makeCat('QA Sec Sub ' . $uid, $parentB->id);

        $biz = $this->makeBiz('QA Batch Cat Biz ' . $uid, null);
        $job = AiBatchJob::create([
            'provider'    => 'manual',
            'batch_id'    => 'BATCH-MANUAL-CAT' . $uid,
            'prompt_type' => 'categories',
            'status'      => 'pending',
            'total_items' => 1,
        ]);
        AiContentQueue::create([
            'batch_job_id'      => $job->id,
            'resource_type'     => 'business',
            'resource_id'       => $biz->id,
            'content_field'     => 'categories',
            'openai_request_id' => "biz_{$biz->id}_categories",
            'status'            => 'pending',
        ]);

        $ctrl = app(ContentGenerationController::class);
        $res = $ctrl->processSingleBatchResultJson(json_encode([
            'batch_id'   => $job->batch_id,
            'businesses' => [[
                'business_id' => $biz->id,
                'categories'  => [
                    'primary_category_id'    => $parentA->id,
                    'primary_subcategory_id' => $subPrimary->id,
                    'parent_category_id'     => $parentA->id,
                    'category_ids'           => [$parentA->id, $parentB->id],
                    'subcategory_ids'        => [$parentB->id, $subSecondary->id],
                ],
            ]],
        ]));

        $this->assertTrue($res['success']);
        $biz->refresh();
        $this->assertSame($subPrimary->id, (int) $biz->category_id);

        $rawPivotIds = DB::table('business_sub_category')
            ->where('business_id', $biz->id)
            ->pluck('category_id')
            ->all();
        $this->assertEquals([$subSecondary->id], $rawPivotIds);
    }

    public function test_import_json_does_not_attach_parent_or_primary_as_secondary(): void
    {
        $uid = strtoupper(substr(uniqid(), -6));
        $parent = $this->makeCat('QA Import Parent ' . $uid, null);
        $sub = $this->makeCat('QA Import Sub ' . $uid, $parent->id);
        $otherSub = $this->makeCat('QA Import Other Sub ' . $uid, $parent->id);

        $ctrl = app(ContentGenerationController::class);
        $req = Request::create('/admin-dashboard/content-generation/import-json', 'POST', [
            'json_data' => json_encode([[
                'name'                   => 'QA Imported Cat Biz ' . $uid,
                'url'                    => 'https://impcat-' . strtolower($uid) . '.example.com',
                'primary_subcategory_id' => $sub->id,
                'subcategory_ids'        => [$parent->id, $otherSub->id],
            ]]),
        ]);
        $ctrl->importJson($req);

        $bizId = BusinessTranslation::where('name', 'QA Imported Cat Biz ' . $uid)->value('business_id');
        $this->assertNotNull($bizId);

        $rawPivotIds = DB::table('business_sub_category')
            ->where('business_id', $bizId)
            ->pluck('category_id')
            ->all();
        $this->assertEquals([$otherSub->id], $rawPivotIds);
    }

    public function test_admin_edit_hides_parent_categories_and_syncs_only_subcategories(): void
    {
        $uid = strtoupper(substr(uniqid(), -6));
        $parent = $this->makeCat('QA Edit Parent ' . $uid, null);
        $wrongParent = $this->makeCat('QA Edit Wrong Parent ' . $uid, null);
        $subValid = $this->makeCat('QA Edit Sub Valid ' . $uid, $parent->id);

        $biz = $this->makeBiz('QA Edit Cat Biz ' . $uid, $parent->id);

        $component = Livewire::test(BusinessEdit::class, ['id' => $biz->id]);
        $html = $component->html();

        // Wrong parent should not appear in secondary subcat checkbox ids
        $this->assertStringNotContainsString('id="subcat_' . $wrongParent->id . '"', $html);
        $this->assertStringContainsString('id="subcat_' . $subValid->id . '"', $html);

        // Even if parent IDs are submitted in selected_sub_categories, sync rejects them
        $component
            ->set('selected_sub_categories', [$wrongParent->id, $parent->id, $subValid->id])
            ->call('updateBusiness')
            ->assertHasNoErrors();

        $rawPivotIds = DB::table('business_sub_category')
            ->where('business_id', $biz->id)
            ->pluck('category_id')
            ->all();
        $this->assertEquals([$subValid->id], $rawPivotIds);
    }
}
