<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessTranslation;
use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ComparisonRatedOnlyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_comparison_section_excludes_businesses_without_ratings(): void
    {
        $admin = User::where('user_type', 'admin')->first() ?? User::first();
        $cat = Category::create(['status' => 1, 'is_parent' => 1]);
        CategoryTranslation::create([
            'category_id'     => $cat->id,
            'lang_id'         => 1,
            'name'            => 'Cmp Test Cat',
            'slug'            => 'cmp-test-cat-' . uniqid(),
            'comparison_slug' => 'cmp-test-cat-compare',
        ]);

        $makeBiz = function (string $name, ?float $adminRating = null) use ($cat, $admin) {
            $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name)) . '-' . uniqid();
            $biz = Business::create([
                'status'               => 1,
                'created_by'           => $admin->id,
                'active_all_countries' => 1,
                'category_id'          => $cat->id,
                'admin_rating'         => $adminRating,
            ]);
            BusinessTranslation::create([
                'business_id' => $biz->id,
                'lang_id'     => 1,
                'name'        => $name,
                'slug'        => $slug,
                'description' => '<p>Populated overview</p>',
            ]);
            $biz->languages()->sync([1]);
            return [$biz, $slug];
        };

        [$mainBiz, $mainSlug] = $makeBiz('Main Compare Host', 4.8);
        [$ratedAdminPeer] = $makeBiz('Rated Admin Peer', 4.5);
        [$ratedReviewPeer] = $makeBiz('Rated Reviews Peer', null);
        [$unratedPeer] = $makeBiz('Unrated Plain Peer', null);
        [$zeroPeer] = $makeBiz('Zero Rating Peer', 0.0);

        for ($i = 0; $i < 10; $i++) {
            Review::create([
                'user_id'     => $admin->id,
                'business_id' => $ratedReviewPeer->id,
                'lang_id'     => 1,
                'rating'      => 4.2,
                'status'      => 'published',
            ]);
        }

        // Unrated peer with < 10 reviews must remain hidden (should_show_rating = false)
        for ($i = 0; $i < 4; $i++) {
            Review::create([
                'user_id'     => $admin->id,
                'business_id' => $unratedPeer->id,
                'lang_id'     => 1,
                'rating'      => 5.0,
                'status'      => 'published',
            ]);
        }

        $resp = $this->get('/en-us/' . $mainSlug);
        $resp->assertStatus(200);
        $html = $resp->getContent();

        $this->assertStringContainsString('id="section-compare"', $html);
        $this->assertStringContainsString('Rated Admin Peer', $html);
        $this->assertStringContainsString('Rated Reviews Peer', $html);
        $this->assertStringNotContainsString('Unrated Plain Peer', $html);
        $this->assertStringNotContainsString('Zero Rating Peer', $html);
    }

    public function test_comparison_section_is_hidden_when_only_unrated_peers_exist(): void
    {
        $admin = User::where('user_type', 'admin')->first() ?? User::first();
        $cat = Category::create(['status' => 1, 'is_parent' => 1]);
        CategoryTranslation::create([
            'category_id'     => $cat->id,
            'lang_id'         => 1,
            'name'            => 'Cmp Empty Cat',
            'slug'            => 'cmp-empty-cat-' . uniqid(),
            'comparison_slug' => 'cmp-empty-compare',
        ]);

        $makeBiz = function (string $name, ?float $adminRating = null) use ($cat, $admin) {
            $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name)) . '-' . uniqid();
            $biz = Business::create([
                'status'               => 1,
                'created_by'           => $admin->id,
                'active_all_countries' => 1,
                'category_id'          => $cat->id,
                'admin_rating'         => $adminRating,
            ]);
            BusinessTranslation::create([
                'business_id' => $biz->id,
                'lang_id'     => 1,
                'name'        => $name,
                'slug'        => $slug,
                'description' => '<p>Populated overview</p>',
            ]);
            $biz->languages()->sync([1]);
            return [$biz, $slug];
        };

        [, $mainSlug] = $makeBiz('Solo Rated Biz', 4.7);
        $makeBiz('Unrated Peer Only', null);

        $resp = $this->get('/en-us/' . $mainSlug);
        $resp->assertStatus(200);
        $this->assertStringNotContainsString('id="section-compare"', $resp->getContent());
    }
}
