@props([
    'businesses' => collect(),
    'categoryName' => '',
    'title' => null,
    'locale' => null,
    'langId' => null,
])

@php
    $items = collect($businesses)->filter(fn ($b) => $b && $b->isAffiliatedForCountry() && $b->getTrackedUrl($locale ?: app()->getLocale()))->values();
    $resolvedLocale = $locale ?: app()->getLocale();
    $resolvedLangId = (int) ($langId ?: (function_exists('getCurrentLanguageID') ? getCurrentLanguageID() : 1));
    $cleanCategory = trim((string) $categoryName);
    $heading = $title ?: ($cleanCategory !== ''
        ? 'Recommended ' . mb_strtolower($cleanCategory) . ' providers'
        : 'Recommended providers');
    $visitLabel = (function_exists('static_text') && static_text('visit_website'))
        ? static_text('visit_website')
        : 'Visit website';
@endphp

@if ($items->isNotEmpty())
    @once
        <style>
            .rec-aff-card {
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: 16px;
                padding: 24px;
            }
            .rec-aff-heading {
                margin: 0 0 12px;
                padding-bottom: 16px;
                border-bottom: 1px solid #eef2f7;
                font-size: 20px;
                font-weight: 700;
                line-height: 1.3;
                color: #002347;
            }
            .rec-aff-row {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                padding: 14px 0;
                text-decoration: none;
                color: inherit;
                cursor: pointer;
                transition: background-color 0.15s ease;
            }
            .rec-aff-row:hover {
                text-decoration: none;
                color: inherit;
            }
            .rec-aff-row:hover .rec-aff-btn {
                background: #e34d1d;
                color: #ffffff;
            }
            .rec-aff-row + .rec-aff-row {
                border-top: 1px solid #eef2f7;
            }
            .rec-aff-row:last-child {
                padding-bottom: 4px;
            }
            .rec-aff-identity {
                display: flex;
                align-items: center;
                gap: 14px;
                min-width: 0;
                flex: 1 1 auto;
            }
            .rec-aff-logo {
                width: 50px;
                height: 50px;
                flex: 0 0 50px;
                border-radius: 6px;
                overflow: hidden;
                display: flex;
                align-items: center;
                justify-content: center;
                background: #D9E7FE;
            }
            .rec-aff-logo img {
                width: 100%;
                height: 100%;
                object-fit: contain;
            }
            .rec-aff-logo .business-initial-logo {
                width: 50px;
                height: 50px;
                border-radius: 6px;
                background: #D9E7FE;
                color: #007BFF;
                font-size: 26px;
                font-weight: 700;
                line-height: 1;
                display: flex;
                align-items: center;
                justify-content: center;
            }
            .rec-aff-info {
                min-width: 0;
                display: flex;
                flex-direction: column;
                gap: 4px;
            }
            .rec-aff-name {
                margin: 0;
                font-size: 17px;
                font-weight: 700;
                line-height: 1.25;
                color: #002347;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }
            .rec-aff-rating {
                display: flex;
                align-items: center;
                gap: 6px;
                line-height: 1;
            }
            .rec-aff-score {
                font-size: 15px;
                font-weight: 600;
                color: #002347;
            }
            .rec-aff-stars {
                display: inline-flex;
                align-items: center;
                gap: 2px;
                color: var(--color-primary-orange, #fb5c28);
                font-size: 15px;
            }
            .rec-aff-btn {
                flex: 0 0 auto;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                min-height: 44px;
                padding: 12px 18px;
                border-radius: 8px;
                background: var(--color-primary-orange, #fb5c28);
                color: #ffffff;
                font-size: 14px;
                font-weight: 600;
                line-height: 1.2;
                text-decoration: none;
                white-space: nowrap;
                transition: none;
            }
            .rec-aff-btn:hover,
            .rec-aff-btn:focus-visible {
                background: #e34d1d;
                color: #ffffff;
                text-decoration: none;
            }
            .rec-aff-btn i {
                font-size: 11px;
            }
            @media (max-width: 575.98px) {
                .rec-aff-card {
                    padding: 18px;
                }
                .rec-aff-row {
                    flex-wrap: wrap;
                    gap: 12px;
                }
                .rec-aff-btn {
                    width: 100%;
                }
            }
        </style>
    @endonce

    <div {{ $attributes->merge(['class' => 'rec-aff-card']) }}>
        <h2 class="rec-aff-heading">{{ $heading }}</h2>
        <div class="rec-aff-list">
            @foreach ($items as $biz)
                @php
                    $bizTrans = $biz->translations->firstWhere('lang_id', $resolvedLangId)
                        ?? $biz->translations->firstWhere('lang_id', 1)
                        ?? $biz->translations->first();
                    $bizName = $bizTrans?->name ?? $biz->name ?? 'Business';
                    $bizRating = $biz->display_rating;
                    $trackedUrl = $biz->getTrackedUrl($resolvedLocale);
                @endphp
                @if ($trackedUrl)
                <a href="{{ $trackedUrl }}" target="_blank" rel="sponsored noopener" class="rec-aff-row">
                    <div class="rec-aff-identity">
                        <div class="rec-aff-logo">
                            <x-business-logo :business="$biz" :name="$bizName" />
                        </div>
                        <div class="rec-aff-info">
                            <p class="rec-aff-name" title="{{ $bizName }}">{{ $bizName }}</p>
                            @if ($biz->should_show_rating)
                                <div class="rec-aff-rating">
                                    <span class="rec-aff-score">{{ function_exists('formatRating') ? formatRating($bizRating) : number_format((float) $bizRating, 1) }}</span>
                                    <span class="rec-aff-stars" aria-label="Rating {{ number_format((float) $bizRating, 1) }} out of 5">
                                        @for ($i = 1; $i <= 5; $i++)
                                            @if ($bizRating >= $i)
                                                <i class="fas fa-star" aria-hidden="true"></i>
                                            @elseif ($bizRating >= $i - 0.5)
                                                <i class="fas fa-star-half-alt" aria-hidden="true"></i>
                                            @else
                                                <i class="far fa-star" aria-hidden="true"></i>
                                            @endif
                                        @endfor
                                    </span>
                                </div>
                            @endif
                        </div>
                    </div>
                    <span class="rec-aff-btn">
                        <span>{{ $visitLabel }}</span>
                        <i class="fas fa-chevron-right" aria-hidden="true"></i>
                    </span>
                </a>
                @endif
            @endforeach
        </div>
    </div>
@endif
