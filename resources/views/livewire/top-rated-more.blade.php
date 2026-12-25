<div>
    @if(!$loaded)
        <div class="tr-view-more-wrap">
            <button type="button"
                    class="tr-view-more-btn"
                    wire:click="loadMore"
                    wire:loading.attr="disabled"
                    wire:target="loadMore">
                <span wire:loading.remove wire:target="loadMore">{{ static_text('view_more_top_rated') ?: 'View more top-rated services' }}</span>
                <span wire:loading wire:target="loadMore">Loading…</span>
                <svg wire:loading.remove wire:target="loadMore" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </button>
        </div>
    @else
        @foreach($chunkItems as $idx => $item)
            @include('partials.top-rated-row', [
                'item' => $item,
                'rank' => $startRank + $idx,
                'localeCode' => $localeCode,
            ])
        @endforeach

        @if($hasMore)
            @livewire('top-rated-more', [
                'langId' => $langId,
                'perPage' => $perPage,
                'nextPage' => $nextPage + 1,
                'startRank' => $startRank + $chunkItems->count(),
                'cursor' => $nextCursor,
                'categorySlug' => $categorySlug,
                'selectedCategoryId' => $selectedCategoryId,
                'selectedSubcategoryId' => $selectedSubcategoryId,
                'searchTerm' => $searchTerm,
                'selectedRatings' => $selectedRatings,
                'selectedOptions' => $selectedOptions,
                'minPrice' => $minPrice,
                'maxPrice' => $maxPrice,
                'isPriceFilterActive' => $isPriceFilterActive,
                'sortBy' => $sortBy,
                'seenIds' => $seenIds,
                'localeCode' => $localeCode,
            ], key('tr-more-' . $nextPage . '-' . md5($nextCursor ?? '')))
        @endif
    @endif
</div>
