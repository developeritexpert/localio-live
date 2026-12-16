<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessTranslation;
use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class ComparisonAddRemoveTest extends TestCase
{
    use DatabaseTransactions;

    private function createComparisonFixture(): array
    {
        $admin = User::where('user_type', 'admin')->first() ?? User::first();
        $compSlug = 'test-host-compare-' . uniqid();
        $cat = Category::create(['status' => 1, 'is_parent' => 1]);
        CategoryTranslation::create([
            'category_id'     => $cat->id,
            'lang_id'         => 1,
            'name'            => 'Cmp Host Cat',
            'slug'            => 'cmp-host-cat-' . uniqid(),
            'comparison_slug' => $compSlug,
        ]);

        $items = [];
        for ($i = 1; $i <= 5; $i++) {
            $slug = "cmp-biz-{$i}-" . uniqid();
            $biz = Business::create([
                'status'               => 1,
                'created_by'           => $admin->id,
                'active_all_countries' => 1,
                'category_id'          => $cat->id,
                'admin_rating'         => 4.0 + ($i * 0.1),
            ]);
            BusinessTranslation::create([
                'business_id' => $biz->id,
                'lang_id'     => 1,
                'name'        => "Compare Biz {$i}",
                'slug'        => $slug,
                'description' => "<p>Populated {$i}</p>",
            ]);
            $biz->languages()->sync([1]);
            $items[] = ['biz' => $biz, 'slug' => $slug];
        }

        return ['cat' => $cat, 'compSlug' => $compSlug, 'items' => $items];
    }

    public function test_comparison_page_emits_valid_add_to_comparison_url_without_double_locale(): void
    {
        $fx = $this->createComparisonFixture();
        $compUrl = "/en-us/{$fx['compSlug']}/{$fx['items'][0]['slug']}-vs-{$fx['items'][1]['slug']}";

        $resp = $this->get($compUrl);
        $resp->assertStatus(200);
        $html = $resp->getContent();

        $this->assertStringContainsString('/en-us/add-to-comparison/__PRODUCT_ID__', $html);
        $this->assertStringContainsString('function submitAddToComparison(productId)', $html);
        $this->assertStringContainsString("comparison_slug: '{$fx['compSlug']}'", $html);
        $this->assertStringNotContainsString('/en-us/add-to-comparison/en-us', $html);
        $this->assertNotFalse(Blade::compileString(file_get_contents(resource_path('views/User/product/product_comparison.blade.php'))));
    }

    public function test_add_to_comparison_adds_up_to_four_blocks_fifth_and_removes_cleanly(): void
    {
        $fx = $this->createComparisonFixture();
        $b1 = $fx['items'][0]['biz']->id;
        $b2 = $fx['items'][1]['biz']->id;
        $b3 = $fx['items'][2]['biz']->id;
        $b4 = $fx['items'][3]['biz']->id;
        $b5 = $fx['items'][4]['biz']->id;

        // Add 3rd business
        $r3 = $this->postJson("/en-us/add-to-comparison/{$b3}", [
            'currentIds'      => [$b1, $b2],
            'comparison_slug' => $fx['compSlug'],
        ]);
        $r3->assertStatus(200)->assertJson(['success' => true]);
        $this->assertStringContainsString("/en-us/{$fx['compSlug']}/{$fx['items'][0]['slug']}-vs-{$fx['items'][1]['slug']}-vs-{$fx['items'][2]['slug']}", $r3->json('redirect'));

        // Add 4th business
        $r4 = $this->postJson("/en-us/add-to-comparison/{$b4}", [
            'currentIds'      => [$b1, $b2, $b3],
            'comparison_slug' => $fx['compSlug'],
        ]);
        $r4->assertStatus(200)->assertJson(['success' => true]);
        $this->assertStringContainsString("-vs-{$fx['items'][3]['slug']}", $r4->json('redirect'));

        // Attempt 5th business -> 422 limit error
        $r5 = $this->postJson("/en-us/add-to-comparison/{$b5}", [
            'currentIds'      => [$b1, $b2, $b3, $b4],
            'comparison_slug' => $fx['compSlug'],
        ]);
        $r5->assertStatus(422)->assertJson(['success' => false]);

        // Remove 3rd -> back to 2-business SEO URL
        $rem2 = $this->postJson("/en-us/remove-from-comparison/{$b3}", [
            'productId'       => $b3,
            'currentIds'      => [$b1, $b2, $b3],
            'comparison_slug' => $fx['compSlug'],
        ]);
        $rem2->assertStatus(200)->assertJson(['success' => true]);
        $this->assertStringEndsWith("/en-us/{$fx['compSlug']}/{$fx['items'][0]['slug']}-vs-{$fx['items'][1]['slug']}", $rem2->json('redirect'));

        // Remove down to 1 -> session fallback /product-comparison
        $rem1 = $this->postJson("/en-us/remove-from-comparison/{$b2}", [
            'productId'       => $b2,
            'currentIds'      => [$b1, $b2],
            'comparison_slug' => $fx['compSlug'],
        ]);
        $rem1->assertStatus(200)->assertJson(['success' => true]);
        $this->assertStringEndsWith('/en-us/product-comparison', $rem1->json('redirect'));
    }
}
