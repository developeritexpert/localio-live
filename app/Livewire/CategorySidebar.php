<?php

namespace App\Livewire;

use App\Models\Business;
use App\Models\Category;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class CategorySidebar extends Component
{
    public $categories;
    public $selectedCategoryId = null;
    public $subCategories = [];
    public $categoriesContents;
    public $headerImage = null;

    public function mount($categories, $categoriesContents = [], $headerImage = null)
    {
        $this->categories = $categories;
        $this->categoriesContents = $categoriesContents;
        $this->headerImage = $headerImage;

        $this->selectAllCategories();
    }

    public function selectAllCategories()
    {
        $this->selectedCategoryId = null;
        $lang_id = getCurrentLanguageID();
        $country_id = getCurrentCountry();

        $parents = Category::onlyParents()
            ->where('status', 1)
            ->where(function ($q) {
                $q->has('subCategories')->orWhereHas('businesses');
            })
            ->whereHas('translations', function ($q) use ($lang_id) {
                $q->where('lang_id', $lang_id)->whereNotNull('name')->where('name', '!=', '');
            })
            ->select('id', 'parent_id', 'category_icon')
            ->with(array_merge($this->boxTranslations($lang_id), ['iconMedia:id,dir_path,file_name']))
            ->get();

        $this->subCategories = $this->withTopBusinesses($parents, $lang_id, $country_id);
    }

    public function selectCategory($categoryId)
    {
        if (is_null($categoryId)) {
            $this->selectAllCategories();
            return;
        }

        $this->selectedCategoryId = $categoryId;
        $lang_id = getCurrentLanguageID();
        $country_id = getCurrentCountry();

        $categories = Category::where('parent_id', $categoryId)
            ->where('status', 1)
            ->whereHas('translations', function ($q) use ($lang_id) {
                $q->where('lang_id', $lang_id)->whereNotNull('name')->where('name', '!=', '');
            })
            ->select('id', 'parent_id', 'category_icon')
            ->with(array_merge($this->boxTranslations($lang_id), ['iconMedia:id,dir_path,file_name']))
            ->get();

        $this->subCategories = $this->withTopBusinesses($categories, $lang_id, $country_id);
    }

    private function boxTranslations($langId): array
    {
        // Keep the original unfiltered hasOne fallback separate from the localized copy.
        $fields = ['id', 'category_id', 'lang_id', 'name', 'slug', 'all_categories_description', 'description'];

        return [
            'translations' => fn ($query) => $query->select($fields)->where('lang_id', $langId),
            'translation' => fn ($query) => $query->select($fields),
        ];
    }

    private function withTopBusinesses($categories, $lang_id, $country_id)
    {
        if ($categories->isEmpty()) {
            return $categories;
        }

        $ids = $categories->modelKeys();
        $children = Category::whereIn('parent_id', $ids)->where('status', 1)->toBase()->get(['id', 'parent_id']);
        $childrenByParent = $children->groupBy('parent_id');
        $allCatIds = array_merge($ids, $children->pluck('id')->all());

        $businesses = Business::select([
            'id', 'category_id', 'admin_rating', 'affiliate_link', 'is_affiliate', 'icon_id',
        ])->where(function ($q) use ($allCatIds) {
                $q->whereIn('category_id', $allCatIds)
                  ->orWhereHas('subCategories', function ($subQ) use ($allCatIds) {
                      $subQ->whereIn('categories.id', $allCatIds);
                  });
            })
            ->where('status', 1)
            ->whereHas('languages', function ($q) use ($lang_id) {
                $q->where('language_id', $lang_id);
            })
            ->whereHas('translations', function ($q) use ($lang_id) {
                $q->where('lang_id', $lang_id)->whereNotNull('name')->where('name', '!=', '');
            })
            ->where(function ($q) use ($country_id) {
                $q->where('active_all_countries', 1)
                    ->orWhereHas('countries', function ($cq) use ($country_id) {
                        $cq->where('country_id', $country_id);
                    });
            })
            ->withExists(['websites as website_affiliate' => fn ($q) => $q->where('is_affiliate', 1)])
            ->withCount(['reviews as active_reviews_count' => function ($q) {
                $q->where('status', 'active');
            }])
            ->withAvg(['reviews as average_rating' => function ($q) {
                $q->where('status', 'active');
            }], 'rating')
            ->toBase()->get()->keyBy('id');

        // Rank compact rows. Reuse the existing rating accessor without hydrating every business.
        $ratingModel = new Business();
        $byCategory = [];
        $candidates = [];
        foreach ($businesses as $row) {
            $ratingModel->setRawAttributes((array) $row);
            $candidate = (object) [
                'id' => $row->id,
                'is_affiliate' => !empty($row->is_affiliate) || !empty($row->affiliate_link) || $row->website_affiliate,
                'average_rating' => $ratingModel->display_rating ?? 0.0,
                'active_reviews_count' => $row->active_reviews_count,
            ];
            $candidates[$row->id] = $candidate;
            $byCategory[$row->category_id][$row->id] = $candidate;
        }

        // Business::subCategories excludes parent categories. Only IDs are needed here.
        $memberships = DB::table('business_sub_category as link')
            ->join('categories as c', 'c.id', '=', 'link.category_id')
            ->whereNotNull('c.parent_id')
            ->whereIntegerInRaw('link.category_id', $allCatIds)
            ->whereIntegerInRaw('link.business_id', $businesses->keys()->all())
            ->get(['link.business_id', 'link.category_id']);
        foreach ($memberships as $link) {
            $byCategory[$link->category_id][$link->business_id] = $candidates[$link->business_id];
        }

        $selections = [];
        $selectedRows = [];
        foreach ($categories as $category) {
            $subcategories = $childrenByParent->get($category->id, collect());
            $direct = $byCategory[$category->id] ?? [];
            $groups = [];
            foreach ($subcategories as $child) {
                $members = $byCategory[$child->id] ?? [];
                $groups[] = $members;
                $direct = array_diff_key($direct, $members);
            }
            if ($direct) {
                $groups[] = $direct;
            }
            $selected = $this->selectTopBusinessesForCategory($groups);
            $selections[$category->id] = $selected->pluck('id');
            foreach ($selected as $winner) {
                $selectedRows[$winner->id] = $businesses[$winner->id];
            }
        }

        // Load published, localized subcategory shortcut pills for all boxes in ONE query.
        $shortcutMap = [];
        if ($children->isNotEmpty()) {
            $childIds = $children->pluck('id')->all();
            $childTrans = DB::table('category_translations')
                ->whereIntegerInRaw('category_id', $childIds)
                ->where('lang_id', $lang_id)
                ->whereNotNull('name')
                ->where('name', '!=', '')
                ->whereNotNull('slug')
                ->where('slug', '!=', '')
                ->get(['category_id', 'name', 'slug'])
                ->keyBy('category_id');

            foreach ($children as $child) {
                $tr = $childTrans->get($child->id);
                if ($tr) {
                    $shortcutMap[(int) $child->parent_id][] = [
                        'name' => $tr->name,
                        'slug' => $tr->slug,
                    ];
                }
            }
        }

        // Hydrate each winning business once, even when it appears in several boxes.
        $cards = Business::hydrate(array_values($selectedRows))->load([
            'translations' => fn ($q) => $q->select('id', 'business_id', 'lang_id', 'name', 'slug')
                ->where('lang_id', $lang_id),
        ])->keyBy('id');
        foreach ($categories as $category) {
            $category->top_businesses = $selections[$category->id]->map(fn ($id) => $cards[$id]);
            $category->shortcut_subcategories = array_slice($shortcutMap[(int) $category->id] ?? [], 0, 6);
        }

        return $categories;
    }

    /**
     * Select up to 6 top businesses for a category box:
     * - Round-robin best rated affiliated businesses across subcategories (1st best, 2nd best, etc.) until having at least 6
     * - If less than 6, round-robin non-affiliated businesses across subcategories until having at least 6
     * - Within the box, ordered: First affiliated by rating DESC, then Non-affiliated by rating DESC (maximum 6)
     */
    private function selectTopBusinessesForCategory(array $groups)
    {
        // Sorting comparator: rating DESC, then active review count DESC, then ID ASC
        $sortComparator = function ($a, $b) {
            if ($a->average_rating != $b->average_rating) {
                return $b->average_rating <=> $a->average_rating; // DESC
            }
            if ($a->active_reviews_count != $b->active_reviews_count) {
                return $b->active_reviews_count <=> $a->active_reviews_count; // DESC
            }
            return $a->id <=> $b->id;
        };

        $buckets = [];
        foreach ($groups as $group) {
            [$affiliated, $regular] = collect($group)->partition(fn($business) => $business->is_affiliate);
            $buckets[] = [
                'affiliated' => $affiliated->sort($sortComparator)->values(),
                'non_affiliated' => $regular->sort($sortComparator)->values(),
            ];
        }

        $selectedById = [];

        // Finish each rank across all groups before trimming to the top six.
        foreach (['affiliated', 'non_affiliated'] as $type) {
            $ranks = collect($buckets)->max(fn($bucket) => $bucket[$type]->count()) ?? 0;
            for ($rank = 0; $rank < $ranks && count($selectedById) < 6; $rank++) {
                foreach ($buckets as $bucket) {
                    $business = $bucket[$type]->get($rank);
                    if ($business) {
                        $selectedById[$business->id] = $business;
                    }
                }
            }
        }

        [$affiliated, $regular] = collect($selectedById)->partition(fn($business) => $business->is_affiliate);
        return $affiliated->sort($sortComparator)->values()
            ->concat($regular->sort($sortComparator))->take(6);
    }

    public function render()
    {
        return view('livewire.category-sidebar', [
            'categories' => $this->categories,
            'subCategories' => $this->subCategories,
        ]);
    }
}
