<?php

namespace Tests\Feature;

use App\Http\Middleware\AdminCheck;
use App\Models\Category;
use App\Models\CategoryFeatureContent;
use App\Models\Feature;
use App\Models\User;
use App\Services\FeatureImportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

class FeatureManagementTest extends TestCase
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

    public function test_feature_crud_allows_same_name_across_different_categories_and_blocks_within_same_category(): void
    {
        $categories = Category::where(function ($q) {
            $q->whereNull('parent_id')->orWhere('parent_id', 0);
        })->take(2)->get();

        if ($categories->count() < 2) {
            $this->markTestSkipped('Requires at least 2 top-level categories.');
        }

        $catA = $categories[0];
        $catB = $categories[1];
        $sharedName = 'QA Shared Feature ' . uniqid();

        // Create in Category A
        $resA = $this->post(route('features.store'), [
            'category_ids'    => $catA->id,
            'status'          => 1,
            'feature_cap'     => $sharedName,
            'features_tc'     => $sharedName,
            'feature_lc'      => strtolower($sharedName),
            'feature_with_lc' => 'with ' . strtolower($sharedName),
        ]);
        $resA->assertRedirect(route('features'));

        // Create same name in Category B (must succeed without overwriting Category A)
        $resB = $this->post(route('features.store'), [
            'category_ids'    => $catB->id,
            'status'          => 1,
            'feature_cap'     => $sharedName,
            'features_tc'     => $sharedName,
            'feature_lc'      => strtolower($sharedName),
            'feature_with_lc' => 'with ' . strtolower($sharedName),
        ]);
        $resB->assertRedirect(route('features'));

        $matches = DB::table('feature_translations as ft')
            ->join('features as f', 'f.id', '=', 'ft.feature_id')
            ->where('ft.name', $sharedName)
            ->where('ft.lang_id', 1)
            ->pluck('f.category_id', 'f.id')
            ->toArray();

        $this->assertCount(2, $matches);
        $this->assertContains($catA->id, $matches);
        $this->assertContains($catB->id, $matches);

        // Duplicate name in same Category A must fail validation
        $resDup = $this->post(route('features.store'), [
            'category_ids' => $catA->id,
            'status'       => 1,
            'feature_cap'  => $sharedName,
        ]);
        $resDup->assertSessionHasErrors('name');

        // Read & Search
        $indexRes = $this->get(route('features', ['category_id' => $catA->id, 'search' => $sharedName]));
        $indexRes->assertStatus(200);
        $indexRes->assertSee($sharedName);

        // Update feature in Category A
        $featAId = array_search($catA->id, $matches, true);
        $updatedName = $sharedName . ' Updated';
        $updRes = $this->post(route('features.update', $featAId), [
            'category_ids' => $catA->id,
            'status'       => 1,
            'feature_cap'  => $updatedName,
        ]);
        $updRes->assertRedirect(route('features'));
        $this->assertDatabaseHas('feature_translations', [
            'feature_id' => $featAId,
            'lang_id'    => 1,
            'name'       => $updatedName,
        ]);

        // Delete single feature in Category A; Category B feature remains intact
        $delRes = $this->get(route('features.delete', $featAId));
        $delRes->assertRedirect(route('features'));
        $this->assertDatabaseMissing('features', ['id' => $featAId]);

        $featBId = array_search($catB->id, $matches, true);
        $this->assertDatabaseHas('features', ['id' => $featBId]);
    }

    public function test_json_upload_scopes_to_category_and_is_idempotent(): void
    {
        $categories = Category::where(function ($q) {
            $q->whereNull('parent_id')->orWhere('parent_id', 0);
        })->take(2)->get();

        if ($categories->count() < 2) {
            $this->markTestSkipped('Requires at least 2 top-level categories.');
        }

        $catA = $categories[0];
        $catB = $categories[1];
        $shared = 'QA Json Shared ' . uniqid();
        $onlyA  = 'QA Json Only A ' . uniqid();
        $onlyB  = 'QA Json Only B ' . uniqid();

        $payloadA = json_encode([
            ['feature_cap' => $shared, 'features_tc' => $shared, 'feature_lc' => strtolower($shared), 'feature_with_lc' => 'with ' . strtolower($shared), 'group_key' => 'Group A', 'key_priority' => 9],
            ['feature_cap' => $onlyA, 'features_tc' => $onlyA, 'feature_lc' => strtolower($onlyA), 'feature_with_lc' => 'with ' . strtolower($onlyA)],
        ]);
        $payloadB = json_encode([
            ['feature_cap' => $shared, 'features_tc' => $shared, 'feature_lc' => strtolower($shared), 'feature_with_lc' => 'with ' . strtolower($shared), 'group_key' => 'Group B', 'key_priority' => 5],
            ['feature_cap' => $onlyB, 'features_tc' => $onlyB, 'feature_lc' => strtolower($onlyB), 'feature_with_lc' => 'with ' . strtolower($onlyB)],
        ]);

        $this->post(route('features.json_upload'), [
            'category_id' => $catA->id,
            'json_data'   => $payloadA,
        ])->assertRedirect();

        $this->post(route('features.json_upload'), [
            'category_id' => $catB->id,
            'json_data'   => $payloadB,
        ])->assertRedirect();

        $sharedRows = DB::table('feature_translations as ft')
            ->join('features as f', 'f.id', '=', 'ft.feature_id')
            ->where('ft.name', $shared)
            ->where('ft.lang_id', 1)
            ->get();

        $this->assertCount(2, $sharedRows);
        $catAFeatId = $sharedRows->firstWhere('category_id', $catA->id)->feature_id;
        $catBFeatId = $sharedRows->firstWhere('category_id', $catB->id)->feature_id;
        $this->assertNotEquals($catAFeatId, $catBFeatId);

        // Re-upload Category A: existing ID must be preserved (idempotent update)
        $this->post(route('features.json_upload'), [
            'category_id' => $catA->id,
            'json_data'   => $payloadA,
        ])->assertRedirect();

        $afterReupload = DB::table('feature_translations as ft')
            ->join('features as f', 'f.id', '=', 'ft.feature_id')
            ->where('f.category_id', $catA->id)
            ->where('ft.name', $shared)
            ->where('ft.lang_id', 1)
            ->pluck('f.id')
            ->toArray();

        $this->assertSame([(int) $catAFeatId], array_map('intval', $afterReupload));
    }

    public function test_download_features_excludes_orphans_and_falls_back_cleanly(): void
    {
        $category = Category::where(function ($q) {
            $q->whereNull('parent_id')->orWhere('parent_id', 0);
        })->firstOrFail();

        // Create an orphaned feature with NO translation row
        $orphan = Feature::create([
            'category_id' => $category->id,
            'status'      => 'active',
        ]);

        $res = $this->get(route('content-gen.download-features'));
        $res->assertStatus(200);
        $json = $res->getContent();
        $this->assertStringNotContainsString('Feature #' . $orphan->id, $json);

        // Cleanup orphans endpoint removes the orphan
        $this->post(route('features.cleanup_orphans'), [
            'category_id' => $category->id,
        ])->assertRedirect();

        $this->assertDatabaseMissing('features', ['id' => $orphan->id]);
    }

    public function test_zip_upload_maps_filenames_and_cleans_orphans(): void
    {
        $category = Category::where(function ($q) {
            $q->whereNull('parent_id')->orWhere('parent_id', 0);
        })->with('categoryTranslations')->firstOrFail();

        $catName = $category->categoryTranslations->firstWhere('lang_id', 1)?->name
            ?? $category->categoryTranslations->first()?->name;

        $orphan = Feature::create([
            'category_id' => $category->id,
            'status'      => 'active',
        ]);

        $tmpZip = tempnam(sys_get_temp_dir(), 'feat_zip_') . '.zip';
        $zip = new ZipArchive();
        $zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $featName = 'QA Zip Feature ' . uniqid();
        $safeFile = preg_replace('/[^a-zA-Z0-9]+/', '_', $catName) . '_features_FINAL_QA.json';
        $zip->addFromString($safeFile, json_encode([
            ['feature_cap' => $featName, 'features_tc' => $featName, 'feature_lc' => strtolower($featName)],
        ]));
        $zip->close();

        try {
            $uploaded = new UploadedFile($tmpZip, 'test_features.zip', 'application/zip', null, true);
            $res = $this->post(route('features.zip_upload'), [
                'zip_file'      => $uploaded,
                'clean_orphans' => '1',
            ]);
            $res->assertRedirect(route('features'));

            $this->assertDatabaseMissing('features', ['id' => $orphan->id]);
            $this->assertTrue(
                DB::table('feature_translations as ft')
                    ->join('features as f', 'f.id', '=', 'ft.feature_id')
                    ->where('f.category_id', $category->id)
                    ->where('ft.name', $featName)
                    ->exists()
            );
        } finally {
            @unlink($tmpZip);
        }
    }

    public function test_category_scoped_feature_resolution_for_find_by_slug_and_content_import(): void
    {
        $categories = Category::where(function ($q) {
            $q->whereNull('parent_id')->orWhere('parent_id', 0);
        })->take(2)->get();

        if ($categories->count() < 2) {
            $this->markTestSkipped('Requires at least 2 top-level categories.');
        }

        $catA = $categories[0];
        $catB = $categories[1];
        $shared = 'QA Slug Shared ' . uniqid();
        $svc = app(FeatureImportService::class);
        $svc->importForCategory($catA->id, [['feature_cap' => $shared]], 1);
        $svc->importForCategory($catB->id, [['feature_cap' => $shared]], 1);

        $featAId = (int) DB::table('feature_translations as ft')
            ->join('features as f', 'f.id', '=', 'ft.feature_id')
            ->where('f.category_id', $catA->id)
            ->where('ft.name', $shared)
            ->value('f.id');
        $featBId = (int) DB::table('feature_translations as ft')
            ->join('features as f', 'f.id', '=', 'ft.feature_id')
            ->where('f.category_id', $catB->id)
            ->where('ft.name', $shared)
            ->value('f.id');

        $slug = \Illuminate\Support\Str::slug($shared);
        $resolvedA = Feature::findBySlug($slug, $catA->id, 1);
        $resolvedB = Feature::findBySlug($slug, $catB->id, 1);

        $this->assertSame($featAId, $resolvedA?->id);
        $this->assertSame($featBId, $resolvedB?->id);

        // CategoryFeatureContent JSON import must bind to catB's feature_id when category_id=catB
        $this->post(route('admin.category-feature-content.json-import-process'), [
            'default_lang_id' => 1,
            'json_data'       => json_encode([
                [
                    'category_id'  => $catB->id,
                    'feature_name' => $shared,
                    'page_title'   => 'QA Title B',
                ],
            ]),
        ])->assertRedirect();

        $this->assertTrue(
            CategoryFeatureContent::where('category_id', $catB->id)
                ->where('feature_id', $featBId)
                ->where('page_title', 'QA Title B')
                ->exists()
        );
    }
}
