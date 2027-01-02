@extends('user_layout.master')

@php
    $lang_id = getCurrentLanguageID();
    $metaResolved = \App\Services\MetaTagService::resolveBusinessReviewsMeta($business, $lang_id);
    $reviewsMetaTitle = $metaResolved['title'];
    $reviewsMetaDesc = $metaResolved['description'];
    $reviewCountForIndex = isset($ratingCount) && $ratingCount !== null ? (int)$ratingCount : $business->reviews()->whereIn('status', ['published', 'active'])->count();
@endphp

@if($reviewCountForIndex < 5)
@section('meta_robots', 'noindex, follow')
@endif

@section('meta_title', format_meta_text($reviewsMetaTitle))
@if(!empty($reviewsMetaDesc))
@section('meta_description', format_meta_text($reviewsMetaDesc))
@endif

@section('content')

@php
    $catTrans = $business->category->translation ?? null;
    $parentCatTrans = $business->category->parent->translation ?? null;
    $catName = $catTrans->name ?? '';
    $catSlug = $catTrans->slug ?? $business->category->slug ?? null;
    $parentCatName = $parentCatTrans->name ?? '';
    $parentCatSlug = $parentCatTrans->slug ?? $business->category->parent->slug ?? null;
    $bTranslation = $business->translations->firstWhere('lang_id', $lang_id) ?? $business->translations->first();
    $bName = $bTranslation->name ?? 'Business';
    $reviewsWord = static_text('reviews_word') !== 'reviews_word' ? static_text('reviews_word') : 'reviews';
    $subHeadline = static_text('business_reviews_subheadline') !== 'business_reviews_subheadline' 
        ? static_text('business_reviews_subheadline') 
        : 'Real reviews, user discussions & alternatives ';

    $resolvedWhatIs = \App\Services\ContentTemplateService::resolveBusinessSection(
        $business,
        'reviews_what_is',
        $lang_id
    );
    $reviewsTitle1 = !empty($bTranslation->reviews_title)
        ? $bTranslation->reviews_title
        : (!empty($resolvedWhatIs['headline']) ? $resolvedWhatIs['headline'] : "What is {$bName}");
    $reviewsDesc1 = $bTranslation->reviews_description ?? '';
    $reviewsTitle2 = !empty($bTranslation->reviews_title_2) ? $bTranslation->reviews_title_2 : "What is {$bName}";
    $reviewsDesc2 = $bTranslation->reviews_description_2 ?? '';

    // Pros & Cons extraction logic from business reviews
    $pros = collect();
    $cons = collect();
    $activeReviews = $business->reviews->whereIn('status', ['published', 'active']);
    $ratingCount = $business->approved_reviews_count;
    $hasUserRatings = $business->should_show_detailed_ratings;
    $hasUserReviews = $ratingCount > 0;
    $averageRating = $business->display_rating;

    foreach ($activeReviews as $rev) {
        $rTrans = $rev->translations->where('language_id', $lang_id)->first() ?? $rev->translations->first();
        if ($rTrans) {
            if (!empty($rTrans->pros)) {
                $pItems = array_filter(array_map('trim', explode(',', strip_tags($rTrans->pros))));
                foreach ($pItems as $pi) { $pros->push($pi); }
            }
            if (!empty($rTrans->cons)) {
                $cItems = array_filter(array_map('trim', explode(',', strip_tags($rTrans->cons))));
                foreach ($cItems as $ci) { $cons->push($ci); }
            }
        }
    }
    $pros = $pros->unique()->take(3);
    $cons = $cons->unique()->take(3);

    $totalReviewsCount = $totalReviews ?? ($ratingCount ?: 0);
@endphp

@include('User.partials.business_detail_styles')

<!-- Upper Header Section -->
<section class="help-cntr-bnr inr-bnr dark asn_main_sec asn_main_sec_2 user_revew_sec business_reviews_sec all-com" style="background-color: #f7f9fb; color: #1e3050; border-bottom: 1px solid #e2e8f0;">
    <div class="container">
        <!-- Breadcrumb & Social Share Row -->
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4" style="background-color: #f7f9fb;">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb" style="background: transparent; padding: 0; font-size: 13px; margin-bottom:0;">
                    @if($parentCatName)
                        <li class="breadcrumb-item">
                            @if($parentCatSlug)
                                <a href="{{ route('category.detail', ['locale' => app()->getLocale(), 'slug' => $parentCatSlug]) }}" style="color: #64748b; text-decoration: none;">{{ $parentCatName }}</a>
                            @else
                                <span style="color: #64748b;">{{ $parentCatName }}</span>
                            @endif
                        </li>
                    @endif
                    @if($catName)
                        <li class="breadcrumb-item">
                            @if($catSlug)
                                <a href="{{ route('category.detail', ['locale' => app()->getLocale(), 'slug' => $catSlug]) }}" style="color: #64748b; text-decoration: none;">{{ $catName }}</a>
                            @else
                                <span style="color: #64748b;">{{ $catName }}</span>
                            @endif
                        </li>
                    @endif
                    <li class="breadcrumb-item">
                        <a href="{{ route('user.product_detail', ['locale' => app()->getLocale(), 'id' => $productSlug]) }}" style="color: #64748b; text-decoration: none;">{{ $bName }}</a>
                    </li>
                    <li class="breadcrumb-item active" aria-current="page" style="color: #002347; font-weight: 500;">
                        Reviews
                    </li>
                </ol>
            </nav>
            <div class="inside_sec_text">
                <x-social-icon :business="$business" />
            </div>
        </div>

        <!-- Business Header Row -->
        <div class="row align-items-center justify-content-between">
            <div class="col-md-8 col-12">
                <div class="top_head d-flex align-items-center gap-2">
                    <!-- Business Icon: Square with rounded edges -->
                    <div class="top-product-logo" >
                        <x-business-logo :business="$business" :name="$bName" />
                    </div>
                    @php
                        $resolvedReviewsH1 = \App\Services\ContentTemplateService::resolveBusinessSection(
                            $business,
                            'reviews_h1',
                            getCurrentLanguageID()
                        );
                        $finalReviewsH1 = !empty($resolvedReviewsH1['headline']) ? $resolvedReviewsH1['headline'] : ($bName . ' ' . $reviewsWord . ' reviews');

                        $resolvedReviewsSub = \App\Services\ContentTemplateService::resolveBusinessSection(
                            $business,
                            'reviews_subtext',
                            getCurrentLanguageID()
                        );
                        $finalReviewsSub = !empty($resolvedReviewsSub['headline']) ? $resolvedReviewsSub['headline'] : $subHeadline;
                    @endphp
                    <div>
                        <div class="an_lkd d-flex align-items-center gap-2 flex-wrap">
                            <h1 style="margin: 0;">
                                {!! \App\Services\ContentTemplateService::cleanHeading($finalReviewsH1) !!}
                            </h1>
                        </div>
                        @if(!empty($finalReviewsSub))
                        <div class="text-meta mb-0">
                            {!! $finalReviewsSub !!}
                        </div>
                        @endif
                    </div>
                </div>
            </div>
            @if($business->isAffiliatedForCountry() && $business->getTrackedUrl())
            <div class="col-md-4 col-12 text-md-end text-end is_affiliate_btn">
                <a href="{{ $business->getTrackedUrl() }}" target="_blank" rel="sponsored" class="btn" style="background-color: #ff5722; color: #ffffff; font-weight: 600; font-size: 15px; padding: 12px 28px; display: inline-flex; align-items: center; gap: 8px; text-decoration: none; transition:unset;" onmouseover="this.style.backgroundColor='#e64a19';" onmouseout="this.style.backgroundColor='#ff5722';">
                    {{ static_text('visit_website') ?: 'Visit website' }} <i class="fas fa-external-link-alt" style="font-size: 13px;"></i>
                </a>
            </div>
            @endif
        </div>
    </div>
</section>

<!-- Main Two-Column Section with Left-Aligned Content and Right Sticky Navigation -->
<section class="revie_img_sec py-4" style="background-color: #f8fafc; border-top: 1px solid #eef2f6;">
    <div class="container">
        <div class="image_revie_inr mt-3">
            
            <!-- Left Side: All Content (Description, Pros & Cons, FAQs, Reviews) -->
            <div class="is-asana-wrp imges_left_sde" data-aos="fade-up" data-aos-duration="1000">
                <div class="row sld_rw">
                    
                    <!-- 1. Description / Overview Section -->
                    <div class="col-lg-12">
                        <div class="is-asana-lft" id="section1">
                            <h2 style="margin-bottom: 12px;">{!! \App\Services\ContentTemplateService::cleanHeading($reviewsTitle1) !!}</h2>
                            <div class="is_text">
                                @if(!empty($reviewsDesc1))
                                    {!! \App\Services\ContentTemplateService::formatDescriptionText($reviewsDesc1) !!}
                                @else
                                    <p style="margin-bottom: 0;">{{ $bName }} is a trusted technology service provider dedicated to helping businesses streamline operations, improve productivity, and strengthen their online presence. From custom software development and website design to cloud solutions and IT consulting, the company delivers tailored services that match the unique goals of each client.</p>
                                @endif
                            </div>

                            @if(!empty($reviewsDesc2))
                                <h2 class="mt-4" style="font-size: 24px; font-weight: 700; color: #002347; margin-bottom: 12px;">{{ $reviewsTitle2 }}</h2>
                                <div class="is_text" style="font-size: 15px; color: #475569; line-height: 1.7;">
                                    {!! \App\Services\ContentTemplateService::formatDescriptionText($reviewsDesc2) !!}
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- 2. Community Pros & Cons Section -->
                    @php
                        $reviewsProConsIntro = $bTranslation->reviews_pro_cons_intro ?? '';
                        $reviewsProConsSummary = $bTranslation->reviews_pro_cons_summary ?? '';
                        $hasAnyPros = (isset($aggregatedPros) && count($aggregatedPros) > 0) || (isset($pros) && $pros->count() > 0);
                        $hasAnyCons = (isset($aggregatedCons) && count($aggregatedCons) > 0) || (isset($cons) && $cons->count() > 0);
                        $isProsOnly = $hasAnyPros && !$hasAnyCons;
                        $reviewsBizName = $bTranslation->name ?? $business->name ?? 'Business';

                        if ($isProsOnly) {
                            $resolvedReviewsProsCons = \App\Services\ContentTemplateService::resolveBusinessSection(
                                $business,
                                'reviews_pros_only',
                                $lang_id
                            );
                            $finalReviewsProsConsHeadline = !empty($resolvedReviewsProsCons['headline'])
                                ? $resolvedReviewsProsCons['headline']
                                : ($reviewsBizName . ' pros');
                            $finalReviewsProsConsSubtext = !empty($resolvedReviewsProsCons['subtext'])
                                ? $resolvedReviewsProsCons['subtext']
                                : '<p>See the strengths mentioned most often about ' . e($reviewsBizName) . '. We bring the recurring pros together to show what stands out most.</p>';
                        } else {
                            $publishedReviewCount = $ratingCount ?? ($business->reviews ? $business->reviews->whereIn('status', ['published', 'active'])->count() : 0);
                            $hasUnder10 = ($publishedReviewCount < 10) || !$hasUserRatings;
                            $reviewsFieldKey = $hasUnder10 ? 'reviews_pros_cons_under_10' : 'reviews_pros_cons';

                            $resolvedReviewsProsCons = \App\Services\ContentTemplateService::resolveBusinessSection(
                                $business,
                                $reviewsFieldKey,
                                $lang_id
                            );
                            if ($hasUnder10 && empty($resolvedReviewsProsCons['headline']) && empty($resolvedReviewsProsCons['subtext'])) {
                                $resolvedReviewsProsCons = \App\Services\ContentTemplateService::resolveBusinessSection(
                                    $business,
                                    'profile_pros_cons_under_10',
                                    $lang_id
                                );
                                if (empty($resolvedReviewsProsCons['headline']) && empty($resolvedReviewsProsCons['subtext'])) {
                                    $resolvedReviewsProsCons = \App\Services\ContentTemplateService::resolveBusinessSection(
                                        $business,
                                        'reviews_pros_cons',
                                        $lang_id
                                    );
                                }
                            }

                            $defaultHeadline = $hasUnder10 ? 'Pros & cons from public sources' : (static_text('community_sentiment_heading') ?: 'What the community says');

                            $finalReviewsProsConsHeadline = !empty($resolvedReviewsProsCons['headline'])
                                ? $resolvedReviewsProsCons['headline']
                                : $defaultHeadline;

                            $finalReviewsProsConsSubtext = !empty($reviewsProConsIntro)
                                ? $reviewsProConsIntro
                                : (!empty($resolvedReviewsProsCons['subtext']) ? $resolvedReviewsProsCons['subtext'] : null);
                        }
                    @endphp
                    @if($hasAnyPros || $hasAnyCons)
                    <div class="col-lg-12 mt-4 mb-4" id="section-pros-cons">
                        <div class="pros-cons-header mb-3">
                            <h2 style="margin-bottom: 8px;">
                                {!! \App\Services\ContentTemplateService::cleanHeading($finalReviewsProsConsHeadline) !!}
                            </h2>
                            @if(!empty($finalReviewsProsConsSubtext))
                                <div style="font-size: 15px; margin-bottom: 20px; line-height: 1.6; color: #475569;">
                                    {!! $finalReviewsProsConsSubtext !!}
                                </div>
                            @endif
                        </div>

                        @if($isProsOnly)
                        @php
                            $useAggProsOnly = isset($aggregatedPros) && count($aggregatedPros) > 0;
                            $prosOnlyCount = $useAggProsOnly ? count($aggregatedPros) : $pros->count();
                            $prosGridClass = $prosOnlyCount === 1
                                ? 'reviews-pros-only-grid reviews-pros-only-grid--1'
                                : ($prosOnlyCount === 2 ? 'reviews-pros-only-grid reviews-pros-only-grid--2' : 'reviews-pros-only-grid reviews-pros-only-grid--3');
                        @endphp
                        <div class="card card-bordered" style="border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: 1px solid #eaeaea;">
                            <div class="card-body" style="padding: 20px 24px;">
                                <p class="card-titles mb-3" style="font-weight: 500 !important; font-size: 16px !important; line-height: 1.4;">{{ static_text('pros_label') ?: 'Pros' }}</p>
                                <ul class="list-unstyled mb-0 {{ $prosGridClass }}">
                                    @if($useAggProsOnly)
                                        @foreach($aggregatedPros as $pro)
                                        @php $proDesc = !empty($pro->description) ? $pro->description : 'Explanation and details regarding ' . $pro->text . '.'; @endphp
                                        <li class="reviews-pros-only-item">
                                            <span style="flex-shrink: 0; font-size: 18px; line-height: 1.3; color: rgb(33, 172, 33) !important;"><i class="fas fa-plus-circle"></i></span>
                                            <span style="color: #202124; line-height: 1.45; min-width: 0;">{{ $pro->text }}
                                                <span class="pro-con-info-btn ms-1" tabindex="0" role="button" aria-label="Explanation: {{ e($proDesc) }}">
                                                    <svg width="14" height="14" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg" class="pro-con-info-svg">
                                                        <circle cx="8" cy="8" r="7" stroke="currentColor" stroke-width="1.4"/>
                                                        <path d="M8 7V11.5M8 4.5V5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/>
                                                    </svg>
                                                    <span class="pro-con-tooltip">{{ $proDesc }}</span>
                                                </span>
                                                @if($hasUserRatings && isset($pro->review_count))
                                                    <small class="badge font-weight-normal ms-1" style="background: #f7f9fb; color: #002347; font-weight: 500; font-size: 11.5px;">from {{ $pro->review_count }} {{ $pro->review_count == 1 ? 'review' : 'reviews' }}</small>
                                                @endif
                                            </span>
                                        </li>
                                        @endforeach
                                    @else
                                        @foreach($pros as $p)
                                        <li class="reviews-pros-only-item">
                                            <span style="flex-shrink: 0; font-size: 18px; line-height: 1.3; color: rgb(33, 172, 33) !important;"><i class="fas fa-plus-circle"></i></span>
                                            <span style="color: #202124; font-size: 14px; line-height: 1.45; min-width: 0;">{{ $p }}</span>
                                        </li>
                                        @endforeach
                                    @endif
                                </ul>
                            </div>
                        </div>
                        @else
                        <!-- Desktop Pros & Cons -->
                        <div class="row g-4 d-none d-md-flex">
                            <div class="col-md-6">
                                <div class="card card-bordered h-100" style="border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: 1px solid #eaeaea;">
                                    <div class="card-body p-3 p-md-4">
                                        <p class="card-titles mb-3" style="font-weight: 500 !important; font-size: 16px !important;">{{ static_text('pros_label') ?: 'Pros' }}</p>
                                        @if($hasAnyPros)
                                        <ul class="list-unstyled mb-0">
                                            @if(isset($aggregatedPros) && count($aggregatedPros) > 0)
                                                @foreach($aggregatedPros as $pro)
                                                @php $proDesc = !empty($pro->description) ? $pro->description : 'Explanation and details regarding ' . $pro->text . '.'; @endphp
                                                <li class="d-flex align-items-start mb-2">
                                                    <span class="me-2" style="font-size: 18px; color: rgb(33, 172, 33) !important;"><i class="fas fa-plus-circle"></i></span>
                                                    <span style="color: #202124;">{{ $pro->text }}
                                                        <span class="pro-con-info-btn ms-1" tabindex="0" role="button" aria-label="Explanation: {{ e($proDesc) }}">
                                                            <svg width="14" height="14" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg" class="pro-con-info-svg">
                                                                <circle cx="8" cy="8" r="7" stroke="currentColor" stroke-width="1.4"/>
                                                                <path d="M8 7V11.5M8 4.5V5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/>
                                                            </svg>
                                                            <span class="pro-con-tooltip">{{ $proDesc }}</span>
                                                        </span>
                                                        @if($hasUserRatings && isset($pro->review_count))
                                                            <small class="badge font-weight-normal ms-1" style="background: #f7f9fb; color: #002347; font-weight: 500; font-size: 11.5px;">from {{ $pro->review_count }} {{ $pro->review_count == 1 ? 'review' : 'reviews' }}</small>
                                                        @endif
                                                    </span>
                                                </li>
                                                @endforeach
                                            @else
                                                @foreach($pros as $p)
                                                <li class="d-flex align-items-start mb-2">
                                                    <span class="me-2" style="font-size: 18px; color: rgb(33, 172, 33) !important;"><i class="fas fa-plus-circle"></i></span>
                                                    <span style="color: #202124; font-size: 14px;">{{ $p }}</span>
                                                </li>
                                                @endforeach
                                            @endif
                                        </ul>
                                        @else
                                        <p class="text-muted mb-0" style="font-size: 14px;">{{ static_text('no_recurring_pros') ?: 'No recurring pros.' }}</p>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="card card-bordered h-100" style="border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: 1px solid #eaeaea;">
                                    <div class="card-body p-3 p-md-4">
                                        <p class="card-titles mb-3" style="font-weight: 500 !important; font-size: 16px !important;">{{ static_text('cons_label') ?: 'Cons' }}</p>
                                        @if($hasAnyCons)
                                        <ul class="list-unstyled mb-0">
                                            @if(isset($aggregatedCons) && count($aggregatedCons) > 0)
                                                @foreach($aggregatedCons as $con)
                                                @php $conDesc = !empty($con->description) ? $con->description : 'Explanation and details regarding ' . $con->text . '.'; @endphp
                                                <li class="d-flex align-items-start mb-2">
                                                    <span class="me-2" style="font-size: 18px; color: rgb(247, 40, 60) !important;"><i class="fas fa-minus-circle"></i></span>
                                                    <span style="color: #202124;">{{ $con->text }}
                                                        <span class="pro-con-info-btn ms-1" tabindex="0" role="button" aria-label="Explanation: {{ e($conDesc) }}">
                                                            <svg width="14" height="14" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg" class="pro-con-info-svg">
                                                                <circle cx="8" cy="8" r="7" stroke="currentColor" stroke-width="1.4"/>
                                                                <path d="M8 7V11.5M8 4.5V5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/>
                                                            </svg>
                                                            <span class="pro-con-tooltip">{{ $conDesc }}</span>
                                                        </span>
                                                        @if($hasUserRatings && isset($con->review_count))
                                                            <small class="badge font-weight-normal ms-1" style="background: #f7f9fb; color: #002347; font-weight: 500; font-size: 11.5px;">from {{ $con->review_count }} {{ $con->review_count == 1 ? 'review' : 'reviews' }}</small>
                                                        @endif
                                                    </span>
                                                </li>
                                                @endforeach
                                            @else
                                                @foreach($cons as $c)
                                                <li class="d-flex align-items-start mb-2">
                                                    <span class="me-2" style="font-size: 18px; color: rgb(247, 40, 60) !important;"><i class="fas fa-minus-circle"></i></span>
                                                    <span style="color: #202124; font-size: 14px;">{{ $c }}</span>
                                                </li>
                                                @endforeach
                                            @endif
                                        </ul>
                                        @else
                                        <p class="text-muted mb-0" style="font-size: 14px;">{{ static_text('no_recurring_cons') ?: 'No recurring cons.' }}</p>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Mobile Pros & Cons -->
                        <div class="mobile-pros-cons d-md-none mt-3">
                            <ul class="nav nav-tabs nav-justified" id="prosConsTab" role="tablist" style="border-bottom: 1px solid #e2e8f0; margin-bottom: 20px; flex-wrap: nowrap;">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active" id="pros-tab" data-bs-toggle="tab" data-bs-target="#pros-content" type="button" role="tab" aria-controls="pros-content" aria-selected="true" style="font-weight: 600; color: #1e3050; border: none; background: transparent; padding-bottom: 12px; position: relative;">
                                        <span style="color: rgb(33, 172, 33);"><i class="fas fa-check"></i></span> {{ static_text('pros_label') ?: 'Pros' }}
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="cons-tab" data-bs-toggle="tab" data-bs-target="#cons-content" type="button" role="tab" aria-controls="cons-content" aria-selected="false" style="font-weight: 600; color: #64748b; border: none; background: transparent; padding-bottom: 12px; position: relative;">
                                        <span style="color: rgb(247, 40, 60);"><i class="fas fa-times"></i></span> {{ static_text('cons_label') ?: 'Cons' }}
                                    </button>
                                </li>
                            </ul>

                            <div class="tab-content" id="prosConsTabContent">
                                <!-- Pros Tab Content -->
                                <div class="tab-pane fade show active" id="pros-content" role="tabpanel" aria-labelledby="pros-tab">
                                    <div class="card card-bordered h-100" style="border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: 1px solid #eaeaea;">
                                        <div class="card-body p-3">
                                            <p class="card-titles mb-3" style="font-weight: 500 !important; font-size: 16px !important;">{{ static_text('pros_label') ?: 'Pros' }}</p>
                                            @if($hasAnyPros)
                                            <ul class="list-unstyled mb-0">
                                                @if(isset($aggregatedPros) && count($aggregatedPros) > 0)
                                                @foreach($aggregatedPros as $pro)
                                                @php $proDesc = !empty($pro->description) ? $pro->description : 'Explanation and details regarding ' . $pro->text . '.'; @endphp
                                                <li class="d-flex align-items-start mb-2">
                                                    <span class="me-2" style="font-size: 18px; color: rgb(33, 172, 33) !important;"><i class="fas fa-plus-circle"></i></span>
                                                    <span style="color: #202124;">{{ $pro->text }}
                                                        <span class="pro-con-info-btn ms-1" tabindex="0" role="button" aria-label="Explanation: {{ e($proDesc) }}">
                                                            <svg width="14" height="14" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg" class="pro-con-info-svg">
                                                                <circle cx="8" cy="8" r="7" stroke="currentColor" stroke-width="1.4"/>
                                                                <path d="M8 7V11.5M8 4.5V5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/>
                                                            </svg>
                                                            <span class="pro-con-tooltip">{{ $proDesc }}</span>
                                                        </span>
                                                        @if($hasUserRatings && isset($pro->review_count))<small class="badge font-weight-normal ms-1" style="background: #f7f9fb; color: #002347; font-weight: 500; font-size: 12px;">from {{ $pro->review_count }} {{ $pro->review_count == 1 ? 'review' : 'reviews' }}</small>@endif
                                                    </span>
                                                </li>
                                                @endforeach
                                                @else
                                                    @foreach($pros as $p)
                                                    <li class="d-flex align-items-start mb-2">
                                                        <span class="me-2" style="font-size: 18px; color: rgb(33, 172, 33) !important;"><i class="fas fa-plus-circle"></i></span>
                                                        <span style="color: #202124; font-size: 14px;">{{ $p }}</span>
                                                    </li>
                                                    @endforeach
                                                @endif
                                            </ul>
                                            @else
                                            <p class="text-muted mb-0" style="font-size: 14px;">{{ static_text('no_recurring_pros') ?: 'No recurring pros.' }}</p>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <!-- Cons Tab Content -->
                                <div class="tab-pane fade" id="cons-content" role="tabpanel" aria-labelledby="cons-tab">
                                    <div class="card card-bordered h-100" style="border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: 1px solid #eaeaea;">
                                        <div class="card-body p-3">
                                            <p class="card-titles mb-3" style="font-weight: 500 !important; font-size: 16px !important;">{{ static_text('cons_label') ?: 'Cons' }}</p>
                                            @if($hasAnyCons)
                                            <ul class="list-unstyled mb-0">
                                                @if(isset($aggregatedCons) && count($aggregatedCons) > 0)
                                                @foreach($aggregatedCons as $con)
                                                @php $conDesc = !empty($con->description) ? $con->description : 'Explanation and details regarding ' . $con->text . '.'; @endphp
                                                <li class="d-flex align-items-start mb-2">
                                                    <span class="me-2" style="font-size: 18px; color: rgb(247, 40, 60) !important;"><i class="fas fa-minus-circle"></i></span>
                                                    <span style="color: #202124;">{{ $con->text }}
                                                        <span class="pro-con-info-btn ms-1" tabindex="0" role="button" aria-label="Explanation: {{ e($conDesc) }}">
                                                            <svg width="14" height="14" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg" class="pro-con-info-svg">
                                                                <circle cx="8" cy="8" r="7" stroke="currentColor" stroke-width="1.4"/>
                                                                <path d="M8 7V11.5M8 4.5V5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/>
                                                            </svg>
                                                            <span class="pro-con-tooltip">{{ $conDesc }}</span>
                                                        </span>
                                                        @if($hasUserRatings && isset($con->review_count))<small class="badge font-weight-normal ms-1" style="background: #f7f9fb; color: #002347; font-weight: 500; font-size: 12px;">from {{ $con->review_count }} {{ $con->review_count == 1 ? 'review' : 'reviews' }}</small>@endif
                                                    </span>
                                                </li>
                                                @endforeach
                                                @else
                                                    @foreach($cons as $c)
                                                    <li class="d-flex align-items-start mb-2">
                                                        <span class="me-2" style="font-size: 18px; color: rgb(247, 40, 60) !important;"><i class="fas fa-minus-circle"></i></span>
                                                        <span style="color: #202124; font-size: 14px;">{{ $c }}</span>
                                                    </li>
                                                    @endforeach
                                                @endif
                                            </ul>
                                            @else
                                            <p class="text-muted mb-0" style="font-size: 14px;">{{ static_text('no_recurring_cons') ?: 'No recurring cons.' }}</p>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @endif
                        @push('styles')
                        <style>
                            .reviews-pros-only-grid {
                                display: grid;
                                grid-template-columns: minmax(0, 1fr);
                                row-gap: 12px;
                                column-gap: 24px;
                                margin: 0 !important;
                                padding: 0 !important;
                            }
                            .reviews-pros-only-item {
                                display: flex;
                                align-items: flex-start;
                                gap: 8px;
                                margin: 0;
                                padding: 0;
                                min-width: 0;
                            }
                            @media (min-width: 768px) {
                                .reviews-pros-only-grid--2,
                                .reviews-pros-only-grid--3 {
                                    grid-template-columns: repeat(2, minmax(0, 1fr));
                                }
                            }
                            @media (min-width: 992px) {
                                .reviews-pros-only-grid--3 {
                                    grid-template-columns: repeat(3, minmax(0, 1fr));
                                }
                            }

                            #prosConsTab .nav-link.active {
                                color: #1e3050 !important;
                            }

                            #prosConsTab .nav-link.active::after {
                                content: '';
                                position: absolute;
                                bottom: -1px;
                                left: 0;
                                width: 100%;
                                height: 2px;
                                background-color: #1e3050;
                            }

                            /* Info icon & tooltip styles */
                            .pro-con-info-btn {
                                position: relative;
                                display: inline-flex;
                                align-items: center;
                                justify-content: center;
                                cursor: pointer;
                                vertical-align: middle;
                                outline: none;
                                padding: 0;
                                margin-left: 6px;
                                border: none;
                                background: transparent;
                                color: #64748b;
                                line-height: 1;
                            }
                            .pro-con-info-svg, .pro-con-info-icon {
                                display: inline-block;
                                vertical-align: middle;
                                color: #64748b;
                                transition: transform 0.15s ease, color 0.15s ease;
                            }
                            .pro-con-info-btn:hover .pro-con-info-svg,
                            .pro-con-info-btn:hover .pro-con-info-icon,
                            .pro-con-info-btn:focus .pro-con-info-svg,
                            .pro-con-info-btn:focus .pro-con-info-icon,
                            .pro-con-info-btn.is-active .pro-con-info-svg,
                            .pro-con-info-btn.is-active .pro-con-info-icon {
                                color: #0284c7;
                                transform: scale(1.2);
                            }
                            .pro-con-tooltip {
                                visibility: hidden;
                                opacity: 0;
                                position: absolute;
                                bottom: calc(100% + 8px);
                                left: 50%;
                                transform: translateX(-50%) translateY(4px);
                                background-color: #1e293b;
                                color: #ffffff;
                                text-align: left;
                                padding: 8px 12px;
                                border-radius: 8px;
                                font-size: 12.5px;
                                font-weight: 400;
                                line-height: 1.45;
                                white-space: normal;
                                min-width: 200px;
                                max-width: 280px;
                                box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.25), 0 4px 6px -2px rgba(0, 0, 0, 0.1);
                                z-index: 9999 !important;
                                pointer-events: none;
                                transition: opacity 0.2s ease, transform 0.2s ease, visibility 0.2s;
                            }
                            .card-bordered, .card-body {
                                overflow: visible !important;
                            }
                            .pro-con-tooltip::after {
                                content: "";
                                position: absolute;
                                top: 100%;
                                left: 50%;
                                margin-left: -5px;
                                border-width: 5px;
                                border-style: solid;
                                border-color: #1e293b transparent transparent transparent;
                            }
                            .pro-con-info-btn:hover .pro-con-tooltip,
                            .pro-con-info-btn:focus .pro-con-tooltip,
                            .pro-con-info-btn.is-active .pro-con-tooltip {
                                visibility: visible;
                                opacity: 1;
                                transform: translateX(-50%) translateY(0);
                                pointer-events: auto;
                            }
                            @media (max-width: 576px) {
                                .pro-con-tooltip {
                                    left: 0;
                                    transform: translateY(4px);
                                    max-width: 240px;
                                }
                                .pro-con-tooltip::after {
                                    left: 12px;
                                }
                                .pro-con-info-btn:hover .pro-con-tooltip,
                                .pro-con-info-btn:focus .pro-con-tooltip,
                                .pro-con-info-btn.is-active .pro-con-tooltip {
                                    transform: translateY(0);
                                }
                            }
                        </style>
                        @endpush
                        @push('scripts')
                        <script>
                            document.addEventListener('DOMContentLoaded', function() {
                                document.addEventListener('click', function(e) {
                                    const btn = e.target.closest('.pro-con-info-btn');
                                    document.querySelectorAll('.pro-con-info-btn.is-active').forEach(function(el) {
                                        if (el !== btn) el.classList.remove('is-active');
                                    });
                                    if (btn) {
                                        e.stopPropagation();
                                        btn.classList.toggle('is-active');
                                    }
                                });
                            });
                        </script>
                        @endpush

                        @if(!empty($reviewsProConsSummary))
                        <div class="mt-4" style="font-size: 14.5px; color: #475569; line-height: 1.7;">
                            {!! $reviewsProConsSummary !!}
                        </div>
                        @endif
                    </div>
                    @endif

                    <!-- 4. User Reviews Section (Exact structure from product_detail.blade.php) -->
                    <div class="col-lg-12 d-none" id="section14">
                        <section class="crm_sec revie_left_rgt_sec pt-0" style="overflow: visible !important; background-color: transparent;">
                            <div class="container px-0">
                                 
                                <div class="crm_review_box review_sec" id="all-reviews">
                                    @if(!$hasUserRatings)
                                    <style>
                                        .review_detl.populr-alternative:first-child {
                                            margin-top: 24px;
                                        }
                                    </style>
                                    @endif

                                
                                    @if($hasUserReviews)
                                    <div class="row review-row-prod-inr mx-0">

                                        <div class="col-lg-12">
                                            <div class="review-sidebar-sticky">

                                                @php
                                                    $totalReviewsCount = $ratingCount;
                                                    $resolvedBizReviews = \App\Services\ContentTemplateService::resolveBusinessSection(
                                                        $business,
                                                        'reviews_user_reviews',
                                                        getCurrentLanguageID(),
                                                        ['[count]' => number_format($totalReviewsCount)]
                                                    );
                                                    $finalBizReviewsHeadline = !empty($resolvedBizReviews['headline'])
                                                        ? $resolvedBizReviews['headline']
                                                        : (($business->translations->first()->name ?? $business->name ?? '') . ' user reviews' . ($hasUserRatings ? ' (' . number_format($totalReviewsCount) . ')' : ''));
                                                    if (!$hasUserRatings) {
                                                        $finalBizReviewsHeadline = preg_replace('/\s*\(\d+\)/', '', $finalBizReviewsHeadline);
                                                        $finalBizReviewsHeadline = preg_replace('/\s*\[count\]/i', '', $finalBizReviewsHeadline);
                                                        $finalBizReviewsHeadline = trim($finalBizReviewsHeadline);
                                                    }
                                                    $finalBizReviewsSubtext = !empty($resolvedBizReviews['subtext']) ? $resolvedBizReviews['subtext'] : null;
                                                @endphp

                                                <h2 style="font-size: 18px; font-weight: 700; margin-bottom: {{ !empty($finalBizReviewsSubtext) ? '6px' : '16px' }}; color: #1e3050; line-height: 1.3; text-align: left;">
                                                    {!! \App\Services\ContentTemplateService::cleanHeading($finalBizReviewsHeadline) !!}
                                                </h2>
                                                @if(!empty($finalBizReviewsSubtext))
                                                    <div class="reviews-section-subtext mb-3 size-16" style="color: #475569; ">
                                                        {!! $finalBizReviewsSubtext !!}
                                                    </div>
                                                @endif
                                                <div class="review-filter-sec" style="display: block;">
                                                    <div class="user-reviews-summary-card p-4 p-md-4 bg-white rounded-3 border w-100" style="border-radius: 16px !important; border: 1px solid #e2e8f0 !important; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);">
                                                        <div class="row align-items-start">
                                                            <!-- Left Column: Big Rating & Stars -->
                                                            <div class="col-lg-5 col-md-5 col-12 mt-0">
                                                                <div class="d-flex flex-column align-items-start">
                                                                    @if ($averageRating !== null && (float)$averageRating > 0)
                                                                        <span class="overall-rating-number" style="font-size: 42px; font-weight: 700; color: #002347; line-height: 1;">{{ formatRating($averageRating) }}</span>
                                                                        @if($ratingWord = get_rating_label($averageRating))
                                                                            <span class="rating-word-label" style="font-size: 15px; font-weight: 700; color: #1e3050;">
                                                                                {{ $ratingWord }}
                                                                            </span>
                                                                        @endif
                                                                        <div class="d-flex align-items-center gap-2 mb-1 @if($hasUserRatings) section14-rating-trigger @endif" @if($hasUserRatings) onclick="toggleSection14ReviewBreakdown()" style="user-select: none;" @endif>
                                                                            <div class="d-flex align-items-center gap-1">
                                                                                @for ($j = 1; $j <= 5; $j++)
                                                                                    @if ($j <= floor((float)$averageRating))
                                                                                        <i class="fas fa-star text-warning" style="font-size: 18px;"></i>
                                                                                    @elseif ($j - 0.5 <= (float)$averageRating)
                                                                                        <i class="fas fa-star-half-alt text-warning" style="font-size: 18px;"></i>
                                                                                    @else
                                                                                        <i class="far fa-star text-warning" style="font-size: 18px;"></i>
                                                                                    @endif
                                                                                @endfor
                                                                            </div>
                                                                            @if($hasUserRatings)
                                                                            <span class="section14-rating-arrow-wrap d-inline-flex align-items-center justify-content-center d-md-none" style="width: 22px; height: 22px; border-radius: 50%; background-color: #f1f5f9; transition: background-color 0.2s ease;">
                                                                                <i class="fas fa-chevron-down section14-rating-chevron" style="font-size: 11px; color: #64748b; transition: transform 0.3s ease;"></i>
                                                                            </span>
                                                                            @endif
                                                                        </div>
                                                                    @else
                                                                        <span class="overall-rating-number" style="font-size: 20px; font-weight: 600; color: #64748b; line-height: 1.3; margin-bottom: 8px;">{{ static_text('not_rated_yet') ?: 'Not rated yet' }}</span>
                                                                    @endif
                                                                    @if($hasUserRatings)
                                                                    <span class="com-rating">{{ number_format($ratingCount) }} {{ $ratingCount == 1 ? 'review' : 'reviews' }}</span>
                                                                    @endif
                                                                </div>
                                                            </div>

                                                            <!-- Right Column: Review Breakdown & Recommendation -->
                                                            @if($hasUserRatings)
                                                            <div class="col-lg-7 col-md-7 col-12 mt-0 section14-breakdown-collapsible" id="section14ReviewBreakdownContent" data-expanded="false">
                                                                <div class="d-md-none border-top w-100 my-3" style="border-top: 1px solid #f0f0f0 !important;"></div>
                                                                @if(isset($criteria) && count($criteria) > 0)
                                                                    <p class="breakdown-title" style="font-size: 14px; font-weight: 600; color: #002347; margin-bottom: 14px;">{{ static_text('detailed_user_ratings_heading') ?: 'Detailed user ratings' }}</p>

                                                                    <div class="mb-2">
                                                                        @foreach ($criteria as $criterion)
                                                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                                                            <span style="font-size: 13px; font-weight: 500; color: #002347; min-width: 130px;">{{ $criterion->name }}</span>
                                                                            <div class="d-flex align-items-center flex-grow-1 mx-3" style="max-width: 65%;">
                                                                                <div class="progress rounded-pill w-100" style="height: 7px; background-color: #e2e8f0;">
                                                                                    <div class="progress-bar rounded-pill" role="progressbar" style="width: {{ ($criterion->average_rating / 5) * 100 }}%;" aria-valuenow="{{ $criterion->average_rating }}" aria-valuemin="0" aria-valuemax="5"></div>
                                                                                </div>
                                                                            </div>
                                                                            <span style="font-size: 13px; font-weight: 600; color: #002347; min-width: 28px; text-align: right;">{{ formatRating($criterion->average_rating) }}</span>
                                                                        </div>
                                                                        @endforeach
                                                                    </div>
                                                                @endif

                                                                @if(isset($recommendPercent) && $recommendPercent > 0)
                                                                    <div class="pt-3 mt-3 border-top d-flex justify-content-between align-items-center" style="border-top-color: #f1f5f9 !important;">
                                                                        <span style="font-weight: 600; color: #002347; font-size: 14px;">{{ static_text('recommended_by_users') ?: 'Recommended by users' }}</span>
                                                                        <strong style="color: #002347; font-size: 14px; font-weight: 600;">{{ $recommendPercent }}%</strong>
                                                                    </div>
                                                                @endif
                                                            </div>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-lg-12">

                                            @if($hasUserRatings)
                                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; margin-top: 25px; flex-wrap: wrap; gap: 12px;">
                                                
                                                <!-- Filter Button with Dropdown & Clear filter on Left -->
                                                <div class="d-flex align-items-center gap-2">
                                                    <div class="dropdown" id="reviewFilterDropdownWrap">
                                                        <button class="btn btn-outline-secondary d-flex align-items-center" 
                                                                type="button" 
                                                                id="reviewFilterDropdownBtn" 
                                                                data-bs-toggle="dropdown" 
                                                                data-bs-auto-close="outside"
                                                                aria-expanded="false" 
                                                                style="border-color: #ced4da; color: #002347; font-size: 13px; font-weight: 600; padding: 6px 14px; border-radius: 6px; background: #fff; gap: 4px;">
                                                            <img src="{{ asset('front/img/filter-icon.svg') }}" alt="Filter" style="width: 15px !important; height: 15px !important;">
                                                            <span>{{ static_text('filter_by_rating_label') ?: 'Filter by rating' }}</span>
                                                            <span class="badge bg-primary rounded-pill d-none" id="filter-count-badge" style="font-size: 11px;">0</span>
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#475569" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="margin-left: 2px; flex-shrink: 0;">
                                                                <polyline points="6 9 12 15 18 9" />
                                                            </svg>
                                                        </button>
                                                        <div class="dropdown-menu dropdown-menu-start p-3 shadow-sm" 
                                                             aria-labelledby="reviewFilterDropdownBtn" 
                                                             style="min-width: 280px; border-radius: 8px; border: 1px solid #e2e8f0;">
                                                            <div class="mb-3 pb-2 border-bottom">
                                                                <span style="font-size: 14px; font-weight: 600; color: #002655;">{{ static_text('filter_by_rating_label') ?: 'Filter by rating' }}</span>
                                                            </div>

                                                            <div class="review-star-box">
                                                                <ul class="progress-list" style="list-style: none; padding: 0; margin: 0;">
                                                                    @for ($i = 5; $i >= 1; $i--)
                                                                        @php
                                                                            $count = $ratingsCount[$i] ?? ($ratingCounts[$i] ?? 0);
                                                                            $percent = $totalReviewsCount > 0 ? round(($count / $totalReviewsCount) * 100) : 0;
                                                                        @endphp
                                                                        <li class="progress-list-item" style="display: flex; align-items: center; margin-bottom: 10px; gap: 8px;">
                                                                            <input type="checkbox" class="rating-filter-checkbox" value="{{ $i }}" id="star-check-{{ $i }}" style="cursor: pointer; width: 16px; height: 16px; margin: 0;">
                                                                            <label for="star-check-{{ $i }}" style="display: flex; align-items: center; width: 100%; cursor: pointer; margin: 0;">
                                                                                <span style="display: inline-flex; align-items: center; width: 45px; font-size: 13px; color: #5b6b7a; flex-shrink: 0;">
                                                                                    <i class="far fa-star text-warning" style="margin-right: 4px;"></i> {{ $i }}
                                                                                </span>
                                                                                <div class="progress-box" style="flex-grow: 1; height: 6px; background: #e9ecef; border-radius: 3px; overflow: hidden; margin-left: 4px; margin-right: 10px;">
                                                                                    <div class="progress-fill" style="width: {{ $percent }}%; height: 100%; "></div>
                                                                                </div>
                                                                                <span style="font-size: 13px; color: #5b6b7a; min-width: 35px; text-align: right; flex-shrink: 0; white-space: nowrap;">({{ $count }})</span>
                                                                            </label>
                                                                        </li>
                                                                    @endfor
                                                                </ul>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <!-- Clear filter link next to button -->
                                                    <span class="clear-filters-btn ms-2" id="clear-filters" style="display: none; font-size: 13px; font-weight: 600;">
                                                        <i class="fas fa-times me-1"></i>Clear filter
                                                    </span>
                                                </div>

                                                @php
                                                    $reviewSortOptions = [
                                                        'recent' => static_text('sort_most_recent') ?: 'Most recent',
                                                        'high-to-low' => static_text('sort_highest_rated') ?: 'Highest rated',
                                                        'low-to-high' => static_text('sort_lowest_rated') ?: 'Lowest rated',
                                                    ];
                                                    $currentSort = request('sort', 'recent');
                                                    if (!array_key_exists($currentSort, $reviewSortOptions)) {
                                                        $currentSort = ($currentSort === 'best') ? 'high-to-low' : 'recent';
                                                    }
                                                    $currentSortLabel = $reviewSortOptions[$currentSort] ?? 'Most recent';
                                                @endphp

                                                <!-- Sort Dropdown on Right (Top Rated Style) -->
                                                <div class="dropdown" id="reviewSortDropdownWrap">
                                                    <button type="button" 
                                                        class="sorting d-inline-flex align-items-center gap-2" 
                                                        id="reviewSortDropdownBtn"
                                                        data-bs-toggle="dropdown" 
                                                        aria-expanded="false"
                                                        style="background-color: #fdfdfd; color: #0f172a;  padding: 7px 16px; border: 1px solid #cbd5e1; outline: none; cursor: pointer; font-size: 13px; font-weight: 400;">
                                                        <span>{{ static_text('sort_label') ?: 'Sort:' }} <span id="current-sort-label" style="font-weight: 600;">{{ $currentSortLabel }}</span></span>
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#475569" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="sort-chevron-icon">
                                                            <polyline points="6 9 12 15 18 9" />
                                                        </svg>
                                                    </button>

                                                    <div class="dropdown-menu dropdown-menu-end shadow-sm" 
                                                         aria-labelledby="reviewSortDropdownBtn"
                                                         style="min-width: 200px; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 10px 30px rgba(0,0,0,0.12); padding: 6px 0; margin-top: 6px; overflow: hidden;">
                                                        @foreach($reviewSortOptions as $val => $label)
                                                        <button type="button"
                                                            data-sort-value="{{ $val }}"
                                                            data-sort-label="{{ $label }}"
                                                            class="review-sort-option dropdown-item d-flex align-items-center justify-content-between px-3 py-2 {{ $currentSort === $val ? 'is-selected' : '' }}">
                                                            <span>{{ $label }}</span>
                                                            <span class="sort-check-icon {{ $currentSort === $val ? '' : 'd-none' }}">
                                                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                                                    viewBox="0 0 24 24" fill="none" stroke="#1e3050" stroke-width="2.5"
                                                                    stroke-linecap="round" stroke-linejoin="round"
                                                                    style="flex-shrink: 0; margin-left: 8px;">
                                                                    <polyline points="20 6 9 17 4 12" />
                                                                </svg>
                                                            </span>
                                                        </button>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </div>
                                            @endif

                                            <div id="reviews-list-container">
                                                @include('User.review.partials.reviews_list')
                                            </div>
                                        </div>
                                    </div>
                                    @else
                                    @php
                                        $bizNameForPrompt2 = $business->translations->first()->name ?? $business->name ?? 'this product';
                                        $resolvedReviewPrompt2 = \App\Services\ContentTemplateService::resolveBusinessSection(
                                            $business,
                                            'profile_review_prompt',
                                            getCurrentLanguageID()
                                        );
                                        $promptHeadline2 = !empty($resolvedReviewPrompt2['headline'])
                                            ? $resolvedReviewPrompt2['headline']
                                            : "Would you recommend {$bizNameForPrompt2} to others?";
                                        $promptSubtext2 = !empty($resolvedReviewPrompt2['subtext'])
                                            ? trim(strip_tags($resolvedReviewPrompt2['subtext']))
                                            : (static_text('share_experience_subheading') ?: 'Share your experience with the community');
                                    @endphp
                                    <div class="review-prompt-banner" id="reviewPromptBanner"
                                        style="background-color: #f7fafc; padding: 20px 24px; margin-bottom: 40px; display: flex; align-items: center; justify-content: space-between; border: 1px solid #e2e8f0; flex-wrap: wrap; gap: 20px;">

                                        <div style="display: flex; align-items: center; gap: 16px;">
                                            <div class="top-product-logo">
                                                <x-business-logo :business="$business" />
                                            </div>

                                            <div>
                                                <p style="margin: 0 0 4px 0; font-size: 18px !important; font-weight: 700 !important;">
                                                    {!! \App\Services\ContentTemplateService::cleanHeading($promptHeadline2) !!}
                                                </p>

                                                <p style="margin: 0; font-size: 13.5px; color: #4a5568;">
                                                    {{ $promptSubtext2 }}
                                                </p>
                                            </div>
                                        </div>

                                        <div style="display: flex; gap: 12px; align-items: center;">
                                            @auth
                                                <button
                                                    onclick="Livewire.dispatch('openReviewModal', { businessId: {{ $business->id }}, recommend: true });"
                                                    style="padding: 12px 12px; border-radius: 30px; border: 1px solid #cbd5e0; background: #ffffff; color: #2d3748; font-weight: 600; font-size: 18px; display: flex; align-items: center; gap: 8px; cursor: pointer; transition: all 0.2s;"
                                                    onmouseover="this.style.borderColor='#a0aec0'; this.style.backgroundColor='#f7fafc';"
                                                    onmouseout="this.style.borderColor='#cbd5e0'; this.style.backgroundColor='#ffffff';">
                                                    <i class="fas fa-thumbs-up"></i>
                                                </button>

                                                <button
                                                    onclick="Livewire.dispatch('openReviewModal', { businessId: {{ $business->id }}, recommend: false });"
                                                    style="padding: 12px 12px; border-radius: 30px; border: 1px solid #cbd5e0; background: #ffffff; color: #2d3748; font-weight: 600; font-size: 18px; display: flex; align-items: center; gap: 8px; cursor: pointer; transition: all 0.2s;"
                                                    onmouseover="this.style.borderColor='#a0aec0'; this.style.backgroundColor='#f7fafc';"
                                                    onmouseout="this.style.borderColor='#cbd5e0'; this.style.backgroundColor='#ffffff';">
                                                    <i class="fas fa-thumbs-down"></i>
                                                </button>
                                            @else
                                                <button
                                                    onclick="Livewire.dispatch('openReviewModal', { businessId: {{ $business->id }}, recommend: true });"
                                                    style="padding: 12px 12px; border-radius: 30px; border: 1px solid #cbd5e0; background: #ffffff; color: #2d3748; font-weight: 600; font-size: 18px; display: flex; align-items: center; gap: 8px; cursor: pointer; transition: all 0.2s;"
                                                    onmouseover="this.style.borderColor='#a0aec0'; this.style.backgroundColor='#f7fafc';"
                                                    onmouseout="this.style.borderColor='#cbd5e0'; this.style.backgroundColor='#ffffff';">
                                                    <i class="fas fa-thumbs-up"></i>
                                                </button>

                                                <button
                                                    onclick="Livewire.dispatch('openReviewModal', { businessId: {{ $business->id }}, recommend: false });"
                                                    style="padding: 12px 12px; border-radius: 30px; border: 1px solid #cbd5e0; background: #ffffff; color: #2d3748; font-weight: 600; font-size: 18px; display: flex; align-items: center; gap: 8px; cursor: pointer; transition: all 0.2s;"
                                                    onmouseover="this.style.borderColor='#a0aec0'; this.style.backgroundColor='#f7fafc';"
                                                    onmouseout="this.style.borderColor='#cbd5e0'; this.style.backgroundColor='#ffffff';">
                                                    <i class="fas fa-thumbs-down"></i>
                                                </button>
                                            @endauth
                                        </div>
                                    </div>
                                    @endif
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- 5. Discussions Section -->
                    <div class="col-lg-12 mt-4" id="sectionDiscussions">
                        @php
                            $totalDiscsCount = $business->discussions()->where('status', 'active')->count();
                            $resolvedReviewsDisc = \App\Services\ContentTemplateService::resolveBusinessSection(
                                $business,
                                'reviews_page_discussions',
                                getCurrentLanguageID(),
                                ['[count]' => number_format($totalDiscsCount)]
                            );
                            $finalReviewsDiscHeadline = !empty($resolvedReviewsDisc['headline'])
                                ? $resolvedReviewsDisc['headline']
                                : ('Community discussions on ' . $bName . ($totalDiscsCount > 0 ? ' (' . number_format($totalDiscsCount) . ')' : ''));
                            if ($totalDiscsCount > 0 && !str_contains($finalReviewsDiscHeadline, '(') && !str_contains($finalReviewsDiscHeadline, (string)$totalDiscsCount)) {
                                $finalReviewsDiscHeadline .= ' (' . number_format($totalDiscsCount) . ')';
                            } elseif ($totalDiscsCount === 0) {
                                $finalReviewsDiscHeadline = trim(preg_replace('/\s*\(\s*0\s*\)/', '', $finalReviewsDiscHeadline));
                            }
                            $finalReviewsDiscSubtext = !empty($resolvedReviewsDisc['subtext']) ? $resolvedReviewsDisc['subtext'] : null;

                            $resolvedReviewsDiscPlaceholder = \App\Services\ContentTemplateService::resolveBusinessSection(
                                $business,
                                'reviews_discussions_prompt_placeholder',
                                getCurrentLanguageID()
                            );
                            $finalReviewsDiscPlaceholder = !empty($resolvedReviewsDiscPlaceholder['headline'])
                                ? $resolvedReviewsDiscPlaceholder['headline']
                                : null;
                        @endphp
                        <x-community-discussion
                            :business="$business"
                            :headline="$finalReviewsDiscHeadline"
                            :subtext="$finalReviewsDiscSubtext"
                            :promptPlaceholder="$finalReviewsDiscPlaceholder"
                        />
                    </div>

                </div>
            </div>

            <!-- Right Side: Sticky Sidebar Navigation & Cards (Exact structure from product_detail.blade.php) -->
            <div class="thre_revi_rgt">
                <div class="main_feture">
                    <div class="fetru_row">

                        <!-- 1. Review Breakdown Card -->
                        @if ($averageRating !== null && (float)$averageRating > 0)
                        <div class="main_feature_lg">
                            <div class="feture_box review-breakdown-card">
                                <div class="review-header-box top_review_bx" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 15px; padding-bottom:15px;">
                                    <div class="overall-rating-box" style="display: flex; flex-direction: column; align-items: flex-start;">
                                        <span class="overall-rating-number" style="font-size: 42px; font-weight: 700; color: #002347; line-height: 1;">
                                            {{ formatRating($averageRating) }}
                                        </span>
                                        @if($ratingWord = get_rating_label($averageRating))
                                            <span class="rating-word-label">
                                                {{ $ratingWord }}
                                            </span>
                                        @endif

                                        <div style="margin-bottom: 3px; display: flex; gap: 4px;">
                                            @for ($i = 1; $i <= 5; $i++)
                                                @if ($i <= floor($averageRating))
                                                    <i class="fas fa-star text-warning" style="font-size: 18px;"></i>
                                                @elseif ($i - 0.5 <= $averageRating)
                                                    <i class="fas fa-star-half-alt text-warning" style="font-size: 18px;"></i>
                                                @else
                                                    <i class="far fa-star text-warning" style="font-size: 18px;"></i>
                                                @endif
                                            @endfor
                                        </div>

                                        @if ($hasUserRatings)
                                            <span class="com-rating">{{ number_format($totalReviewsCount) }} {{ $totalReviewsCount == 1 ? 'review' : 'reviews' }}</span>
                                        @endif
                                    </div>

                                    @if ($hasUserRatings)
                                        <a href="#section14" class="view-review-link">
                                            {{ static_text('go_to_reviews_link') ?: 'Go to reviews' }}
                                        </a>
                                    @endif
                                </div>

                                @if ($hasUserRatings && isset($criteria) && count($criteria) > 0)
                                    <p class="breakdown-title" style="margin-bottom: 15px;">
                                       Detailed user ratings 
                                    </p>

                                    <div class="review-progress-list mb-3">
                                        @foreach ($criteria as $criterion)
                                            <div class="ovr-progrs-div d-flex align-items-center justify-content-between mb-2">
                                                <p class="m-0" style="font-size: 12px; font-weight: 500">{{ $criterion->name }}</p>
                                                <div class="prgs_br d-flex align-items-center" style="flex: 1; max-width: 60%; justify-content: flex-end;">
                                                    <progress class="progress-bar w-100" value="{{ $criterion->average_rating * 20 }}" max="100" style="height: 8px;"></progress>
                                                    <span style="font-size: 12px; font-weight: 600; color: #333; min-width: 35px; text-align: right;">{{ formatRating($criterion->average_rating) }}</span>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>

                                    @if(isset($recommendPercent) && $recommendPercent > 0)
                                        <div class="recommendation-rate my-3 py-3" style="border-bottom:1px solid #f0f0f0; border-top: 1px solid #f0f0f0; display: flex; justify-content: space-between; align-items: center;">
                                            <span style="font-weight: 600; color: #002347; font-size: 14px;">Recommended by users</span>
                                            <strong style="color: #002347; font-size: 14px; font-weight: 600;">{{ $recommendPercent }}%</strong>
                                        </div>
                                    @endif
                                @endif

                                <div class="do-you-recommend" style="display: flex; justify-content: space-between; align-items: center;">
                                    <span style="font-weight: 600; color: #002347; font-size: 14px;">{{ get_recommend_question($bName) }}</span>
                                    <div style="display: flex; gap: 8px;">
                                        @auth
                                            <a href="javascript:void(0)" onclick="Livewire.dispatch('openReviewModal', { businessId: {{ $business->id }}, recommend: true })" style="width: 30px; height: 30px; border-radius: 50%; background-color:  #007bff  ; color: white; display: flex; align-items: center; justify-content: center; text-decoration: none;" onmouseover="this.style.backgroundColor='#033b74';" onmouseout="this.style.backgroundColor=' #007bff    ';">
                                                <i class="fas fa-thumbs-up"></i>
                                            </a>
                                            <a href="javascript:void(0)" onclick="Livewire.dispatch('openReviewModal', { businessId: {{ $business->id }}, recommend: false })" style="width: 30px; height: 30px; border-radius: 50%; background-color:  #007bff     ; color: white; display: flex; align-items: center; justify-content: center; text-decoration: none;" onmouseover="this.style.backgroundColor='#033b74';" onmouseout="this.style.backgroundColor=' #007bff   ';">
                                                <i class="fas fa-thumbs-down"></i>
                                            </a>
                                        @else
                                            <a href="javascript:void(0)" onclick="Livewire.dispatch('openReviewModal', { businessId: {{ $business->id }}, recommend: true })" style="width: 30px; height: 30px; border-radius: 50%; background-color:  #007bff  ; color: white; display: flex; align-items: center; justify-content: center; text-decoration: none;" onmouseover="this.style.backgroundColor='#033b74';" onmouseout="this.style.backgroundColor=' #007bff    ';">
                                                <i class="fas fa-thumbs-up"></i>
                                            </a>
                                            <a href="javascript:void(0)" onclick="Livewire.dispatch('openReviewModal', { businessId: {{ $business->id }}, recommend: false })" style="width: 30px; height: 30px; border-radius: 50%; background-color:  #007bff     ; color: white; display: flex; align-items: center; justify-content: center; text-decoration: none;" onmouseover="this.style.backgroundColor='#033b74';" onmouseout="this.style.backgroundColor=' #007bff   ';">
                                                <i class="fas fa-thumbs-down"></i>
                                            </a>
                                        @endauth
                                    </div>
                                </div>
                            </div>
                        </div>
                        @endif

                        <!-- At a glance Box (Exact structure from product_detail.blade.php) -->
                        @php
                            $glanceResolved = \App\Services\ContentTemplateService::resolveBusinessSection($business, 'profile_at_a_glance', $lang_id ?? getCurrentLanguageID());
                            $glanceHeadline = !empty($glanceResolved['headline']) 
                                ? $glanceResolved['headline'] 
                                : (($business->translations->first()->name ?? $business->name ?? '') . ' at a glance');
                            $glanceLabels = $business->getGlanceLabels($lang_id ?? getCurrentLanguageID());
                            $mainOfferingLabel = static_text('main_offering') ?: 'Main offering';
                            $suitableForLabel = static_text('suitable_for') ?: 'Suitable for';
                            $opt3Label = !empty($glanceLabels['option_3']) ? $glanceLabels['option_3'] : null;
                            $opt4Label = !empty($glanceLabels['option_4']) ? $glanceLabels['option_4'] : null;

                            $bTransGlance = $business->translations->where('lang_id', $lang_id ?? getCurrentLanguageID())->first() 
                                ?? ($business->translations->where('language_id', $lang_id ?? getCurrentLanguageID())->first() ?? $business->translations->first());
                            $mainOfferingVal = $bTransGlance->main_offering ?? null;
                            $suitableForVal = $bTransGlance->suitable_for ?? null;
                            $opt3Val = $bTransGlance->glance_option_3 ?? null;
                            $opt4Val = $bTransGlance->glance_option_4 ?? null;
                            $hasGlanceData = !empty($mainOfferingVal) || !empty($suitableForVal) || (!empty($opt3Label) && !empty($opt3Val)) || (!empty($opt4Label) && !empty($opt4Val));
                        @endphp

                        @if($hasGlanceData)
                        <div class="main_feature_lg business-glance-card-wrapper">
                            <style>
                                .business-glance-list .glance-item {
                                    display: flex;
                                    align-items: flex-start;
                                    justify-content: space-between;
                                    gap: 16px;
                                    padding: 11px 0;
                                    border-bottom: 1px solid #f0f0f0;
                                }
                                .business-glance-list .glance-item:last-child {
                                    border-bottom: none;
                                    padding-bottom: 0;
                                }
                                .business-glance-list .glance-item:first-child {
                                    padding-top: 4px;
                                }
                                .business-glance-list .glance-label {
                                    font-weight: 600;
                                    font-size: 13.5px;
                                    color: #1e3050;
                                    flex: 0 0 35%;
                                    min-width: 110px;
                                    line-height: 1.4;
                                }
                                .business-glance-list .glance-value {
                                    font-size: 13px;
                                    color: #475569;
                                    line-height: 1.45;
                                    flex: 1;
                                    text-align: left;
                                }
                            </style>
                            <div class="feture_box boxshadow_border bg-white" style="border-radius: 14px; padding: 22px 24px; border: 1px solid #eef2f6; box-shadow: 0 2px 10px rgba(0,35,71,0.04);">
                                <div class="business-glance-header pb-3 mb-2" style="border-bottom: 1px solid #f0f0f0;">
                                    <h3 class="size20 big-bld m-0" style="color: #002347; font-weight: 700; font-size: 19px;">
                                        {{ $glanceHeadline }}
                                    </h3>
                                </div>
                                <div class="business-glance-list">
                                    @if(!empty($mainOfferingVal))
                                    <div class="glance-item">
                                        <span class="glance-label">{{ $mainOfferingLabel }}</span>
                                        <span class="glance-value">{{ $mainOfferingVal }}</span>
                                    </div>
                                    @endif
                                    @if(!empty($suitableForVal))
                                    <div class="glance-item">
                                        <span class="glance-label">{{ $suitableForLabel }}</span>
                                        <span class="glance-value">{{ $suitableForVal }}</span>
                                    </div>
                                    @endif
                                    @if(!empty($opt3Label) && !empty($opt3Val))
                                    <div class="glance-item">
                                        <span class="glance-label">{{ $opt3Label }}</span>
                                        <span class="glance-value">{{ $opt3Val }}</span>
                                    </div>
                                    @endif
                                    @if(!empty($opt4Label) && !empty($opt4Val))
                                    <div class="glance-item">
                                        <span class="glance-label">{{ $opt4Label }}</span>
                                        <span class="glance-value">{{ $opt4Val }}</span>
                                    </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                        @endif

                        <!-- 2. Highlighted Reviews Card -->
                        @php
                            $topReviews = $business->reviews ? $business->reviews->whereIn('status', ['published', 'active']) : collect();
                            if ($topReviews->isEmpty() && $business->reviews) {
                                $topReviews = $business->reviews;
                            }
                        @endphp
                        @if($hasUserRatings && $topReviews && $topReviews->count() > 0)
                        <div class="main_feature_lg">
                            <div class="feture_box review-breakdown-box">
                                <div class="review-header-box top_review_bx" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 15px; padding-bottom: 15px; border-bottom: 1px solid #f0f0f0;">
                                    <h2 class="size22 big-bld m-0">Highlighted reviews</h2>
                                    <a href="#section14" class="view-review-link">
                                        {{ static_text('go_to_reviews_link') ?: 'Go to reviews' }}
                                    </a>
                                </div>

                                @foreach($topReviews->take(2) as $review)
                                    <div class="sidebar-review-card {{ !$loop->last ? 'pb-4 mb-4' : '' }}" style="{{ !$loop->last ? 'border-bottom: 1px solid #f0f0f0;' : '' }}">
                                        <div class="review-header" style="display: flex; justify-content: space-between; align-items: flex-start; width: 100%;">
                                            <div class="review-user" style="display: flex; align-items: center; gap: 12px;">
                                                <a href="{{ optional($review->user)->profileUrl() ?? route('user.profile', ['id' => $review->user_id]) }}" style="text-decoration: none;">
                                                @if($review->user && $review->user->profile_image && $review->user->profile_image !== 'front/img/default.png')
                                                    <img src="{{ asset($review->user->profile_image) }}"
                                                        class="rounded-circle"
                                                        style="width: 42px; height: 42px; object-fit: cover;"
                                                        alt="User Image">
                                                @else
                                                    <div style="width: 42px; height: 42px; border-radius: 50%; background-color: #002347; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                                        <span style="color: white; font-weight: bold; font-size: 17px;">
                                                            @if ($review->user && $review->user->user_type === 'admin')
                                                                {{ strtoupper(substr($review->public_name ?? 'P', 0, 1)) }}
                                                            @else
                                                                {{ strtoupper(substr($review->user->first_name ?? ($review->user->name ?? 'A'), 0, 1)) }}
                                                            @endif
                                                        </span>
                                                    </div>
                                                @endif
                                                </a>

                                                <div>
                                                    <p style="margin: 0; font-weight: 600;">
                                                        @if ($review->user && $review->user->user_type === 'admin')
                                                            {{ $review->public_name ?? 'Public' }}
                                                        @else
                                                            
                                                        @if($review->user)
                                                            <a href="{{ optional($review->user)->profileUrl() ?? route('user.profile', ['id' => $review->user_id]) }}" style="color: inherit; text-decoration: none;">
                                                                {{ $review->user->displayName() }}
                                                            </a>
                                                        @else
                                                            Anonymous
                                                        @endif
        
                                                        @endif
                                                    </p>
                                                    @if($review->user && $review->user->job_title)
                                                        <div style="font-size: 12px; color: #5b6b7a; line-height:1;">{{ $review->user->job_title }}</div>
                                                    @endif
                                                </div>
                                            </div>

                                            <div style="text-align: right; flex-shrink: 0;">
                                                @if($review->created_at)
                                                    <span class="text-muted" style="font-size: 12px; white-space: nowrap; font-weight: 400;">{{ $review->created_at->diffForHumans() }}</span>
                                                @endif
                                            </div>
                                        </div>

                                        @if($review->translations && $review->translations->first() && $review->translations->first()->title)
                                            <p class="sidebar-review-card-p">
                                                {{ $review->translations->first()->title }}
                                            </p>
                                        @endif

                                        @if($hasUserRatings)
                                        <div class="d-flex align-items-center gap-1 mb-2" style="margin-top: 4px;">
                                            @for($i = 1; $i <= 5; $i++)
                                                @if($i <= floor($review->rating))
                                                    <i class="fas fa-star text-warning" style="font-size: 13px;"></i>
                                                @elseif($i - 0.5 <= $review->rating)
                                                    <i class="fas fa-star-half-alt text-warning" style="font-size: 13px;"></i>
                                                @else
                                                    <i class="far fa-star text-warning" style="font-size: 13px;"></i>
                                                @endif
                                            @endfor
                                        </div>
                                        @endif

                                        @if($review->translations && $review->translations->first() && $review->translations->first()->description)
                                            <p>
                                                {{ \Illuminate\Support\Str::limit(strip_tags($review->translations->first()->description), 110) }}
                                            </p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        @endif

                        <!-- 3. More about Business Sub-pages Card -->
                        <div class="main_feature_lg">
                            <x-more-about-business :business="$business" current="reviews" />
                        </div>

                        <!-- 4. Sticky Sidebar Navigation Card — LAST item, sticks as you scroll (Desktop only) -->
                        @push('styles')
                        <style>
                            #stickySidebarNav .sticky-nav-header {
                                max-height: 0;
                                opacity: 0;
                                overflow: hidden;
                                margin-bottom: 0 !important;
                                padding-bottom: 0 !important;
                                border-bottom: 1px solid transparent !important;
                                pointer-events: none;
                                transition: max-height 0.22s ease, opacity 0.2s ease, padding-bottom 0.22s ease, margin-bottom 0.22s ease, border-color 0.22s ease;
                            }
                            #stickySidebarNav:not(.is-stuck) .sticky-nav-links {
                                margin-top: 0 !important;
                            }
                            #stickySidebarNav.is-stuck .sticky-nav-header {
                                max-height: 220px;
                                opacity: 1;
                                margin-bottom: 0 !important;
                                padding-bottom: 16px !important;
                                border-bottom-color: #e4e4e4 !important;
                                pointer-events: auto;
                            }
                            #stickySidebarNav .sticky-nav-logo {
                                margin-bottom: 0 !important;
                            }
                            #stickySidebarNav .sticky-nav-header .btn-orng {
                                margin-top: 12px !important;
                                margin-bottom: 0 !important;
                            }
                            #stickySidebarNav .sticky-nav-links {
                                margin: 8px 0 !important;
                            }
                            #stickySidebarNav .sticky-nav-item {
                                padding: 8px 14px;
                            }
                            #stickySidebarNav .sticky-nav-footer {
                                margin-top: 0 !important;
                                padding-top: 16px !important;
                            }
                            #stickySidebarNav .sticky-nav-footer .btn-write-review-link {
                                border-radius: var(--radius-sm, 8px) !important;
                            }
                        </style>
                        @endpush
                        <div class="main_feature_lg sticky-sidebar-nav-wrapper d-none d-lg-block" id="stickySidebarNavWrapper">
                            <div class="feture_box review-breakdown-box sticky-sidebar-nav-card" id="stickySidebarNav" style="max-height: 25rem;">
                                <div class="sticky-nav-header text-center">
                                    <div class="sticky-nav-logo mb-2 d-flex align-items-center" style="gap: 10px;">
                                        <div class="top-product-medium-logo">
                                            <x-business-logo :business="$business" />
                                        </div>
                                        <div class="sticky-wrap-mf">
                                            <p class="sticky-nav-title mb-1" style="font-size: 17px; font-weight: 700; color: #002347;">
                                                {{ $business->translations->first()->name ?? '' }}
                                            </p>
                                            @if ($averageRating !== null)
                                                <div class="rating-group sticky-nav-rating">
                                                    <span>{{ formatRating($averageRating) }}</span>
                                                    <div class="rating-star">
                                                        @for ($i = 1; $i <= 5; $i++)
                                                            @if ($i <= floor($averageRating))
                                                                <i class="fas fa-star"></i>
                                                            @elseif ($i - 0.5 <= $averageRating)
                                                                <i class="fas fa-star-half-alt"></i>
                                                            @else
                                                                <i class="far fa-star"></i>
                                                            @endif
                                                        @endfor
                                                    </div>
                                                    @if ($hasUserRatings)
                                                        <span>({{ $ratingCount }})</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    </div>

                                    @if ($business->isAffiliatedForCountry() && $business->getTrackedUrl())
                                        <a href="{{ $business->getTrackedUrl() }}"
                                            data-track="{{ json_encode([
                                                'type' => 'click',
                                                'business_id' => $business->id,
                                                'action' => 'visit_website',
                                                'label' => 'Visit Website',
                                            ]) }}"
                                            target="_blank" rel="sponsored" class="btn-orng cta cta_orange w-100 mb-3"
                                            style="font-size: 14px; font-weight: 600; padding: 9px 18px; display: flex; align-items: center; justify-content: center; text-decoration: none;">
                                            {{ static_text('visit_website') ?: 'Visit website' }} <i class="fas fa-external-link-alt ms-2" style="font-size: 11px;"></i>
                                        </a>
                                    @endif
                                </div>

                                <div class="sticky-nav-links">
                                    <a href="#section1" class="sticky-nav-item active" data-target="section1">
                                        <span>Description</span>
                                    </a>
                                    @if((isset($aggregatedPros) && count($aggregatedPros) > 0) || (isset($aggregatedCons) && count($aggregatedCons) > 0) || (isset($pros) && $pros->count() > 0) || (isset($cons) && $cons->count() > 0))
                                        <a href="#section-pros-cons" class="sticky-nav-item" data-target="section-pros-cons">
                                            <span>Pros & Cons</span>
                                        </a>
                                    @endif
                                    <a href="#section14" class="sticky-nav-item" data-target="section14">
                                        <span>Reviews</span>
                                    </a>
                                    <a href="#sectionDiscussions" class="sticky-nav-item" data-target="sectionDiscussions">
                                        <span>Discussions</span>
                                    </a>
                                </div>

                                <div class="sticky-nav-footer border-top text-center">
                                    @auth
                                        <button type="button"
                                            onclick="Livewire.dispatch('openReviewModal', { businessId: {{ $business->id }} })"
                                            class="btn-write-review-link"
                                            style="background: transparent; border: none; color: #002347; font-weight: 600; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                                            <span style="text-decoration:none"><i class="fas fa-pencil-alt"></i></span> Write a review
                                        </button>
                                    @else
                                        <button href="javascript:void(0)"
                                            onclick="Livewire.dispatch('openReviewModal', { businessId: {{ $business->id }} })"
                                            class="btn-write-review-link"
                                            style="background: transparent; border: none; color: #003f7d; font-weight: 600; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; text-decoration: none;">
                                            <span style="text-decoration:none"><i class="fas fa-pencil-alt"></i></span> Write a review
                                        </button>
                                    @endauth
                                </div>
                            </div>
                        </div>

                        <!-- MOBILE STICKY BOTTOM NAV (From business detail) -->
                        <div class="mobile-sticky-bottom-nav d-lg-none d-flex align-items-center p-2" style="gap: 10px;">
                            <!-- Left side: Dropdown for current section -->
                            <div class="msbn-left dropup" style="flex: 1; min-width: 0;">
                                <button class="btn btn-light dropdown-toggle msbn-dropdown-toggle d-flex align-items-center justify-content-between" type="button" id="msbnCurrentSection" data-bs-toggle="dropdown" aria-expanded="false" style="width: 100%; text-align: left; background: #fdfdfd; color: #1e3050; font-weight: 600; font-size: 14px; border-radius: 8px;">
                                    <span id="msbn-active-text" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ static_text('tab_description') ?: 'Description' }}</span>
                                </button>
                                <ul class="dropdown-menu msbn-dropdown-menu w-100" aria-labelledby="msbnCurrentSection" style="border-radius: 8px; box-shadow: 0 -4px 12px rgba(0,0,0,0.1); border: 1px solid #e2e8f0; margin-bottom: 10px; min-width: 100%;">
                                    <li><a class="dropdown-item msbn-item active" href="#section1" data-target="section1">{{ static_text('tab_description') ?: 'Description' }}</a></li>
                                    @if((isset($aggregatedPros) && count($aggregatedPros) > 0) || (isset($aggregatedCons) && count($aggregatedCons) > 0) || (isset($pros) && $pros->count() > 0) || (isset($cons) && $cons->count() > 0))
                                        <li><a class="dropdown-item msbn-item" href="#section-pros-cons" data-target="section-pros-cons">{{ static_text('pros_cons_label') ?: 'Pros & Cons' }}</a></li>
                                    @endif
                                    <li><a class="dropdown-item msbn-item" href="#section14" data-target="section14">{{ static_text('tab_reviews') ?: 'Reviews' }}</a></li>
                                    <li><a class="dropdown-item msbn-item" href="#sectionDiscussions" data-target="sectionDiscussions">{{ static_text('tab_discussions') ?: 'Discussions' }}</a></li>
                                </ul>
                            </div>

                            <!-- Right side: Visit CTA or Write Review -->
                            <div class="msbn-right" style="flex: 1; min-width: 0;">
                                @if ($business->isAffiliatedForCountry() && $business->getTrackedUrl())
                                    <a href="{{ $business->getTrackedUrl() }}"
                                        data-track="{{ json_encode([
                                            'type' => 'click',
                                            'business_id' => $business->id,
                                            'action' => 'visit_website',
                                            'label' => 'Visit Website',
                                        ]) }}"
                                        target="_blank" rel="sponsored" class="btn btn-orng cta cta_orange w-100 shadow-sm" style="border-radius: 8px; font-weight: 600; font-size: 14px; padding: 10px; display: flex; align-items: center; justify-content: center; text-decoration: none; color: #fdfdfd;">
                                        {{ static_text('visit_website') ?: 'Visit website' }} <i class="fas fa-external-link-alt ms-2" style="font-size: 12px;"></i>
                                    </a>
                                @else
                                    <a href="javascript:void(0)"
                                        onclick="Livewire.dispatch('openReviewModal', { businessId: {{ $business->id }} })"
                                        class="btn btn-primary w-100 shadow-sm" style="border-radius: 8px; font-weight: 600; font-size: 14px; padding: 10px; display: flex; align-items: center; justify-content: center; text-decoration: none;">
                                        <i class="fas fa-pencil-alt me-2" style="font-size: 12px;"></i> Write a review
                                    </a>
                                @endif
                            </div>
                        </div>

                        <style>
                            @media (max-width: 991px) {
                                body {
                                    padding-bottom: 75px !important;
                                }
                            }
                        </style>

                    </div>
                </div>

            </div>

        </div>
    </div>
</section>

@livewire('add-review')

@if(auth()->check() && session()->has('pending_review_business_id'))
    @php
        $pendingBusId = session('pending_review_business_id');
        $pendingRec = session('pending_review_recommend');
        session()->forget(['pending_review_business_id', 'pending_review_recommend']);
    @endphp
    <script>
        (function() {
            let attempts = 0;
            function triggerPendingReviewModal() {
                attempts++;
                if (window.Livewire) {
                    if (typeof Livewire.dispatch === 'function') {
                        Livewire.dispatch('openReviewModal', { businessId: {{ $pendingBusId }}, recommend: {{ json_encode($pendingRec) }} });
                    } else if (typeof Livewire.emit === 'function') {
                        Livewire.emit('openReviewModal', {{ $pendingBusId }}, {{ json_encode($pendingRec) }});
                    }
                }
                if (attempts < 5) {
                    setTimeout(triggerPendingReviewModal, 500);
                }
            }
            if (document.readyState === 'complete' || document.readyState === 'interactive') {
                setTimeout(triggerPendingReviewModal, 300);
            } else {
                document.addEventListener('DOMContentLoaded', function() {
                    setTimeout(triggerPendingReviewModal, 300);
                });
            }
        })();
    </script>
@endif

@endsection

@push('scripts')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<script>
    $(document).ready(function () {
        // Translation Toggle
        $(document).on('click', '.btn-toggle-translation', function () {
            const button = $(this);
            const reviewId = button.data('review-id');
            const languageId = button.data('language-id');
            const type = button.data('type');
            const card = button.closest('.review-card');
            const reviewTextContainer = card.find('.review-text');

            const currentMode = button.data('mode') || 'original';

            if (currentMode === 'translation') {
                const originalText = button.data('original-text');
                reviewTextContainer.text(originalText);
                button.text('View Translation');
                button.data('mode', 'original');
                return;
            }

            if (!button.data('original-text')) {
                button.data('original-text', reviewTextContainer.text());
            }

            const cachedTranslation = button.data('cached-translation');
            if (cachedTranslation) {
                reviewTextContainer.text(cachedTranslation);
                button.text('View Original');
                button.data('mode', 'translation');
                return;
            }

            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });

            $.ajax({
                url: `/{{ app()->getLocale() }}/review/translation`,
                type: 'POST',
                data: {
                    review_id: reviewId,
                    language_id: languageId,
                    type: type
                },
                success: function (response) {
                    if (response.translated) {
                        reviewTextContainer.text(response.translated);
                        button.text('View Original');
                        button.data('cached-translation', response.translated);
                        button.data('mode', 'translation');
                    } else {
                        alert("{{ static_text('error_translation_unavailable') ?: 'Translation not available.' }}");
                        button.text('View Translation');
                        button.data('mode', 'original');
                    }
                },
                error: function () {
                    alert('Error fetching translation.');
                    button.text('View Translation');
                    button.data('mode', 'original');
                }
            });
        });
    });
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const checkboxes = document.querySelectorAll('.rating-filter-checkbox');
    const clearBtn = document.getElementById('clear-filters');
    const filterBadge = document.getElementById('filter-count-badge');
    const container = document.getElementById('reviews-list-container');
    let currentSortValue = '{{ request("sort", "recent") }}';

        // Unified Sticky Navigation (Desktop & Mobile): Active on Scroll & Smooth Click
    const desktopLinks = document.querySelectorAll('.sticky-nav-links .sticky-nav-item');
    const mobileLinks = document.querySelectorAll('.msbn-item');
    const mobileActiveText = document.getElementById('msbn-active-text');

    const navSectionTargets = [
        { id: 'section1', target: 'section1' },
        { id: 'section-pros-cons', target: 'section-pros-cons' },
        { id: 'section14', target: 'section14' },
        { id: 'sectionDiscussions', target: 'sectionDiscussions' }
    ];

    function isTargetMatch(link, targetKey) {
        const dataTarget = link.getAttribute('data-target');
        const href = link.getAttribute('href');
        const hrefClean = href ? href.replace('#', '') : '';

        if (targetKey === 'section1') {
            return dataTarget === 'section1' || dataTarget === 'top' || href === '#top' || href === '#section1' || hrefClean === 'top' || hrefClean === 'section1';
        }

        return dataTarget === targetKey || href === '#' + targetKey || hrefClean === targetKey;
    }

    function setActiveNav(targetKey) {
        if (!targetKey) return;

        desktopLinks.forEach(link => {
            if (isTargetMatch(link, targetKey)) {
                link.classList.add('active');
            } else {
                link.classList.remove('active');
            }
        });

        mobileLinks.forEach(link => {
            if (isTargetMatch(link, targetKey)) {
                link.classList.add('active');
                if (mobileActiveText) {
                    mobileActiveText.textContent = link.textContent.trim();
                }
            } else {
                link.classList.remove('active');
            }
        });
    }

    let isManualScrolling = false;
    let manualScrollTimer = null;

    function updateActiveOnScroll() {
        if (isManualScrolling) return;

        const scrollY = window.pageYOffset || document.documentElement.scrollTop;
        const windowHeight = window.innerHeight;
        const docHeight = document.documentElement.scrollHeight;

        const visibleSections = [];
        navSectionTargets.forEach(item => {
            const el = document.getElementById(item.id);
            if (el && el.offsetParent !== null) {
                visibleSections.push({
                    id: item.id,
                    target: item.target,
                    top: el.getBoundingClientRect().top + scrollY
                });
            }
        });

        if (visibleSections.length === 0) return;

        // 1. Near the very top of page
        if (scrollY < 200) {
            setActiveNav(visibleSections[0].target);
            return;
        }

        // 2. Near the bottom of page
        if (windowHeight + scrollY >= docHeight - 80) {
            setActiveNav(visibleSections[visibleSections.length - 1].target);
            return;
        }

        // 3. Section based on viewport offset (130px header offset)
        const currentPos = scrollY + 130;
        let activeTarget = visibleSections[0].target;

        for (let i = 0; i < visibleSections.length; i++) {
            if (currentPos >= visibleSections[i].top) {
                activeTarget = visibleSections[i].target;
            } else {
                break;
            }
        }

        setActiveNav(activeTarget);
    }

    function handleNavClick(e) {
        const dataTarget = this.getAttribute('data-target');
        const href = this.getAttribute('href');
        const targetAttr = dataTarget || (href ? href.replace('#', '') : '');

        if (!targetAttr) return;

        let targetEl = null;
        let targetKey = targetAttr;

        if (targetAttr === 'top' || targetAttr === 'section1') {
            targetEl = document.getElementById('section1') || document.body;
            targetKey = 'section1';
        } else {
            targetEl = document.getElementById(targetAttr);
        }

        if (targetEl) {
            e.preventDefault();
            setActiveNav(targetKey);

            isManualScrolling = true;
            clearTimeout(manualScrollTimer);
            manualScrollTimer = setTimeout(() => {
                isManualScrolling = false;
            }, 800);

            const headerOffset = 90;
            let offsetPosition = 0;

            if (targetAttr === 'top' && !document.getElementById('section1')) {
                offsetPosition = 0;
            } else {
                offsetPosition = targetEl.getBoundingClientRect().top + (window.pageYOffset || document.documentElement.scrollTop) - headerOffset;
            }

            window.scrollTo({
                top: Math.max(0, offsetPosition),
                behavior: 'smooth'
            });

            if (window.history && window.history.pushState) {
                window.history.pushState(null, null, '#' + (targetAttr === 'section1' ? 'top' : targetAttr));
            }
        }
    }

    desktopLinks.forEach(link => link.addEventListener('click', handleNavClick));
    mobileLinks.forEach(link => link.addEventListener('click', handleNavClick));

    window.addEventListener('scroll', updateActiveOnScroll, { passive: true });
    window.addEventListener('resize', updateActiveOnScroll, { passive: true });
    updateActiveOnScroll();
        });
    }

    // JS Sticky Sidebar: makes nav card stick after scrolling past its natural position
    (function() {
        var wrapper = document.getElementById('stickySidebarNavWrapper');
        var card    = document.getElementById('stickySidebarNav');
        if (!wrapper || !card) return;

        var NAVBAR_HEIGHT = 90;
        var originalTop   = null;
        var originalLeft  = null;
        var originalWidth = null;
        var isFixed       = false;

        function computeOriginals() {
            if (window.innerWidth < 992) {
                if (isFixed) {
                    card.style.cssText = '';
                    card.classList.remove('is-stuck');
                    wrapper.style.height = '';
                    isFixed = false;
                }
                return;
            }
            // Always reset to natural flow before measuring
            if (isFixed) {
                card.style.cssText = '';
                card.classList.remove('is-stuck');
                wrapper.style.height = '';
                isFixed = false;
            }
            var rect      = wrapper.getBoundingClientRect();
            originalTop   = rect.top + window.scrollY;
            originalLeft  = rect.left;                    // left offset from viewport — scrollbar-safe
            originalWidth = rect.width;                   // use rect.width not offsetWidth
        }

        function onScroll() {
            if (window.innerWidth < 992) {
                if (isFixed) {
                    card.style.cssText = '';
                    card.classList.remove('is-stuck');
                    wrapper.style.height = '';
                    isFixed = false;
                }
                return;
            }
            if (originalTop === null) computeOriginals();
            var scrollY       = window.scrollY;
            var shouldBeFixed = (scrollY + NAVBAR_HEIGHT) > originalTop;

            if (shouldBeFixed && !isFixed) {
                isFixed = true;
                wrapper.style.height = card.offsetHeight + 'px';  // hold layout space
                card.classList.add('is-stuck');
                card.style.cssText   =
                    'position:fixed !important;' +
                    'top:' + NAVBAR_HEIGHT + 'px !important;' +
                    'left:' + originalLeft + 'px !important;' +
                    'width:' + originalWidth + 'px !important;' +
                    'z-index:50 !important;' +
                    'max-height:440px !important;' +
                    'box-sizing:border-box !important;';
            } else if (!shouldBeFixed && isFixed) {
                isFixed = false;
                card.classList.remove('is-stuck');
                card.style.cssText   = '';
                wrapper.style.height = '';
            }
        }

        window.addEventListener('resize', function() { originalTop = null; onScroll(); });
        window.addEventListener('scroll', onScroll, { passive: true });
        window.addEventListener('load', function() { computeOriginals(); onScroll(); });
    })();

    // Sort Dropdown option selection
    document.querySelectorAll('.review-sort-option').forEach(optionBtn => {
        optionBtn.addEventListener('click', function (e) {
            e.preventDefault();
            const sortVal = this.dataset.sortValue;
            const sortLbl = this.dataset.sortLabel;

            currentSortValue = sortVal;
            const labelEl = document.getElementById('current-sort-label');
            if (labelEl) labelEl.textContent = sortLbl;

            // Update checkmarks
            document.querySelectorAll('.review-sort-option').forEach(btn => {
                btn.classList.remove('is-selected');
                const check = btn.querySelector('.sort-check-icon');
                if (check) check.classList.add('d-none');
            });
            this.classList.add('is-selected');
            const check = this.querySelector('.sort-check-icon');
            if (check) check.classList.remove('d-none');

            // Close dropdown
            const dropdownBtn = document.getElementById('reviewSortDropdownBtn');
            if (dropdownBtn && typeof bootstrap !== 'undefined' && bootstrap.Dropdown) {
                const instance = bootstrap.Dropdown.getInstance(dropdownBtn) || new bootstrap.Dropdown(dropdownBtn);
                instance.hide();
            }

            fetchReviews();
        });
    });

    // Rating Checkbox changes
    checkboxes.forEach(cb => {
        cb.addEventListener('change', function() {
            updateFilterUi();
            fetchReviews();
        });
    });

    if (clearBtn) {
        clearBtn.addEventListener('click', function() {
            checkboxes.forEach(cb => cb.checked = false);
            updateFilterUi();
            fetchReviews();
        });
    }

    // AJAX Pagination clicks
    $(document).on('click', '#reviews-list-container .btn-pages a.pagination-btn', function (e) {
        e.preventDefault();
        const url = $(this).attr('href');
        if (url) {
            fetchReviews(url);
        }
    });

    function updateFilterUi() {
        const checkedList = Array.from(checkboxes).filter(cb => cb.checked);
        const count = checkedList.length;

        if (clearBtn) {
            clearBtn.style.display = count > 0 ? 'inline' : 'none';
        }
        if (filterBadge) {
            if (count > 0) {
                filterBadge.textContent = count;
                filterBadge.classList.remove('d-none');
            } else {
                filterBadge.classList.add('d-none');
            }
        }
    }

    function fetchReviews(customUrl) {
        const selectedStars = Array.from(checkboxes)
            .filter(cb => cb.checked)
            .map(cb => cb.value);

        if (container) container.style.opacity = '0.5';

        const url = new URL(customUrl || window.location.href);
        url.searchParams.set('sort', currentSortValue);
        if (selectedStars.length > 0) {
            url.searchParams.set('stars', selectedStars.join(','));
        } else {
            url.searchParams.delete('stars');
        }

        fetch(url.toString(), {
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => response.text())
        .then(html => {
            if (container) {
                container.innerHTML = html;
                container.style.opacity = '1';
            }
            window.history.pushState({}, '', url.toString());
            if (typeof AOS !== 'undefined') {
                AOS.refresh();
            }
        })
        .catch(err => {
            console.error('Error fetching reviews:', err);
            if (container) container.style.opacity = '1';
        });
    }

    updateFilterUi();
});

function toggleSection14ReviewBreakdown() {
    if (window.innerWidth >= 768) return;

    const content = document.getElementById('section14ReviewBreakdownContent');
    const chevron = document.querySelector('.section14-rating-chevron');
    if (!content) return;

    const isExpanded = content.getAttribute('data-expanded') === 'true';

    if (isExpanded) {
        content.style.maxHeight = '0px';
        content.style.opacity = '0';
        content.setAttribute('data-expanded', 'false');
        if (chevron) {
            chevron.style.transform = 'rotate(0deg)';
            chevron.style.color = '#64748b';
        }
    } else {
        content.style.maxHeight = (content.scrollHeight + 50) + 'px';
        content.style.opacity = '1';
        content.setAttribute('data-expanded', 'true');
        if (chevron) {
            chevron.style.transform = 'rotate(180deg)';
            chevron.style.color = '#002347';
        }
    }
}

function openReviewReportModal(reviewId) {
    @if(!auth()->check())
        if(typeof openLoginModal === 'function') {
            openLoginModal();
        } else {
            window.location.href = "{{ route('login') }}";
        }
        return;
    @endif

    // Reset state
    document.getElementById('reportReviewModalId').value = reviewId;
    document.getElementById('reportReviewReason').value = '';
    document.getElementById('reportReviewDetails').value = '';
    document.getElementById('reportReviewDetailsWrapper').style.display = 'none';
    document.getElementById('submitReviewReportBtn').disabled = true;
    document.getElementById('submitReviewReportBtn').style.opacity = '0.5';

    // Deselect all option cards
    document.querySelectorAll('.report-review-option-card').forEach(c => c.classList.remove('selected'));

    const modalEl = document.getElementById('reportReviewModal');
    const modal = new bootstrap.Modal(modalEl);
    modal.show();
}

function selectReviewReportReason(reason, card) {
    document.getElementById('reportReviewReason').value = reason;

    // Highlight selected card
    document.querySelectorAll('.report-review-option-card').forEach(c => c.classList.remove('selected'));
    card.classList.add('selected');

    // Show details textarea
    document.getElementById('reportReviewDetailsWrapper').style.display = 'block';

    // Enable submit
    const btn = document.getElementById('submitReviewReportBtn');
    btn.disabled = false;
    btn.style.opacity = '1';
}

function submitReviewReport() {
    const reviewId = document.getElementById('reportReviewModalId').value;
    const reason = document.getElementById('reportReviewReason').value;
    const details = document.getElementById('reportReviewDetails').value;
    const submitBtn = document.getElementById('submitReviewReportBtn');

    submitBtn.disabled = true;
    submitBtn.textContent = 'Submitting...';

    fetch('/review/report', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({
            review_id: reviewId,
            report_reason: reason,
            report_details: details
        })
    })
    .then(response => response.json())
    .then(data => {
        submitBtn.disabled = false;
        submitBtn.textContent = 'Submit report';

        if (data.success) {
            const modalEl = document.getElementById('reportReviewModal');
            const modal = bootstrap.Modal.getInstance(modalEl);
            modal.hide();
            alert(data.message || 'Report submitted successfully!');
        } else if (data.require_login) {
            alert(data.message || 'Please sign in.');
        } else {
            alert(data.message || 'An error occurred. Please try again.');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        submitBtn.disabled = false;
        submitBtn.textContent = 'Submit report';
        alert("{{ static_text('error_connection_issue') ?: 'An error occurred. Please check your connection.' }}");
    });
}
</script>
@endpush

<!-- Report Issue Modal -->
<div class="modal fade" id="reportReviewModal" tabindex="-1" aria-labelledby="reportReviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 480px;">
        <div class="modal-content" style="border-radius: 20px; border: none; box-shadow: 0 16px 40px rgba(0,0,0,0.14);">
            <div class="modal-header" style="border-bottom: 1px solid #f1f5f9; padding: 20px 24px 16px;">
                <div>
                    <h5 class="modal-title fw-bold m-0" id="reportReviewModalLabel" style="color: #002347; font-size: 18px;">Report a review</h5>
                    <p class="text-muted mb-0 mt-1" style="font-size: 13px;">Select the reason that best describes the issue</p>
                </div>
                <button type="button" class="modal-close" data-bs-dismiss="modal" aria-label="Close">✕</button>
            </div>
            <div class="modal-body" style="padding: 20px 24px;">
                <input type="hidden" id="reportReviewModalId">
                <input type="hidden" id="reportReviewReason">

                <!-- Radio option cards -->
                <div class="d-flex flex-column gap-2" id="reportReviewReasonOptions">
                    @foreach([
                        ['value' => 'Fake or fraudulent',   'icon' => 'fa-ban',              'desc' => 'The review appears to be fake or paid for'],
                        ['value' => 'Inappropriate content', 'icon' => 'fa-exclamation-triangle', 'desc' => 'Contains offensive language or hate speech'],
                        ['value' => 'Spam or advertising',  'icon' => 'fa-bullhorn',         'desc' => 'Promotional or irrelevant content'],
                        ['value' => 'Conflict of interest', 'icon' => 'fa-user-tie',         'desc' => 'Written by someone affiliated with the business'],
                        ['value' => 'Other issue',          'icon' => 'fa-comment-dots',     'desc' => 'Another problem not listed above']
                    ] as $opt)
                        <div class="report-review-option-card d-flex align-items-start gap-3 p-3" 
                             onclick="selectReviewReportReason('{{ $opt['value'] }}', this)"
                             style="border: 1px solid #e2e8f0; border-radius: 12px; cursor: pointer; ">
                            
                            <div class="report-check flex-shrink-0 mt-1" style="width: 20px; height: 20px; border: 2px solid #cbd5e1; border-radius: 50%; display: flex; align-items: center; justify-content: center; ">
                                <i class="fas fa-check" style="font-size: 10px; color: transparent;"></i>
                            </div>
                            
                            <div>
                                <h6 class="m-0" style="font-size: 14.5px; font-weight: 600; color: #1e293b; margin-bottom: 2px !important;">
                                    <i class="fas {{ $opt['icon'] }} me-1 text-muted" style="font-size: 13px;"></i> 
                                    {{ $opt['value'] }}
                                </h6>
                                <p class="text-muted m-0" style="font-size: 13px; line-height: 1.4;">{{ $opt['desc'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>

                <!-- Textarea (hidden initially) -->
                <div id="reportReviewDetailsWrapper" class="mt-4" style="display: none;">
                    <label class="form-label fw-bold" style="font-size: 13.5px; color: #334155;">Additional details (optional)</label>
                    <textarea id="reportReviewDetails" class="form-control" rows="3" placeholder="Please provide any additional context..." style="font-size: 14px; border-radius: 12px; padding: 12px; resize: none;"></textarea>
                </div>
            </div>
            <div class="modal-footer" style="border-top: 1px solid #f1f5f9; padding: 16px 24px;">
                <button type="button" class="btn btn-light rounded-pill-8 px-4" data-bs-dismiss="modal" style="font-size: 14px;">Cancel</button>
                <button type="button" class="blue-btn btn rounded-pill-8 px-4" id="submitReviewReportBtn" disabled style=" color: white; font-size: 14px; " onclick="submitReviewReport()">Submit report</button>
            </div>
        </div>
    </div>
</div>
<script>
    // Auto-open review modal when accessed via direct review link (?action=review)
    document.addEventListener('DOMContentLoaded', function() {
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('action') === 'review') {
            let attempts = 0;
            const checkLivewire = setInterval(function() {
                attempts++;
                if (window.Livewire) {
                    clearInterval(checkLivewire);
                    Livewire.dispatch('openReviewModal', { businessId: {{ $business->id }} });
                } else if (attempts > 30) {
                    clearInterval(checkLivewire);
                }
            }, 200);
        }
    });
</script>
<style>
  
</style>
