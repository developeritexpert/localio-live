<?php

namespace App\Livewire;

use App\Services\BusinessPaginator;
use App\Models\Business;
use App\Models\Category;
use App\Models\Log;
use App\Models\Product;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class BusinessAlternatives extends Component
{
    use WithPagination;

    public $businessId;
    public $business;
    public $businessName;
    public $subCategoryIds = [];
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
    public $maxPriceValue = 10000;
    public $perPage = 4;
    public $page = 1;
    public $categorySlug = null;

    protected $queryString = [
        'selectedOptions' => ['except' => []],
        'searchTerm' => ['except' => ''],
        'selectedRatings' => ['except' => []],
        'minPrice' => ['except' => 0],
        'maxPrice' => ['except' => 10000],
    ];

    public function mount($businessId, $initialPage = null)
    {
        $this->businessId = $businessId;
        $routePage = request()->route('page');
        $resolvedPage = $initialPage !== null ? (int) $initialPage : (is_numeric($routePage) ? (int) $routePage : 1);
        $this->page = max(1, $resolvedPage);
        $this->lang_id = getCurrentLanguageID();

        $this->business = Business::with([
            'translations' => fn($q) => $q->where('lang_id', $this->lang_id),
            'category.children',
            'category.parent.ratingCriteria',
            'category.ratingCriteria',
            'subCategories.ratingCriteria',
            'products.categories'
        ])->findOrFail($businessId);

        $this->businessName = $this->business->translations->first()?->name ?? 'Business';

        // Get all related category IDs (parent, children, subcategories, product categories)
        $categoryIds = [$this->business->category_id];
        if ($this->business->category) {
            if ($this->business->category->parent_id === null) {
                $childCatIds = Category::where('parent_id', $this->business->category_id)->pluck('id')->toArray();
                $categoryIds = array_merge($categoryIds, $childCatIds);
            } else {
                $categoryIds[] = $this->business->category->parent_id;
            }
        }
        $subCatIds = $this->business->subCategories ? $this->business->subCategories->pluck('id')->toArray() : [];
        $productCategoryIds = $this->business->products
            ->flatMap(fn($product) => $product->categories->pluck('id'))
            ->toArray();
        $allCategoryIds = array_values(array_unique(array_filter(array_merge($categoryIds, $subCatIds, $productCategoryIds))));

        $this->subCategoryIds = $allCategoryIds;

        $allProducts = Product::with([
            'filterOptions.filterOption.filter.translations' => fn($q) => $q->where('language_id', $this->lang_id),
            'filterOptions.filterOption.translations' => fn($q) => $q->where('language_id', $this->lang_id),
            'filterOptions.filterOption.filter.filterType',
        ])
            ->where('lang_id', $this->lang_id)
            ->whereHas('businesses', function($bq) {
                $bq->where('is_affiliate', 1);
            })
            ->whereHas('translations', function ($q) {
                $q->where('lang_id', $this->lang_id);
            })
            ->whereHas('categories', function($cq) {
                $cq->whereIn('categories.id', $this->subCategoryIds);
            })
            ->get();

        $this->filters = $this->buildFilters($allProducts);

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

        // Dispatch price range event only once during mount
        $this->dispatch('set-price-range', [
            'maxPrice' => $this->maxPriceValue
        ]);
    }

    protected function buildFilters($products)
    {
        $filters = collect();

        foreach ($products as $product) {
            foreach ($product->filterOptions as $prodOption) {
                if ($prodOption->filterOption && $prodOption->filterOption->filter) {
                    $filter = $prodOption->filterOption->filter;

                    if (!$filters->has($filter->id)) {
                        $filter->options = collect();
                        $filters->put($filter->id, $filter);
                    }

                    $option = $prodOption->filterOption;
                    $existingFilter = $filters->get($filter->id);

                    if (!$existingFilter->options->has($option->id)) {
                        $existingFilter->options->put($option->id, $option);
                    }
                }
            }
        }

        return $filters->values();
    }

    protected function initializePriceRange()
    {
        $lang_id = $this->lang_id;
        $maxPrice = Product::whereHas('categories', function($cq) {
                $cq->whereIn('categories.id', $this->subCategoryIds);
            })
            ->whereHas('businesses', function($bq) {
                $bq->where('is_affiliate', 1);
            })
            ->where('lang_id', $lang_id)
            ->whereHas('prices')
            ->with('prices')
            ->get()
            ->flatMap(function ($product) {
                return $product->prices->map(function ($price) {
                    return $price->price;
                });
            })
            ->max();

        if ($maxPrice) {
            $this->maxPriceValue = (int) ceil($maxPrice);
            $this->maxPrice = $this->maxPriceValue;
            $this->dynamicMaxPrice = $this->maxPriceValue;
        } else {
            $this->maxPriceValue = 10000;
            $this->maxPrice = 10000;
            $this->dynamicMaxPrice = 10000;
        }
    }

    protected function loadDefaultFilterOptions()
    {
        if (!empty($this->selectedOptions)) {
            return;
        }

        foreach ($this->filters as $filter) {
            $filterType = $filter->filterType ? $filter->filterType->slug : 'checkbox';
            $defaultOptions = $filter->options->where('is_default', true);

            if ($defaultOptions->isNotEmpty()) {
                if (in_array($filterType, ['radio', 'dropdown']) && $defaultOptions->count() > 0) {
                    $this->selectedOptions[] = $defaultOptions->first()->id;
                } else {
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
            unset($this->products);
            $this->setPage($this->page);
            $this->dispatchPaginationUrl();
            $this->dispatch('scroll-to-middle');
        }
    }

    public function nextPage()
    {
        if ($this->hasMoreProducts) {
            $this->page++;
            unset($this->products);
            $this->setPage($this->page);
            $this->dispatchPaginationUrl();
            $this->dispatch('scroll-to-middle');
        }
    }

    public function gotoPage($page)
    {
        $this->page = max(1, (int) $page);
        unset($this->products);
        $this->setPage($this->page);
        $this->dispatchPaginationUrl();
        $this->dispatch('scroll-to-middle');
    }

    private function resetPage()
    {
        $this->page = 1;
        unset($this->products);
        $this->setPage(1);
        $this->dispatchPaginationUrl();
        $this->dispatch('scroll-to-middle');
    }

    public function dispatchPaginationUrl()
    {
        $this->dispatch('update-pagination-url', url: $this->getCleanUrl($this->page));
    }

    public function getCleanUrl($page)
    {
        $locale = app()->getLocale();
        $languageObj = \App\Models\Language::where('lang_code', $locale)->first();
        $expectedAlternativesSlug = !empty($languageObj->alternatives_slug) ? $languageObj->alternatives_slug : 'alternatives';
        $businessSlug = $this->business->translations->first()?->slug ?? $this->business->slug ?? '';

        $basePath = '/' . $locale . '/' . $businessSlug . '/' . $expectedAlternativesSlug;
        $url = ((int) $page > 1) ? $basePath . '/' . (int) $page : $basePath;

        $queryParams = [];
        if (!empty($this->selectedRatings)) $queryParams['selectedRatings'] = $this->selectedRatings;
        if (!empty($this->selectedOptions)) $queryParams['selectedOptions'] = $this->selectedOptions;
        if ($this->searchTerm !== '') $queryParams['searchTerm'] = $this->searchTerm;
        if ($this->minPrice != 0) $queryParams['minPrice'] = $this->minPrice;
        if ($this->maxPrice != $this->maxPriceValue) $queryParams['maxPrice'] = $this->maxPrice;

        return empty($queryParams) ? $url : $url . '?' . http_build_query($queryParams);
    }

    protected function initializeActiveFilters()
    {
        foreach ($this->filters as $filter) {
            $filterName = $filter->translations->first() ? $filter->translations->first()->name : $filter->name;
            $filterType = $filter->filterType ? $filter->filterType->slug : 'checkbox';

            $this->activeFilters[$filter->id] = [
                'name' => $filterName,
                'type' => $filterType,
                'options' => [],
                'display_order' => $filter->display_order ?? 1
            ];
        }
        uasort($this->activeFilters, function ($a, $b) {
            return ($a['display_order'] ?? 1) <=> ($b['display_order'] ?? 1);
        });
    }

    protected function updatePriceFilterState()
    {
        $maxLimit = $this->maxPriceValue ?: 10000;
        $isMinActive = (int)$this->minPrice > 0;
        $isMaxActive = (int)$this->maxPrice < $maxLimit;

        $this->isPriceFilterActive = ($isMinActive || $isMaxActive);
    }

    public function setPriceRange($data)
    {
        if (is_array($data) && isset($data['min']) && isset($data['max'])) {
            $this->minPrice = (int)$data['min'];
            $this->maxPrice = (int)$data['max'];
            $this->updatePriceFilterState();
            $this->resetPage();
        }
    }

    public function getTopAffiliatedBusinessesProperty()
    {
        $categoryIds = [$this->business->category_id];
        if ($this->business->category && $this->business->category->parent_id === null) {
            $childCatIds = Category::where('parent_id', $this->business->category_id)->pluck('id')->toArray();
            $categoryIds = array_merge($categoryIds, $childCatIds);
        } elseif ($this->business->category && $this->business->category->parent_id !== null) {
            $categoryIds[] = $this->business->category->parent_id;
        }
        $subCatIds = $this->business->subCategories ? $this->business->subCategories->pluck('id')->toArray() : [];
        $allTargetCategoryIds = array_values(array_unique(array_filter(array_merge($categoryIds, $subCatIds))));

        // 1. Fetch affiliated businesses in target categories
        $topBusinesses = Business::with([
            'translations' => fn($q) => $q->where('lang_id', $this->lang_id),
            'reviews' => fn($q) => $q->whereIn('status', ['published', 'active']),
            'category.ratingCriteria',
            'usps',
            'products.prices'
        ])
        ->where('is_affiliate', 1)
        ->where('id', '!=', $this->businessId)
        ->frontendVisible($this->lang_id)
        ->where(function ($q) use ($allTargetCategoryIds) {
            $q->whereIn('category_id', $allTargetCategoryIds)
              ->orWhereHas('subCategories', function ($subQ) use ($allTargetCategoryIds) {
                  $subQ->whereIn('categories.id', $allTargetCategoryIds);
              });
        })
        ->get()
        ->sortByDesc(fn($b) => $b->display_rating ?? 0.0)
        ->take(10);

        // 2. If < 10, fetch other affiliated businesses outside categories
        if ($topBusinesses->count() < 10) {
            $moreAff = Business::with([
                'translations' => fn($q) => $q->where('lang_id', $this->lang_id),
                'reviews' => fn($q) => $q->whereIn('status', ['published', 'active']),
                'category.ratingCriteria',
                'usps',
                'products.prices'
            ])
            ->where('is_affiliate', 1)
            ->where('id', '!=', $this->businessId)
            ->whereNotIn('id', $topBusinesses->pluck('id'))
            ->frontendVisible($this->lang_id)
            ->get()
            ->sortByDesc(fn($b) => $b->display_rating ?? 0.0)
            ->take(10 - $topBusinesses->count());

            $topBusinesses = $topBusinesses->merge($moreAff);
        }
        return $topBusinesses->where('is_affiliate', 1);
    }

    protected function getTopAffiliatedBusinessIds(): array
    {
        if ($this->page <= 1) {
            return $this->topAffiliatedBusinesses->pluck('id')->toArray();
        }

        $categoryIds = [$this->business->category_id];
        if ($this->business->category && $this->business->category->parent_id === null) {
            $childCatIds = Category::where('parent_id', $this->business->category_id)->pluck('id')->toArray();
            $categoryIds = array_merge($categoryIds, $childCatIds);
        } elseif ($this->business->category && $this->business->category->parent_id !== null) {
            $categoryIds[] = $this->business->category->parent_id;
        }
        $subCatIds = $this->business->subCategories ? $this->business->subCategories->pluck('id')->toArray() : [];
        $allTargetCategoryIds = array_values(array_unique(array_filter(array_merge($categoryIds, $subCatIds))));

        $topIds = Business::select('id', 'admin_rating', 'is_affiliate')
            ->where('is_affiliate', 1)
            ->where('id', '!=', $this->businessId)
            ->frontendVisible($this->lang_id)
            ->where(function ($q) use ($allTargetCategoryIds) {
                $q->whereIn('category_id', $allTargetCategoryIds)
                  ->orWhereHas('subCategories', function ($subQ) use ($allTargetCategoryIds) {
                      $subQ->whereIn('categories.id', $allTargetCategoryIds);
                  });
            })
            ->withCount(['reviews as active_reviews_count' => fn($q) => $q->whereIn('status', ['published', 'active'])])
            ->withAvg(['reviews as average_rating' => fn($q) => $q->whereIn('status', ['published', 'active'])], 'rating')
            ->get()
            ->sortByDesc(fn($b) => $b->display_rating ?? 0.0)
            ->take(10)
            ->pluck('id')
            ->toArray();

        if (count($topIds) < 10) {
            $moreIds = Business::select('id', 'admin_rating', 'is_affiliate')
                ->where('is_affiliate', 1)
                ->where('id', '!=', $this->businessId)
                ->when(!empty($topIds), fn($q) => $q->whereNotIn('id', $topIds))
                ->frontendVisible($this->lang_id)
                ->withCount(['reviews as active_reviews_count' => fn($q) => $q->whereIn('status', ['published', 'active'])])
                ->withAvg(['reviews as average_rating' => fn($q) => $q->whereIn('status', ['published', 'active'])], 'rating')
                ->get()
                ->sortByDesc(fn($b) => $b->display_rating ?? 0.0)
                ->take(10 - count($topIds))
                ->pluck('id')
                ->toArray();
            $topIds = array_merge($topIds, $moreIds);
        }

        return $topIds;
    }

    public function getProductsProperty()
    {
        $tableBizIds = $this->getTopAffiliatedBusinessIds();

        $query = Business::whereHas('translations', function ($q) {
            $q->where('lang_id', $this->lang_id);
        })
            ->where('id', '!=', $this->businessId)
            ->frontendVisible($this->lang_id)
            ->where(function ($query) use ($tableBizIds) {
                $query->whereIn('category_id', $this->subCategoryIds)
                    ->orWhereHas('subCategories', function ($subQ) {
                        $subQ->whereIn('categories.id', $this->subCategoryIds);
                    })
                    ->orWhereHas('products', function($pq) {
                        $pq->whereHas('categories', function($cq) {
                            $cq->whereIn('categories.id', $this->subCategoryIds);
                        });
                    });
                if (!empty($tableBizIds)) {
                    $query->orWhereIn('businesses.id', $tableBizIds);
                }
            })
            ->where(function ($query) {
                $query->where('active_all_countries', 1)
                    ->orWhere(function ($q) {
                        $q->where('active_all_countries', 0)
                            ->whereHas('countries', function ($countryQuery) {
                                $countryQuery->where('country_id', getCurrentCountry());
                            });
                    });
            })
            ->with([
                'websites',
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
                'reviews' => fn($q) => $q->with('translations')
                    ->whereHas('translations', fn($q) => $q->where('language_id', $this->lang_id))
                    ->whereIn('status', ['published', 'active'])
            ])
            ->withCount(['reviews as approved_reviews_count' => function ($q) {
                $q->whereIn('status', ['published', 'active']);
            }])
            ->withAvg(['reviews as avg_rating' => function ($q) {
                $q->whereIn('status', ['published', 'active']);
            }], 'rating');

        if (!empty($this->searchTerm)) {
            $query->whereHas('translations', function ($q) {
                $q->where('lang_id', $this->lang_id)
                    ->where(function ($sq) {
                        $sq->where('name', 'like', '%' . $this->searchTerm . '%');
                    });
            });
        }

        if (!empty($this->selectedRatings)) {
            Business::applyDisplayRatingFilter($query, (float) min($this->selectedRatings));
        }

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

        foreach ($groupedOptions as $filterId => $filterData) {
            $query->whereHas('products', function ($productQuery) use ($filterId, $filterData) {
                $productQuery->whereHas('filterOptions', function ($optionQuery) use ($filterId, $filterData) {
                    $optionQuery->where('filter_id', $filterId)
                        ->whereIn('filter_option_id', $filterData['options']);
                });
            });
        }

        if (!$this->isPriceFilterActive) {
            // Preserve the existing affiliate, rounded display rating, review count and ID order.
            $ranking = (clone $query)->withExists([
                'websites as affiliate_site' => fn ($q) => $q->where('is_affiliate', 1),
            ]);
            $ordered = \Illuminate\Support\Facades\DB::query()->fromSub($ranking, 'ranked')
                ->orderByRaw("CASE WHEN is_affiliate <> 0 OR affiliate_site = 1
                    OR (affiliate_link IS NOT NULL AND affiliate_link NOT IN ('', '0')) THEN 1 ELSE 0 END DESC")
                ->orderByRaw('CASE WHEN approved_reviews_count >= 10 AND ROUND(avg_rating, 1) > 0 THEN ROUND(avg_rating, 1)
                    WHEN approved_reviews_count < 10 AND ROUND(admin_rating, 1) > 0 THEN ROUND(admin_rating, 1)
                    ELSE -1 END DESC')
                ->orderByDesc('approved_reviews_count')->orderBy('id');
            $paginator = BusinessPaginator::window($ordered, (int) $this->page, $this->perPage);
            $ids = $paginator->getCollection();
            $cards = $query->whereKey($ids->all())->get()->keyBy('id');
            $paginated = (new Business())->newCollection($ids->map(fn ($id) => $cards->get($id))->filter()->all());
        } else {
            $businesses = $query->get();

            $filtered = $businesses->filter(function ($business) {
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

            $filtered = $filtered->sort(function ($a, $b) {
                $affA = (int) ($a->is_affiliate ?? 0);
                $affB = (int) ($b->is_affiliate ?? 0);
                if ($affA !== $affB) {
                    return $affB <=> $affA;
                }
                $rateA = $a->resolveSortRating();
                $rateB = $b->resolveSortRating();
                if ($rateA !== $rateB) {
                    return $rateB <=> $rateA;
                }
                $cntA = (int) $a->approved_reviews_count;
                $cntB = (int) $b->approved_reviews_count;
                if ($cntA !== $cntB) {
                    return $cntB <=> $cntA;
                }
                return (int) $a->id <=> (int) $b->id;
            })->values();

            $paginator = BusinessPaginator::window($filtered, (int) $this->page, $this->perPage);
            $paginated = $paginator->getCollection();
        }

        $this->hasMoreProducts = $paginator->hasMorePages();
        $this->noMatchingProducts = $paginator->isEmpty();
        $paginated->each(function ($business) {
            if ($business->icon_id && !file_exists(public_path($business->icon_id))) {
                $business->icon_id = null;
            }
        });

        if ($paginated->isNotEmpty()) {
            $paginated->load([
                'limitedFeatures.translations' => fn($q) => $q->where('lang_id', $this->lang_id),
            ]);
        }

        return $paginator->setCollection($paginated);
    }

    public function updateActiveFilters()
    {
        foreach ($this->activeFilters as $filterId => $data) {
            $this->activeFilters[$filterId]['options'] = [];
        }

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
        return [];
    }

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

    public function toggleFilterOption($optionId)
    {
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

        switch ($filterType) {
            case 'radio':
                $this->selectedOptions = array_filter($this->selectedOptions, function ($id) use ($filterId) {
                    $filter = $this->filters->firstWhere('id', $filterId);
                    if (!$filter) return true;

                    foreach ($filter->options as $option) {
                        if ($option->id == $id) {
                            return false;
                        }
                    }
                    return true;
                });
                $this->selectedOptions[] = $optionId;
                break;

            case 'dropdown':
                $this->selectedOptions = array_filter($this->selectedOptions, function ($id) use ($filterId) {
                    $filter = $this->filters->firstWhere('id', $filterId);
                    if (!$filter) return true;

                    foreach ($filter->options as $option) {
                        if ($option->id == $id) {
                            return false;
                        }
                    }
                    return true;
                });
                $this->selectedOptions[$filterId] = $optionId;
                break;

            case 'toggle':
            case 'color':
            case 'checkbox':
            default:
                if (in_array($optionId, $this->selectedOptions)) {
                    $this->selectedOptions = array_diff($this->selectedOptions, [$optionId]);
                } else {
                    $this->selectedOptions[] = $optionId;
                }
                break;
        }

        $this->updateActiveFilters();
        $this->resetPage();
        $this->dispatch('scroll-to-middle');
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

    public function clearFilters()
    {
        $this->selectedOptions = [];
        $this->searchTerm = '';
        $this->selectedRatings = [];
        $this->isPriceFilterActive = false;
        $this->initializePriceRange();

        foreach ($this->activeFilters as $filterId => $data) {
            $this->activeFilters[$filterId]['options'] = [];
        }

        $this->loadDefaultFilterOptions();
        $this->updateActiveFilters();
        $this->resetPage();
        $this->dispatch('scroll-to-middle');

        $locale = app()->getLocale();
        $languageObj = \App\Models\Language::where('lang_code', $locale)->first();
        $expectedAlternativesSlug = !empty($languageObj->alternatives_slug) ? $languageObj->alternatives_slug : 'alternatives';
        $businessSlug = $this->business->translations->first()?->slug ?? $this->business->slug ?? '';

        return redirect()->to('/' . $locale . '/' . $businessSlug . '/' . $expectedAlternativesSlug);
    }

    public function render()
    {
        $products = $this->products;
        $isFirstPage = ((int) ($products->currentPage() ?? ($this->page ?? 1))) === 1;

        return view('livewire.business-alternatives', [
            'business' => $this->business,
            'businessName' => $this->businessName,
            'products' => $products,
            'filters' => $this->filters,
            'lang_id' => $this->lang_id,
            'topAffiliatedBusinesses' => $isFirstPage ? $this->topAffiliatedBusinesses : collect(),
        ]);
    }
}
