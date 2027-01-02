@props(['business', 'showDetailedRatings' => true, 'showRecommend' => true])

@php
    $curLangId = getCurrentLanguageID();
    $bTrans = $business->translations->firstWhere('lang_id', $curLangId) ?? $business->translations->first();
    $bName = $bTrans->name ?? $business->name ?? '';
    
    $bizTotalReviews = $business->approved_reviews_count;
    $bizAvgRating = $business->display_rating;
    $hasUserRatings = !empty($showDetailedRatings) && $business->should_show_detailed_ratings;
    
    $criteriaRatings = [];
    if ($hasUserRatings) {
        $activeReviews = ($business->relationLoaded('reviews') && $business->reviews->whereIn('status', ['published', 'active'])->isNotEmpty())
            ? $business->reviews->whereIn('status', ['published', 'active'])
            : $business->reviews()->whereIn('status', ['published', 'active'])->get();
        $activeReviewIds = $activeReviews->pluck('id')->toArray();
        $criteria = $business->category 
            ? $business->category->getEffectiveRatingCriteria() 
            : (\App\Models\Category::whereNull('parent_id')->orderBy('id')->first()?->getEffectiveRatingCriteria() ?? collect());

        foreach ($criteria as $criterion) {
            $totalScore = 0;
            $count = 0;

            $matchingCriteriaIds = \App\Models\CategoryRatingCriteria::where('id', $criterion->id)
                ->orWhere(function ($q) use ($criterion) {
                    if (!empty($criterion->default_key)) {
                        $q->where('default_key', $criterion->default_key);
                    }
                    $q->orWhereRaw('LOWER(name) = ?', [strtolower($criterion->name)]);
                })
                ->pluck('id')
                ->toArray();

            $ratingRecords = \App\Models\ReviewRating::whereIn('review_id', $activeReviewIds)
                ->whereIn('criteria_id', $matchingCriteriaIds)
                ->get();

            if ($ratingRecords->isNotEmpty()) {
                $totalScore = $ratingRecords->sum('rating');
                $count = $ratingRecords->count();
            } else {
                foreach ($activeReviews as $review) {
                $legacyVal = null;
                $cName = strtolower($criterion->name);
                if ($cName === 'ease of use') {
                    $legacyVal = $review->ease_of_use_rating;
                } elseif ($cName === 'customer service') {
                    $legacyVal = $review->customer_service_rating;
                } elseif ($cName === 'features') {
                    $legacyVal = $review->exclusive_service_rating;
                } elseif ($cName === 'value for money') {
                    $legacyVal = $review->value_for_money_rating;
                }
                if (!is_null($legacyVal) && $legacyVal > 0) {
                    $totalScore += $legacyVal;
                    $count++;
                }
            }
        }
        $criteriaRatings[$criterion->name] = $count > 0 ? round($totalScore / $count, 1) : 0;
    }
    }
    
    $recommendPercent = ($hasUserRatings && $bizTotalReviews > 0)
        ? round(($activeReviews->where('recommend', 1)->count() / $bizTotalReviews) * 100) 
        : 0;
@endphp
<!-- Review Breakdown Card -->
<div class="boxshadow_border p-4 bg-white rounded-3 border" style="border-radius: 14px !important; border: 1px solid #e2e8f0 !important; box-shadow: 0 4px 12px rgba(0,0,0,0.03);">
    <style>
        .review-breakdown-header .top-product-medium-logo {
            width: 50px;
            height: 50px;
            border-radius: 6px;
            flex-shrink: 0;
        }
        .review-breakdown-header .top-product-medium-logo .business-initial-logo {
            background-color: #D9E7FE;
            color: #007BFF;
            font-size: 26px;
            font-weight: 700;
            border-radius: 6px;
            line-height: 1;
        }
        .review-breakdown-header .rbc-biz-name {
            font-size: 22px !important;
            font-weight: 700 !important;
            color: #002347;
            line-height: 1.25 !important;
            margin: 0 0 4px 0;
        }
        .review-breakdown-header .rbc-rating-group {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .review-breakdown-header .rbc-rate-num {
            font-size: 16px;
            font-weight: 600;
            color: #002347;
            line-height: 1;
        }
        .review-breakdown-header .rbc-rating-stars {
            display: inline-flex;
            align-items: center;
            gap: 2px;
            line-height: 1;
        }
        .review-breakdown-header .rbc-rating-stars i {
            font-size: 18px !important;
            line-height: 1;
            color: var(--color-primary-orange, #fb5c28) !important;
        }
        .review-breakdown-header .rbc-rate-count {
            font-size: 14px;
            font-weight: 500;
            color: #334155;
            line-height: 1;
        }
    </style>
    <div class="review-header-box review-breakdown-header top_review_bx" style="display: flex; align-items: center; flex-wrap: inherit; justify-content: space-between; gap: 15px; margin-bottom: {{ ($hasUserRatings || $showRecommend) ? '15px' : '0' }}; {{ ($hasUserRatings || $showRecommend) ? 'padding-bottom: 15px; border-bottom: 1px solid #f0f0f0;' : 'padding-bottom: 0; border-bottom: none;' }}">
        <div class="d-flex align-items-center gap-3" style="min-width: 0;">
            <div class="top-product-medium-logo">
                <x-business-logo :business="$business" :name="$bName" />
            </div>
            <div style="min-width: 0;">
                <p class="rbc-biz-name">{{ $bName }}</p>
                @if($business->should_show_rating)
                <div class="rating-group rbc-rating-group">
                    <span class="rbc-rate-num">{{ formatRating($bizAvgRating) }}</span>
                    <div class="rating-stars rbc-rating-stars">
                        @for ($i = 1; $i <= 5; $i++)
                            @if ($i <= floor($bizAvgRating))
                                <i class="fas fa-star text-warning"></i>
                            @elseif ($i - 0.5 <= $bizAvgRating)
                                <i class="fas fa-star-half-alt text-warning"></i>
                            @else
                                <i class="far fa-star text-warning"></i>
                            @endif
                        @endfor
                    </div>
                    @if($business->should_show_review_count)
                        <span class="rbc-rate-count">({{ number_format($bizTotalReviews) }})</span>
                    @endif
                </div>
                @endif
            </div>
        </div>

        @if($business->isAffiliatedForCountry() && $business->getTrackedUrl())
        <a href="{{ $business->getTrackedUrl() }}" class="cta btn-orng justify-content-center" target="_blank" rel="sponsored" style="display: flex !important; width: fit-content; height: fit-content; align-items: center; padding: 8px 11px; white-space: nowrap;">
            {{ static_text('visit_website') ?: 'Visit website' }}
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:16px;height:16px;margin-left:6px;flex-shrink:0;"><path d="M15 3h6v6"></path><path d="M10 14 21 3"></path><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path></svg>
        </a>
        @endif
    </div>

    @if($hasUserRatings && count($criteriaRatings) > 0)
        <p style="font-size: 14px; font-weight: 600; color: #002347; margin-bottom: 15px;">{{ static_text('detailed_user_ratings_heading') ?: 'Detailed user ratings' }}</p>
        <div class="mb-3">
            @foreach ($criteriaRatings as $cName => $cRating)
                <div class="ovr-progrs-div d-flex align-items-center justify-content-between mb-2">
                    <p class="m-0" style="font-size: 12px; font-weight: 500; color: #444;">{{ $cName }}</p>
                    <div class="prgs_br d-flex align-items-center" style="flex: 1; max-width: 60%; justify-content: flex-end;">
                        <progress class="progress-bar w-100" value="{{ $cRating * 20 }}" max="100" style="height: 8px;"></progress>
                        <span style="font-size: 12px; font-weight: 600; color: #333; min-width: 35px; text-align: right;">{{ formatRating($cRating) }}</span>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if($hasUserRatings)
    <div class="d-flex justify-content-between align-items-center py-3 my-3" style="border-bottom: 1px solid #f0f0f0; border-top: 1px solid #f0f0f0;">
        <span style="font-weight: 600; color: #002347; font-size: 14px;">{{ static_text('recommended_by_users') ?: 'Recommended by users' }}</span>
        <strong style="color: #002347; font-size: 14px; font-weight: 600;">{{ $recommendPercent }}%</strong>
    </div>
    @endif

    @if($showRecommend)
    <div class="do-you-recommend mt-2" style="display: flex; justify-content: space-between; align-items: center;">
        <span style="font-weight: 600; color: #002347; font-size: 14px;">{{ get_recommend_question($bName) }}</span>
        <div style="display: flex; gap: 8px;">
            <a href="javascript:void(0)" onclick="Livewire.dispatch('openReviewModal', { businessId: {{ $business->id }}, recommend: true })" style="width: 30px; height: 30px; border-radius: 50%; background-color: #007bff; color: white; display: flex; align-items: center; justify-content: center; text-decoration: none;" onmouseover="this.style.backgroundColor='#033b74';" onmouseout="this.style.backgroundColor='#007bff';">
                <i class="fas fa-thumbs-up" style="font-size: 16px;"></i>
            </a>
            <a href="javascript:void(0)" onclick="Livewire.dispatch('openReviewModal', { businessId: {{ $business->id }}, recommend: false })" style="width: 28px; height: 28px; border-radius: 50%; background-color: #007bff; color: white; display: flex; align-items: center; justify-content: center; text-decoration: none;" onmouseover="this.style.backgroundColor='#033b74';" onmouseout="this.style.backgroundColor='#007bff';">
                <i class="fas fa-thumbs-down" style="font-size: 16px;"></i>
            </a>
        </div>
    </div>
    @endif
</div>
