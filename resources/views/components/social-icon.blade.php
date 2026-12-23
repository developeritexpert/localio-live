@props(['business' => null])

@php
    $business = $business ?? ($page ?? null);
    $shareUrl = request()->url();
    $shareTitle = isset($business) && isset($business->name) ? $business->name : (isset($page) ? $page->title : config('app.name'));
@endphp

@once
@push('styles')
<style>
    .inside_sec_text_2 .sharing_icons {
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .inside_sec_text_2 .sharing_ul {
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .inside_sec_text_2 .social_wishlist_btn .wishlist {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: auto;
        height: auto;
        min-width: 0;
        min-height: 0;
        background: transparent;
        border: none;
        padding: 0;
    }
    .inside_sec_text_2 .social_wishlist_btn .wishlist button,
    .inside_sec_text_2 .share-trigger-btn {
        width: 40px !important;
        height: 40px !important;
        min-width: 40px !important;
        min-height: 40px !important;
        border-radius: 50% !important;
        background: transparent !important;
        border: none !important;
        padding: 0 !important;
        margin: 0 !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        color: #002347 !important;
        cursor: pointer !important;
        outline: none !important;
        box-shadow: none !important;
        appearance: none !important;
        -webkit-appearance: none !important;
        transition: background-color 0.18s ease, color 0.18s ease !important;
    }
    .inside_sec_text_2 .social_wishlist_btn .wishlist button:hover,
    .inside_sec_text_2 .share-trigger-btn:hover,
    .inside_sec_text_2 .share-trigger-btn.is-open {
        background-color: #e6eef8 !important;
        color: #002347 !important;
    }
    .inside_sec_text_2 .social_wishlist_btn .wishlist button:focus-visible,
    .inside_sec_text_2 .share-trigger-btn:focus-visible {
        background-color: #e6eef8 !important;
        box-shadow: 0 0 0 2px rgba(22, 104, 243, 0.25) !important;
    }
    .inside_sec_text_2 .social_wishlist_btn .wishlist button i {
        position: static !important;
        font-size: 21px !important;
        line-height: 1 !important;
    }
    .inside_sec_text_2 .social_wishlist_btn .wishlist button i.far {
        color: #002347 !important;
    }
    .inside_sec_text_2 .social_wishlist_btn .wishlist button i.fas {
        color: #e11d48 !important;
    }
    .inside_sec_text_2 .share-trigger-btn svg {
        width: 21px !important;
        height: 21px !important;
        display: block;
    }
    @media (max-width: 767.98px) {
        .inside_sec_text_2 .social_wishlist_btn .wishlist button,
        .inside_sec_text_2 .share-trigger-btn {
            width: 36px !important;
            height: 36px !important;
            min-width: 36px !important;
            min-height: 36px !important;
        }
        .inside_sec_text_2 .social_wishlist_btn .wishlist button i {
            font-size: 19px !important;
        }
        .inside_sec_text_2 .share-trigger-btn svg {
            width: 19px !important;
            height: 19px !important;
        }
    }
</style>
@endpush
@endonce

<div class="inside_sec_text inside_sec_text_2">
    <div class="sharing_icons">
        @if(isset($business) && isset($business->id))
            <div class="sharing_ul social_wishlist_btn">
                <div wire:key="wishlist-container-{{ $business->id }}">
                    @livewire('wishlist', ['productId' => $business->id], key('wishlist-' . $business->id))
                </div>
            </div>
        @endif
        <div class="sharing_ul">
            <button type="button" class="action-icon-btn share-trigger-btn" aria-label="Share this" title="Share this"
                onclick="window.openShareModal('{{ $shareUrl }}', '{{ addslashes($shareTitle) }}', event)">
                <svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="18" cy="5" r="3"></circle>
                    <circle cx="6" cy="12" r="3"></circle>
                    <circle cx="18" cy="19" r="3"></circle>
                    <line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line>
                    <line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line>
                </svg>
            </button>
        </div>
    </div>
</div>
