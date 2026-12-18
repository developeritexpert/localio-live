<?php

namespace App\Livewire;

use App\Models\Business;
use App\Models\Category;
use App\Models\Filter;
use App\Models\FilterType;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

class CategoryPage extends Component
{
    use WithPagination, WithoutUrlPagination;

    // Basic properties
    public $category;
    public $slug;
    public $locale = '';
    public $lang_id = 1;
    public $searchTerm = '';
    public $country_id=1;
    protected $memoizedProducts = null;
    
    // Parent Category properties
    public $isParentCategory = false;
    public $parentSubCategories = [];
    public $subCategories = [];
    public $selectedSubCategories = [];

    // Filter properties
    public $minPrice = 0;
    public $maxPrice = 5000;
    public $maxPriceValue = 5000;
    public $selectedOptions = [];
    public $selectedRatings = [];
    public $selectedCriteriaRatings = [];
    public $availableCriteria = [];
    public $filters = [];
    public $filterTypes = [];
    public $activeFilters = [];
    public $isPriceFilterActive = false;
    public $ratingCounts;
    public $sortBy = 'highest_rated';
    public $showSortDropdown = false;

    // Results properties
    public $productsCount = 0;
    public $noMatchingProducts = false;
    public $page = 1;

    // Configure URL parameters - page is now path-based
    protected $queryString = [
        'selectedOptions' => ['except' => []],
        'selectedFeatures' => ['except' => []],
        'selectedSubCategories' => ['except' => []],
        'searchTerm' => ['except' => ''],
        'selectedRatings' => ['except' => []],
        'selectedCriteriaRatings' => ['except' => []],
        'minPrice' => ['except' => 0],
        'maxPrice' => ['except' => 5000],
        'sortBy' => ['except' => 'highest_rated'],
    ];

    public $feature_slug = null;
    public $parent_slug = null;
    public $locked_feature_id = null;
    public $locked_feature_name = '';
    public $locked_feature_obj = null;
    public $selectedFeatures = [];
    protected $memoizedAvailableFeatures = null;

    public function mount($slug, $initialPage = 1, $feature_slug = null, $parent_slug = null)
    {
        $this->slug = $slug;
        $this->parent_slug = $parent_slug;
        $this->feature_slug = $feature_slug;
        $this->page = max(1, (int) $initialPage);
        $seg1 = strtolower(trim((string) request()->segment(1)));
        $this->locale = !empty($seg1) ? $seg1 : (getCurrentLocale() ?: app()->getLocale() ?: 'en-us');
        $this->lang_id = getCurrentLanguageID();
        $this->country_id= getCurrentCountry();
        // Get category data
        $this->category = Category::whereHas('translations', function ($query) {
            $query->where('slug', $this->slug)
                ->where('lang_id', $this->lang_id);
        })->with(['translations' => function ($query) {
            $query->where('lang_id', $this->lang_id);
        }, 'parent.translations' => function ($query) {
            $query->where('lang_id', $this->lang_id);
        }])->first();

        if (!$this->category) {
            $this->category = Category::whereHas('translations', function ($query) {
                $query->where('slug', $this->slug);
            })->with(['translations' => function ($query) {
                $query->where('lang_id', $this->lang_id);
            }, 'parent.translations' => function ($query) {
                $query->where('lang_id', $this->lang_id);
            }])->first();
        }

        if ($this->category && !$this->category->translations) {
            $this->category->load(['translations' => function ($query) {
                $query->orderByRaw('CASE WHEN lang_id = 1 THEN 0 ELSE 1 END');
            }]);
        }
        if ($this->category && $this->category->parent && !$this->category->parent->translations) {
            $this->category->parent->load(['translations' => function ($query) {
                $query->orderByRaw('CASE WHEN lang_id = 1 THEN 0 ELSE 1 END');
            }]);
        }

        if (!$this->category) {
            abort(404);
        }

        $this->availableCriteria = $this->category->getEffectiveRatingCriteria();

        // Clear comparison session if switching to a different category
        $comparedProducts = array_values(session()->get('compared_products', []));
        if (!empty($comparedProducts) && !empty($comparedProducts[0])) {
            $firstProduct = \App\Models\Business::find($comparedProducts[0]);
            if ($firstProduct && $firstProduct->category_id != $this->category->id) {
                session()->forget('compared_products');
            }
        }

        // Load filter types
        $this->filterTypes = FilterType::pluck('slug', 'id')->toArray();

        // Initialize price range from database
        $this->initializePriceRange();

        // Load filters and calculate ratings
        $this->loadFilters();
        $this->calculateRatingCounts();
        // Load default filter options
        $this->loadDefaultFilterOptions();
        $this->loadAvailableFeatures();
        // Update active filters if there are URL parameters
        if (!empty($this->selectedOptions)) {
            $this->updateActiveFilters();
        }

        // Set the page in the paginator
        if ($this->page > 1) {
            $this->setPage($this->page);
        }

        // Check if this is a parent category
        if (is_null($this->category->parent_id)) {
            $this->loadParentCategoryData();
            if (count($this->subCategories) > 0) {
                $this->isParentCategory = true;
            }
        }
    }

    protected function loadParentCategoryData()
    {
        $this->subCategories = Category::where('parent_id', $this->category->id)
            ->with(['translations' => function ($query) {
                $query->where('lang_id', $this->lang_id);
            }])
            ->get();
    }

    protected function initializePriceRange()
    {
        // Get min and max prices from database to set slider boundaries
        $priceStats = \App\Models\ProductPrice::selectRaw('MIN(price) as min_price, MAX(price) as max_price')
            ->first();

        $maxVal = ($priceStats && $priceStats->max_price) ? max((int)ceil($priceStats->max_price), 100) : 5000;
        $this->maxPriceValue = $maxVal;

        $hasMinParam = request()->has('minPrice') && (int)request('minPrice') > 0;
        $hasMaxParam = request()->has('maxPrice') && (int)request('maxPrice') < $maxVal;

        $this->minPrice = $hasMinParam ? (int)request('minPrice') : 0;
        $this->maxPrice = request()->has('maxPrice') ? (int)request('maxPrice') : $maxVal;

        $this->isPriceFilterActive = ($hasMinParam || $hasMaxParam);
    }

    public function updatePriceFilterState()
    {
        $maxLimit = $this->maxPriceValue ?: 5000;
        $isMinActive = (int)$this->minPrice > 0;
        $isMaxActive = (int)$this->maxPrice < $maxLimit;

        $this->isPriceFilterActive = ($isMinActive || $isMaxActive);
    }

    protected function loadDefaultFilterOptions()
    {
        // Don't set defaults if URL parameters already exist
        if (!empty($this->selectedOptions)) {
            return;
        }

        foreach ($this->filters as $filter) {
            // Get filter type
            $filterType = $filter->filterType ? $filter->filterType->slug : 'checkbox';

            // Find default options
            $defaultOptions = $filter->options->where('is_default', true);

            if ($defaultOptions->isNotEmpty()) {
                // For radio and dropdown, only select the first default option
                if (in_array($filterType, ['radio', 'dropdown']) && $defaultOptions->count() > 0) {
                    $this->selectedOptions[] = $defaultOptions->first()->id;
                } else {
                    // For checkbox, toggle, color - select all default options
                    foreach ($defaultOptions as $option) {
                        $this->selectedOptions[] = $option->id;
                    }
                }
            }
        }
    }

    public function loadFilters()
    {
        // Load filters by category with appropriate relationships
        $this->filters = Filter::where('category_id', $this->category->id)
            ->whereIn('status', ['published', 'active'])
            ->with([
                'filterType',
                'translations' => function ($query) {
                    $query->where('language_id', $this->lang_id);
                },
                'options',
                'options.translations' => function ($query) {
                    $query->where('language_id', $this->lang_id);
                },
                'options.filterType'
            ])
            ->orderBy('display_order')
            ->get();

        // Initialize activeFilters with filter names
        foreach ($this->filters as $filter) {
            $filterName = $filter->translations->first() ? $filter->translations->first()->name : $filter->name;
            $filterType = $filter->filterType ? $filter->filterType->slug : 'checkbox';

            $this->activeFilters[$filter->id] = [
                'name' => $filterName,
                'type' => $filterType,
                'options' => []
            ];
        }
    }

    public function updated($name = null)
    {
        $this->memoizedProducts = null;
        if (!in_array((string) $name, ['page', 'sortBy', 'showSortDropdown', 'paginators', 'paginators.page'], true)) {
            $this->calculateRatingCounts();
        }
    }

    public function updatedSelectedSubCategories()
    {
        $this->calculateRatingCounts();
        $this->resetPage();
        $this->dispatch('scroll-to-middle');
    }

    public function calculateRatingCounts()
    {
        if ($this->isParentCategory) {
            $children = $this->categoryChildren();
            $allSubcatIds = [];
            $aliasTargetMap = [];
            foreach ($children as $ch) {
                $allSubcatIds[] = (int) $ch->id;
                if ($ch->target_category_id) {
                    $allSubcatIds[] = (int) $ch->target_category_id;
                    $aliasTargetMap[(int) $ch->id] = (int) $ch->target_category_id;
                }
            }
            $allCategoryIds = array_values(array_unique(array_merge([$this->category->id], $allSubcatIds)));
            if (!empty($this->selectedSubCategories)) {
                $rawSelected = array_map('intval', (array)$this->selectedSubCategories);
                $targetCategoryIds = array_intersect($allCategoryIds, $rawSelected);
                foreach ($rawSelected as $sId) {
                    if (isset($aliasTargetMap[$sId])) {
                        $targetCategoryIds[] = $aliasTargetMap[$sId];
                    }
                }
            } else {
                $targetCategoryIds = $allCategoryIds;
            }
            $targetCategoryIds = array_unique(array_merge($targetCategoryIds, [$this->category->id]));
            $businesses = Business::select('id', 'admin_rating')
                ->where(function ($q) use ($targetCategoryIds) {
                    $q->whereIn('category_id', $targetCategoryIds)
                      ->orWhereHas('subCategories', function ($subQ) use ($targetCategoryIds) {
                          $subQ->whereIn('categories.id', $targetCategoryIds);
                      });
                });
        } else {
            $subcatId = $this->category->id;
            $parentId = $this->category->parent_id;
            $businesses = Business::select('id', 'admin_rating')
                ->where(function ($q) use ($subcatId, $parentId) {
                    $q->where('category_id', $subcatId);
                    if ($parentId) {
                        $q->orWhere('category_id', $parentId);
                    }
                    $q->orWhereHas('subCategories', function ($subQ) use ($subcatId) {
                        $subQ->where('categories.id', $subcatId);
                    });
                });
        }

        $businesses = $businesses->frontendVisible($this->lang_id)
            ->withCount(['reviews as approved_reviews_count' => function ($query) {
                $query->whereIn('status', ['published', 'active']);
            }])
            ->withAvg(['reviews as avg_rating' => function ($query) {
                $query->whereIn('status', ['published', 'active']);
            }], 'rating')
            ->where(function ($query) {
                $query->whereHas('languages', function ($lq) {
                    $lq->where('language_id', $this->lang_id);
                })->orWhereHas('translations', function ($tq) {
                    $tq->where('lang_id', $this->lang_id);
                });
            })
            ->where(function ($query) {
                $query->where('active_all_countries', 1)
                    ->orWhereHas('countries', function ($cq) {
                        $cq->where('country_id', $this->country_id);
                    });
            })
            ->get();

        $counts = [
            5 => 0,
            4 => 0,
            3 => 0,
            2 => 0,
            1 => 0,
        ];

        foreach ($businesses as $business) {
            $avg = $business->display_rating;
            if ($avg === null) {
                continue;
            }

            foreach ([5, 4, 3, 2, 1] as $threshold) {
                if ($avg >= $threshold) {
                    $counts[$threshold]++;
                }
            }
        }

        $this->ratingCounts = $counts;
    }

    private function categoryChildren()
    {
        return $this->subCategories instanceof \Illuminate\Database\Eloquent\Collection
            ? $this->subCategories
            : Category::where('parent_id', $this->category->id)->get(['id', 'target_category_id']);
    }

    private function childIds(): array
    {
        return $this->categoryChildren()->modelKeys();
    }

    public function getTopAffiliatedBusinessIdProperty()
    {
        if ($this->isParentCategory) {
            $allSubcatIds = $this->childIds();
            $targetCategoryIds = array_merge([$this->category->id], $allSubcatIds);
            $query = Business::where(function ($q) use ($targetCategoryIds) {
                $q->whereIn('category_id', $targetCategoryIds)
                  ->orWhereHas('subCategories', function ($subQ) use ($targetCategoryIds) {
                      $subQ->whereIn('categories.id', $targetCategoryIds);
                  });
            });
        } else {
            $subcatId = $this->category->id;
            $parentId = $this->category->parent_id;
            $query = Business::where(function ($q) use ($subcatId, $parentId) {
                $q->where('category_id', $subcatId);
                if ($parentId) {
                    $q->orWhere('category_id', $parentId);
                }
                $q->orWhereHas('subCategories', function ($subQ) use ($subcatId) {
                    $subQ->where('categories.id', $subcatId);
                });
            });
        }

        return $query->frontendVisible($this->lang_id)
            ->where('is_affiliate', 1)
            ->where(function ($q) {
                $q->where(function ($lq) {
                    $lq->whereHas('languages', function ($inner) {
                        $inner->where('language_id', $this->lang_id);
                    })->orWhereHas('translations', function ($inner) {
                        $inner->where('lang_id', $this->lang_id);
                    });
                })->orWhere('active_all_countries', 1);
            })
            ->where(function ($q) {
                $q->where('active_all_countries', 1)
                    ->orWhereHas('countries', function ($cq) {
                        $cq->where('country_id', $this->country_id);
                    });
            })
            ->withAvg(['reviews as avg_rating' => function ($q) {
                $q->whereIn('status', ['published', 'active']);
            }], 'rating')
            ->orderByDesc('avg_rating')
            ->orderBy('id')
            ->value('id');
    }

    public function getProductsProperty()
    {
        if ($this->memoizedProducts !== null) {
            return $this->memoizedProducts;
        }

        // Start with businesses in this category or its subcategories if parent category
        // Include parent category businesses in all child/subcategory pages
        if ($this->isParentCategory) {
            $children = $this->categoryChildren();
            $childIds = [];
            $aliasTargetMap = [];
            foreach ($children as $ch) {
                $childIds[] = (int) $ch->id;
                if ($ch->target_category_id) {
                    $childIds[] = (int) $ch->target_category_id;
                    $aliasTargetMap[(int) $ch->id] = (int) $ch->target_category_id;
                }
            }
            $childIds = array_values(array_unique($childIds));

            if (!empty($this->selectedSubCategories)) {
                $rawSelected = array_map('intval', (array) $this->selectedSubCategories);
                $selectedIds = array_values(array_intersect($childIds, $rawSelected));
                foreach ($rawSelected as $sId) {
                    if (isset($aliasTargetMap[$sId])) {
                        $selectedIds[] = $aliasTargetMap[$sId];
                    }
                }
                $selectedIds = array_values(array_unique($selectedIds));

                // Keep parent category businesses even when a subcategory is selected
                $targetCategoryIds = array_merge(
                    [(int) $this->category->id],
                    $selectedIds
                );
            } else {
                // Parent + all child categories
                $targetCategoryIds = array_merge(
                    [(int) $this->category->id],
                    $childIds
                );
            }

            $targetCategoryIds = array_values(array_unique($targetCategoryIds));
            $query = Business::where(function ($q) use ($targetCategoryIds) {
                $q->whereIn('category_id', $targetCategoryIds)
                  ->orWhereHas('subCategories', function ($subQ) use ($targetCategoryIds) {
                      $subQ->whereIn('categories.id', $targetCategoryIds);
                  });
            });
        } else {
            // Child category page:
            // Include businesses assigned to this child OR directly to its parent
            $subcatId = (int) $this->category->id;
            $parentId = !empty($this->category->parent_id) ? (int) $this->category->parent_id : null;

            $query = Business::where(function ($q) use ($subcatId, $parentId) {
                $q->where('category_id', $subcatId);
                if ($parentId) {
                    $q->orWhere('category_id', $parentId);
                }
                $q->orWhereHas('subCategories', function ($subQ) use ($subcatId) {
                    $subQ->where('categories.id', $subcatId);
                });
            });
        }

        // Filter by locked feature if on a feature page
        if (!empty($this->locked_feature_id)) {
            $lockedId = (int)$this->locked_feature_id;
            $query->whereHas('features', function ($q) use ($lockedId) {
                $q->where('features.id', $lockedId);
            });
        } elseif (!empty($this->feature_slug)) {
            $featureSlug = $this->feature_slug;
            $query->whereHas('features', function ($q) use ($featureSlug) {
                $q->whereHas('translations', function ($tq) use ($featureSlug) {
                    $tq->where('name', 'LIKE', str_replace('-', ' ', $featureSlug))
                       ->orWhere('name', 'LIKE', $featureSlug);
                });
            });
        }

        // Filter by secondary / user-selected features
        $secondaryFeatIds = array_values(array_filter($this->selectedFeatures, function($id) {
            return !empty($id) && (int)$id !== (int)$this->locked_feature_id;
        }));
        if (!empty($secondaryFeatIds)) {
            $query->whereHas('features', function ($q) use ($secondaryFeatIds) {
                $q->whereIn('features.id', $secondaryFeatIds);
            });
        }

        $query->frontendVisible($this->lang_id)
            ->where(function ($query) {
                $query->where(function ($q) {
                    $q->whereHas('languages', function ($lq) {
                        $lq->where('language_id', $this->lang_id);
                    })->orWhereHas('translations', function ($tq) {
                        $tq->where('lang_id', $this->lang_id);
                    });
                })->orWhere('active_all_countries', 1);
            })
            ->where(function ($query) {
                $query->where('active_all_countries', 1)
                    ->orWhere(function ($q) {
                        $q->where('active_all_countries', 0)
                            ->whereHas('countries', function ($countryQuery) {
                                $countryQuery->where('country_id', $this->country_id);
                            });
                    });
            });
        // Apply search filter if exists
        if (!empty($this->searchTerm)) {
            $query->whereHas('translations', function ($q) {
                $q->where('lang_id', $this->lang_id)
                    ->where(function ($sq) {
                        $sq->where('name', 'like', '%' . $this->searchTerm . '%');
                    });
            });
        }

        // Apply rating filter using the 10-review / admin_rating display rule
        if (!empty($this->selectedRatings)) {
            Business::applyDisplayRatingFilter($query, (float) min($this->selectedRatings));
        }

        // Apply criteria rating filter if selected
        if (!empty($this->selectedCriteriaRatings)) {
            foreach ($this->selectedCriteriaRatings as $criteriaId => $minRating) {
                if (!empty($minRating) && (int)$minRating > 0) {
                    $minRating = (int)$minRating;
                    $query->whereIn('id', function ($subQuery) use ($criteriaId, $minRating) {
                        $subQuery->select('reviews.business_id')
                            ->from('reviews')
                            ->join('review_ratings', 'reviews.id', '=', 'review_ratings.review_id')
                            ->whereIn('reviews.status', ['published', 'active'])
                            ->where('review_ratings.criteria_id', $criteriaId)
                            ->groupBy('reviews.business_id')
                            ->havingRaw('AVG(review_ratings.rating) >= ?', [$minRating]);
                    });
                }
            }
        }
        // Group selected options by filter ID for more accurate filtering
        $groupedOptions = [];
        foreach ($this->selectedOptions as $optionId) {
            foreach ($this->filters as $filter) {
                foreach ($filter->options as $option) {
                    if ($option->id == $optionId) {
                        $filterId = $filter->id;
                        if (!isset($groupedOptions[$filterId])) {
                            $groupedOptions[$filterId] = [
                                'type' => $filter->filterType ? $filter->filterType->slug : 'checkbox',
                                'options' => []
                            ];
                        }
                        $groupedOptions[$filterId]['options'][] = $optionId;
                        break 2;
                    }
                }
            }
        }

        // Apply filter options - using subqueries for proper filtering of business products
        foreach ($groupedOptions as $filterId => $filterData) {
            $query->whereHas('products', function ($productQuery) use ($filterId, $filterData) {
                $productQuery->whereHas('filterOptions', function ($optionQuery) use ($filterId, $filterData) {
                    $optionQuery->where('filter_id', $filterId)
                        ->whereIn('filter_option_id', $filterData['options']);
                });
            });
        }

        $perPage = 10;
        $sortBy = $this->sortBy ?? 'highest_rated';
        $ranking = (clone $query)->select('businesses.id', 'admin_rating', 'is_affiliate', 'affiliate_link')
            ->withExists(['websites as affiliate_site' => fn($q) => $q->where('is_affiliate', 1)]);
        $this->addReviewStats($ranking);

        if (!$this->isPriceFilterActive && in_array($sortBy, ['highest_rated', 'most_reviewed'], true)) {
            // Keep the ten-review threshold and ID tie-breaker used by resolveSortRating().
            $totalCount = (clone $query)->count();
            $currentPage = $this->clampPage($totalCount, $perPage);
            $rating = 'CASE WHEN approved_reviews_count >= 10 THEN ROUND(avg_rating, 1)
                WHEN admin_rating > 0 THEN ROUND(admin_rating, 1) ELSE -1 END';
            $ordered = DB::query()->fromSub($ranking, 'ranked')
                ->orderByRaw("CASE WHEN is_affiliate = 1 OR affiliate_site = 1
                    OR (affiliate_link IS NOT NULL AND affiliate_link NOT IN ('', '0')) THEN 1 ELSE 0 END DESC");
            if ($sortBy === 'most_reviewed') {
                $ordered->orderByDesc('approved_reviews_count')->orderByRaw("$rating DESC");
            } else {
                $ordered->orderByRaw("$rating DESC")->orderByDesc('approved_reviews_count');
            }
            $ids = $ordered->orderBy('id')->forPage($currentPage, $perPage)->pluck('id');
        } else {
            // Preserve PHP's string comparisons and discount/renewal rules for the other sorts.
            $ranked = $this->rankCandidates($ranking, $sortBy);
            $totalCount = $ranked->count();
            $currentPage = $this->clampPage($totalCount, $perPage);
            $ids = $ranked->forPage($currentPage, $perPage)->pluck('id');
        }

        $this->productsCount = $totalCount;
        $this->noMatchingProducts = $totalCount === 0;
        $cards = Business::whereKey($ids->all())->frontendVisible($this->lang_id)
            ->with([
                'translations' => fn($q) => $q->whereIn('lang_id', [$this->lang_id, 1])
                    ->orderByRaw('CASE WHEN lang_id = ? THEN 0 ELSE 1 END', [$this->lang_id]),
                'websites:id,business_id,is_affiliate',
                'products' => $this->eligibleProducts(),
                'usps',
            ]);
        $this->addReviewStats($cards);
        $this->addRecommendationCounts($cards, ['active']);
        $byId = $cards->get()->keyBy('id');
        $paginated = $ids->map(fn($id) => $byId->get($id))->filter()->values();

        return $this->memoizedProducts = new \Illuminate\Pagination\LengthAwarePaginator(
            $paginated,
            $totalCount,
            $perPage,
            $currentPage,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    private function clampPage(int $count, int $perPage): int
    {
        $this->page = min(max(1, (int) $this->page), max(1, (int) ceil($count / $perPage)));
        return $this->page;
    }

    private function addReviewStats($query): void
    {
        $approved = fn($q) => $q->whereIn('status', ['published', 'active']);
        $query->withCount(['reviews as approved_reviews_count' => $approved])
            ->withAvg(['reviews as avg_rating' => $approved], 'rating');
    }

    private function addRecommendationCounts($query, array $statuses): void
    {
        $eligible = fn($q) => $q->whereIn('status', $statuses)
            ->whereHas('translations', fn($t) => $t->where('language_id', $this->lang_id));
        $query->withCount([
            'reviews as local_reviews_count' => $eligible,
            'reviews as recommended_count' => fn($q) => $eligible($q)->where('recommend', 1),
        ]);
    }

    private function eligibleProducts(): \Closure
    {
        return function ($pq) {
            $pq->with(['prices' => fn($p) => $p->orderBy('price')])
                ->where(function ($query) {
                    $query->where('active_all_countries', 1)
                        ->orWhere(function ($q) {
                            $q->where('active_all_countries', 0)
                                ->whereHas('countries', function ($countryQuery) {
                                    $countryQuery->where('country_id', $this->country_id);
                                });
                        });
                });

            if ($this->category && $this->category->parent_id) {
                $subCatId = $this->category->id;
                $pq->where(function ($sq) use ($subCatId) {
                    $sq->where('active_all_subcategories', 1)
                       ->orWhere(function ($subq) use ($subCatId) {
                           $subq->where('active_all_subcategories', 0)
                                ->whereHas('categories', function ($catQ) use ($subCatId) {
                                    $catQ->where('categories.id', $subCatId);
                                });
                       });
                });
            }
        };
    }

    private function rankCandidates($ranking, string $sortBy)
    {
        $needsPrices = $this->isPriceFilterActive || in_array($sortBy, ['price_low_high', 'price_high_low'], true);
        if ($needsPrices) {
            $ranking->with(['products' => $this->eligibleProducts()]);
        }
        if (in_array($sortBy, ['name_a_z', 'name_z_a'], true)) {
            $ranking->with(['translations' => fn($q) => $q->select('business_id', 'lang_id', 'name')
                ->whereIn('lang_id', [$this->lang_id, 1])
                ->orderByRaw('CASE WHEN lang_id = ? THEN 0 ELSE 1 END', [$this->lang_id])]);
        }
        if ($sortBy === 'most_recommended') {
            $this->addRecommendationCounts($ranking, ['published', 'active']);
        }

        $getStartingPrice = function ($business) {
            $validPrices = $business->products->flatMap(function ($product) {
                return $product->prices;
            })->map(function ($price) {
                $now = now();
                if ($price->discount_price && $price->discount_expiration_date && $now->lte($price->discount_expiration_date)) {
                    return (float)$price->discount_price;
                } elseif ($price->renewal_price) {
                    return (float)$price->renewal_price;
                } else {
                    return (float)$price->price;
                }
            })->filter(fn($p) => !is_null($p));

            return $validPrices->isNotEmpty() ? $validPrices->min() : null;
        };

        $metrics = [];
        foreach ($ranking->get() as $business) {
            // Use the raw flag here because the model accessor queries unloaded websites.
            $affiliate = !empty($business->getRawOriginal('is_affiliate'))
                || !empty($business->affiliate_link) || $business->affiliate_site;
            $price = $needsPrices ? $getStartingPrice($business) : null;
            if ($this->isPriceFilterActive && (!$affiliate || $price === null
                || $price < $this->minPrice || $price > $this->maxPrice)) {
                continue;
            }
            $count = (int) ($business->local_reviews_count ?? 0);
            $metrics[] = [
                'id' => (int) $business->id,
                'is_affiliate' => (int) $affiliate,
                'name' => $business->relationLoaded('translations')
                    ? mb_strtolower(trim($business->translations->first()?->name ?? '')) : '',
                'avg_rating' => $business->resolveSortRating(),
                'review_count' => (int) $business->approved_reviews_count,
                'rec_rate' => $count ? ($business->recommended_count / $count) * 100 : 0.0,
                'price' => $price,
            ];
        }

        return collect($metrics)->sort(function ($mA, $mB) use ($sortBy) {
            switch ($sortBy) {
                case 'most_reviewed':
                    if ($mA['is_affiliate'] !== $mB['is_affiliate']) {
                        return $mB['is_affiliate'] <=> $mA['is_affiliate'];
                    }
                    if ($mA['review_count'] !== $mB['review_count']) {
                        return $mB['review_count'] <=> $mA['review_count'];
                    }
                    if ($mA['avg_rating'] !== $mB['avg_rating']) {
                        return $mB['avg_rating'] <=> $mA['avg_rating'];
                    }
                    return $mA['id'] <=> $mB['id'];

                case 'most_recommended':
                    if ($mA['is_affiliate'] !== $mB['is_affiliate']) {
                        return $mB['is_affiliate'] <=> $mA['is_affiliate'];
                    }
                    if ($mA['rec_rate'] !== $mB['rec_rate']) {
                        return $mB['rec_rate'] <=> $mA['rec_rate'];
                    }
                    if ($mA['avg_rating'] !== $mB['avg_rating']) {
                        return $mB['avg_rating'] <=> $mA['avg_rating'];
                    }
                    return $mA['id'] <=> $mB['id'];

                case 'price_low_high':
                    if ($mA['is_affiliate'] !== $mB['is_affiliate']) {
                        return $mB['is_affiliate'] <=> $mA['is_affiliate'];
                    }
                    $pA = is_null($mA['price']) ? PHP_INT_MAX : $mA['price'];
                    $pB = is_null($mB['price']) ? PHP_INT_MAX : $mB['price'];
                    if ($pA !== $pB) {
                        return $pA <=> $pB;
                    }
                    if ($mA['avg_rating'] !== $mB['avg_rating']) {
                        return $mB['avg_rating'] <=> $mA['avg_rating'];
                    }
                    return $mA['id'] <=> $mB['id'];

                case 'price_high_low':
                    if ($mA['is_affiliate'] !== $mB['is_affiliate']) {
                        return $mB['is_affiliate'] <=> $mA['is_affiliate'];
                    }
                    $pA = is_null($mA['price']) ? -1 : $mA['price'];
                    $pB = is_null($mB['price']) ? -1 : $mB['price'];
                    if ($pA !== $pB) {
                        return $pB <=> $pA;
                    }
                    if ($mA['avg_rating'] !== $mB['avg_rating']) {
                        return $mB['avg_rating'] <=> $mA['avg_rating'];
                    }
                    return $mA['id'] <=> $mB['id'];

                case 'name_a_z':
                    return strcmp($mA['name'], $mB['name']);

                case 'name_z_a':
                    return strcmp($mB['name'], $mA['name']);

                case 'highest_rated':
                default:
                    if ($mA['is_affiliate'] !== $mB['is_affiliate']) {
                        return $mB['is_affiliate'] <=> $mA['is_affiliate'];
                    }
                    if ($mA['avg_rating'] !== $mB['avg_rating']) {
                        return $mB['avg_rating'] <=> $mA['avg_rating'];
                    }
                    if ($mA['review_count'] !== $mB['review_count']) {
                        return $mB['review_count'] <=> $mA['review_count'];
                    }
                    return $mA['id'] <=> $mB['id'];
            }
        })->values();
    }

    public function updateActiveFilters()
    {
        // Reset active filter options
        foreach ($this->activeFilters as $filterId => $data) {
            $this->activeFilters[$filterId]['options'] = [];
        }

        // Update selected options in active filters
        foreach ($this->selectedOptions as $optionId) {
            foreach ($this->filters as $filter) {
                foreach ($filter->options as $option) {
                    if ($option->id == $optionId) {
                        $optionName = $option->translations->first() ?
                            $option->translations->first()->name : $option->name;

                        $this->activeFilters[$filter->id]['options'][$optionId] = $optionName;
                        break 2;
                    }
                }
            }
        }

    }


    protected function getListeners()
    {
        return [
            'set-price-range' => 'setPriceRange',
        ];
    }

    // Method to handle price range updates from slider
    public function setPriceRange($min = 0, $max = null)
    {
        if (is_array($min)) {
            $max = $min['max'] ?? ($this->maxPriceValue ?: 5000);
            $min = $min['min'] ?? 0;
        }

        $maxLimit = $this->maxPriceValue ?: 5000;
        $this->minPrice = is_numeric($min) ? (int)$min : 0;
        $this->maxPrice = ($max !== null && is_numeric($max)) ? (int)$max : $maxLimit;

        $this->updatePriceFilterState();
        $this->resetPage();
        $this->dispatch('scroll-to-middle');
    }

    // Livewire lifecycle hooks for updates
    public function updatedSearchTerm()
    {
        $this->resetPage();
        $this->dispatch('scroll-to-middle');

    }

    public function updatedSelectedOptions()
    {
        $this->updateActiveFilters();
        $this->resetPage();
        $this->dispatch('scroll-to-middle');
    }

    public function updatedSelectedRatings()
    {
        $this->resetPage();
        $this->dispatch('scroll-to-middle');

    }

    public function updatedMinPrice()
    {
        if ($this->minPrice > $this->maxPrice) {
            $this->minPrice = $this->maxPrice;
        }
        $this->updatePriceFilterState();
        $this->resetPage();
        $this->dispatch('scroll-to-middle');
    }

    public function updatedMaxPrice()
    {
        if ($this->maxPrice < $this->minPrice) {
            $this->maxPrice = $this->minPrice;
        }
        $this->updatePriceFilterState();
        $this->resetPage();
        $this->dispatch('scroll-to-middle');
    }

    // Filter operations
    public function toggleFilterOption($optionId)
{
    // Find option and get filter type
    $filterType = null;
    $filterId = null;

    foreach ($this->filters as $filter) {
        foreach ($filter->options as $option) {
            if ($option->id == $optionId) {
                $filterType = $filter->filterType ? $filter->filterType->slug : 'checkbox';
                $filterId = $filter->id;
                break 2;
            }
        }
    }
    // Handle based on filter type
    switch ($filterType) {
        case 'radio':
            // For radio buttons, first remove ALL options from this specific filter
            $currentFilter = $this->filters->find($filterId);
            if ($currentFilter) {
                $filterOptionIds = $currentFilter->options->pluck('id')->toArray();
                $this->selectedOptions = array_diff($this->selectedOptions, $filterOptionIds);
            }
            // Then add the newly selected option
            $this->selectedOptions[] = $optionId;
            break;
        case 'dropdown':
            // For dropdown, replace existing selection for this filter with the new one
            $currentFilter = $this->filters->find($filterId);
            if ($currentFilter) {
                $filterOptionIds = $currentFilter->options->pluck('id')->toArray();
                $this->selectedOptions = array_diff($this->selectedOptions, $filterOptionIds);
            }
            $this->selectedOptions[] = $optionId;
            break;

        case 'toggle':
        case 'checkbox':
        default:
            // For checkbox, toggle the selection
            if (in_array($optionId, $this->selectedOptions)) {
                $this->selectedOptions = array_diff($this->selectedOptions, [$optionId]);
            } else {
                $this->selectedOptions[] = $optionId;
            }
            break;
    }

    // Update active filters display
    $this->updateActiveFilters();
    $this->resetPage();
    $this->dispatch('scroll-to-middle');
}

    public function removeFilter($optionId)
    {
        $this->selectedOptions = array_diff($this->selectedOptions, [$optionId]);
        $this->updateActiveFilters();
        $this->resetPage();
        $this->dispatch('scroll-to-middle');

    }
    public function setSortBy($sort)
    {
        $this->sortBy = $sort;
        $this->showSortDropdown = false;
        $this->resetPage();
        $this->dispatch('scroll-to-middle');
    }

    public function toggleSortDropdown()
    {
        $this->showSortDropdown = !$this->showSortDropdown;
    }

    public function updatedSelectedFeatures()
    {
        $lockedId = $this->locked_feature_id ? (int)$this->locked_feature_id : null;
        $this->selectedFeatures = array_values(array_unique(array_filter(
            array_map('strval', (array)$this->selectedFeatures),
            fn($v) => !empty($v) && ($lockedId === null || (int)$v !== $lockedId)
        )));

        if (!$this->locked_feature_id) {
            $this->feature_slug = null;
        }
        $this->resetPage();
        $this->dispatch('features-updated', selected: $this->selectedFeatures);
    }

    public function updatedSortBy()
    {
        $this->resetPage();
        $this->dispatch('scroll-to-middle');
    }

    public function resetFilters()
    {
        $this->selectedOptions = [];
        $this->selectedSubCategories = [];
        $this->selectedFeatures = [];
        $this->feature_slug = null;
        $this->searchTerm = '';
        $this->selectedRatings = [];
        $this->isPriceFilterActive = false;
        $this->sortBy = 'highest_rated';
        $this->initializePriceRange();
        $this->loadDefaultFilterOptions();
        $this->loadAvailableFeatures();
       
        // Reset active filters
        // dd($this->activeFilters);
        foreach ($this->activeFilters as $filterId => $data) {
            $this->activeFilters[$filterId]['options'] = [];
        }

        $this->resetPage();
        $this->dispatch('scroll-to-middle');

        if ($this->locked_feature_id) {
            $fSlug = $this->locked_feature_obj?->translations?->first()?->slug ?? $this->feature_slug;
            $loc = !empty($this->locale) ? $this->locale : (getCurrentLocale() ?? app()->getLocale());
            return redirect()->to(url('/' . $loc . '/' . $this->slug . '/' . $fSlug));
        }

        $loc = !empty($this->locale) ? $this->locale : (getCurrentLocale() ?? app()->getLocale());
        return redirect()->route('category.detail', [
            'locale' => $loc,
            'slug' => $this->slug,
        ]);
    }

    public function clearFilters()
    {
        return $this->resetFilters();
    }

    public function previousPage()
    {
        if ($this->page > 1) {
            $this->page--;
            $this->memoizedProducts = null;
            unset($this->products);
            $this->setPage($this->page);
            $this->dispatchPaginationUrl();
            $this->dispatch('scroll-to-middle');
        }
    }

    public function nextPage()
    {
        $perPage = 10;
        $totalPages = ceil($this->productsCount / $perPage);
        if ($this->page < $totalPages) {
            $this->page++;
            $this->memoizedProducts = null;
            unset($this->products);
            $this->setPage($this->page);
            $this->dispatchPaginationUrl();
            $this->dispatch('scroll-to-middle');
        }
    }

    public function gotoPage($page)
    {
        $this->page = max(1, (int) $page);
        $this->memoizedProducts = null;
        unset($this->products);
        $this->setPage($this->page);
        $this->dispatchPaginationUrl();
        $this->dispatch('scroll-to-middle');
    }

    public function resetPage($pageName = 'page')
    {
        $this->page = 1;
        $this->memoizedProducts = null;
        unset($this->products);
        $this->setPage(1, $pageName);
        $this->dispatchPaginationUrl();
    }

    public function dispatchPaginationUrl()
    {
        $this->dispatch('update-pagination-url', url: $this->getCleanUrl($this->page));
    }

    public function getCleanUrl($page)
    {
        $locale = !empty($this->locale) ? $this->locale : (getCurrentLocale() ?: app()->getLocale());

        if (!empty($this->feature_slug)) {
            $basePath = !empty($this->parent_slug)
                ? '/' . $locale . '/' . $this->parent_slug . '/' . $this->slug . '/' . $this->feature_slug
                : '/' . $locale . '/' . $this->slug . '/' . $this->feature_slug;
            $url = $page > 1 ? $basePath . '/' . $page : $basePath;
        } else {
            $basePath = '/' . $locale . '/' . $this->slug;
            $url = $page > 1 ? $basePath . '/' . $page : $basePath;
        }

        // Append filter query params
        $queryParams = [];
        if (!empty($this->selectedRatings)) $queryParams['selectedRatings'] = $this->selectedRatings;
        if (!empty($this->selectedSubCategories)) $queryParams['selectedSubCategories'] = $this->selectedSubCategories;
        if (!empty($this->selectedOptions)) $queryParams['selectedOptions'] = $this->selectedOptions;
        $secondaryFeat = array_values(array_filter($this->selectedFeatures, fn($id) => (int)$id !== (int)$this->locked_feature_id));
        if (!empty($secondaryFeat)) $queryParams['selectedFeatures'] = $secondaryFeat;
        if ($this->searchTerm !== '') $queryParams['searchTerm'] = $this->searchTerm;
        if ($this->minPrice != 0) $queryParams['minPrice'] = $this->minPrice;
        if ($this->maxPrice != ($this->maxPriceValue ?: 5000)) $queryParams['maxPrice'] = $this->maxPrice;

        return empty($queryParams) ? $url : $url . '?' . http_build_query($queryParams);
    }


            public function getFeatureContentProperty()
    {
        $featId = $this->locked_feature_id;
        if (!$featId && !empty($this->feature_slug) && $this->category) {
            $matched = \App\Models\Feature::findBySlug($this->feature_slug, $this->category->id, $this->lang_id);
            $featId = $matched?->id;
        }

        if ($featId && $this->category) {
            $record = \App\Models\CategoryFeatureContent::where('category_id', $this->category->id)
                ->where('feature_id', $featId)
                ->where('lang_id', $this->lang_id)
                ->first();
            if (!$record && $this->category->parent_id) {
                $record = \App\Models\CategoryFeatureContent::where('category_id', $this->category->parent_id)
                    ->where('feature_id', $featId)
                    ->where('lang_id', $this->lang_id)
                    ->first();
            }
            return $record;
        }

        return null;
    }

public function getFeatureDescriptionProperty()
    {
        if (!empty($this->feature_slug) && $this->category) {
            $activeFeatId = $this->locked_feature_id;
            if (!$activeFeatId) {
                $matched = \App\Models\Feature::findBySlug($this->feature_slug, $this->category->id, $this->lang_id);
                $activeFeatId = $matched?->id;
            }

            if ($activeFeatId) {
                $featContent = \App\Models\CategoryFeatureContent::where('category_id', $this->category->id)
                    ->where('feature_id', $activeFeatId)
                    ->where('lang_id', $this->lang_id)
                    ->first();

                if (!$featContent && $this->category->parent_id) {
                    $featContent = \App\Models\CategoryFeatureContent::where('category_id', $this->category->parent_id)
                        ->where('feature_id', $activeFeatId)
                        ->where('lang_id', $this->lang_id)
                        ->first();
                }

                if ($featContent && !empty($featContent->description)) {
                    return $featContent->description;
                }
            }
        }

        return $this->category->translations->description ?? null;
    }

    public function getTextSectionsProperty()
    {
        // 1. If featureContent is present for this category + feature + language
        if ($this->featureContent && !empty($this->featureContent->text_sections)) {
            $decoded = is_array($this->featureContent->text_sections) 
                ? $this->featureContent->text_sections 
                : json_decode($this->featureContent->text_sections, true);
            if (is_array($decoded) && count($decoded) > 0) {
                return $decoded;
            }
        }

        $trans = $this->category->translations;
        if ($trans && !empty($trans->text_sections)) {
            $decoded = is_array($trans->text_sections) ? $trans->text_sections : json_decode($trans->text_sections, true);
            if (is_array($decoded) && count($decoded) > 0) {
                return $decoded;
            }
        }

        $catName = $trans->name ?? $this->category->name ?? 'this category';
        return [
            [
                'h2_title' => 'About ' . strtolower($catName),
                'h2_text' => 'Explore the leading providers and solutions in ' . strtolower($catName) . '. Compare key features, verified reviews, pricing, and ratings to make informed choices.',
                'sub_sections' => [
                    [
                        'h3_title' => 'What is ' . strtolower($catName) . '?',
                        'h3_text' => $catName . ' offers specialized services and technology designed to solve industry challenges, optimize workflows, and deliver measurable results.'
                    ],
                    [
                        'h3_title' => 'How does ' . strtolower($catName) . ' work?',
                        'h3_text' => 'Providers deliver tailored capabilities with varying tiers of support, integration, and features to meet different organizational or individual needs.'
                    ],
                    [
                        'h3_title' => 'Types of ' . strtolower($catName),
                        'h3_text' => 'Different solutions exist depending on specific goals, feature depth, and operational scale.'
                    ]
                ]
            ]
        ];
    }

    public function getPopularComparisonsProperty()
    {
        $lang_id = $this->lang_id;
        $catIds = [$this->category->id];
        if ($this->category->parent_id === null) {
            $childIds = $this->childIds();
            $catIds = array_merge($catIds, $childIds);
        }

        $topBusinesses = Business::where(function ($q) use ($catIds) {
                $q->whereIn('category_id', $catIds)
                  ->orWhereHas('subCategories', function ($subQ) use ($catIds) {
                      $subQ->whereIn('categories.id', $catIds);
                  });
            })
            ->frontendVisible($lang_id)
            ->whereHas('translations', function ($q) use ($lang_id) {
                $q->where('lang_id', $lang_id)->whereNotNull('name')->where('name', '!=', '');
            })
            ->select('id', 'icon_id', 'admin_rating')
            ->withCount(['reviews as active_reviews_count' => function ($q) {
                $q->whereIn('status', ['published', 'active']);
            }])
            ->withAvg(['reviews as average_rating' => function ($q) {
                $q->whereIn('status', ['published', 'active']);
            }], 'rating')
            ->with(['translations' => function ($q) use ($lang_id) {
                $q->select('business_id', 'name')->where('lang_id', $lang_id);
            }])
            ->orderByDesc('active_reviews_count')
            ->orderByDesc('average_rating')
            ->take(4)
            ->get();

        $comparisons = [];
        $count = count($topBusinesses);
        if ($count >= 2) {
            $compSlug = $this->category->translations->comparison_slug ?? 'compare';
            $vsKey = static_text('vs_keyword') ?: 'vs';
            if (empty($vsKey) || $vsKey === 'vs_keyword') $vsKey = 'vs';
            $vsKeySlug = Str::slug($vsKey);
            $compLocale = !empty($this->locale) ? $this->locale : (getCurrentLocale() ?: app()->getLocale());

            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    if (count($comparisons) >= 4) break 2;
                    $b1 = $topBusinesses[$i];
                    $b2 = $topBusinesses[$j];
                    $b1Name = $b1->translations->first()->name ?? $b1->name ?? '';
                    $b2Name = $b2->translations->first()->name ?? $b2->name ?? '';

                    if (!empty($b1Name) && !empty($b2Name)) {
                        $comparisons[] = [
                            'business_1' => $b1,
                            'business_1_name' => $b1Name,
                            'business_1_rating' => $b1->display_rating,
                            'business_1_show_rating' => $b1->should_show_rating,
                            'business_2' => $b2,
                            'business_2_name' => $b2Name,
                            'business_2_rating' => $b2->display_rating,
                            'business_2_show_rating' => $b2->should_show_rating,
                            'url' => route('product-comparison.seo', [
                                'locale' => $compLocale,
                                'comparison_slug' => $compSlug,
                                'comparison_businesses' => Str::slug($b1Name) . '-' . $vsKeySlug . '-' . Str::slug($b2Name)
                            ])
                        ];
                    }
                }
            }
        }

        return $comparisons;
    }

    public function getExploreSubcategoriesProperty()
    {
        $lang_id = $this->lang_id;
        $country_id = $this->country_id;

        if ($this->category->parent_id === null) {
            $subcats = Category::where('parent_id', $this->category->id)
                ->where('status', 1)
                ->whereHas('translations', function ($q) use ($lang_id) {
                    $q->where('lang_id', $lang_id)->whereNotNull('name')->where('name', '!=', '');
                })
                ->with(['translations' => function ($q) use ($lang_id) {
                    $q->where('lang_id', $lang_id);
                }])
                ->get();
            $title = 'Explore ' . ($this->category->translations->name ?? $this->category->name ?? '') . ' categories';
        } else {
            $parent = $this->category->parent;
            $parentName = $parent ? ($parent->translations->name ?? $parent->name ?? '') : '';
            $subcats = Category::where('parent_id', $this->category->parent_id)
                ->where('id', '!=', $this->category->id)
                ->where('status', 1)
                ->whereHas('translations', function ($q) use ($lang_id) {
                    $q->where('lang_id', $lang_id)->whereNotNull('name')->where('name', '!=', '');
                })
                ->with(['translations' => function ($q) use ($lang_id) {
                    $q->where('lang_id', $lang_id);
                }])
                ->get();
            $title = 'Explore other ' . (!empty($parentName) ? $parentName : ($this->category->translations->name ?? '')) . ' categories';
        }

        if ($subcats->isNotEmpty()) {
            $subcats->load([
                'topRatedImageMedia',
                'targetCategory' => fn($q) => $q->withCount([
                    'businesses' => fn($b) => $b->where('status', 1),
                ]),
                'targetCategory.topRatedImageMedia',
                'targetCategory.translations' => fn($q) => $q->where('lang_id', $lang_id),
            ]);
            $allSubcatIds = $subcats->pluck('id')->toArray();
            $parentId = !empty($this->category->parent_id) ? (int)$this->category->parent_id : (int)$this->category->id;
            $allCatIds = array_unique(array_merge([$parentId], $allSubcatIds));

            $eligibleBusinesses = Business::where(function ($q) use ($allCatIds) {
                    $q->whereIn('category_id', $allCatIds)
                      ->orWhereHas('subCategories', function ($subQ) use ($allCatIds) {
                          $subQ->whereIn('categories.id', $allCatIds);
                      });
                })
                ->frontendVisible($lang_id)
                ->where(function ($query) use ($lang_id) {
                    $query->whereHas('languages', function ($lq) use ($lang_id) {
                        $lq->where('language_id', $lang_id);
                    })->orWhereHas('translations', function ($tq) use ($lang_id) {
                        $tq->where('lang_id', $lang_id);
                    });
                })
                ->where(function ($query) use ($country_id) {
                    $query->where('active_all_countries', 1)
                      ->orWhereHas('countries', function ($cq) use ($country_id) {
                          $cq->where('country_id', $country_id);
                      });
                })
                ->with(['subCategories' => function ($q) {
                    $q->select('categories.id');
                }])
                ->get(['id', 'category_id']);

            $members = [];
            foreach ($eligibleBusinesses as $business) {
                $members[$business->category_id][$business->id] = true;
                foreach ($business->subCategories as $membership) {
                    $members[$membership->id][$business->id] = true;
                }
            }
            foreach ($subcats as $sub) {
                $direct = $members[$sub->parent_id ?? $parentId] ?? [];
                $sub->listings_count = count($direct + ($members[$sub->id] ?? []));
            }
        }

        return [
            'title' => $title,
            'items' => $subcats
        ];
    }

    public function getFaqsProperty()
    {
        if (!$this->category) {
            return [];
        }

        $trans = $this->category->translations;
        if ($trans && !empty($trans->faqs)) {
            $decoded = is_array($trans->faqs) ? $trans->faqs : json_decode($trans->faqs, true);
            if (is_array($decoded) && count($decoded) > 0) {
                return $decoded;
            }
        }

        // Check if category translation has faqs directly in DB for current language
        $langId = $this->lang_id ?: getCurrentLanguageID();
        $dbFaqs = \App\Models\CategoryTranslation::where('category_id', $this->category->id)
            ->where('lang_id', $langId)
            ->value('faqs');

        if (!empty($dbFaqs)) {
            $decoded = is_array($dbFaqs) ? $dbFaqs : json_decode($dbFaqs, true);
            if (is_array($decoded) && count($decoded) > 0) {
                return $decoded;
            }
        }

        return [];
    }

    
    public function loadAvailableFeatures()
    {
        if (!$this->category) return;
        $subCatIds = [];
        if (!empty($this->subCategories)) {
            $subCatIds = is_array($this->subCategories)
                ? array_column($this->subCategories, 'id')
                : (method_exists($this->subCategories, 'pluck') ? $this->subCategories->pluck('id')->toArray() : []);
        }
        $parentCatIds = $this->category->parent_id ? [(int)$this->category->parent_id] : [];
        $catIds = array_values(array_filter(array_unique(array_merge(
            [(int)$this->category->id],
            $parentCatIds,
            array_map('intval', $subCatIds)
        ))));
        sort($catIds);

        $cacheKey = 'cat_avail_feats_v2_' . md5(implode(',', $catIds)) . '_' . $this->lang_id;
        $this->memoizedAvailableFeatures = Cache::remember($cacheKey, 120, function () use ($catIds) {
            // Start at the matching categories instead of checking every feature for membership.
            $linked = DB::table('businesses as b')
                ->join('business_feature as bf', 'bf.business_id', '=', 'b.id')
                ->whereIn('b.category_id', $catIds)
                ->select('bf.feature_id');
            $ids = DB::table('features')->whereIn('category_id', $catIds)->select('id')->union($linked);

            $rows = DB::query()->fromSub($ids, 'available')
                ->join('features as f', 'f.id', '=', 'available.id')
                ->leftJoin('feature_translations as t', function ($join) {
                    $join->on('t.feature_id', '=', 'f.id')->whereIn('t.lang_id', [$this->lang_id, 1]);
                })
                ->orderBy('f.id')->orderBy('t.id')
                ->get(['f.id', 't.lang_id', 't.name']);

            // Preserve ID order for duplicate names, independent of physical table order.
            $features = [];
            foreach ($rows as $row) {
                if (!isset($features[$row->id]) || $row->lang_id == $this->lang_id) {
                    $name = trim((string) $row->name);
                    $features[$row->id] = ['id' => (int) $row->id, 'name' => $name !== '' ? $name : 'Feature'];
                }
            }

            return collect($features)->sortBy(fn($f) => mb_strtolower($f['name']))->values()->all();
        });

        if (!empty($this->feature_slug)) {
            $matched = \App\Models\Feature::findBySlug($this->feature_slug, $this->category->id, $this->lang_id);

            if ($matched) {
                if (!$matched->relationLoaded('translations')) {
                    $matched->load(['translations' => function($q) {
                        $q->orderByRaw('CASE WHEN lang_id = ? THEN 0 ELSE 1 END', [$this->lang_id]);
                    }]);
                }
                $this->locked_feature_id = $matched->id;
                $this->locked_feature_obj = $matched;
                $fTrans = $matched->translations->firstWhere('lang_id', $this->lang_id) ?? $matched->translations->first();
                $this->locked_feature_name = $fTrans?->name ?? $matched->name ?? 'Feature';

                // Strip locked feature from selectedFeatures so URL query string stays clean
                $this->selectedFeatures = array_values(array_filter(
                    $this->selectedFeatures,
                    fn($v) => (int)$v !== (int)$matched->id
                ));
            }
        }
    }

    public function toggleFeature($featureId)
    {
        $idStr = (string)$featureId;
        $idInt = (int)$featureId;

        // If this is the locked feature on a feature page, it cannot be removed
        if ($this->locked_feature_id && $idInt === (int)$this->locked_feature_id) {
            return;
        }

        $current = array_values(array_unique(array_filter(array_map('strval', (array)$this->selectedFeatures))));
        if (in_array($idStr, $current, true)) {
            $this->selectedFeatures = array_values(array_filter($current, fn($v) => (string)$v !== $idStr));
        } else {
            $current[] = $idStr;
            $this->selectedFeatures = array_values(array_unique($current));
        }

        if ($this->locked_feature_id) {
            $lockedId = (string)$this->locked_feature_id;
            $this->selectedFeatures = array_values(array_filter(
                $this->selectedFeatures,
                fn($v) => (string)$v !== $lockedId
            ));
        } else {
            $this->feature_slug = null;
        }
        $this->resetPage();
        $this->dispatch('features-updated', selected: $this->selectedFeatures);
    }

    public function clearAllFeatures()
    {
        $this->selectedFeatures = [];
        if (!$this->locked_feature_id) {
            $this->feature_slug = null;
        }
        $this->resetPage();
        $this->dispatch('features-updated', selected: []);
    }

    public function getAllSearchableBusinessesProperty()
    {
        $lang_id = $this->lang_id;
        $cacheKey = "cat_searchable_v2_{$this->category->id}_{$lang_id}_{$this->country_id}";
        return Cache::remember($cacheKey, 120, function () use ($lang_id) {
            $catIds = [$this->category->id];
            if ($this->category->parent_id === null) {
                $childIds = $this->childIds();
                $catIds = array_merge($catIds, $childIds);
            }

            $businesses = \App\Models\Business::where(function ($q) use ($catIds) {
                    $q->whereIn('category_id', $catIds)
                      ->orWhereHas('subCategories', function ($subQ) use ($catIds) {
                          $subQ->whereIn('categories.id', $catIds);
                      });
                })
                ->frontendVisible($lang_id)
                ->select('id', 'icon_id')->with(['translations' => function ($q) use ($lang_id) {
                    $q->select('business_id', 'lang_id', 'name', 'slug')->where('lang_id', $lang_id);
                }])
                ->get();

            if ($businesses->count() < 2) {
                $businesses = \App\Models\Business::frontendVisible($lang_id)
                    ->select('id', 'icon_id')->with(['translations' => function ($q) use ($lang_id) {
                        $q->select('business_id', 'lang_id', 'name', 'slug')->where('lang_id', $lang_id);
                    }])
                    ->get();
            }

            return $businesses->map(function ($b) use ($lang_id) {
                $trans = $b->translations->firstWhere('lang_id', $lang_id) ?? $b->translations->first();
                $name = trim($trans->name ?? $b->name ?? $b->slug);
                $rawIcon = $b->getRawOriginal('icon_id') ?? $b->icon_id ?? null;
                return [
                    'id' => $b->id,
                    'name' => $name,
                    'slug' => $trans->slug ?? $b->slug,
                    'icon' => !empty($rawIcon) ? asset($rawIcon) : '',
                ];
            })
            ->filter(fn($b) => !empty($b['name']))
            ->values()
            ->toArray();
        });
    }

        public function hasActiveFilters()
    {
        $hasSecondaryFeatures = !empty(array_filter($this->selectedFeatures, function($id) {
            return !empty($id) && (int)$id !== (int)$this->locked_feature_id;
        }));

        return !empty($this->selectedOptions)
            || !empty(trim($this->searchTerm ?? ''))
            || !empty($this->selectedRatings)
            || !empty($this->selectedCriteriaRatings)
            || !empty($this->selectedSubCategories)
            || $hasSecondaryFeatures
            || $this->isPriceFilterActive
            || ($this->minPrice > 0)
            || ($this->maxPrice < $this->maxPriceValue);
    }

    public function render()
    {
        $products = $this->products;
        $isFirstPage = ((int) ($products->currentPage() ?? ($this->page ?? 1))) === 1;

        $topAffiliatedBusinesses = collect();
        $criteriaAverages = [];
        if ($isFirstPage) {
            $topAffiliatedBusinesses = Business::with([
                'category.ratingCriteria', 'proCons', 'usps', 'websites',
                'translations' => fn($q) => $q->orderByRaw('CASE WHEN lang_id = ? THEN 0 ELSE 1 END', [$this->lang_id]),
            ])
                ->withCount([
                    'reviews',
                    'reviews as recommended_count' => fn($q) => $q->where('recommend', 1),
                    'reviews as approved_reviews_count' => fn($q) => $q->whereIn('status', ['published', 'active']),
                ])
                ->withAvg(['reviews as average_rating' => function ($q) {
                    $q->whereIn('status', ['published', 'active']);
                }], 'rating')
                ->where('category_id', $this->category->id)
                ->frontendVisible($this->lang_id)
                ->where('is_affiliate', 1)
                ->where(function ($query) {
                    $query->where('active_all_countries', 1)
                        ->orWhereHas('countries', function ($cq) {
                            $cq->where('country_id', $this->country_id);
                        });
                })
                ->orderByDesc('average_rating')
                ->take(10)
                ->get();

            if ($topAffiliatedBusinesses->isNotEmpty()) {
                $averages = DB::table('reviews as r')
                    ->join('review_ratings as rr', 'rr.review_id', '=', 'r.id')
                    ->whereIn('r.business_id', $topAffiliatedBusinesses->modelKeys())
                    ->groupBy('r.business_id', 'rr.criteria_id')
                    ->selectRaw('r.business_id, rr.criteria_id, AVG(rr.rating) AS mean_rating')->get();
                foreach ($averages as $average) {
                    $criteriaAverages[$average->business_id][$average->criteria_id] = $average->mean_rating;
                }
            }
        }

        if ($this->locked_feature_id && (!$this->locked_feature_obj || !$this->locked_feature_obj->relationLoaded('translations'))) {
            $this->locked_feature_obj = \App\Models\Feature::with(['translations' => function($q) {
                $q->orderByRaw('CASE WHEN lang_id = ? THEN 0 ELSE 1 END', [$this->lang_id]);
            }])->find($this->locked_feature_id);
        }

        $selectedIds = array_flip(array_map('strval', $this->selectedFeatures ?? []));
        $selectedFeatureItems = $selectedIds
            ? array_filter($this->availableFeatures, fn($item) => isset($selectedIds[$item['id']]))
            : [];

        $viewName = (!empty($this->feature_slug) || !empty($this->locked_feature_id)) ? 'livewire.feature-page' : 'livewire.category-page';

        return view($viewName, [
            'category' => $this->category,
            'products' => $products,
            'sortBy' => $this->sortBy,
            'showSortDropdown' => $this->showSortDropdown,
            'lang_id' => $this->lang_id ?: getCurrentLanguageID(),
            'featureContent' => $this->featureContent,
            'lockedFeatureId' => $this->locked_feature_id,
            'lockedFeatureName' => $this->locked_feature_name,
            'lockedFeatureObj' => $this->locked_feature_obj,
            'featureDescription' => $this->featureDescription,
            'textSections' => $isFirstPage ? $this->textSections : collect(),
            'popularComparisons' => $isFirstPage ? $this->popularComparisons : collect(),
            'exploreSubcategories' => $isFirstPage ? $this->exploreSubcategories : ['title' => '', 'items' => collect()],
            'faqs' => $isFirstPage ? $this->faqs : [],
            'topAffiliatedBusinesses' => $topAffiliatedBusinesses,
            'criteriaAverages' => $criteriaAverages,
            'topAffId' => $products->count() ? $this->topAffiliatedBusinessId : null,
            'allSearchableBusinesses' => $isFirstPage ? $this->allSearchableBusinesses : [],
            'isParentCategory' => $this->isParentCategory,
            'subCategories' => $this->subCategories,
            'filters' => $this->filters,
            'availableFeatures' => $this->availableFeatures,
            'selectedFeatureItems' => $selectedFeatureItems,
            'isLivewireUpdate' => request()->hasHeader('X-Livewire'),
        ]);
    }

    public function getAvailableFeaturesProperty()
    {
        if ($this->memoizedAvailableFeatures === null) {
            $this->loadAvailableFeatures();
        }
        return $this->memoizedAvailableFeatures ?? [];
    }
}
