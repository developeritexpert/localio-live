<?php

namespace App\Livewire;

use App\Services\BusinessPaginator;
use App\Models\Business;
use App\Models\Category;
use App\Models\Log;
use App\Models\Product;
use App\Models\TopProductContent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class TopRatedProduct extends Component
{
    use WithPagination;

    public $lang_id;
    public $filters = [];
    public $selectedRatings = [];
    public $selectedOptions = [];
    public $searchTerm = '';
    public $minPrice = 0;
    public $maxPrice = 10000;
    public $dynamicMaxPrice = 10000;
    public $isPriceFilterActive = false;
    public $activeFilters = [];
    public $hasMoreProducts = false;
    public $noMatchingProducts = false;
    public $nextCursor = null;
    public $maxPriceValue = 10000;
    public $perPage = 4;
    public $page = 1;
    public $categorySlug = null;
    public $selectedCategoryId = '';
    public $selectedSubcategoryId = '';
    public $sortBy = 'highest_rated';
    public $showSortDropdown = false;
    protected $memoizedProducts = null;
    // Configure URL parameters - page is now path-based, not query string
    protected $queryString = [
        'selectedOptions' => ['except' => []],
        'searchTerm' => ['except' => ''],
        'selectedRatings' => ['except' => []],
        'selectedCategoryId' => ['except' => ''],
        'selectedSubcategoryId' => ['except' => ''],
        'minPrice' => ['except' => 0],
        'maxPrice' => ['except' => 10000],
        'sortBy' => ['except' => 'highest_rated'],
    ];
    public function mount($initialPage = 1, $category = null)
    {
        $this->page = (int) $initialPage;
        $this->categorySlug = $category;
        $this->lang_id = getCurrentLanguageID();
        if (request()->has('sortBy')) {
            $this->sortBy = request('sortBy');
        }

        // Load filters using all products (cached for 5 minutes per language)
        $this->filters = \Illuminate\Support\Facades\Cache::remember("top_rated_filters_v1_{$this->lang_id}", 300, function () {
            $allProducts = Product::with([
                'filterOptions.filterOption.filter.translations' => fn($q) => $q->where('language_id', $this->lang_id),
                'filterOptions.filterOption.filter.options.translations' => fn($q) => $q->where('language_id', $this->lang_id),
                'filterOptions.filterOption.filter.filterType',
            ])
                ->where('lang_id', $this->lang_id)
                ->whereHas('translations', function ($q) {
                    $q->where('lang_id', $this->lang_id);
                })
                ->get();

            return $this->buildFilters($allProducts);
        });

        // Set initial price range based on database values
        $this->initializePriceRange();

        // Initialize active filters structure
        $this->initializeActiveFilters();

        // Load default filter options
        $this->loadDefaultFilterOptions();

        // Update active filters if there are URL parameters or default options
        if (!empty($this->selectedOptions)) {
            $this->updateActiveFilters();
        }

        // Set the page in the paginator
        if ($this->page > 1) {
            $this->setPage($this->page);
        }
    }

    /**
     * Load default filter options and add them to selectedOptions
     */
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
    public function previousPage()
    {
        if ($this->page > 1) {
            $this->page--;
            $this->setPage($this->page);
            $this->memoizedProducts = null;
            unset($this->products);
            $this->dispatchPaginationUrl();
            $this->dispatch('scroll-to-middle');
        }
    }

    public function nextPage()
    {
        if ($this->hasMoreProducts) {
            $this->page++;
            $this->setPage($this->page);
            $this->memoizedProducts = null;
            unset($this->products);
            $this->dispatchPaginationUrl();
            $this->dispatch('scroll-to-middle');
        }
    }

    public function gotoPage($page)
    {
        $this->page = $page;
        $this->setPage($this->page);
        $this->memoizedProducts = null;
        unset($this->products);
        $this->dispatchPaginationUrl();
        $this->dispatch('scroll-to-middle');
    }

    private function resetPage()
    {
        $this->page = 1;
        $this->setPage(1);
        $this->memoizedProducts = null;
        unset($this->products);
        $this->dispatchPaginationUrl();
    }

    public function dispatchPaginationUrl()
    {
        $this->dispatch('update-pagination-url', url: $this->getCleanUrl($this->page));
    }

    public function getCleanUrl($page)
    {
        $locale = app()->getLocale();

        if ($page > 1) {
            if ($this->categorySlug) {
                $url = '/' . $locale . '/top-rated/' . $this->categorySlug . '/' . $page;
            } else {
                $url = '/' . $locale . '/top-rated/' . $page;
            }
        } else {
            if ($this->categorySlug) {
                $url = '/' . $locale . '/top-rated/' . $this->categorySlug;
            } else {
                $url = '/' . $locale . '/top-rated';
            }
        }

        // Append filter query params
        $queryParams = [];
        if (!empty($this->selectedRatings)) $queryParams['selectedRatings'] = $this->selectedRatings;
        if (!empty($this->selectedOptions)) $queryParams['selectedOptions'] = $this->selectedOptions;
        if (!empty($this->selectedCategoryId)) $queryParams['selectedCategoryId'] = $this->selectedCategoryId;
        if (!empty($this->selectedSubcategoryId)) $queryParams['selectedSubcategoryId'] = $this->selectedSubcategoryId;
        if ($this->searchTerm !== '') $queryParams['searchTerm'] = $this->searchTerm;
        if ($this->minPrice != 0) $queryParams['minPrice'] = $this->minPrice;
        if ($this->maxPrice != $this->maxPriceValue) $queryParams['maxPrice'] = $this->maxPrice;
        if (!empty($this->sortBy) && $this->sortBy !== 'highest_rated') $queryParams['sortBy'] = $this->sortBy;

        return empty($queryParams) ? $url : $url . '?' . http_build_query($queryParams);
    }
    protected function initializeActiveFilters()
    {
        // Initialize activeFilters with filter names (similar to CategoryPage)
        foreach ($this->filters as $filter) {
            $filterName = $filter->translations->first() ? $filter->translations->first()->name : $filter->name;
            $filterType = $filter->filterType ? $filter->filterType->slug : 'checkbox';

            $this->activeFilters[$filter->id] = [
                'name' => $filterName,
                'type' => $filterType,
                'options' => [],
                'display_order' => $filter->display_order ?? 1 // Fallback order if not set
            ];
        }
        // Sort activeFilters by display_order
        uasort($this->activeFilters, function ($a, $b) {
            return ($a['display_order'] ?? 1) <=> ($b['display_order'] ?? 1);
        });
    }

    protected function initializePriceRange()
    {
        // Get min and max prices from database to set slider boundaries (cached 5 min)
        $maxVal = \Illuminate\Support\Facades\Cache::remember('top_rated_max_price_v1', 300, function () {
            $priceStats = \App\Models\ProductPrice::selectRaw('MIN(price) as min_price, MAX(price) as max_price')
                ->first();
            return ($priceStats && $priceStats->max_price) ? max((int)ceil($priceStats->max_price), 100) : 5000;
        });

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
    }

    protected function buildFilters($products)
    {
        $filters = collect();

        foreach ($products as $product) {
            foreach ($product->filterOptions as $productFilterOption) {
                $option = $productFilterOption->filterOption;
                if (!$option || !$option->filter) {
                    continue;
                }

                $filter = $option->filter;

                if (!$filters->has($filter->id)) {
                    $filters->put($filter->id, $filter);
                }
            }
        }

        return $filters->sortBy('display_order')->values();
    }

    public function getTopAffiliatedBusinessIdProperty()
    {
        return Business::frontendVisible($this->lang_id)
            ->where('is_affiliate', 1)
            ->whereHas('languages', function ($query) {
                $query->where('language_id', $this->lang_id);
            })
            ->where(function ($query) {
                $query->where('active_all_countries', 1)
                    ->orWhereHas('countries', function ($countryQuery) {
                        $countryQuery->where('country_id', getCurrentCountry());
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

        // Start with active businesses query
        $query = Business::frontendVisible($this->lang_id)
            ->whereHas('translations', function ($q) {
                $q->where('lang_id', $this->lang_id);
            })->whereHas('languages', function ($query) {
                $query->where('language_id', $this->lang_id);
            })
            ->where(function ($query) {
                $query->where('active_all_countries', 1)
                    ->orWhere(function ($q) {
                        $q->where('active_all_countries', 0)
                            ->whereHas('countries', function ($countryQuery) {
                                $countryQuery->where('country_id', getCurrentCountry());
                            });
                    });
            });

        // Apply category filter if categorySlug is present
        if (!empty($this->categorySlug)) {
            $cat = Category::whereHas('translations', function ($q) {
                $q->where('slug', $this->categorySlug);
            })->first();

            if ($cat) {
                $catIds = array_merge([$cat->id], Category::where('parent_id', $cat->id)->pluck('id')->toArray());
                $query->where(function ($q) use ($catIds) {
                    $q->whereIn('category_id', $catIds)
                      ->orWhereHas('subCategories', function ($sq) use ($catIds) {
                          $sq->whereIn('categories.id', $catIds);
                      });
                });
            }
        }

        // Apply dropdown category / subcategory filter
        if (!empty($this->selectedSubcategoryId)) {
            $subId = (int) $this->selectedSubcategoryId;
            $query->where(function ($q) use ($subId) {
                $q->where('category_id', $subId)
                  ->orWhereHas('subCategories', fn($sq) => $sq->where('categories.id', $subId));
            });
        } elseif (!empty($this->selectedCategoryId)) {
            $catId = (int) $this->selectedCategoryId;
            $selectedCat = collect($this->categoryOptions)->firstWhere('id', $catId);
            $catIds = array_merge([$catId], array_column($selectedCat['subcategories'] ?? [], 'id'));
            $query->where(function ($q) use ($catIds) {
                $q->whereIn('category_id', $catIds)
                  ->orWhereHas('subCategories', fn($sq) => $sq->whereIn('categories.id', $catIds));
            });
        }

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

        $relations = [
            'websites',
            'category:id,parent_id',
            'category.translations' => fn($q) => $q->where('lang_id', $this->lang_id)->select('category_id', 'lang_id', 'name', 'slug'),
            'translations' => fn($q) => $q->where('lang_id', $this->lang_id),
            'products' => fn($q) => $q
                ->with(['prices' => fn($p) => $p->orderBy('price')])
                ->where(function ($query) {
                    $query->where('active_all_countries', 1)
                        ->orWhere(function ($q) {
                            $q->where('active_all_countries', 0)
                                ->whereHas('countries', function ($countryQuery) {
                                    $countryQuery->where('country_id', getCurrentCountry());
                                });
                        });
                }),
            'limitedFeatures.translations' => fn($q) => $q->where('lang_id', $this->lang_id),
            'reviews' => fn($q) => $q->with('translations')
                ->whereHas('translations', fn($q) => $q->where('language_id', $this->lang_id))
                ->whereIn('status', ['published', 'active'])
        ];
        $sortBy = $this->sortBy ?? 'highest_rated';
        $ranking = (clone $query)->select('businesses.id', 'admin_rating', 'is_affiliate', 'affiliate_link');
        $this->addReviewStats($ranking);

        if (!$this->isPriceFilterActive && in_array($sortBy, ['highest_rated', 'most_reviewed'], true)) {
            // Match Business::resolveSortRating, including the ten-review threshold.
            $rating = 'CASE WHEN approved_reviews_count >= 10 THEN ROUND(avg_rating, 1)
                WHEN admin_rating > 0 THEN ROUND(admin_rating, 1) ELSE NULL END';
            $ranking->withExists(['websites as affiliate_site' => fn ($q) => $q->where('is_affiliate', 1)]);
            $ordered = DB::query()->fromSub($ranking, 'ranked')
                ->orderByRaw("CASE WHEN is_affiliate = 1 OR affiliate_site = 1
                    OR (affiliate_link IS NOT NULL AND affiliate_link NOT IN ('', '0')) THEN 1 ELSE 0 END DESC");
            $score = "CASE WHEN ($rating) > 0 THEN ($rating) ELSE -1 END DESC";
            if ($sortBy === 'most_reviewed') {
                $ordered->orderByDesc('approved_reviews_count')->orderByRaw($score);
            } else {
                $ordered->orderByRaw($score)->orderByDesc('approved_reviews_count');
            }
            $paginator = BusinessPaginator::window($ordered->orderBy('id'), (int) $this->page, $this->perPage);
            $ids = $paginator->getCollection();
        } else {
            // Retain PHP comparisons for localized names, recommendations and discounted prices.
            $filtered = $this->rankCandidates($ranking, $sortBy, $relations);
            $paginator = BusinessPaginator::window($filtered, (int) $this->page, $this->perPage);
            $ids = $paginator->pluck('id');
        }

        $this->hasMoreProducts = $paginator->hasMorePages();
        $this->noMatchingProducts = $paginator->isEmpty();
        $this->addReviewStats($query);
        $cards = $query->whereKey($ids->all())->with($relations)->get()->keyBy('id');
        $paginated = $ids->map(fn ($id) => $cards->get($id))->filter()->values();

        // Build keyset cursor from the last visible row for append-only "View more" loading
        if ($this->hasMoreProducts && !$this->isPriceFilterActive && in_array($sortBy, ['highest_rated', 'most_reviewed'], true) && $paginated->isNotEmpty()) {
            $last = $paginated->last();
            $this->nextCursor = self::encodeCursorForBusiness($last, $sortBy);
        } else {
            $this->nextCursor = null;
        }

        return $this->memoizedProducts = $paginator->setCollection($paginated);
    }

    public static function encodeCursorForBusiness(Business $business, string $sortBy): string
    {
        $hasAffSite = $business->relationLoaded('websites')
            ? $business->websites->contains(fn ($w) => (int) ($w->is_affiliate ?? 0) === 1)
            : (bool) ($business->affiliate_site ?? false);
        $affLink = (string) ($business->affiliate_link ?? '');
        $affFlag = ((int) ($business->is_affiliate ?? 0) === 1 || $hasAffSite || ($affLink !== '' && $affLink !== '0')) ? 1 : 0;

        $revCount = (int) ($business->approved_reviews_count ?? 0);
        $avgRaw = $business->avg_rating ?? null;
        $effectiveRating = null;
        if ($revCount >= 10 && $avgRaw !== null) {
            $effectiveRating = round((float) $avgRaw, 1);
        } elseif ((float) ($business->admin_rating ?? 0) > 0) {
            $effectiveRating = round((float) $business->admin_rating, 1);
        }
        $score = ($effectiveRating !== null && $effectiveRating > 0) ? $effectiveRating : -1.0;

        return base64_encode(json_encode([
            's' => $sortBy,
            'a' => $affFlag,
            'r' => $score,
            'c' => $revCount,
            'i' => (int) $business->id,
        ]));
    }

    public static function decodeCursor(?string $cursor, string $expectedSort): ?array
    {
        if (empty($cursor)) {
            return null;
        }
        $decoded = json_decode((string) base64_decode($cursor, true), true);
        if (!is_array($decoded) || ($decoded['s'] ?? null) !== $expectedSort) {
            return null;
        }
        if (!isset($decoded['a'], $decoded['r'], $decoded['c'], $decoded['i'])) {
            return null;
        }

        return [
            'a' => (int) $decoded['a'],
            'r' => (float) $decoded['r'],
            'c' => (int) $decoded['c'],
            'i' => (int) $decoded['i'],
        ];
    }

    public static function loadBusinessesByIds(array $ids, int $langId)
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (empty($ids)) {
            return collect();
        }

        $query = Business::query()
            ->whereKey($ids)
            ->with([
                'websites',
                'category:id,parent_id',
                'category.translations' => fn ($q) => $q->where('lang_id', $langId)->select('category_id', 'lang_id', 'name', 'slug'),
                'translations' => fn ($q) => $q->where('lang_id', $langId),
            ])
            ->withCount(['reviews as approved_reviews_count' => fn ($q) => $q->whereIn('status', ['published', 'active'])])
            ->withAvg(['reviews as avg_rating' => fn ($q) => $q->whereIn('status', ['published', 'active'])], 'rating');

        $cards = $query->get()->keyBy('id');
        return collect($ids)->map(fn ($id) => $cards->get($id))->filter()->values();
    }

    public static function fetchChunk(array $params): array
    {
        $langId = (int) ($params['lang_id'] ?? getCurrentLanguageID());
        $perPage = max(1, min(12, (int) ($params['per_page'] ?? 4)));
        $page = max(1, (int) ($params['page'] ?? 1));
        $sortBy = (string) ($params['sort_by'] ?? 'highest_rated');
        $isPriceFilterActive = !empty($params['is_price_filter_active']);
        $excludeIds = array_values(array_unique(array_filter(array_map('intval', $params['exclude_ids'] ?? []))));
        $countryId = getCurrentCountry();

        $query = Business::frontendVisible($langId)
            ->whereHas('translations', fn ($q) => $q->where('lang_id', $langId))
            ->whereHas('languages', fn ($q) => $q->where('language_id', $langId))
            ->where(function ($q) use ($countryId) {
                $q->where('active_all_countries', 1)
                  ->orWhere(function ($sq) use ($countryId) {
                      $sq->where('active_all_countries', 0)
                         ->whereHas('countries', fn ($cq) => $cq->where('country_id', $countryId));
                  });
            });

        if (!empty($params['category_slug'])) {
            $slug = (string) $params['category_slug'];
            $cat = Category::whereHas('translations', fn ($q) => $q->where('slug', $slug))->first();
            if ($cat) {
                $catIds = array_merge([$cat->id], Category::where('parent_id', $cat->id)->pluck('id')->all());
                $query->where(function ($q) use ($catIds) {
                    $q->whereIn('category_id', $catIds)
                      ->orWhereHas('subCategories', fn ($sq) => $sq->whereIn('categories.id', $catIds));
                });
            }
        }

        if (!empty($params['selected_subcategory_id'])) {
            $subId = (int) $params['selected_subcategory_id'];
            $query->where(function ($q) use ($subId) {
                $q->where('category_id', $subId)
                  ->orWhereHas('subCategories', fn ($sq) => $sq->where('categories.id', $subId));
            });
        } elseif (!empty($params['selected_category_id'])) {
            $catId = (int) $params['selected_category_id'];
            $catIds = array_merge([$catId], Category::where('parent_id', $catId)->pluck('id')->all());
            $query->where(function ($q) use ($catIds) {
                $q->whereIn('category_id', $catIds)
                  ->orWhereHas('subCategories', fn ($sq) => $sq->whereIn('categories.id', $catIds));
            });
        }

        if (!empty($params['search_term'])) {
            $term = (string) $params['search_term'];
            $query->whereHas('translations', fn ($q) => $q->where('lang_id', $langId)->where('name', 'like', '%' . $term . '%'));
        }

        if (!empty($params['selected_ratings'])) {
            Business::applyDisplayRatingFilter($query, (float) min($params['selected_ratings']));
        }

        if (!empty($excludeIds)) {
            $query->whereNotIn('businesses.id', $excludeIds);
        }

        // Fast keyset cursor path for highest_rated / most_reviewed without price filter
        if (!$isPriceFilterActive && in_array($sortBy, ['highest_rated', 'most_reviewed'], true)) {
            $ranking = (clone $query)
                ->select('businesses.id', 'admin_rating', 'is_affiliate', 'affiliate_link')
                ->withCount(['reviews as approved_reviews_count' => fn ($q) => $q->whereIn('status', ['published', 'active'])])
                ->withAvg(['reviews as avg_rating' => fn ($q) => $q->whereIn('status', ['published', 'active'])], 'rating')
                ->withExists(['websites as affiliate_site' => fn ($q) => $q->where('is_affiliate', 1)]);

            $affExpr = "CASE WHEN is_affiliate = 1 OR affiliate_site = 1 OR (affiliate_link IS NOT NULL AND affiliate_link NOT IN ('', '0')) THEN 1 ELSE 0 END";
            $ratingCase = 'CASE WHEN approved_reviews_count >= 10 THEN ROUND(avg_rating, 1) WHEN admin_rating > 0 THEN ROUND(admin_rating, 1) ELSE NULL END';
            $scoreExpr = "CASE WHEN ($ratingCase) > 0 THEN ($ratingCase) ELSE -1 END";

            $outer = DB::query()->fromSub($ranking, 'ranked')
                ->selectRaw("id, $affExpr AS aff_flag, $scoreExpr AS score_val, approved_reviews_count");

            $cursorData = self::decodeCursor($params['cursor'] ?? null, $sortBy);
            if ($cursorData !== null) {
                $a = $cursorData['a'];
                $r = $cursorData['r'];
                $c = $cursorData['c'];
                $i = $cursorData['i'];

                if ($sortBy === 'most_reviewed') {
                    $outer->whereRaw(
                        "(($affExpr) < ? OR (($affExpr) = ? AND approved_reviews_count < ?) OR (($affExpr) = ? AND approved_reviews_count = ? AND ($scoreExpr) < ?) OR (($affExpr) = ? AND approved_reviews_count = ? AND ($scoreExpr) = ? AND id > ?))",
                        [$a, $a, $c, $a, $c, $r, $a, $c, $r, $i]
                    );
                } else {
                    $outer->whereRaw(
                        "(($affExpr) < ? OR (($affExpr) = ? AND ($scoreExpr) < ?) OR (($affExpr) = ? AND ($scoreExpr) = ? AND approved_reviews_count < ?) OR (($affExpr) = ? AND ($scoreExpr) = ? AND approved_reviews_count = ? AND id > ?))",
                        [$a, $a, $r, $a, $r, $c, $a, $r, $c, $i]
                    );
                }
            } else {
                $outer->offset(($page - 1) * $perPage);
            }

            if ($sortBy === 'most_reviewed') {
                $outer->orderByRaw("$affExpr DESC")->orderByDesc('approved_reviews_count')->orderByRaw("$scoreExpr DESC")->orderBy('id');
            } else {
                $outer->orderByRaw("$affExpr DESC")->orderByRaw("$scoreExpr DESC")->orderByDesc('approved_reviews_count')->orderBy('id');
            }

            // Fetch +1 sentinel row (no COUNT(*) query!)
            $rows = $outer->limit($perPage + 1)->get();
            $hasMore = $rows->count() > $perPage;
            $slice = $rows->take($perPage);
            $ids = $slice->pluck('id')->map(fn ($id) => (int) $id)->all();
            $items = self::loadBusinessesByIds($ids, $langId);

            $nextCursor = null;
            if ($hasMore && $slice->isNotEmpty()) {
                $lastRow = $slice->last();
                $nextCursor = base64_encode(json_encode([
                    's' => $sortBy,
                    'a' => (int) $lastRow->aff_flag,
                    'r' => (float) $lastRow->score_val,
                    'c' => (int) $lastRow->approved_reviews_count,
                    'i' => (int) $lastRow->id,
                ]));
            }

            return [
                'items' => $items,
                'has_more' => $hasMore,
                'next_cursor' => $nextCursor,
            ];
        }

        // Fallback for non-keyset sorts (name, recommendation, price) with +1 sentinel check
        $idsQuery = (clone $query)->select('businesses.id')->orderByDesc('is_affiliate')->orderBy('businesses.id');
        if (!empty($params['sort_by']) && $sortBy === 'name_a_z') {
            $idsQuery = (clone $query)
                ->join('business_translations as bt_sort', fn ($j) => $j->on('bt_sort.business_id', '=', 'businesses.id')->where('bt_sort.lang_id', $langId))
                ->select('businesses.id')
                ->orderBy('bt_sort.name');
        } elseif (!empty($params['sort_by']) && $sortBy === 'name_z_a') {
            $idsQuery = (clone $query)
                ->join('business_translations as bt_sort', fn ($j) => $j->on('bt_sort.business_id', '=', 'businesses.id')->where('bt_sort.lang_id', $langId))
                ->select('businesses.id')
                ->orderByDesc('bt_sort.name');
        }

        $rows = $idsQuery->limit($perPage + 1)->get();
        $hasMore = $rows->count() > $perPage;
        $ids = $rows->take($perPage)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return [
            'items' => self::loadBusinessesByIds($ids, $langId),
            'has_more' => $hasMore,
            'next_cursor' => null,
        ];
    }

    private function addReviewStats($query): void
    {
        $query
            ->withCount(['reviews as approved_reviews_count' => function ($q) {
                $q->whereIn('status', ['published', 'active']);
            }])
            ->withAvg(['reviews as avg_rating' => function ($q) {
                $q->whereIn('status', ['published', 'active']);
            }], 'rating');
    }

    private function rankCandidates($query, $sortBy, array $relations)
    {
        $needsPrice = in_array($sortBy, ['price_low_high', 'price_high_low'], true);
        $needsName = in_array($sortBy, ['name_a_z', 'name_z_a'], true);
        $businesses = $query->with(['websites:business_id,is_affiliate'])
            ->when($needsPrice || $this->isPriceFilterActive, fn ($q) => $q->with(['products' => $relations['products']]))
            ->when($needsName, fn ($q) => $q->with(['translations' => fn ($t) =>
                $t->where('lang_id', $this->lang_id)->select('business_id', 'name')]))
            ->when($sortBy === 'most_recommended', fn ($q) => $q->with(['reviews' => fn ($r) =>
                $r->select('business_id', 'recommend', 'status')
                    ->whereHas('translations', fn ($t) => $t->where('language_id', $this->lang_id))
                    ->whereIn('status', ['published', 'active'])]))
            ->orderByDesc('is_affiliate')->orderBy('id')->get();

        // Filter businesses by price range
        if (!$this->isPriceFilterActive) {
            $filtered = $businesses;
        } else {
            $filtered = $businesses->filter(function ($business) {
                if (!$business->is_affiliate) {
                    return false;
                }

                if (!$business->products || $business->products->isEmpty()) {
                    return false;
                }

                $validPrices = $business->products->flatMap(function ($product) {
                    return $product->prices;
                })->map(function ($price) {
                    $now = now();
                    if ($price->discount_price && $price->discount_expiration_date && $now->lte($price->discount_expiration_date)) {
                        return $price->discount_price;
                    } elseif ($price->renewal_price) {
                        return $price->renewal_price;
                    } else {
                        return $price->price;
                    }
                })->filter(fn($p) => !is_null($p));

                if ($validPrices->isEmpty()) return false;

                $min = $validPrices->min();
                return $min >= $this->minPrice && $min <= $this->maxPrice;
            });
        }

        $getStartingPrice = function ($business) {
            if (!$business->products || $business->products->isEmpty()) {
                return null;
            }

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


        // Compute sort metrics using effective display_rating (10-review / admin_rating rule) for all sort modes
        foreach ($filtered as $business) {
            $activeReviews = $sortBy === 'most_recommended' ? $business->reviews : collect();
            $reviewCount = (int) $business->approved_reviews_count;
            $avgRating = $business->resolveSortRating();
            $loadedCount = $activeReviews->count();
            $recRate = 0.0;
            if ($loadedCount > 0) {
                $recCount = $activeReviews->where('recommend', 1)->count();
                $recRate = (float)(($recCount / $loadedCount) * 100);
            }
            $name = $needsName ? mb_strtolower(trim($business->translations->first()?->name ?? '')) : '';
            $price = $needsPrice ? $getStartingPrice($business) : null;

            $business->sort_metric = [
                'id'           => (int) $business->id,
                'is_affiliate' => (int)($business->is_affiliate ?? 0),
                'name'         => $name,
                'avg_rating'   => $avgRating,
                'review_count' => $reviewCount,
                'rec_rate'     => $recRate,
                'price'        => $price,
            ];
        }

        $filtered = $filtered->sort(function ($a, $b) use ($sortBy) {
            $mA = $a->sort_metric;
            $mB = $b->sort_metric;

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

        return $filtered;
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

    // Livewire lifecycle hooks for updates
    public function updatedSearchTerm()
    {
        $this->resetPage();
    }

    public function updatedSelectedOptions()
    {
        $this->updateActiveFilters();
        $this->resetPage();
    }

    public function updatedSelectedRatings()
    {
        $this->resetPage();
    }

    public function updatedSelectedCategoryId()
    {
        $this->selectedSubcategoryId = '';
        $this->resetPage();
    }

    public function updatedSelectedSubcategoryId()
    {
        $this->resetPage();
    }

    public function setRatingFilter($rating)
    {
        $rating = trim((string) $rating);
        $this->selectedRatings = $rating === '' ? [] : [(string) (int) $rating];
        $this->resetPage();
    }

    public function updatedMinPrice()
    {
        if ($this->minPrice > $this->maxPrice) {
            $this->minPrice = $this->maxPrice;
        }
        $this->updatePriceFilterState();
        $this->resetPage();
    }

    public function updatedMaxPrice()
    {
        if ($this->maxPrice < $this->minPrice) {
            $this->maxPrice = $this->minPrice;
        }
        $this->updatePriceFilterState();
        $this->resetPage();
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
                // For radio buttons, unselect other options from the same filter
                $this->selectedOptions = array_filter($this->selectedOptions, function ($id) use ($filterId) {
                    $filter = $this->filters->firstWhere('id', $filterId);
                    if (!$filter) return true;

                    foreach ($filter->options as $option) {
                        if ($option->id == $id) {
                            return false; // Remove if this option belongs to the same filter
                        }
                    }
                    return true;
                });
                // Add the selected option
                $this->selectedOptions[] = $optionId;
                break;

            case 'dropdown':
                // First, remove any existing selection for this filter
                // Remove existing selections for this filter only
                $this->selectedOptions = array_filter($this->selectedOptions, function ($id) use ($filterId) {
                    $filter = $this->filters->firstWhere('id', $filterId);
                    if (!$filter) return true;

                    foreach ($filter->options as $option) {
                        if ($option->id == $id) {
                            return false; // Remove if this option belongs to the same filter
                        }
                    }
                    return true;
                });
                // Then add the new selection
                $this->selectedOptions[$filterId] = $optionId;
                break;

            case 'toggle':
                // Toggle works like checkbox
            case 'color':
                // Color selection works like checkbox too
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
    }

    public function hasActiveFilters()
    {
        return !empty($this->selectedOptions)
            || !empty(trim($this->searchTerm ?? ''))
            || !empty($this->selectedRatings)
            || $this->isPriceFilterActive
            || ($this->minPrice > 0)
            || ($this->maxPrice < $this->maxPriceValue);
    }

    public function removeFilter($optionId)
    {
        $this->selectedOptions = array_diff($this->selectedOptions, [$optionId]);
        $this->updateActiveFilters();
        $this->resetPage();
    }

    public function setSortBy($sort)
    {
        $this->sortBy = $sort;
        $this->showSortDropdown = false;
        $this->resetPage();
    }

    public function toggleSortDropdown()
    {
        $this->showSortDropdown = !$this->showSortDropdown;
    }

    public function updatedSortBy()
    {
        $this->resetPage();
    }

    public function clearFilters()
    {
        $this->selectedOptions = [];
        $this->searchTerm = '';
        $this->selectedRatings = [];
        $this->selectedCategoryId = '';
        $this->selectedSubcategoryId = '';
        $this->isPriceFilterActive = false;
        $this->sortBy = 'highest_rated';
        $this->initializePriceRange();

        // Reset active filters
        foreach ($this->activeFilters as $filterId => $data) {
            $this->activeFilters[$filterId]['options'] = [];
        }

        // Re-load default filter options
        $this->loadDefaultFilterOptions();

        // Update active filters with defaults
        $this->updateActiveFilters();

        $this->resetPage();
        return redirect()->route('top-rated-product', [
            'locale' => getCurrentLocale(), // or app()->getLocale()
        ]);
        
    }
    public function getCategoryOptionsProperty()
    {
        $lang_id = $this->lang_id ?: getCurrentLanguageID();

        return \Illuminate\Support\Facades\Cache::remember("top_rated_cat_opts_v1_{$lang_id}", 300, function () use ($lang_id) {
            $cats = Category::onlyParents()
                ->where('status', 1)
                ->whereHas('translations', function ($q) use ($lang_id) {
                    $q->where('lang_id', $lang_id)->whereNotNull('name')->where('name', '!=', '');
                })
                ->select('id', 'parent_id')
                ->with([
                    'categoryTranslations' => fn($q) => $q->where('lang_id', $lang_id)->select('category_id', 'lang_id', 'name', 'slug'),
                    'subCategories' => fn($q) => $q->where('status', 1)
                        ->whereHas('translations', fn($tq) => $tq->where('lang_id', $lang_id)->whereNotNull('name')->where('name', '!=', ''))
                        ->select('id', 'parent_id')
                        ->with([
                            'categoryTranslations' => fn($tq) => $tq->where('lang_id', $lang_id)->select('category_id', 'lang_id', 'name', 'slug'),
                        ]),
                ])
                ->get();

            return $cats->map(function ($cat) use ($lang_id) {
                $t = $cat->categoryTranslations->firstWhere('lang_id', $lang_id) ?? $cat->categoryTranslations->first();
                $subs = $cat->subCategories->map(function ($sub) use ($lang_id) {
                    $st = $sub->categoryTranslations->firstWhere('lang_id', $lang_id) ?? $sub->categoryTranslations->first();
                    return [
                        'id' => (int) $sub->id,
                        'name' => $st->name ?? '',
                        'slug' => $st->slug ?? '',
                    ];
                })->filter(fn($s) => $s['name'] !== '')->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

                return [
                    'id' => (int) $cat->id,
                    'name' => $t->name ?? '',
                    'slug' => $t->slug ?? '',
                    'subcategories' => $subs,
                ];
            })->filter(fn($c) => $c['name'] !== '')->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
        });
    }

    public function getExploreCategoriesProperty()
    {
        $lang_id = $this->lang_id ?: getCurrentLanguageID();
        $country_id = getCurrentCountry();

        return \Illuminate\Support\Facades\Cache::remember("top_rated_explore_cats_v3_{$lang_id}_{$country_id}", 300, function () use ($lang_id, $country_id) {
            // 1. Fetch configured top-rated categories from TopProductContent for this language (or fallback to lang_id=1)
            $configContent = \App\Models\TopProductContent::where('meta_key', 'top_rated_categories')
                ->where('lang_id', $lang_id)
                ->first();
            if (!$configContent && $lang_id != 1) {
                $configContent = \App\Models\TopProductContent::where('meta_key', 'top_rated_categories')
                    ->where('lang_id', 1)
                    ->first();
            }

            $configCategories = $configContent && !empty($configContent->meta_value)
                ? json_decode($configContent->meta_value, true)
                : null;

            if (!empty($configCategories) && is_array($configCategories)) {
                $categoryIds = array_filter(array_column($configCategories, 'category_id'));
                $fetchedCats = Category::whereIn('id', $categoryIds)
                    ->where('status', 1)
                    ->select('id', 'parent_id', 'category_icon')
                    ->with([
                        'iconMedia:id,dir_path,file_name',
                        'translations' => function ($q) use ($lang_id) {
                            $q->where('lang_id', $lang_id);
                        }
                    ])
                    ->get()
                    ->keyBy('id');

                $categories = collect();
                foreach ($configCategories as $item) {
                    $cId = $item['category_id'] ?? null;
                    if ($cId && isset($fetchedCats[$cId])) {
                        $cat = clone $fetchedCats[$cId];
                        $cat->custom_top_rated_description = $item['description'] ?? '';
                        $cat->top_businesses = $this->selectTopBusinessesForCategory($cat, $lang_id, $country_id);
                        $categories->push($cat);
                    }
                }
                if ($categories->isNotEmpty()) {
                    return $categories;
                }
            }

            $categories = Category::onlyParents()
                ->where('status', 1)
                ->where(function ($q) {
                    $q->has('subCategories')->orWhereHas('businesses');
                })
                ->whereHas('translations', function ($q) use ($lang_id) {
                    $q->where('lang_id', $lang_id)->whereNotNull('name')->where('name', '!=', '');
                })
                ->select('id', 'parent_id', 'category_icon')
                ->withCount('businesses')
                ->orderByDesc('businesses_count')
                ->with([
                    'iconMedia:id,dir_path,file_name',
                    'translations' => function ($q) use ($lang_id) {
                        $q->where('lang_id', $lang_id);
                    }
                ])
                ->take(6)
                ->get();

            foreach ($categories as $cat) {
                $cat->top_businesses = $this->selectTopBusinessesForCategory($cat, $lang_id, $country_id);
            }

            return $categories;
        });
    }

    protected function selectTopBusinessesForCategory($category, $lang_id, $country_id)
    {
        $subcategories = Category::where('parent_id', $category->id)
            ->where('status', 1)
            ->get();

        $subcatIds = $subcategories->pluck('id')->toArray();
        $allCatIds = array_merge([$category->id], $subcatIds);

        $businesses = Business::where(function ($q) use ($allCatIds) {
                $q->whereIn('category_id', $allCatIds)
                  ->orWhereHas('subCategories', function ($subQ) use ($allCatIds) {
                      $subQ->whereIn('categories.id', $allCatIds);
                  });
            })
            ->frontendVisible($lang_id)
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
            ->select('id', 'category_id', 'icon_id', 'admin_rating', 'is_affiliate', 'affiliate_link')
            ->with([
                'websites:business_id,is_affiliate',
                'subCategories' => function ($q) {
                    $q->select('categories.id');
                }
            ])
            ->withCount(['reviews as active_reviews_count' => function ($q) {
                $q->whereIn('status', ['published', 'active']);
            }])
            ->withAvg(['reviews as average_rating' => function ($q) {
                $q->whereIn('status', ['published', 'active']);
            }], 'rating')
            ->get();

        // 10-review rule for top rated sorting
        foreach ($businesses as $b) {
            $b->average_rating = $b->display_rating ?? 0.0;
        }

        $sortComparator = function ($a, $b) {
            if ($a->average_rating != $b->average_rating) {
                return $b->average_rating <=> $a->average_rating;
            }
            if ($a->active_reviews_count != $b->active_reviews_count) {
                return $b->active_reviews_count <=> $a->active_reviews_count;
            }
            return $a->id <=> $b->id;
        };

        $buckets = [];
        if ($subcategories->isNotEmpty()) {
            foreach ($subcategories as $sub) {
                $subId = $sub->id;
                $bizInSub = $businesses->filter(function ($b) use ($subId) {
                    return $b->category_id == $subId || $b->subCategories->contains('id', $subId);
                });

                $aff = $bizInSub->filter(fn($b) => (int)$b->is_affiliate === 1)->sort($sortComparator)->values();
                $nonAff = $bizInSub->filter(fn($b) => (int)$b->is_affiliate !== 1)->sort($sortComparator)->values();

                $buckets[] = [
                    'id' => $subId,
                    'affiliated' => $aff,
                    'non_affiliated' => $nonAff,
                ];
            }

            $bizInParentOnly = $businesses->filter(function ($b) use ($category, $subcatIds) {
                $inSub = false;
                foreach ($subcatIds as $sId) {
                    if ($b->category_id == $sId || $b->subCategories->contains('id', $sId)) {
                        $inSub = true;
                        break;
                    }
                }
                return !$inSub && ($b->category_id == $category->id || $b->subCategories->contains('id', $category->id));
            });

            if ($bizInParentOnly->isNotEmpty()) {
                $aff = $bizInParentOnly->filter(fn($b) => (int)$b->is_affiliate === 1)->sort($sortComparator)->values();
                $nonAff = $bizInParentOnly->filter(fn($b) => (int)$b->is_affiliate !== 1)->sort($sortComparator)->values();
                $buckets[] = [
                    'id' => $category->id,
                    'affiliated' => $aff,
                    'non_affiliated' => $nonAff,
                ];
            }
        } else {
            $aff = $businesses->filter(fn($b) => (int)$b->is_affiliate === 1)->sort($sortComparator)->values();
            $nonAff = $businesses->filter(fn($b) => (int)$b->is_affiliate !== 1)->sort($sortComparator)->values();
            $buckets[] = [
                'id' => $category->id,
                'affiliated' => $aff,
                'non_affiliated' => $nonAff,
            ];
        }

        $selectedById = [];
        $maxAffRanks = 0;
        foreach ($buckets as $b) {
            $maxAffRanks = max($maxAffRanks, count($b['affiliated']));
        }

        for ($rank = 0; $rank < $maxAffRanks; $rank++) {
            if (count($selectedById) >= 6) {
                break;
            }
            foreach ($buckets as $b) {
                if (isset($b['affiliated'][$rank])) {
                    $biz = $b['affiliated'][$rank];
                    if (!isset($selectedById[$biz->id])) {
                        $selectedById[$biz->id] = $biz;
                    }
                }
            }
        }

        if (count($selectedById) < 6) {
            $maxNonAffRanks = 0;
            foreach ($buckets as $b) {
                $maxNonAffRanks = max($maxNonAffRanks, count($b['non_affiliated']));
            }

            for ($rank = 0; $rank < $maxNonAffRanks; $rank++) {
                if (count($selectedById) >= 6) {
                    break;
                }
                foreach ($buckets as $b) {
                    if (isset($b['non_affiliated'][$rank])) {
                        $biz = $b['non_affiliated'][$rank];
                        if (!isset($selectedById[$biz->id])) {
                            $selectedById[$biz->id] = $biz;
                        }
                    }
                }
            }
        }

        $selectedList = array_values($selectedById);

        $affSelected = collect($selectedList)
            ->filter(fn($b) => (int)$b->is_affiliate === 1)
            ->sort($sortComparator)
            ->values();

        $nonAffSelected = collect($selectedList)
            ->filter(fn($b) => (int)$b->is_affiliate !== 1)
            ->sort($sortComparator)
            ->values();

        $selected = $affSelected->concat($nonAffSelected)->take(6);
        $businesses->only($selected->pluck('id')->all())->load([
            'translations' => fn ($q) => $q->where('lang_id', $lang_id)->select('business_id', 'name', 'slug'),
        ]);
        return $selected;
    }

    public function getTextSectionsProperty()
    {
        $lang_id = $this->lang_id ?: getCurrentLanguageID();
        return \App\Services\PublicDataCache::editorial("top_rated_text_sections_v1_{$lang_id}", 300, function () use ($lang_id) {
            $content = \App\Models\TopProductContent::where('meta_key', 'top_rated_text_sections')
                ->where('lang_id', $lang_id)
                ->first();

            if ($content && !empty($content->meta_value)) {
                $decoded = json_decode($content->meta_value, true);
                if (is_array($decoded) && count($decoded) > 0) {
                    return $decoded;
                }
            }

            return [
                [
                    'h2_title' => 'How Localio ratings work',
                    'h2_text' => '',
                    'sub_sections' => [
                        [
                            'h3_title' => 'Why are these listings considered top rated?',
                            'h3_text' => 'Listings featured on this page represent the highest-rated solutions in their respective categories based on aggregated scores from authentic user reviews, overall satisfaction, and consistency over time.'
                        ],
                        [
                            'h3_title' => 'How Localio ratings work',
                            'h3_text' => 'Rankings on this page are based on ratings submitted by members of the Localio community. The order may also take factors such as the number of ratings into account, so a listing with a very small number of ratings does not automatically rank above one supported by substantially more community feedback.'
                        ]
                    ]
                ],
                [
                    'h2_title' => 'What you can discover on Localio',
                    'h2_text' => "Localio brings community ratings and user reviews together across a broad range of categories. Explore everything from software and online services to local businesses, financial services, travel and much more.\n\nStart with the categories that interest you, compare what other community members have experienced and explore the listings that stand out.",
                    'sub_sections' => []
                ]
            ];
        });
    }

    public function getFaqsProperty()
    {
        $lang_id = $this->lang_id ?: getCurrentLanguageID();
        return \App\Services\PublicDataCache::editorial("top_rated_faqs_v2_{$lang_id}", 300, function () use ($lang_id) {
            $content = \App\Models\TopProductContent::where('meta_key', 'top_rated_faqs')
                ->where('lang_id', $lang_id)
                ->first();

            if ($content && !empty($content->meta_value)) {
                $decoded = json_decode($content->meta_value, true);
                if (is_array($decoded) && count($decoded) > 0) {
                    return $decoded;
                }
            }

            return array_map(static fn ($item) => $item + ['_fallback' => true], \App\Services\FaqRatings::LISTING);
        });
    }

    public function getTopProductContentsProperty()
    {
        $lang_id = $this->lang_id ?: getCurrentLanguageID();
        return \App\Services\PublicDataCache::editorial("top_product_contents_v1_{$lang_id}", 300, function () use ($lang_id) {
            return \App\Models\TopProductContent::where('lang_id', $lang_id)
                ->pluck('meta_value', 'meta_key')
                ->toArray();
        });
    }

    public function render()
    {
        $products = $this->products;
        $isFirstPage = ((int) ($products->currentPage() ?? ($this->page ?? 1))) === 1;

        return view('livewire.top-rated-product', [
            'products' => $products,
            'hasMoreProducts' => $this->hasMoreProducts,
            'nextCursor' => $this->nextCursor,
            'filters' => $this->filters,
            'categoryOptions' => $this->categoryOptions,
            'sortBy' => $this->sortBy,
            'showSortDropdown' => $this->showSortDropdown,
            'lang_id' => getCurrentLanguageID(),
            'exploreCategories' => $isFirstPage ? $this->exploreCategories : collect(),
            'textSections' => $isFirstPage ? $this->textSections : collect(),
            'faqs' => $isFirstPage ? $this->faqs : [],
            'topProductContents' => $this->topProductContents,
        ]);
    }
}
