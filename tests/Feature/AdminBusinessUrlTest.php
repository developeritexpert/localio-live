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
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class AdminBusinessUrlTest extends TestCase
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

    private function createCategoryWithTranslation(string $suffix): Category
    {
        $cat = Category::create([
            'status'      => 1,
            'is_parent'   => 1,
            'parent_id'   => null,
            'category_id' => null,
        ]);
        CategoryTranslation::create([
            'category_id' => $cat->id,
            'lang_id'     => 1,
            'name'        => 'QA URL Cat ' . $suffix,
            'slug'        => 'qa-url-cat-' . strtolower($suffix),
        ]);

        return $cat;
    }

    private function createBusinessWithTranslation(string $suffix, array $bizOverrides = [], int $transStatus = 1): Business
    {
        $biz = Business::create(array_merge([
            'status'               => 1,
            'created_by'           => auth()->id() ?? 1,
            'active_all_countries' => 1,
            'permanent_url'        => 'https://public-' . strtolower($suffix) . '.example.com',
        ], $bizOverrides));

        BusinessTranslation::create([
            'business_id'       => $biz->id,
            'lang_id'           => 1,
            'name'              => 'QA Url Biz ' . $suffix,
            'slug'              => 'qa-url-biz-' . strtolower($suffix),
            'status'            => $transStatus,
            'short_description' => 'Short description ' . $suffix,
        ]);

        return $biz;
    }

    public function test_migration_column_exists_and_edit_view_displays_business_url_box(): void
    {
        $this->assertTrue(Schema::hasColumn('businesses', 'admin_business_url'));

        $uid = strtoupper(substr(uniqid(), -6));
        $cat = $this->createCategoryWithTranslation($uid);
        $biz = $this->createBusinessWithTranslation($uid, [
            'category_id'        => $cat->id,
            'admin_business_url' => 'https://internal-' . strtolower($uid) . '.example.com/check',
        ]);

        Livewire::test(BusinessEdit::class, ['id' => $biz->id])
            ->assertSet('admin_business_url', 'https://internal-' . strtolower($uid) . '.example.com/check')
            ->assertSee('Screenshot Category')
            ->assertSee('Business URL')
            ->assertSee('This URL is optional and won’t be published.');
    }

    public function test_admin_business_edit_saves_updates_and_clears_optional_admin_business_url(): void
    {
        $uid = strtoupper(substr(uniqid(), -6));
        $cat = $this->createCategoryWithTranslation($uid);
        $biz = $this->createBusinessWithTranslation($uid, [
            'category_id'        => $cat->id,
            'permanent_url'      => 'https://public-keep-' . strtolower($uid) . '.example.com',
            'affiliate_link'     => 'https://aff-keep-' . strtolower($uid) . '.example.com',
            'is_affiliate'       => 1,
            'admin_business_url' => null,
        ]);

        $newUrl = 'https://check-panel.example.com/path?a=1';

        Livewire::test(BusinessEdit::class, ['id' => $biz->id])
            ->set('admin_business_url', $newUrl)
            ->call('updateBusiness')
            ->assertHasNoErrors();

        $biz->refresh();
        $this->assertSame($newUrl, $biz->admin_business_url);
        $this->assertSame('https://public-keep-' . strtolower($uid) . '.example.com', $biz->permanent_url);
        $this->assertSame('https://aff-keep-' . strtolower($uid) . '.example.com', $biz->affiliate_link);

        // Clearing optional Business URL stores null cleanly
        Livewire::test(BusinessEdit::class, ['id' => $biz->id])
            ->set('admin_business_url', '   ')
            ->call('updateBusiness')
            ->assertHasNoErrors();

        $biz->refresh();
        $this->assertNull($biz->admin_business_url);
    }

    public function test_admin_business_edit_rejects_invalid_and_non_http_urls(): void
    {
        $uid = strtoupper(substr(uniqid(), -6));
        $cat = $this->createCategoryWithTranslation($uid);
        $biz = $this->createBusinessWithTranslation($uid, [
            'category_id'        => $cat->id,
            'admin_business_url' => 'https://valid-' . strtolower($uid) . '.example.com',
        ]);

        Livewire::test(BusinessEdit::class, ['id' => $biz->id])
            ->set('admin_business_url', 'not-a-valid-url')
            ->call('updateBusiness')
            ->assertHasErrors(['admin_business_url']);

        Livewire::test(BusinessEdit::class, ['id' => $biz->id])
            ->set('admin_business_url', 'javascript:alert(1)')
            ->call('updateBusiness')
            ->assertHasErrors(['admin_business_url']);

        Livewire::test(BusinessEdit::class, ['id' => $biz->id])
            ->set('admin_business_url', 'https://example.com/' . str_repeat('a', 490))
            ->call('updateBusiness')
            ->assertHasErrors(['admin_business_url']);

        $biz->refresh();
        $this->assertSame('https://valid-' . strtolower($uid) . '.example.com', $biz->admin_business_url);
    }

    public function test_name_and_url_import_populates_admin_url_and_preserves_it_on_later_updates(): void
    {
        $suffix = uniqid();
        $name = 'URL import ' . $suffix;
        $url = "https://{$suffix}.example.com/path";
        $this->post(route('content-gen.import-json'), [
            'json_data' => json_encode([['name' => $name, 'url' => $url]]),
        ])->assertSessionHas('success');

        $business = Business::where('permanent_url', $url)->firstOrFail();
        $this->assertSame($url, $business->admin_business_url);
        $this->assertSame(0, (int) $business->status);
        $this->assertArrayNotHasKey('admin_business_url', $business->toArray());

        $this->post(route('content-gen.import-json'), [
            'update_existing' => 1,
            'json_data' => json_encode([['name' => $name, 'short_description' => 'Updated description']]),
        ])->assertSessionHas('success');

        $this->assertSame($url, $business->refresh()->admin_business_url);
        $this->assertSame($url, $business->permanent_url);
    }

    public function test_admin_listing_links_to_admin_url_or_saved_website_including_imported_drafts(): void
    {
        $uidWith = strtoupper(substr(uniqid(), -6));
        $uidWithout = strtoupper(substr(uniqid(), -6)) . 'B';

        $internalUrl = 'https://internal-review-' . strtolower($uidWith) . '.example.com';

        $this->createBusinessWithTranslation($uidWith, [
            'admin_business_url' => $internalUrl,
        ]);
        $draft = $this->createBusinessWithTranslation($uidWithout, [
            'status' => 0,
            'admin_business_url' => null,
            'permanent_url'      => 'https://public-only-' . strtolower($uidWithout) . '.example.com',
            'affiliate_link'     => 'https://aff-only-' . strtolower($uidWithout) . '.example.com',
        ], 0);

        $component = Livewire::test(BusinessListing::class);
        $html = $component->html();

        $this->assertStringContainsString('href="' . $internalUrl . '"', $html);
        $this->assertMatchesRegularExpression(
            '/<a[^>]*href="' . preg_quote($internalUrl, '/') . '"[^>]*target="_blank"[^>]*>QA Url Biz ' . preg_quote($uidWith, '/') . '<\/a>/s',
            $html
        );
        $this->assertStringContainsString('text-decoration-underline', $html);

        $this->assertMatchesRegularExpression(
            '/<a[^>]*href="' . preg_quote($draft->permanent_url, '/') . '"[^>]*target="_blank"[^>]*>QA Url Biz ' . preg_quote($uidWithout, '/') . '<\/a>/s',
            $html
        );
        Livewire::test(BusinessEdit::class, ['id' => $draft->id])
            ->assertSet('admin_business_url', $draft->permanent_url);
        $this->assertSame(0, (int) $draft->fresh()->status);
    }

    public function test_admin_business_url_is_never_published_on_public_url_helpers(): void
    {
        $uid = strtoupper(substr(uniqid(), -6));
        $biz = $this->createBusinessWithTranslation($uid, [
            'permanent_url'      => null,
            'affiliate_link'     => null,
            'website'            => null,
            'is_affiliate'       => 0,
            'admin_business_url' => 'https://secret-admin-only-' . strtolower($uid) . '.example.com',
        ]);

        $this->assertNull($biz->getEffectiveWebsiteUrl());
        $this->assertNull($biz->getTrackedUrl());
        $this->assertSame('', $biz->website_domain);
    }

    public function test_batch_result_json_supports_optional_admin_business_url_without_publishing(): void
    {
        $uid = strtoupper(substr(uniqid(), -6));
        $bizWithUrl = $this->createBusinessWithTranslation($uid . 'A', [
            'status'             => 0,
            'permanent_url'      => 'https://orig-' . strtolower($uid) . '.example.com',
            'admin_business_url' => null,
        ], 0);
        $bizOptional = $this->createBusinessWithTranslation($uid . 'B', [
            'status'             => 1,
            'permanent_url'      => 'https://opt-' . strtolower($uid) . '.example.com',
            'admin_business_url' => 'https://keep-existing.example.com',
        ]);

        $job1 = AiBatchJob::create([
            'provider'    => 'manual',
            'batch_id'    => 'BATCH-MANUAL-URL1' . $uid,
            'prompt_type' => 'short_description',
            'status'      => 'pending',
            'total_items' => 1,
        ]);
        AiContentQueue::create([
            'batch_job_id'      => $job1->id,
            'resource_type'     => 'business',
            'resource_id'       => $bizWithUrl->id,
            'content_field'     => 'short_description',
            'openai_request_id' => "biz_{$bizWithUrl->id}_short_description",
            'status'            => 'pending',
        ]);

        $ctrl = app(ContentGenerationController::class);

        // 1. Batch WITH optional admin_business_url updates it while keeping permanent_url unchanged
        $res1 = $ctrl->processSingleBatchResultJson(json_encode([
            'batch_id'   => $job1->batch_id,
            'businesses' => [[
                'business_id'        => $bizWithUrl->id,
                'admin_business_url' => 'https://admin-only-batch-' . strtolower($uid) . '.example.com',
            ]],
        ]));

        $this->assertTrue($res1['success']);
        $bizWithUrl->refresh();
        $this->assertSame('https://admin-only-batch-' . strtolower($uid) . '.example.com', $bizWithUrl->admin_business_url);
        $this->assertSame('https://orig-' . strtolower($uid) . '.example.com', $bizWithUrl->permanent_url);
        // Only admin_business_url supplied (no public content): must remain unpublished
        $this->assertSame(0, (int) $bizWithUrl->status);

        // 2. Batch WITHOUT admin_business_url succeeds and leaves existing admin_business_url intact
        $job2 = AiBatchJob::create([
            'provider'    => 'manual',
            'batch_id'    => 'BATCH-MANUAL-URL2' . $uid,
            'prompt_type' => 'short_description',
            'status'      => 'pending',
            'total_items' => 1,
        ]);
        AiContentQueue::create([
            'batch_job_id'      => $job2->id,
            'resource_type'     => 'business',
            'resource_id'       => $bizOptional->id,
            'content_field'     => 'short_description',
            'openai_request_id' => "biz_{$bizOptional->id}_short_description",
            'status'            => 'pending',
        ]);

        $res2 = $ctrl->processSingleBatchResultJson(json_encode([
            'batch_id'   => $job2->batch_id,
            'businesses' => [[
                'business_id'       => $bizOptional->id,
                'short_description' => 'Updated without internal url ' . $uid,
            ]],
        ]));

        $this->assertTrue($res2['success']);
        $bizOptional->refresh();
        $this->assertSame('https://keep-existing.example.com', $bizOptional->admin_business_url);

        // 3. Example JSON includes admin_business_url in first item and omits it in second item (optional)
        $example = json_decode(ContentGenerationController::getBatchResultExampleJson(), true);
        $this->assertArrayHasKey('admin_business_url', $example['businesses'][0]);
        $this->assertArrayNotHasKey('admin_business_url', $example['businesses'][1]);
    }
}
