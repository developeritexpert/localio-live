@extends('user_layout.master')
@section('meta_title', __('Search results').' | Localio')
@section('meta_robots', 'noindex,follow')
@section('canonical_url', e($base.'?'.http_build_query(['query' => $term])))
@include('User.partials.business_listing_card_styles')
@push('styles')
@include('partials.pagination-styles')
@endpush
@section('content')
<style>
    a.btn.border.border-primary-subtle.rounded-3.px-3.py-2.fw-semibold.bg-primary.bg-opacity-25.text-primary-emphasis {
    background: #D9E7FE;
}
    a.btn.border.border-primary-subtle.rounded-3.px-3.py-2.fw-semibold.btn-light.text-primary-emphasis.focus-ring:hover{
        background:#D9E7FE;
    }
</style>

<section class="top-rated-heading-sec cat_main_page_sec search_page_sec bg-light border-bottom">
    <div class="container pt-lg-5 pt-xl-4 pb-4">
        <div class="bread_row row align-items-center mb-2 pt-xl-3">
            <div class="col-12">
                <nav aria-label="{{ __('Breadcrumb') }}">
                    <ol class="breadcrumb small bg-transparent p-0 m-0">
                        <li class="breadcrumb-item">
                            <a href="{{ route('category', ['locale' => $locale]) }}">{{ static_text('all_filter_option') ?: __('All') }}</a>
                        </li>
                        <li class="breadcrumb-item active" aria-current="page">{{ __('Search') }}</li>
                    </ol>
                </nav>
            </div>
        </div>
        <div class="top-rated-heading-block mb-0 pb-0">
            <h1 class="text-break">{{ $term === '' ? __('Search') : __('Search results for “:term”', ['term' => $term]) }}</h1>
            <div class="host-parra row mt-2">
                <div class="col-12 text-start">
                    <div class="category-description-text">
                        <p class="mb-0">{{ __('Find businesses, categories, features and discussions related to your search.') }}</p>
                    </div>
                </div>
            </div>
        </div>
        <nav class="d-flex flex-wrap gap-2 mt-3" aria-label="{{ __('Search results') }}">
            @foreach($tabs as $key => $label)
                <a href="{{ $link(['tab' => $key]) }}"
                   @class([
                       'btn border border-primary-subtle rounded-3 px-3 py-2 fw-semibold',
                       'bg-primary bg-opacity-25 text-primary-emphasis' => $key === $tab,
                       'btn-light text-primary-emphasis focus-ring' => $key !== $tab,
                   ])
                   @if($key === $tab) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>
</section>
<section class="top-automotive-sec cat_pg light" id="search-results">
<div class="top-auto-btm pt-4">
<div class="container">
    @if($term === '')
        <p>{{ __('Enter a search term to get started.') }}</p>
    @else
    <div @class(['auto-choice-row d-flex' => $businessTab])>
        @if($businessTab)
            <form class="col-lg-3 flex-lg-shrink-1 offcanvas-lg offcanvas-start border-end" tabindex="-1" aria-labelledby="filter-title" action="{{ $base }}" method="get" id="search-filters"
                  onchange="if (event.target.name === 'rating') {
                      for (const input of this.querySelectorAll('[name=rating]')) {
                          if (input !== event.target) input.checked = false;
                      }
                  }
                  this.requestSubmit()">
                <input type="hidden" name="query" value="{{ $term }}">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input type="hidden" name="sort" value="{{ $sort }}">
                <div class="offcanvas-header">
                    <h3 id="filter-title" class="m-0 fw-bold fs-6">{{ static_text('filters') ?: __('Filters') }}</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#search-filters" aria-label="{{ __('Close filters') }}"></button>
                </div>
                <div class="offcanvas-body d-block p-3">
                    <fieldset class="filter-section border-bottom pb-2 mb-3">
                        <legend class="small fw-semibold text-dark mb-2">{{ static_text('user_rating') ?: __('User rating') }}</legend>
                        @foreach([4, 3] as $stars)
                            <div class="form-check mb-2">
                                <input type="checkbox" class="form-check-input" name="rating" id="rating-{{ $stars }}" value="{{ $stars }}" @checked($rating === $stars)>
                                <label class="form-check-label d-flex align-items-center gap-1" for="rating-{{ $stars }}">
                                    @for($i = 1; $i <= 5; $i++)
                                        <i class="{{ $i <= $stars ? 'fas' : 'far' }} fa-star text-warning" aria-hidden="true"></i>
                                    @endfor
                                    <span class="ms-1">{{ $stars }}+</span>
                                </label>
                            </div>
                        @endforeach
                    </fieldset>
                    @if($facets->isNotEmpty())
                        <fieldset class="filter-section border-bottom pb-3 mb-3">
                            <legend class="small fw-semibold text-dark mb-2">{{ $tabs['categories'] }}</legend>
                            <div class="add-comp-items-list">
                                @foreach($facets as $facet)
                                    <div class="form-check mb-2">
                                        <input type="checkbox" class="form-check-input" name="category[]" id="cat-{{ $facet->id }}" value="{{ $facet->id }}" @checked(in_array($facet->id, $categories))>
                                        <label class="form-check-label" for="cat-{{ $facet->id }}">{{ $facet->name }}</label>
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                </div>
            </form>
        @endif
        <div class="auto-choice-rgt">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    @if($businessTab)
                        <button type="button" class="sorting d-inline-flex d-lg-none gap-2 align-items-center border rounded bg-white px-3 py-2" data-bs-toggle="offcanvas" data-bs-target="#search-filters" aria-controls="search-filters">
                            <i class="fas fa-sliders-h"></i> {{ static_text('filters') ?: __('Filters') }}
                            @if($categories || $rating)
                                <span class="badge bg-primary">{{ count($categories) + (int) ($rating > 0) }}</span>
                            @endif
                        </button>
                    @endif
                    <h2 class="showing-p m-0 fs-5 d-none d-sm-block">{{ $tabs[$tab === 'all' ? 'businesses' : $tab] }}</h2>
                </div>
                <div class="dropdown d-inline-block">
                    <button type="button" class="sorting d-inline-flex align-items-center gap-2 border bg-white px-3 py-2"
                            id="search-sort" data-bs-toggle="dropdown" aria-expanded="false">
                        <span>{{ __('Sort') }}: <strong>{{ $sorts[$sort] }}</strong></span>
                        <i class="fas fa-chevron-down small"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="search-sort">
                        @foreach($sorts as $key => $label)
                            <a class="dropdown-item d-flex align-items-center justify-content-between px-3 py-2 gap-3"
                               href="{{ $link(['sort' => $key]) }}" @if($key === $sort) aria-current="true" @endif>
                                {{ $label }}
                                @if($key === $sort)<i class="fas fa-check"></i>@endif
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
            @if(!$groups || ($tab === 'all' && !isset($groups['businesses'])))
                <p class="showing-p">{{ $tab === 'all' ? __('No matching businesses found.') : __('No results found.') }}
                    @if($page > 1)<a href="{{ $link([]) }}">{{ __('First page') }}</a>@endif
                </p>
            @endif
            @foreach($groups as $type => $items)
                @if($tab === 'all' && $type !== 'businesses')
                    @php
                        $heading = match ($type) {
                            'categories' => __('Related categories'),
                            'features' => __('Related features'),
                            'discussions' => __('Related discussions'),
                            'comparisons' => __('Related comparisons'),
                        };
                    @endphp
                    <h2 class="fs-5 fw-bold mt-4 mb-2">
                        <a href="{{ $link(['tab' => $type]) }}" class="link-dark">{{ $heading }}</a>
                    </h2>
                @endif
                <div @class([
                    'row row-cols-1 row-cols-md-3 g-2' => $type === 'categories',
                    'd-flex flex-column gap-2' => !in_array($type, ['businesses', 'categories'], true),
                ])>
                @foreach($items as $item)
                    @php $profile = url('/'.$locale.'/'.$item->slug); @endphp
                    @if($type === 'businesses')
                        <article class="automotive-card auto-bg business-listing-card">
                            <div class="auto-choice-card position-relative">
                                <div class="card-compare-m">
                                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-stretch gap-3 w-100">
                                        <div class="auto-choice-hd flex-grow-1 border-0 p-0 mb-0">
                                            <div class="biz-card-header-row">
                                                <div class="biz-card-logo-col">
                                                    <a href="{{ $profile }}">
                                                        <div class="top-product-logo">
                                                            <x-business-logo :name="$item->name" :icon="$item->icon_id" />
                                                        </div>
                                                    </a>
                                                </div>
                                                <div class="biz-card-body-col text-break">
                                                    <div class="inn_h">
                                                        <div class="sl_main">
                                                            <h3 class="head"><a href="{{ $profile }}">{{ $item->name }}</a></h3>
                                                            @if($item->exact_match)
                                                                <span class="badge bg-primary">{{ __('Exact match') }}</span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                    <div class="small text-muted">{{ $item->category }}</div>
                                                    @if($item->score > 0)
                                                        <div class="rating-group d-flex align-items-center flex-wrap">
                                                            <span class="rate_box_num">{{ formatRating($item->score) }}</span>
                                                            <div class="rating-stars" aria-hidden="true">
                                                                @for($i = 1; $i <= 5; $i++)
                                                                    @if($i <= floor($item->score))
                                                                        <i class="fas fa-star text-warning"></i>
                                                                    @elseif($i - 0.5 <= $item->score)
                                                                        <i class="fas fa-star-half-alt text-warning"></i>
                                                                    @else
                                                                        <i class="far fa-star text-warning"></i>
                                                                    @endif
                                                                @endfor
                                                            </div>
                                                            <span class="rate_box_count">({{ $item->review_count }})</span>
                                                        </div>
                                                    @endif
                                                    @if($item->summary)
                                                        <div class="biz-card-short-desc">
                                                            <p class="m-0">{{ Str::limit(strip_tags($item->summary), 150) }}</p>
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                        <div class="rgt_rgt_bx col-md-3 d-flex flex-column flex-shrink-0">
                                            <div class="auto-choice-btn d-flex flex-column gap-2 w-100">
                                                <a class="cta cta_outline d-flex justify-content-center w-100" href="{{ $profile }}">{{ static_text('profile_and_reviews') ?: __('Profile & reviews') }}</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="w-100">
                                    <livewire:compare-products :item="$item" :key="'search-compare-'.$item->id" />
                                </div>
                            </div>
                        </article>
                    @else
                        @php
                            $href = match ($type) {
                                'features' => $profile.'/'.Str::slug($item->name),
                                'discussions' => $profile.'/'.$discussionSegment.'?discussion='.$item->id.'#discussion-'.$item->id,
                                'comparisons' => $profile.'/comparisons',
                                default => $profile,
                            };
                        @endphp
                        @if($type === 'categories')
                            <div class="col">
                                <a class="d-block h-100 border rounded-3 bg-white p-3 text-break" href="{{ $href }}">
                                    <strong class="link-primary">{{ $item->name }}</strong>
                                    @if($item->summary)
                                        <div class="small text-muted mt-1">{{ Str::limit(strip_tags($item->summary), 100) }}</div>
                                    @endif
                                </a>
                            </div>
                        @else
                            <a class="d-flex align-items-center gap-3 border rounded-3 px-3 py-2 list-group-item-action" href="{{ $href }}">
                                @if($type === 'discussions')
                                    <i class="fa-regular fa-comment fs-5" aria-hidden="true"></i>
                                @elseif($type === 'features')
                                    <i class="fa-solid fa-list-check" aria-hidden="true"></i>
                                @else
                                    <i class="fa-solid fa-scale-balanced" aria-hidden="true"></i>
                                @endif
                                <span class="text-break">
                                    <strong>{{ $item->name }}</strong>
                                    @if($type === 'features') <small class="text-muted">{{ $item->category }}</small> @endif
                                    @if($type === 'comparisons') <small class="text-muted">{{ $tabs['comparisons'] }}</small> @endif
                                </span>
                                <i class="fa-solid fa-chevron-right ms-auto small" aria-hidden="true"></i>
                            </a>
                        @endif
                    @endif
                @endforeach
                </div>
                @if($pager && ($tab !== 'all' || $type === 'businesses') && ($page > 1 || $pager->hasMorePages()))
                    @include('partials.listing-pagination', [
                        'currentPage' => $page, 'lastPage' => $page + (int) $pager->hasMorePages(),
                        'pageUrl' => fn ($number) => $link(['page' => $number]), 'livePagination' => false,
                    ])
                @endif
            @endforeach
            @if(isset($groups['businesses'])) <livewire:compare-bar /> @endif
        </div>
    </div>
    @endif
</div>
</div>
</section>
@endsection
