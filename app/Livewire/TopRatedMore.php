<?php

namespace App\Livewire;

use Livewire\Attributes\Locked;
use Livewire\Component;

class TopRatedMore extends Component
{
    #[Locked] public int $langId;
    #[Locked] public int $perPage = 4;
    #[Locked] public int $nextPage = 2;
    #[Locked] public int $startRank = 5;
    #[Locked] public ?string $cursor = null;
    #[Locked] public ?string $categorySlug = null;
    #[Locked] public string $selectedCategoryId = '';
    #[Locked] public string $selectedSubcategoryId = '';
    #[Locked] public string $searchTerm = '';
    #[Locked] public array $selectedRatings = [];
    #[Locked] public array $selectedOptions = [];
    #[Locked] public int $minPrice = 0;
    #[Locked] public int $maxPrice = 10000;
    #[Locked] public bool $isPriceFilterActive = false;
    #[Locked] public string $sortBy = 'highest_rated';
    #[Locked] public array $seenIds = [];
    #[Locked] public array $chunkIds = [];
    #[Locked] public string $localeCode = 'en-us';
    #[Locked] public bool $loaded = false;
    #[Locked] public bool $hasMore = false;
    #[Locked] public ?string $nextCursor = null;

    protected $items = null;

    public function mount(
        int $langId,
        int $perPage,
        int $nextPage,
        int $startRank,
        ?string $cursor,
        ?string $categorySlug,
        string $selectedCategoryId,
        string $selectedSubcategoryId,
        string $searchTerm,
        array $selectedRatings,
        array $selectedOptions,
        int $minPrice,
        int $maxPrice,
        bool $isPriceFilterActive,
        string $sortBy,
        array $seenIds,
        string $localeCode
    ): void {
        $this->langId = $langId;
        $this->perPage = max(1, min(12, $perPage));
        $this->nextPage = max(2, $nextPage);
        $this->startRank = max(1, $startRank);
        $this->cursor = $cursor;
        $this->categorySlug = $categorySlug;
        $this->selectedCategoryId = $selectedCategoryId;
        $this->selectedSubcategoryId = $selectedSubcategoryId;
        $this->searchTerm = $searchTerm;
        $this->selectedRatings = $selectedRatings;
        $this->selectedOptions = $selectedOptions;
        $this->minPrice = $minPrice;
        $this->maxPrice = $maxPrice;
        $this->isPriceFilterActive = $isPriceFilterActive;
        $this->sortBy = $sortBy;
        $this->seenIds = array_values(array_unique(array_map('intval', $seenIds)));
        $this->localeCode = $localeCode;
    }

    public function loadMore(): void
    {
        if ($this->loaded) {
            return;
        }

        $result = TopRatedProduct::fetchChunk([
            'lang_id' => $this->langId,
            'per_page' => $this->perPage,
            'page' => $this->nextPage,
            'cursor' => $this->cursor,
            'category_slug' => $this->categorySlug,
            'selected_category_id' => $this->selectedCategoryId,
            'selected_subcategory_id' => $this->selectedSubcategoryId,
            'search_term' => $this->searchTerm,
            'selected_ratings' => $this->selectedRatings,
            'selected_options' => $this->selectedOptions,
            'min_price' => $this->minPrice,
            'max_price' => $this->maxPrice,
            'is_price_filter_active' => $this->isPriceFilterActive,
            'sort_by' => $this->sortBy,
            'exclude_ids' => $this->seenIds,
        ]);

        $this->items = $result['items'];
        $this->hasMore = $result['has_more'];
        $this->nextCursor = $result['next_cursor'];
        $this->chunkIds = $result['items']->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $this->seenIds = array_values(array_unique(array_merge($this->seenIds, $this->chunkIds)));
        $this->loaded = true;
    }

    public function render()
    {
        // Only hold the newly loaded rows for this chunk;
        // on subsequent interactions with nested Compare/Wishlist buttons, re-hydrating
        // only this chunk's IDs avoids touching any previously loaded rows.
        $chunkItems = $this->items;
        if ($this->loaded && $chunkItems === null) {
            $chunkItems = TopRatedProduct::loadBusinessesByIds($this->chunkIds, $this->langId);
        }

        return view('livewire.top-rated-more', [
            'chunkItems' => $chunkItems ?? collect(),
        ]);
    }
}
