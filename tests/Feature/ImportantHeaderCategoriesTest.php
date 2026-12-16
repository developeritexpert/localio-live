<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ImportantHeaderCategoriesTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Category::clearHeaderLayoutCache();
        parent::tearDown();
    }

    protected function actingAsVerifiedAdmin(): User
    {
        $admin = User::where('user_type', 'admin')->first() ?? User::first();
        $this->actingAs($admin);
        session(['admin_2fa_verified' => true]);

        return $admin;
    }

    protected function extractHeaderNavHtml(string $html): string
    {
        $navHtml = '';
        if (preg_match('/<div class="left_menu">.*?<\/div>/s', $html, $m)) {
            $navHtml .= $m[0];
        }
        if (preg_match('/<div id="mobile-cat-nav-bar".*?<\/div>\s*<\/div>/s', $html, $m)) {
            $navHtml .= $m[0];
        }
        return $navHtml;
    }

    public function test_marking_category_important_immediately_invalidates_header_cache_and_renders_in_nav(): void
    {
        $this->actingAsVerifiedAdmin();

        // Warm header layout cache first
        $warm = $this->get('/en-us/top-rated');
        $warm->assertStatus(200);
        $this->assertTrue(Cache::has('layout_head_v1_1'));

        $uniqueName = 'Temp Important ' . uniqid();
        $res = $this->post('/admin-dashboard/categories/add-process', [
            'is_parent' => '1',
            'name' => $uniqueName,
            'category_cap' => $uniqueName,
            'description' => '<p>Valid test category description with enough length.</p>',
            'is_important' => '1',
        ]);

        $res->assertRedirect();
        $this->assertFalse(Cache::has('layout_head_v1_1'));

        $fresh = $this->get('/en-us/top-rated');
        $fresh->assertStatus(200);
        $fresh->assertSee($uniqueName);
    }

    public function test_toggling_is_important_off_and_on_updates_header_immediately(): void
    {
        $this->actingAsVerifiedAdmin();

        $cat = Category::create(['status' => 1]);
        $name = 'Toggle Header Cat ' . uniqid();
        $trans = CategoryTranslation::create([
            'category_id' => $cat->id,
            'lang_id' => 1,
            'status' => 1,
            'name' => $name,
            'category_cap' => $name,
            'slug' => 'toggle-header-' . uniqid(),
            'description' => '<p>Category description for header toggle test.</p>',
            'is_important' => 1,
        ]);

        Category::clearHeaderLayoutCache(1);
        $this->get('/en-us/top-rated')->assertStatus(200)->assertSee($name);
        $this->assertTrue(Cache::has('layout_head_v1_1'));

        // Toggle OFF
        $this->post('/admin-dashboard/categories/add-process', [
            'category_id' => $trans->id,
            'is_parent' => '1',
            'name' => $name,
            'category_cap' => $name,
            'description' => '<p>Category description for header toggle test.</p>',
        ])->assertRedirect();

        $this->assertFalse(Cache::has('layout_head_v1_1'));
        $offHtml = $this->get('/en-us/top-rated')->assertStatus(200)->getContent();
        $this->assertStringNotContainsString($name, $this->extractHeaderNavHtml($offHtml));

        // Toggle ON
        $this->post('/admin-dashboard/categories/add-process', [
            'category_id' => $trans->id,
            'is_parent' => '1',
            'name' => $name,
            'category_cap' => $name,
            'description' => '<p>Category description for header toggle test.</p>',
            'is_important' => '1',
        ])->assertRedirect();

        $this->get('/en-us/top-rated')->assertStatus(200)->assertSee($name);
    }

    public function test_toggle_status_and_delete_exclude_inactive_or_removed_categories_from_header(): void
    {
        $this->actingAsVerifiedAdmin();

        $cat = Category::create(['status' => 1]);
        $name = 'Status Header Cat ' . uniqid();
        CategoryTranslation::create([
            'category_id' => $cat->id,
            'lang_id' => 1,
            'status' => 1,
            'name' => $name,
            'category_cap' => $name,
            'slug' => 'status-header-' . uniqid(),
            'description' => '<p>Category description for status header test.</p>',
            'is_important' => 1,
        ]);

        Category::clearHeaderLayoutCache(1);
        $this->get('/en-us/top-rated')->assertStatus(200)->assertSee($name);

        // Toggle translation status OFF
        $this->postJson('/admin-dashboard/categories/toggle-status', [
            'category_id' => $cat->id,
            'lang_id' => 1,
            'status' => 0,
        ])->assertStatus(200)->assertJson(['success' => true, 'status' => 0]);

        $this->assertFalse(Cache::has('layout_head_v1_1'));
        $inactiveHtml = $this->get('/en-us/top-rated')->assertStatus(200)->getContent();
        $this->assertStringNotContainsString($name, $this->extractHeaderNavHtml($inactiveHtml));

        // Toggle back ON
        $this->postJson('/admin-dashboard/categories/toggle-status', [
            'category_id' => $cat->id,
            'lang_id' => 1,
            'status' => 1,
        ])->assertStatus(200)->assertJson(['success' => true, 'status' => 1]);

        $this->get('/en-us/top-rated')->assertStatus(200)->assertSee($name);

        // Delete category
        $this->get('/admin-dashboard/remove-category/' . $cat->id)->assertRedirect();
        $this->assertFalse(Cache::has('layout_head_v1_1'));
        $this->get('/en-us/top-rated')->assertStatus(200)->assertDontSee($name);
    }
}
