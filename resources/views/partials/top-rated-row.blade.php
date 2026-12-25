@php
    $itemTrans = $item->translations->first();
    $detailSlug = $itemTrans?->slug ?? $item->id;
    $detailName = $itemTrans?->name ?? $item->name ?? '';
    $catTrans = $item->category?->translations?->first();
    $catLabel = $catTrans?->name ?? '';
    $detailUrl = route('user.product_detail', ['locale' => $localeCode, 'id' => $detailSlug]);
    $displayRating = (float) ($item->display_rating ?? 0);
@endphp
<div class="tr-row" wire:key="product-{{ $item->id }}" data-business-id="{{ $item->id }}">
    <div>
        @if($rank === 1)
            <span class="tr-rank-badge tr-rank-badge--top" title="#1 Top rated" aria-label="Rank 1">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M19 5h-2V3H7v2H5c-1.1 0-2 .9-2 2v1c0 2.55 1.92 4.63 4.39 4.94.63 1.5 1.98 2.63 3.61 2.96V19H7v2h10v-2h-4v-3.1c1.63-.33 2.98-1.46 3.61-2.96C19.08 12.63 21 10.55 21 8V7c0-1.1-.9-2-2-2zM5 8V7h2v3.82C5.84 10.4 5 9.3 5 8zm14 0c0 1.3-.84 2.4-2 2.82V7h2v1z"/>
                </svg>
            </span>
        @else
            <span class="tr-rank-badge">{{ $rank }}</span>
        @endif
    </div>

    <a href="{{ $detailUrl }}" class="tr-row-logo" aria-label="{{ $detailName }}">
        <x-business-logo :business="$item" />
    </a>

    <div class="tr-row-identity">
        <a href="{{ $detailUrl }}" class="tr-row-name">
            <span>{{ $detailName }}</span>
        </a>
        @if($catLabel !== '')
            <div class="tr-row-cat">{{ $catLabel }}</div>
        @endif
    </div>

    <div class="tr-row-rating">
        @if($item->should_show_rating)
            <span class="tr-row-score">{{ formatRating($displayRating) }}</span>
            <span class="tr-row-stars" aria-label="{{ formatRating($displayRating) }} out of 5 stars">
                @for($i = 1; $i <= 5; $i++)
                    @if($i <= floor($displayRating))
                        <i class="fas fa-star"></i>
                    @elseif($i - 0.5 <= $displayRating)
                        <i class="fas fa-star-half-alt"></i>
                    @else
                        <i class="far fa-star"></i>
                    @endif
                @endfor
            </span>
            @if($item->should_show_review_count)
                <span class="tr-row-reviews">({{ number_format((int) $item->approved_reviews_count) }} {{ (int) $item->approved_reviews_count === 1 ? 'review' : 'reviews' }})</span>
            @endif
        @else
            <span class="tr-row-reviews">No ratings yet</span>
        @endif
    </div>

    <div class="tr-row-actions">
        <livewire:compare-products :item="$item" :key="'compare-' . $item->id" />
        <a href="{{ $detailUrl }}" class="tr-profile-btn">
            <span>{{ static_text('profile_and_reviews') ?: 'Profile & reviews' }}</span>
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="9 18 15 12 9 6"></polyline>
            </svg>
        </a>
    </div>
</div>
