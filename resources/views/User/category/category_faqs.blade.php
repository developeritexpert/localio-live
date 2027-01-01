@extends('user_layout.master')
@push('styles')
    <style>
        .faq-top-list { margin: 8px -12px -16px; }
        .faq-top-list .top-biz-sidebar-item {
            padding: 16px 12px;
            border-radius: 8px;
        }
        .faq-top-list .top-biz-sidebar-item + .top-biz-sidebar-item {
            position: relative;
            margin-top: 16px;
        }
        .faq-top-list .top-biz-sidebar-item + .top-biz-sidebar-item::before {
            content: "";
            position: absolute;
            inset: -8px 12px auto;
            border-top: 1px solid #edf2f7;
        }
        .faq-top-list .top-biz-sidebar-item:hover,
        .faq-top-list .top-biz-sidebar-item:focus-visible {
            background: #f8fafc;
            box-shadow: none;
        }
        .faq-top-list .top-product-small-logo { width: 44px; height: 44px; border-radius: 8px; flex-shrink: 0; }
        .faq-top-list .business-initial-logo {
            width: 100%;
            height: 100%;
            font-size: 22px;
            font-weight: 700;
            line-height: 1;
            border-radius: 8px;
            background: #D9E7FE;
            color: #007BFF;
        }
        .faq-top-content, .faq-top-details { min-width: 0; }
        .faq-top-details { min-height: 44px; gap: 5px; justify-content: center; }
        .faq-top-name { font-size: 15px; font-weight: 700; line-height: 1.2; color: #002347; overflow-wrap: anywhere; }
        .faq-top-name:only-child { margin-block: auto !important; }
        .faq-top-rating { font-size: 13px; font-weight: 600; line-height: 1; color: #002347; }
        .faq-top-stars { gap: 2px; }
        .faq-top-stars, .faq-top-stars i { font-size: 12px; line-height: 1; color: var(--color-primary-orange, #fb5c28); }
        .faq-top-visit-btn {
            flex: 0 0 auto;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 8px 12px;
            border-radius: 8px;
            background: var(--color-primary-orange, #fb5c28);
            color: #ffffff !important;
            font-size: 12.5px;
            font-weight: 600;
            line-height: 1.2;
            text-decoration: none !important;
            white-space: nowrap;
        }
        .faq-top-visit-btn:hover,
        .faq-top-visit-btn:focus-visible {
            background: #e34d1d;
            color: #ffffff !important;
            text-decoration: none !important;
        }
        .faq-top-visit-btn i { font-size: 10px; }

      .top-rated-heading-sec {
        margin-top: 95px;
        padding-top: 30px;
        background-color: #f7f9fb;
        border-bottom: 1px solid #e2e8f0;
        }
      .recent-discussion-title-link {
        color: #002347 !important;
        text-decoration: none !important;
        cursor: pointer;
        display: inline-block;
        transition: color 0.15s ease, text-decoration 0.15s ease;
      }
      .recent-discussion-title-link:hover,
      .recent-discussion-title-link:focus {
        text-decoration: underline !important;
        color: #002347 !important;
      }
      .faq-tabs-scroll-shell {
        position: relative;
        margin-bottom: 30px;
      }
      .faq-tabs-scroll-shell .faq-category-nav {
        display: flex !important;
        flex-wrap: nowrap !important;
        align-items: center !important;
        width: 100%;
        overflow-x: auto !important;
        overflow-y: hidden !important;
        scroll-behavior: smooth;
        scrollbar-width: none !important;
        -ms-overflow-style: none !important;
        border-bottom: 1px solid #e2e8f0 !important;
        padding-bottom: 0 !important;
        margin-bottom: 0 !important;
      }
      .faq-tabs-scroll-shell .faq-category-nav::-webkit-scrollbar {
        display: none !important;
      }
      .faq-tabs-scroll-shell .faq-category-nav.has-scroll-right {
        padding-right: 40px !important;
      }
      .faq-tabs-scroll-shell .faq-category-nav.has-scroll-left {
        padding-left: 40px !important;
      }
      .faq-tabs-scroll-shell .faq-cat-tab {
        white-space: nowrap !important;
        flex-shrink: 0 !important;
        margin-bottom: 0 !important;
        border-bottom: 2px solid transparent !important;
        transition: color 0.15s ease, border-color 0.15s ease;
      }
      .faq-tabs-scroll-shell .faq-cat-tab:hover,
      .faq-tabs-scroll-shell .faq-cat-tab:focus-visible,
      .faq-tabs-scroll-shell .faq-cat-tab.active {
        color: var(--color-dark-blue-text, #002347) !important;
        border-bottom-color: var(--color-dark-blue-text, #002347) !important;
      }
      .faq-tabs-scroll-btn {
        position: absolute;
        top: 0;
        bottom: 1px;
        z-index: 2;
        border: none;
        padding: 0;
        width: 44px;
        display: none;
        align-items: center;
        cursor: pointer;
        color: #002347;
        transition: color 0.15s ease;
      }
      .faq-tabs-scroll-btn.is-visible {
        display: flex;
      }
      .faq-tabs-scroll-btn:hover {
        color: #214787;
      }
      .faq-tabs-scroll-next {
        right: 0;
        justify-content: flex-end;
        padding-right: 2px;
        background: linear-gradient(90deg, rgba(255, 255, 255, 0) 0%, #ffffff 55%);
      }
      .faq-tabs-scroll-prev {
        left: 0;
        justify-content: flex-start;
        padding-left: 2px;
        background: linear-gradient(270deg, rgba(255, 255, 255, 0) 0%, #ffffff 55%);
      }
    </style>
@endpush

@php
    $catSlug = $categoryTranslation->slug ?? $category->slug;
    $parentCatName = $parentTrans->name ?? ($parentCategory->name ?? null);
    $parentCatSlug = $parentTrans->slug ?? ($parentCategory->slug ?? null);
    $catDesc = strip_tags($categoryTranslation->description ?? '');
    $matchedLang = \App\Models\Language::where('lang_code', request()->segment(1))->first();
    $currentLangId = isset($lang_id) && $lang_id ? $lang_id : ($matchedLang ? $matchedLang->id : getCurrentLanguageID());
    $resolvedFaqMeta = \App\Services\MetaTagService::resolveCategoryFaqMeta($category, $currentLangId);
    $pageFaqTitle = !empty($faqMetaTitle) ? $faqMetaTitle : $resolvedFaqMeta['title'];
    $pageFaqDesc = !empty($faqMetaDesc) ? $faqMetaDesc : $resolvedFaqMeta['description'];
@endphp

@if(empty($faqs) || count($faqs) < 1)
@section('meta_robots', 'noindex, follow')
@endif

@section('meta_title', format_meta_text($pageFaqTitle))
@if(!empty($faqMetaDesc))
@section('meta_description', format_meta_text($pageFaqDesc))
@endif

@section('structured_data')
    @php
        $catBreadcrumbs = [
            ['name' => 'Home', 'url' => url('/' . app()->getLocale())],
        ];
        if (!empty($parentCatName) && !empty($parentCatSlug)) {
            $catBreadcrumbs[] = ['name' => $parentCatName, 'url' => route('category.detail', ['locale' => app()->getLocale(), 'slug' => $parentCatSlug])];
        }
        $catBreadcrumbs[] = ['name' => $categoryTranslation->name ?? 'Category', 'url' => route('category.detail', ['locale' => app()->getLocale(), 'slug' => $catSlug])];
        $catBreadcrumbs[] = ['name' => 'FAQs', 'url' => url()->current()];

        $faqList = [];
        if (isset($faqs) && is_iterable($faqs)) {
            foreach ($faqs as $fItem) {
                $q = is_array($fItem) ? ($fItem['question'] ?? '') : ($fItem->question ?? '');
                $a = is_array($fItem) ? ($fItem['answer'] ?? '') : ($fItem->answer ?? '');
                if (!empty($q) && !empty($a)) {
                    $faqList[] = ['question' => $q, 'answer' => $a];
                }
            }
        }
    @endphp
    <script type="application/ld+json">
    {!! \App\Services\SeoService::getBreadcrumbsSchema($catBreadcrumbs) !!}
    </script>
    @if(!empty($faqList))
    <script type="application/ld+json">
    {!! \App\Services\SeoService::getFaqPageSchema($faqList) !!}
    </script>
    @endif
@endsection

@section('content')

<!-- Upper Header Section -->
<section class="top-rated-heading-sec help-cntr-bnr inr-bnr dark asn_main_sec asn_main_sec_2 user_revew_sec" @if(!empty($category?->id)) data-category-id="{{ $category->id }}" @endif style=" background-color: #f7f9fb; color: #1e3050; border-bottom: 1px solid #e2e8f0;">
    <div class="container">
        <!-- Breadcrumb Row -->
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb" style="background: transparent; padding: 0; font-size: 13px; margin-bottom:0;">
                    <li class="breadcrumb-item">
                        <a href="{{ url('/' . app()->getLocale()) }}" style="color: #64748b; text-decoration: none;">All</a>
                    </li>
                    @if($parentCatName && $parentCatSlug)
                        <li class="breadcrumb-item">
                            <a href="{{ route('category.detail', ['locale' => app()->getLocale(), 'slug' => $parentCatSlug]) }}" style="color: #64748b; text-decoration: none;">{{ $parentCatName }}</a>
                        </li>
                    @endif
                    <li class="breadcrumb-item">
                        <a href="{{ route('category.detail', ['locale' => app()->getLocale(), 'slug' => $catSlug]) }}" style="color: #64748b; text-decoration: none;">{{ $catName }}</a>
                    </li>
                    <li class="breadcrumb-item active" aria-current="page" style="color: #002347; font-weight: 500;">
                        FAQs
                    </li>
                </ol>
            </nav>
            <div class="col-4 d-flex justify-content-end">
                <x-social-icon />
            </div>
        </div>

                        @php
                            $resolvedFaqH1 = \App\Services\ContentTemplateService::resolveCategorySection($category, 'faq_h1', $lang_id ?? 1);
                            $faqH1Title = !empty($resolvedFaqH1['headline']) 
                                ? $resolvedFaqH1['headline'] 
                                : (!empty($categoryTranslation->faq_h1_title) ? $categoryTranslation->faq_h1_title : ($catName . ' FAQs'));

                            $resolvedFaqHeader = \App\Services\ContentTemplateService::resolveCategorySection($category, 'faq_header_intro', $lang_id ?? 1);
                            $faqHeader1 = $resolvedFaqHeader['headline'] ?? null;
                            $faqHeader2 = $resolvedFaqHeader['subtext'] ?? null;
                        @endphp
                        <div class="an_lkd d-flex align-items-center gap-2 flex-wrap">
                            <h1 style=" margin: 0; line-height: 1.2; color: #1e3050;">
                                {!! \App\Services\ContentTemplateService::cleanHeading($faqH1Title) !!}
                            </h1>
                        </div>
        <!-- Category Header Row -->
        <div class="faq-header-sec row justify-content-between align-items-stretch">
            <div class="col-md-6 col-12">
                <div class="top_head d-flex align-items-center gap-3 mt-2">
                    <div>
                        <div class="faq-subtext-container ck-content" style="font-size: 16px; color: #444; margin-top: 4px; margin-bottom: 0; font-weight: 400;">
                            @if(!empty($faqHeader1) || !empty($faqHeader2))
                                @if(!empty($faqHeader1))
                                    <p style="margin-bottom: 8px;">{!! $faqHeader1 !!}</p>
                                @endif
                                @if(!empty($faqHeader2))
                                    <p style="margin: 0;">{!! $faqHeader2 !!}</p>
                                @endif
                            @elseif(!empty($categoryTranslation->faq_subtext))
                                {!! $categoryTranslation->faq_subtext !!}
                            @else
                                <p style="margin: 0;">
                                    Frequently asked questions and answers about {{ strtolower($catName) }} on Localio.
                                </p>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-12 text-md-end mt-3 mt-md-0 cat_img_header">
                @if(isset($category) && $category->top_rated_image && $category->topRatedImageMedia)
                    <div class="cat-hero-img-wrap">
                        <img src="{{ asset($category->topRatedImageMedia->dir_path . '/' . $category->topRatedImageMedia->file_name) }}" alt="{{ $category->name ?? '' }}" class="cat-hero-main-img">
                        @if(!empty($category->faq_overlay_image) && $category->faqOverlayMedia)
                            @php $pos = $category->faq_overlay_position ?? 'right'; @endphp
                            <img src="{{ asset($category->faqOverlayMedia->dir_path . '/' . $category->faqOverlayMedia->file_name) }}" alt="FAQ Overlay" class="cat-hero-overlay-img cat-hero-overlay-{{ $pos }}">
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>
</section>

<!-- Content & Right Sidebar Section -->
<section class="revie_img_sec py-5" style="background-color: #ffffff;">
    <div class="container">
        <div class="row g-4">

            <!-- Left Side: FAQs Content, Search & Accordion -->
            <div class="col-lg-8 col-12">
                
                @if(isset($faqs) && count($faqs) > 0)
                <!-- Section 2: Search Option -->
                <div class="faq-search-wrapper">
                    @php
                        $resolvedFaqSearch = \App\Services\ContentTemplateService::resolveCategorySection($category, 'faq_search_headline', $lang_id ?? 1);
                        $faqSearchHeadline = !empty($resolvedFaqSearch['headline']) ? $resolvedFaqSearch['headline'] : ('Search ' . $catName . ' FAQs');

                        $resolvedFaqPlaceholder = \App\Services\ContentTemplateService::resolveCategorySection($category, 'faq_search_placeholder', $lang_id ?? 1);
                        $faqSearchPlaceholder = !empty($resolvedFaqPlaceholder['headline']) ? $resolvedFaqPlaceholder['headline'] : 'Search questions...';
                    @endphp
                    <p style="font-size: 20px; font-weight: 600 !important; color: #002347; margin-bottom: 14px;">
                        {!! \App\Services\ContentTemplateService::cleanHeading($faqSearchHeadline) !!}
                    </p>
                    <div class="faq-search-input-group">
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" id="faqSearchInput" placeholder="{{ \App\Services\ContentTemplateService::cleanPlaceholder($faqSearchPlaceholder) }}" value="{{ request('q') }}" autocomplete="off">
                    </div>
                </div>
                @endif

                <!-- Main FAQ Section: Headline & Accordion List -->
                <div class="main-faq-container">
                    @php
                        $resolvedFaqAccordion = \App\Services\ContentTemplateService::resolveCategorySection($category, 'faq_accordion_headline', $lang_id ?? 1);
                        $faqAccordionHeadline = !empty($resolvedFaqAccordion['headline']) ? $resolvedFaqAccordion['headline'] : 'Frequently asked questions';
                    @endphp
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <h2 style="font-size: 24px; font-weight: 700; color: #002347; margin: 0;">
                            {!! \App\Services\ContentTemplateService::cleanHeading($faqAccordionHeadline) !!}
                        </h2>
                    </div>

                    @php
                        $uniqueCategories = [];
                        if (!empty($categoryTranslation->faq_categories)) {
                            $decodedCats = is_array($categoryTranslation->faq_categories) ? $categoryTranslation->faq_categories : json_decode($categoryTranslation->faq_categories, true);
                            if (is_array($decodedCats)) {
                                $uniqueCategories = $decodedCats;
                            }
                        }
                        
                        // If faq_categories is empty, infer from $faqs
                        if (empty($uniqueCategories) && isset($faqs) && is_array($faqs)) {
                            foreach ($faqs as $faq) {
                                $cat = $faq['category'] ?? 'General';
                                if (!in_array($cat, $uniqueCategories)) {
                                    $uniqueCategories[] = $cat;
                                }
                            }
                        }
                        
                        // Default to General if completely empty but we have FAQs
                        if (empty($uniqueCategories) && isset($faqs) && count($faqs) > 0) {
                            $uniqueCategories = ['General'];
                        }
                        
                        // Group FAQs by category
                        $groupedFaqs = [];
                        foreach ($uniqueCategories as $cat) {
                            $groupedFaqs[$cat] = [];
                        }
                        
                        if (isset($faqs) && is_array($faqs)) {
                            foreach ($faqs as $faq) {
                                $cat = $faq['category'] ?? 'General';
                                if (!isset($groupedFaqs[$cat])) {
                                    $groupedFaqs[$cat] = [];
                                    if (!in_array($cat, $uniqueCategories)) {
                                        $uniqueCategories[] = $cat;
                                    }
                                }
                                $groupedFaqs[$cat][] = $faq;
                            }
                        }
                    @endphp

                    <!-- FAQs Accordion List - Exact Top-Rated Style -->
                    <div id="faqAccordionContainer">
                        @if(isset($faqs) && count($faqs) > 0)
                        
                            @if(count($uniqueCategories) > 1)
                            <div class="main_scrl_wrp faq-tabs-scroll-shell">
                                <button type="button" class="faq-tabs-scroll-btn faq-tabs-scroll-prev" id="faqTabsPrevBtn" aria-label="Scroll FAQ categories left">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <polyline points="15 18 9 12 15 6"></polyline>
                                    </svg>
                                </button>
                                <div class="faq-category-nav" id="faqCategoryTabList">
                                    <button class="faq-cat-tab active" data-category-id="all">
                                        All
                                    </button>
                                    @foreach($uniqueCategories as $cat)
                                        <button class="faq-cat-tab" data-category-id="{{ Str::slug($cat) }}">
                                            {{ $cat }}
                                        </button>
                                    @endforeach
                                </div>
                                <button type="button" class="faq-tabs-scroll-btn faq-tabs-scroll-next" id="faqTabsNextBtn" aria-label="Scroll FAQ categories right">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <polyline points="9 18 15 12 9 6"></polyline>
                                    </svg>
                                </button>
                            </div>
                            @endif

                            @foreach($uniqueCategories as $cat)
                                @if(isset($groupedFaqs[$cat]) && count($groupedFaqs[$cat]) > 0)
                                @php $isFirstFaqInGroup = true; @endphp
                                <div class="faq-category-group" data-category-group="{{ Str::slug($cat) }}">
                                    @if(count($uniqueCategories) > 1)
                                    <h3 style="background-color: #f7f9fb; padding: 14px 18px; border-radius: 8px; margin-bottom: 16px;">
                                        {{ $cat }}
                                    </h3>
                                    @endif
                                    
                                    <div class="accordion" id="categoryFaqAccordion_{{ Str::slug($cat) }}">
                                        @foreach($groupedFaqs[$cat] as $fIndex => $faq)
                                            @php 
                                                $uniqueId = Str::slug($cat) . '_' . $fIndex; 
                                                $question = $faq['question'] ?? '';
                                                $answer = $faq['answer'] ?? '';
                                                $openThisFaq = $isFirstFaqInGroup && !empty($question);
                                                if (!empty($question)) {
                                                    $isFirstFaqInGroup = false;
                                                }
                                            @endphp
                                            @if(!empty($question))
                                            <div class="accordion-item mb-3" style="border-radius: 8px !important; border: 1px solid #e2e8f0; overflow: hidden; background: #ffffff;">
                                                <h3 class="accordion-header" id="headingFaq{{ $uniqueId }}">
                                                    <button class="accordion-button {{ $openThisFaq ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#collapseFaq{{ $uniqueId }}" aria-expanded="{{ $openThisFaq ? 'true' : 'false' }}" aria-controls="collapseFaq{{ $uniqueId }}" style="font-weight: 600; font-size: 16px; color: #002347; background-color: #ffffff;">
                                                        {{ $question }}
                                                    </button>
                                                </h3>
                                                <div id="collapseFaq{{ $uniqueId }}" class="accordion-collapse collapse {{ $openThisFaq ? 'show' : '' }}" aria-labelledby="headingFaq{{ $uniqueId }}" data-bs-parent="#categoryFaqAccordion_{{ Str::slug($cat) }}">
                                                    <div class="accordion-body rich-text-content" style="background-color: #ffffff;">
                                                        <div class="faq-answer-text">
                                                            {!! $answer !!}
                                                        </div>

                                                        @include('partials.faq-rating', ['ratingKey' => \App\Services\FaqRatings::jsonKey('category', $category->id, $categoryTranslation->lang_id, $faq)])
                                                    </div>
                                                </div>
                                            </div>
                                            @endif
                                        @endforeach
                                    </div>
                                </div>
                                @endif
                            @endforeach
                            
                        @else
                            <div class="p-4 text-center text-muted bg-light rounded border">
                                <p class="m-0">No FAQs available for {{ $catName }} at this time.</p>
                            </div>
                        @endif

                        <div id="noFaqSearchResults" class="p-4 text-center text-muted bg-light rounded border" style="display: none;">
                            <p class="m-0">No questions found matching your search. Try different keywords or ask the community below.</p>
                        </div>
                    </div>
                </div>

                <!-- Section 4: Ask Community Bottom Banner -->
                <div class="ask-community-banner">
                    <div>
                        @php
                            $promptHeading = static_text('still_have_questions_prompt') ?: 'Still have questions?';
                            if (str_contains($promptHeading, '[category]') || str_contains($promptHeading, '[category_name]')) {
                                $promptHeading = str_replace(['[category]', '[category_name]'], $catName, $promptHeading);
                            }
                        @endphp
                        <h2>
                            {{ $promptHeading }}
                        </h2>
                        <p style="font-size: 15px; color: #e2e8f0; margin-bottom: 0;">
                            Ask the Localio community
                        </p>
                    </div>
                    <div>
                        @php
                            $faqDiscSegment = pageLanguage(app()->getLocale())?->discussions_slug ?: 'discussions';
                            $faqDiscussionsUrl = url('/' . app()->getLocale() . '/' . $catSlug . '/' . $faqDiscSegment);
                        @endphp
                        <a href="{{ $faqDiscussionsUrl }}" class="blue-btn ask-community-btn ">
                            {{ static_text('ask_community_button') ?: 'Ask a question' }} <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    </div>
                </div>

            </div>
            <!-- End Left Side -->

            <!-- Right Side: Sidebar -->
            <div class="col-lg-4 col-12">
                <div class="d-flex flex-column gap-4">

                    <!-- 1. Recent Reviews Box -->
                    <!-- <div class="boxshadow_border bg-white p-4" style="border-radius: 16px !important; border: 1px solid #e2e8f0;">
                        <div class="review-header-box pb-3 mb-3" style="border-bottom: 1px solid #f0f0f0; display: flex; justify-content: space-between; align-items: center;">
                            <h2 class="m-0 card-h-title">{{ static_text('highlighted_reviews_heading') ?: 'Recent reviews' }}</h2>
                            <a href="{{ route('category.detail', ['locale' => app()->getLocale(), 'slug' => $catSlug]) }}" class="view-review-link" >
                                View all
                            </a>
                        </div>

                        @if(isset($recentReviews) && $recentReviews->count() > 0)
                            @foreach($recentReviews as $rev)
                                @php
                                    $revTrans = $rev->translations->first();
                                    $u = $rev->user;
                                    if ($u && $u->user_type === 'admin') {
                                        $displayName = $rev->public_name ?? 'Public';
                                    } elseif ($u) {
                                        $displayName = $u->displayName();
                                    } else {
                                        $displayName = 'Anonymous';
                                    }
                                    $bName = $rev->business?->translations?->first()?->name ?? $rev->business?->name ?? 'Business';
                                @endphp
                                <div class="sidebar-review-card {{ !$loop->last ? 'pb-3 mb-3 border-bottom' : '' }}">
                                    <div class="review-header d-flex justify-content-between align-items-start">
                                        <div class="review-user d-flex align-items-center gap-2">
                                            @if($u && $u->profile_image && $u->profile_image !== 'front/img/default.png')
                                                <img src="{{ asset($u->profile_image) }}" class="rounded-circle" width="38" height="38" style="object-fit:cover;">
                                            @else
                                                <div style="width: 38px; height: 38px; border-radius: 50%; background-color: #002347; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                                    <span style="color: white; font-weight: bold; font-size: 16px;">{{ strtoupper(substr($displayName, 0, 1)) }}</span>
                                                </div>
                                            @endif
                                            <div>
                                                <p style="line-height:1; margin: 0; font-size: 14px; font-weight: 600; color: #002347;">
                                                @if(isset($rev) && $rev->user_id)
                                                    <a href="{{ optional($rev->user ?? ($u ?? null))->profileUrl() ?? route('user.profile', ['id' => $rev->user_id]) }}" style="color: inherit; text-decoration: none;">
                                                        {{ $displayName }}
                                                    </a>
                                                @else
                                                    {{ $displayName }}
                                                @endif
                                                </p>
        
                                                @php
                                                    $badge = isset($review) && $review->user ? $review->user->getContributorBadge() : (isset($u) ? $u->getContributorBadge() : null);
                                                @endphp
                                                @if($badge)
                                                    <div class="user-contributor-badge" style="font-size: 13px; color: #64748b; margin-top: 2px;">
                                                        {!! $badge->icon !!} {{ $badge->name }}
                                                    </div>
                                                @endif

                                                @if($u && $u->job_title)
                                                    <div style="font-size: 11px; color: #777; margin-top: 1px;">{{ $u->job_title }}</div>
                                                @elseif(!empty($bName))
                                                    <div style="font-size: 11px; color: #777; margin-top: 1px;">on {{ $bName }}</div>
                                                @endif
                                            </div>
                                        </div>
                                        <small class="text-muted" style="font-size: 11px;">{{ $rev->created_at ? $rev->created_at->diffForHumans() : '' }}</small>
                                    </div>
                                    <p style="margin-top: 8px; margin-bottom: 3px; font-size: 14px; font-weight: 600;">
                                        {{ $rev->display_title ?? $revTrans->title ?? 'Review' }}
                                    </p>
                                    <div class="rating-stars mb-1" style="font-size: 11px; color: #ff5722;">
                                        @for($s=1; $s<=5; $s++)
                                            @if($s<=floor($rev->rating))
                                                <i class="fas fa-star text-warning"></i>
                                            @elseif($s-0.5<=$rev->rating)
                                                <i class="fas fa-star-half-alt text-warning"></i>
                                            @else
                                                <i class="far fa-star text-warning"></i>
                                            @endif
                                        @endfor
                                    </div>
                                    @if($revTrans && !empty($revTrans->description))
                                        <p style="font-weight: 400; font-size: 14px; line-height: 1.4; color: #002347; margin-bottom: 0;">{{ \Illuminate\Support\Str::limit(strip_tags($rev->display_text ?? $revTrans->description ?? ''), 85) }}</p>
                                    @endif
                                </div>
                            @endforeach
                        @else
                            <div class="text-center py-3 text-muted">
                                <p class="m-0 small">{{ static_text('no_reviews_yet') ?: 'No reviews yet' }}</p>
                            </div>
                        @endif
                    </div> -->

                    <!-- 2. Recent Discussions Box -->
                    <div class="boxshadow_border bg-white p-4 not-on-mobile" style="border-radius: 16px !important; border: 1px solid #e2e8f0;">
                        <div class="review-header-box pb-3 mb-3" style="border-bottom: 1px solid #f0f0f0; display: flex; justify-content: space-between; align-items: center;">
                            <h2 class="m-0 card-h-title underline-hover">{{ static_text('recent_discussions_heading') ?: 'Recent discussions' }}</h2>
                            <a href="{{ url(app()->getLocale() . '/' . $catSlug . '/' . ($discSlug ?? 'discussions')) }}" class="view-review-link">
                                View all
                            </a>
                        </div>

                        @if(isset($recentDiscussions) && $recentDiscussions->isNotEmpty())
                            @foreach($recentDiscussions as $pDisc)
                            <div class="sidebar-review-card {{ !$loop->last ? 'mb-3 pb-3 border-bottom' : '' }}">
                                <div class="review-header d-flex justify-content-between align-items-start">
                                    <div class="review-user d-flex align-items-center gap-2">
                                        @if($pDisc->user && $pDisc->user->profile_image && $pDisc->user->profile_image !== 'front/img/default.png')
                                        <img src="{{ asset($pDisc->user->profile_image) }}"
                                            class="rounded-circle"
                                            width="38"
                                            height="38"
                                            style="object-fit: cover;">
                                        @elseif($pDisc->author_avatar)
                                        <img src="{{ asset($pDisc->author_avatar) }}"
                                            class="rounded-circle"
                                            width="38"
                                            height="38"
                                            style="object-fit: cover;">
                                        @else
                                        <div style="width: 38px; height: 38px; border-radius: 50%; background-color: #002347; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                            <span style="color: white; font-weight: bold; font-size: 16px;">{{ $pDisc->author_initial ?: 'A' }}</span>
                                        </div>
                                        @endif
                                        <div>
                                            <p style="line-height:1; margin: 0; font-size: 14px; font-weight: 600; color: #002347;">
                                                @if($pDisc->user)
                                                <a href="{{ $pDisc->user->profileUrl() }}" style="color: inherit; text-decoration: none;">
                                                    {{ $pDisc->author_display_name }}
                                                </a>
                                                @else
                                                {{ $pDisc->author_display_name }}
                                                @endif
                                            </p>
                                            <div style="font-size: 11px; color: #777;">
                                                @php
                                                    $metaParts = [];
                                                    if ($pDisc->user && $pDisc->user->job_title) {
                                                        $metaParts[] = $pDisc->user->job_title;
                                                    } elseif ($pDisc->author_title) {
                                                        $metaParts[] = $pDisc->author_title;
                                                    }
                                                    if ($pDisc->user && $pDisc->user->company_size) {
                                                        $cSizeMap = [
                                                            '2' => 'Small Business (1-50 emp.)',
                                                            '3' => 'Mid-Market (51-1000 emp.)',
                                                            '4' => 'Enterprise (>1000 emp.)',
                                                        ];
                                                        $cSize = $pDisc->user->company_size;
                                                        $metaParts[] = $cSizeMap[$cSize] ?? (function_exists('static_text') ? (static_text('company_size_' . $cSize) ?: $cSize) : $cSize);
                                                    }
                                                @endphp
                                                {{ !empty($metaParts) ? implode(' • ', $metaParts) : ($pDisc->author_title ?: 'Community Member') }}
                                            </div>
                                        </div>
                                    </div>
                                    <small class="text-muted" style="font-size: 11px;">{{ $pDisc->created_at ? $pDisc->created_at->diffForHumans() : '' }}</small>
                                </div>
                                <p style="margin-top: 8px; margin-bottom: 8px; font-size: 14px; font-weight: 600; color: #002347;">
                                    <a href="{{ url(app()->getLocale() . '/' . $catSlug . '/' . ($discSlug ?? 'discussions') . '#discussion-' . $pDisc->id) }}"
                                       class="recent-discussion-title-link">
                                        {{ $pDisc->title }}
                                    </a>
                                </p>
                                <p style="font-size: 14px; line-height: 1.4; color: #002347; margin-bottom: 0;">
                                    {{ Str::limit(strip_tags($pDisc->content), 120) }}
                                </p>
                            </div>
                            @endforeach
                        @else
                            <div class="text-center py-3 text-muted">
                                <p class="m-0 small">{{ static_text('no_discussions_yet') ?: 'No discussions yet' }}</p>
                            </div>
                        @endif
                    </div>

                    <!-- 3. Top 3 Box -->
                    @if(isset($topBusinesses) && $topBusinesses->count() > 0)
                    <div class="boxshadow_border bg-white p-4" style="border-radius: 16px !important; border: 1px solid #e2e8f0;">
                        <div class="review-header-box pb-3 mb-0" style="border-bottom: 1px solid #f0f0f0; display: flex; justify-content: space-between; align-items: center;">
                            <h2 class="m-0 card-h-title">{{ $catName }} top 3</h2>
                            <a href="{{ route('category.detail', ['locale' => app()->getLocale(), 'slug' => $catSlug]) }}" class="view-review-link">
                                View all <i class="fas fa-chevron-right ms-2" style="font-size: 10px;" aria-hidden="true"></i>
                            </a>
                        </div>

                        <div class="faq-top-list">
                            @foreach($topBusinesses as $topBiz)
                                @php
                                    $topBizTrans = $topBiz->translations->firstWhere('lang_id', $lang_id) ?? $topBiz->translations->first();
                                    $topBizName = $topBizTrans->name ?? $topBiz->name ?? 'Business';
                                    $topBizRating = $topBiz->display_rating;
                                    $affiliateUrl = $topBiz->getTrackedUrl();
                                    $visitLabel = (function_exists('static_text') && static_text('visit_website'))
                                        ? static_text('visit_website')
                                        : 'Visit website';
                                @endphp
                                <div class="top-biz-sidebar-item d-flex align-items-center gap-2">
                                    <div class="d-flex align-items-center gap-2 flex-grow-1 faq-top-content">
                                        <div class="top-product-small-logo">
                                            <x-business-logo :business="$topBiz" :name="$topBizName" />
                                        </div>
                                        <div class="faq-top-details d-flex flex-column">
                                            <p class="m-0 faq-top-name">{{ $topBizName }}</p>
                                            @if($topBiz->should_show_rating)
                                            <div class="d-flex align-items-center gap-2 faq-top-rating">
                                                <span>{{ formatRating($topBizRating) }}</span>
                                                <div class="d-flex align-items-center faq-top-stars" aria-hidden="true">
                                                    @for ($i = 1; $i <= 5; $i++)
                                                        @if ($topBizRating >= $i)
                                                            <i class="fas fa-star"></i>
                                                        @elseif ($topBizRating >= $i - 0.5)
                                                            <i class="fas fa-star-half-alt"></i>
                                                        @else
                                                            <i class="far fa-star"></i>
                                                        @endif
                                                    @endfor
                                                </div>
                                            </div>
                                            @endif
                                        </div>
                                    </div>
                                    @if($affiliateUrl)
                                    <a href="{{ $affiliateUrl }}" target="_blank" rel="sponsored noopener" class="faq-top-visit-btn">
                                        <span>{{ $visitLabel }}</span>
                                        <i class="fas fa-chevron-right" aria-hidden="true"></i>
                                    </a>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                    @endif

                </div>
            </div>
            <!-- End Right Side -->

        </div>
    </div>
</section>


<!-- Explore Subcategories Section -->
@if(isset($exploreSubcategories) && isset($exploreSubcategories['items']) && count($exploreSubcategories['items']) > 0)
@php
    $resolvedFaqExplore = \App\Services\ContentTemplateService::resolveCategorySection($category, 'faq_explore', $currentLangId ?? 1);
    $exploreHeadline = !empty($resolvedFaqExplore['headline']) 
        ? $resolvedFaqExplore['headline'] 
        : (!empty($categoryTranslation->faq_explore_headline) 
            ? $categoryTranslation->faq_explore_headline 
            : ($exploreSubcategories['title'] ?? ('Explore ' . $catName . ' categories')));
    $exploreSubtext = !empty($resolvedFaqExplore['subtext']) ? $resolvedFaqExplore['subtext'] : ($categoryTranslation->faq_explore_subtext ?? null);
    $currentFaqSlug = $faqSlug ?? 'faqs';
@endphp
<section class="explore-subcategories-sec py-5" style="background: #f7f9fb; border-top: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0;">
    <div class="container">
        <div class="text-start mb-4">
            <h2 class="explore-cat-h2" style="font-size: 24px; font-weight: 700; color: #002347; margin-bottom: 4px; text-transform: none;">
                {!! \App\Services\ContentTemplateService::cleanHeading($exploreHeadline) !!}
            </h2>
            @if(!empty($exploreSubtext))
                <div class="explore-cat-subtext" style="color: #475569; margin: 0; font-size: 15px;">
                    {!! $exploreSubtext !!}
                </div>
            @else
                <p style="color: #475569; margin: 0; font-size: 15px;">
                    Browse specialized categories to find the exact tools and solutions for your requirements.
                </p>
            @endif
        </div>

        <div class="row g-3">
            @foreach($exploreSubcategories['items'] as $subcatItem)
            @php
                $subTrans = null;
                if (isset($subcatItem->translations)) {
                    if (is_object($subcatItem->translations) && !($subcatItem->translations instanceof \Illuminate\Database\Eloquent\Collection)) {
                        $subTrans = $subcatItem->translations;
                    } elseif ($subcatItem->translations instanceof \Illuminate\Database\Eloquent\Collection && $subcatItem->translations->isNotEmpty()) {
                        $subTrans = $subcatItem->translations->first();
                    }
                }
                if (!$subTrans && isset($subcatItem->categoryTranslations)) {
                    $subTrans = $subcatItem->categoryTranslations->where('lang_id', $currentLangId)->first() ?? $subcatItem->categoryTranslations->first();
                }

                $subName = $subTrans->name ?? $subcatItem->name ?? 'Subcategory';
                $subSlug = $subTrans->slug ?? $subcatItem->slug ?? (string)$subcatItem->id;
                $subFaqUrl = url('/' . app()->getLocale() . '/' . $subSlug . '/' . $currentFaqSlug);

                // Count FAQ entries for this subcategory
                $faqCount = 0;
                if (!empty($subTrans->faqs)) {
                    $decodedFaqs = is_array($subTrans->faqs) ? $subTrans->faqs : json_decode($subTrans->faqs, true);
                    if (is_array($decodedFaqs) && count($decodedFaqs) > 0) {
                        $faqCount = count($decodedFaqs);
                    }
                }
                if ($faqCount === 0 && isset($subcatItem->categoryTranslations)) {
                    foreach ($subcatItem->categoryTranslations as $transItem) {
                        if (!empty($transItem->faqs)) {
                            $decodedFaqs = is_array($transItem->faqs) ? $transItem->faqs : json_decode($transItem->faqs, true);
                            if (is_array($decodedFaqs) && count($decodedFaqs) > 0) {
                                $faqCount = count($decodedFaqs);
                                break;
                            }
                        }
                    }
                }
                if ($faqCount === 0) {
                    $catFaqsJson = \App\Models\CategoryTranslation::where('category_id', $subcatItem->id)
                        ->whereNotNull('faqs')
                        ->where('faqs', '!=', '')
                        ->where('faqs', '!=', '[]')
                        ->value('faqs');
                    if (!empty($catFaqsJson)) {
                        $decodedFaqs = is_array($catFaqsJson) ? $catFaqsJson : json_decode($catFaqsJson, true);
                        if (is_array($decodedFaqs) && count($decodedFaqs) > 0) {
                            $faqCount = count($decodedFaqs);
                        }
                    }
                }
                // If no custom FAQs exist in DB, keep faqCount as 0
            @endphp
            <div class="col-lg-4 col-md-6 col-6">
                <a href="{{ $subFaqUrl }}" class="text-decoration-none d-block h-100">
                    <div class="explore-cat-card p-3 border rounded-3 bg-white h-100 d-flex flex-column align-items-center justify-content-between">
                        <div class="mb-3 w-100 d-flex align-items-center justify-content-center" style="min-height: 100px;">
                            @if(isset($subcatItem->topRatedImageMedia))
                                <img src="{{ asset($subcatItem->topRatedImageMedia->dir_path . '/' . $subcatItem->topRatedImageMedia->file_name) }}" alt="{{ $subName }}" style=" object-fit: contain;">
                            @else
                                <!-- Placeholder if no SVG is uploaded -->
                                <div style="width: 100%; height: 100px; background-color: #f8fafc; border-radius: 8px; border: 1px dashed #cbd5e1;"></div>
                            @endif
                        </div>
                        
                        <div class="exp-cating d-flex justify-content-between align-items-center w-100 mt-auto pt-2" style="border-top: 1px solid #f1f5f9;">
                            <p class="m-0 fw-bold text-start" style="font-size: 14px; color: #1e3050;">{{ $subName }}</p>
                            <span class="badge rounded-pill fw-normal" style="color: #64748b; background-color: #f8fafc; border: 1px solid #e2e8f0; font-size: 11px; padding: 5px 10px;">
                                {{ $faqCount }} {{ $faqCount == 1 ? 'FAQ' : 'FAQs' }}
                            </span>
                        </div>
                    </div>
                </a>
            </div>
            @endforeach
        </div>
    </div>
</section>
@endif


<!-- Category Community Discussions Section -->
@php
    $catTransForDisc = ($category->translations instanceof \Illuminate\Database\Eloquent\Collection)
        ? $category->translations->first()
        : ($category->translations ?? $category->translation);
    $catDiscName = $catTransForDisc->name ?? $category->name ?? 'Category';

    $totalDiscs = $category->discussions()->count();
    $resolvedFaqDisc = \App\Services\ContentTemplateService::resolveCategorySection(
        $category, 
        'faq_page_discussions', 
        $lang_id ?? 1,
        ['[count]' => number_format($totalDiscs)]
    );

    $faqDiscHeadline = null;
    $faqDiscSubtext = null;
    if (!empty($resolvedFaqDisc['headline'])) {
        $faqDiscHeadline = $resolvedFaqDisc['headline'];
        if (!str_contains($faqDiscHeadline, '(') && !str_contains($faqDiscHeadline, (string)$totalDiscs)) {
            $faqDiscHeadline .= ' (' . number_format($totalDiscs) . ')';
        }
    }
    if (!empty($resolvedFaqDisc['subtext'])) {
        $faqDiscSubtext = $resolvedFaqDisc['subtext'];
    }
@endphp
<section class="category-discussions-sec py-5" id="categoryDiscussionsSection" style="background: #ffffff; border-top: 1px solid #e2e8f0;">
    <div class="container">
        <x-community-discussion :category="$category" :bName="$catDiscName" :headline="$faqDiscHeadline" :subtext="$faqDiscSubtext" />
    </div>
</section>

@endsection

@push('scripts')
<script>
    // 1. Real-Time Search Filter
    const mainFaqSearchInput = document.getElementById('faqSearchInput');
    mainFaqSearchInput?.addEventListener('input', function() {
        const query = this.value.toLowerCase().trim();
        const items = document.querySelectorAll('#faqAccordionContainer .accordion-item');
        const groups = document.querySelectorAll('.faq-category-group');
        let totalVisible = 0;

        items.forEach(item => {
            const question = item.querySelector('.accordion-button')?.textContent.toLowerCase() || '';
            const answer = item.querySelector('.faq-answer-text')?.textContent.toLowerCase() || '';
            const isMatch = question.includes(query) || answer.includes(query);

            if (isMatch) {
                item.style.display = 'block';
                totalVisible++;
            } else {
                item.style.display = 'none';
            }
        });

        // Hide empty category groups
        groups.forEach(group => {
            const visibleInGroup = group.querySelectorAll('.accordion-item[style="display: block;"]').length;
            if (query !== '' && visibleInGroup === 0) {
                group.style.display = 'none';
            } else {
                group.style.display = 'block';
            }
        });

        const noResults = document.getElementById('noFaqSearchResults');
        if (noResults) {
            noResults.style.display = (totalVisible === 0 && query !== '') ? 'block' : 'none';
        }
    });

    // Auto-trigger search filter if pre-filled via query parameter ?q=
    if (mainFaqSearchInput && mainFaqSearchInput.value && mainFaqSearchInput.value.trim() !== '') {
        mainFaqSearchInput.dispatchEvent(new Event('input'));
    }

    // 2. In-Page Category Tab Filter
    document.querySelectorAll('.faq-cat-tab').forEach(tab => {
        tab.addEventListener('click', function() {
            document.querySelectorAll('.faq-cat-tab').forEach(t => t.classList.remove('active'));
            this.classList.add('active');

            const categoryId = this.dataset.categoryId;
            const groups = document.querySelectorAll('.faq-category-group');

            // Reset search input
            const searchInput = document.getElementById('faqSearchInput');
            if (searchInput) searchInput.value = '';

            groups.forEach(group => {
                const groupCat = group.dataset.categoryGroup;
                if (categoryId === 'all' || groupCat === categoryId) {
                    group.style.display = 'block';
                    group.querySelectorAll('.accordion-item').forEach(c => c.style.display = 'block');
                } else {
                    group.style.display = 'none';
                }
            });

            const noResults = document.getElementById('noFaqSearchResults');
            if (noResults) noResults.style.display = 'none';
        });
    });

    // 2b. Horizontal scroll arrows for FAQ category tabs
    (function () {
        function initFaqTabsScroll() {
            const list = document.getElementById('faqCategoryTabList');
            const prevBtn = document.getElementById('faqTabsPrevBtn');
            const nextBtn = document.getElementById('faqTabsNextBtn');
            if (!list || !prevBtn || !nextBtn) return;

            const updateButtons = () => {
                const maxScroll = Math.max(0, list.scrollWidth - list.clientWidth);
                const hasOverflow = maxScroll > 2;
                const showLeft = hasOverflow && list.scrollLeft > 2;
                const showRight = hasOverflow && (list.scrollLeft < maxScroll - 2);

                prevBtn.classList.toggle('is-visible', showLeft);
                nextBtn.classList.toggle('is-visible', showRight);
                list.classList.toggle('has-scroll-left', showLeft);
                list.classList.toggle('has-scroll-right', showRight);
            };

            nextBtn.addEventListener('click', function () {
                list.scrollBy({ left: Math.max(180, list.clientWidth * 0.6), behavior: 'smooth' });
            });
            prevBtn.addEventListener('click', function () {
                list.scrollBy({ left: -Math.max(180, list.clientWidth * 0.6), behavior: 'smooth' });
            });

            list.addEventListener('scroll', updateButtons, { passive: true });
            window.addEventListener('resize', updateButtons);
            if (typeof ResizeObserver !== 'undefined') {
                new ResizeObserver(updateButtons).observe(list);
            }
            if (document.fonts && document.fonts.ready) {
                document.fonts.ready.then(updateButtons);
            }
            setTimeout(updateButtons, 150);
            updateButtons();
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initFaqTabsScroll);
        } else {
            initFaqTabsScroll();
        }
    })();

    // 3. Helpful / Not Helpful Feedback Handler
</script>
@endpush
