<?php

namespace Tests\Feature;

use App\Livewire\BusinessAlternatives;
use App\Livewire\CategoryPage;
use App\Livewire\TopRatedProduct;
use App\Models\Business;
use App\Models\BusinessTranslation;
use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class ListingSortOrderingTest extends TestCase
{
    use DatabaseTransactions;

    private function createRatedBusiness(Category $cat, string $name, ?float $adminRating, int $reviewCount = 0, float $reviewRating = 5.0, int $isAff = 0): Business
    {
        $biz = Business::create([
            'status'               => 1,
            'category_id'          => $cat->id,
            'active_all_countries' => 1,
            'created_by'           => 1,
            'admin_rating'         => $adminRating,
            'is_affiliate'         => $isAff,
        ]);
        BusinessTranslation::create([
            'business_id'       => $biz->id,
            'lang_id'           => 1,
            'name'              => $name,
            'slug'              => strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name)) . '-' . uniqid(),
            'status'            => 1,
            'short_description' => 'Desc ' . $name,
        ]);
        $biz->languages()->syncWithoutDetaching([1]);

        if ($reviewCount > 0) {
            $user = User::first() ?? User::create([
                'name'     => 'QA Reviewer',
                'email'    => 'qa-' . uniqid() . '@example.com',
                'password' => bcrypt('secret'),
            ]);
            for ($i = 0; $i < $reviewCount; $i++) {
                Review::create([
                    'business_id' => $biz->id,
                    'user_id'     => $user->id,
                    'lang_id'     => 1,
                    'rating'      => $reviewRating,
                    'status'      => 'published',
                    'recommend'   => 1,
                ]);
            }
        }

        return $biz;
    }

    public function test_category_page_orders_by_display_rating_and_places_unrated_last(): void
    {
        $uid = strtolower(substr(uniqid(), -6));
        $cat = Category::create(['status' => 1, 'is_parent' => 1, 'parent_id' => null]);
        CategoryTranslation::create(['category_id' => $cat->id, 'lang_id' => 1, 'name' => 'Order Cat ' . $uid, 'slug' => 'order-cat-' . $uid]);

        $unratedFirstCreated = $this->createRatedBusiness($cat, 'Unrated Earliest ' . $uid, null, 0);
        $lowAdmin = $this->createRatedBusiness($cat, 'Low Admin ' . $uid, 3.5, 0);
        $fewBadReviewsHighAdmin = $this->createRatedBusiness($cat, 'Few Rev Admin ' . $uid, 4.9, 2, 1.0);
        $tenReviews = $this->createRatedBusiness($cat, 'Ten Rev User ' . $uid, 2.0, 10, 4.2);
        $topAdmin = $this->createRatedBusiness($cat, 'Top Admin ' . $uid, 5.0, 0);
        $affLower = $this->createRatedBusiness($cat, 'Aff Lower ' . $uid, 3.2, 0, 5.0, 1);

        $comp = new CategoryPage();
        $comp->mount('order-cat-' . $uid, 1);
        $ids = $comp->products->pluck('id')->all();

        // Affiliated first, then non-affiliated strictly by display_rating DESC (5.0, 4.9, 4.2, 3.5), then unrated last
        $this->assertSame([
            $affLower->id,
            $topAdmin->id,
            $fewBadReviewsHighAdmin->id,
            $tenReviews->id,
            $lowAdmin->id,
            $unratedFirstCreated->id,
        ], $ids);
    }

    public function test_category_rating_filter_includes_admin_rating_when_below_ten_reviews(): void
    {
        $uid = strtolower(substr(uniqid(), -6));
        $cat = Category::create(['status' => 1, 'is_parent' => 1, 'parent_id' => null]);
        CategoryTranslation::create(['category_id' => $cat->id, 'lang_id' => 1, 'name' => 'Filt Cat ' . $uid, 'slug' => 'filt-cat-' . $uid]);

        $unrated = $this->createRatedBusiness($cat, 'Unrated F ' . $uid, null, 0);
        $low = $this->createRatedBusiness($cat, 'Low F ' . $uid, 3.5, 0);
        $high = $this->createRatedBusiness($cat, 'High F ' . $uid, 4.6, 0);

        Livewire::test(CategoryPage::class, ['slug' => 'filt-cat-' . $uid])
            ->set('selectedRatings', [4])
            ->assertSee('High F ' . $uid)
            ->assertDontSee('Low F ' . $uid)
            ->assertDontSee('Unrated F ' . $uid);
    }

    public function test_business_alternatives_orders_by_display_rating_with_unrated_last(): void
    {
        $uid = strtolower(substr(uniqid(), -6));
        $cat = Category::create(['status' => 1, 'is_parent' => 1, 'parent_id' => null]);
        CategoryTranslation::create(['category_id' => $cat->id, 'lang_id' => 1, 'name' => 'Alt Order ' . $uid, 'slug' => 'alt-order-' . $uid]);

        $target = $this->createRatedBusiness($cat, 'Alt Target ' . $uid, 4.0, 0);
        $unrated = $this->createRatedBusiness($cat, 'Alt Unrated ' . $uid, null, 0);
        $high = $this->createRatedBusiness($cat, 'Alt High ' . $uid, 4.8, 0);
        $mid = $this->createRatedBusiness($cat, 'Alt Mid ' . $uid, 3.9, 0);

        $comp = new BusinessAlternatives();
        $comp->mount($target->id, 1);
        $ids = $comp->products->pluck('id')->all();

        $this->assertSame([$high->id, $mid->id, $unrated->id], $ids);
    }
}
