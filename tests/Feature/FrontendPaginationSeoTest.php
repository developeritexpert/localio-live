<?php

namespace Tests\Feature;

use App\Livewire\BusinessAlternatives;
use App\Livewire\CategoryPage;
use App\Livewire\ExclusiveBusinesses;
use App\Livewire\TopRatedProduct;
use App\Models\Business;
use App\Models\BusinessTranslation;
use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\Feature;
use App\Models\FeatureTransalte;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class FrontendPaginationSeoTest extends TestCase
{
    use DatabaseTransactions;

    public function test_category_and_feature_routes_and_links_render_path_urls_and_hide_bottom_sections_on_page_2(): void
    {
        $uid = strtolower(substr(uniqid(), -6));
        $parent = Category::create(['status' => 1, 'is_parent' => 1, 'parent_id' => null]);
        CategoryTranslation::create([
            'category_id' => $parent->id,
            'lang_id'     => 1,
            'name'        => 'QA Pag Cat ' . $uid,
            'slug'        => 'qa-pag-cat-' . $uid,
        ]);

        $feature = Feature::create(['category_id' => $parent->id, 'status' => 1]);
        FeatureTransalte::create([
            'feature_id' => $feature->id,
            'lang_id'    => 1,
            'name'       => 'QA Feat ' . $uid,
        ]);

        for ($i = 1; $i <= 12; $i++) {
            $biz = Business::create([
                'status'               => 1,
                'category_id'          => $parent->id,
                'active_all_countries' => 1,
                'created_by'           => 1,
                'admin_rating'         => 4.5,
            ]);
            BusinessTranslation::create([
                'business_id'       => $biz->id,
                'lang_id'           => 1,
                'name'              => "QA Cat Biz {$i} {$uid}",
                'slug'              => "qa-cat-biz-{$i}-{$uid}",
                'status'            => 1,
                'short_description' => "Summary {$i}",
            ]);
            $biz->languages()->syncWithoutDetaching([1]);
            $biz->features()->attach($feature->id);
        }

        // Category page 1: has /qa-pag-cat-.../2 anchor link AND shows bottom sections
        $p1 = $this->get('/en-us/qa-pag-cat-' . $uid);
        $p1->assertStatus(200);
        $p1->assertSee('/en-us/qa-pag-cat-' . $uid . '/2');
        $p1->assertSee('categoryDiscussionsSection');

        // Category page 2: loads page 2 directly, has link back to page 1, hides bottom sections
        $p2 = $this->get('/en-us/qa-pag-cat-' . $uid . '/2');
        $p2->assertStatus(200);
        $p2->assertDontSee('categoryDiscussionsSection');
        $p2->assertDontSee('category-faqs-sec');

        // Feature page 1 & 2
        $fSlug = \Illuminate\Support\Str::slug('QA Feat ' . $uid);
        $fp1 = $this->get('/en-us/qa-pag-cat-' . $uid . '/' . $fSlug);
        $fp1->assertStatus(200);
        $fp1->assertSee('/en-us/qa-pag-cat-' . $uid . '/' . $fSlug . '/2');
        $fp1->assertSee('subs_sec');

        $fp2 = $this->get('/en-us/qa-pag-cat-' . $uid . '/' . $fSlug . '/2');
        $fp2->assertStatus(200);
        $fp2->assertDontSee('subs_sec');
        $fp2->assertDontSee('explore-subcategories-sec');
    }

    public function test_business_alternatives_pagination_routes_clean_urls_and_hides_bottom_sections_on_page_2(): void
    {
        $uid = strtolower(substr(uniqid(), -6));
        $cat = Category::create(['status' => 1, 'is_parent' => 1, 'parent_id' => null]);
        CategoryTranslation::create([
            'category_id' => $cat->id,
            'lang_id'     => 1,
            'name'        => 'QA Alt Cat ' . $uid,
            'slug'        => 'qa-alt-cat-' . $uid,
        ]);

        $targetBiz = Business::create([
            'status'               => 1,
            'category_id'          => $cat->id,
            'active_all_countries' => 1,
            'created_by'           => 1,
            'admin_rating'         => 4.6,
        ]);
        BusinessTranslation::create([
            'business_id'       => $targetBiz->id,
            'lang_id'           => 1,
            'name'              => 'QA Target Alt ' . $uid,
            'slug'              => 'qa-target-alt-' . $uid,
            'status'            => 1,
            'short_description' => 'Target alt desc',
        ]);
        $targetBiz->languages()->syncWithoutDetaching([1]);

        for ($i = 1; $i <= 6; $i++) {
            $alt = Business::create([
                'status'               => 1,
                'category_id'          => $cat->id,
                'active_all_countries' => 1,
                'created_by'           => 1,
                'admin_rating'         => 4.2,
            ]);
            BusinessTranslation::create([
                'business_id'       => $alt->id,
                'lang_id'           => 1,
                'name'              => "QA Alt Item {$i} {$uid}",
                'slug'              => "qa-alt-item-{$i}-{$uid}",
                'status'            => 1,
                'short_description' => "Alt desc {$i}",
            ]);
            $alt->languages()->syncWithoutDetaching([1]);
        }

        // Alternatives page 1 has /alternatives/2 link and shows sectionDiscussions
        $alt1 = $this->get('/en-us/qa-target-alt-' . $uid . '/alternatives');
        $alt1->assertStatus(200);
        $alt1->assertSee('/en-us/qa-target-alt-' . $uid . '/alternatives/2');
        $alt1->assertSee('sectionDiscussions');

        // Alternatives page 2 resolves HTTP 200 (not 404 via categoryFeaturePage) and hides discussions
        $alt2 = $this->get('/en-us/qa-target-alt-' . $uid . '/alternatives/2');
        $alt2->assertStatus(200);
        $alt2->assertDontSee('sectionDiscussions');

        // Livewire gotoPage dispatches /alternatives/2 URL
        Livewire::test(BusinessAlternatives::class, ['businessId' => $targetBiz->id, 'initialPage' => 1])
            ->call('gotoPage', 2)
            ->assertSet('page', 2)
            ->assertDispatched('update-pagination-url', url: '/en-us/qa-target-alt-' . $uid . '/alternatives/2')
            ->assertDontSee('sectionDiscussions');
    }

    public function test_top_rated_and_exclusive_deals_page_2_behavior(): void
    {
        $top2 = $this->get('/en-us/top-rated/2');
        $top2->assertStatus(200);
        $top2->assertDontSee('topRatedDiscussionsSection');

        $exc1 = $this->get('/en-us/Exclusive-Businesses-Deals');
        $exc1->assertStatus(200);

        $exc2 = $this->get('/en-us/Exclusive-Businesses-Deals/2');
        $exc2->assertStatus(200);
    }
}
