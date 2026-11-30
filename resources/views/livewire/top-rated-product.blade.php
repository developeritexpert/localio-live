<div>
    <div>
@push('styles')
<style>
    [x-cloak] {
        display: none !important;
    }

    .automotive-card.auto-bg.aos-init.aos-animate {
        background-color: #f7f9fb !important;
    }

    label.form-check-label span.filter1 {
        padding-left: 5px;
    }

    label.form-check-label {
        cursor: pointer;
    }

    section.top-automotive-sec.top_rate_pg.light {
        margin-top: 0 !important;
        padding-top: 0 !important;
    }

    .top-rated-heading-sec {
        margin-top: 95px;
        padding-top: 30px;
        background-color: #f7f9fb;
        border-bottom: 1px solid #e2e8f0;
    }

    .top-rated-heading-block {
        padding-bottom: 20px;
    }

    /* View details button – match height of Visit website */
    .auto-choice-btn .cta_outline {
        padding: 8px 16px !important;
        height: auto !important;
        /* min-height: 44px !important; */
        box-sizing: border-box !important;
        line-height: 1.5 !important;
    }

    .automotive-card .blue-chkbox {
        bottom: 0 !important;
        transition: all 0.3s ease;
        right: unset;
        left: -30px
    }

    .usp-grid-container {
        display: grid !important;
        grid-template-columns: auto auto !important;
        justify-content: start !important;
        gap: 8px 45px !important;
        width: 100% !important;
    }

    @media (max-width: 768px) {

        .automotive-card .blue-chkbox label {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            margin: 0 !important;
        }

        .usp-grid-container {
            grid-template-columns: 1fr !important;
            gap: 8px 0px !important;
        }

        .key-feature-price {
            flex-direction: column !important;
            align-items: stretch !important;
        }

        .starting-price-box,
        .free-trial-box {
            width: 100% !important;
            min-width: 100% !important;
            margin-bottom: 10px !important;
        }

        #myID.search-box {
            visibility: visible !important;
            display: block !important;
        }

        /* .top-automotive-sec.top_rate_pg {
            padding-top: 160px !important;
        } */
        .top-rated-heading-block {
            /* margin-left: 27%; */
            margin-bottom: 24px;
            padding-bottom: 16px;
            /* border-bottom: 2px solid #e8eef6; */
        }

       

        .top-rated-heading-block p {
            font-size: 15px;
            color: #7a8ea8;
            margin: 0;
            font-weight: 400;
        }
    }

    @media (max-width: 768px) {

        .top-auto-choice {
            padding-top: 0;
        }

        section.top-automotive-sec.top_rate_pg.light {
            margin-top: 0 !important;
        }
    }

    /* Explore categories exact styling matching all-categories page */
    .explore-categories-sec .top-products-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 15px;
    }

    @media(max-width: 991px) {
        .explore-categories-sec .top-products-grid {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media(max-width: 575px) {
        .explore-categories-sec .top-products-grid {
            grid-template-columns: 1fr;
        }
    }

    .explore-categories-sec .top-product-card {
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 16px;
        background: #fdfdfd !important;
    }

    .explore-categories-sec .top-product-card:hover {
        box-shadow: 0px 0px 16px 0px rgb(0 0 0 / 13%) !important;
    }

    .explore-categories-sec .top-product-info p {
        font-size: 14px;
        font-weight: 600;
        color: #002347;
        margin: 0;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        line-height: 1;
    }

    .explore-categories-sec .top-product-rating {
        display: flex;
        align-items: center;
        gap: 4px;
        font-size: 11px;
        color: #777;
        margin-top: 4px;
    }

    .explore-categories-sec .top-product-stars {
        color: var(--color-primary-orange) !important;
        font-size: 11px;
        display: flex;
        align-items: center;
    }

    .explore-categories-sec .btn-view-details {
        border: 1.5px solid #174889 !important;
        background: transparent !important;
        color: #06498b !important;
        font-size: 11px !important;
        font-weight: 500 !important;
        text-decoration: none !important;
        transition: all 0.2s ease !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
    }

    .explore-categories-sec .btn-view-details:hover {
        background: #174889 !important;
        color: #fff !important;
        text-decoration: none !important;
    }

    .explore-categories-sec .btn-orng {
        background: var(--color-primary-orange) !important;
        border: 1px solid var(--color-primary-orange) !important;

        color: #fff !important;
        font-size: 11px !important;
        font-weight: 500 !important;
        text-decoration: none !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        transition: opacity 0.2s ease !important;
    }

    .explore-categories-sec .btn-orng:hover {
        opacity: 0.9 !important;
        color: #fff !important;
    }

    .explore-categories-sec .subcat-link:hover {
        text-decoration: underline !important;
    }

    strong {
        font-weight: 600;
    }
    </style>
@endpush
    <section class="top-rated-heading-sec">
        <div class="container">
            <div class=" bread_row row align-items-center mb-2">
                <div class="col-8">
                    <nav style="--bs-breadcrumb-divider: '>';" aria-label="breadcrumb">
                        <ol class="breadcrumb m-0"
                            style="background: transparent;padding: 0;display: flex;align-items: center;">
                            <li class="breadcrumb-item">
                                <a href="{{ url('/' . (request()->segment(1) ?? 'en-us') . '/categories') }}"
                                    style="color: inherit; text-decoration: none; font-size: 13px;"
                                    onmouseout="this.style.color=''">All</a>
                            </li>

                            <li class="breadcrumb-item">
                                <!-- <a href="#"
                                    style="font-size: 13px; color: #1e3050 !important; text-decoration:none; font-weight: 500;">
                                    Top rated on Localio
                                </a> -->
                                <span
                                    style=" color: #002347 !important; text-decoration:none; font-weight: 500; margin-left:2px;">Top
                                    rated on Localio</span>

                            </li>


                        </ol>
                    </nav>
                </div>
                <div class="col-4 d-flex justify-content-end">
                    <x-social-icon />
                </div>
            </div>
            <div class="top-rated-heading-block">
                <div class="row align-items-start">
                    <div class="col-md-8 text-start">
                        <h1>{{ $topProductContents['top_rated_headline'] ?? 'Top rated on Localio' }} </h1>
                        <p class="text-meta">Last updated {{ now()->subDay()->format('F j, Y') }}</p>
                        <div style=" margin-bottom: 0;">
                            {!! $topProductContents['top_rated_subheadline'] ?? 'Learn more from our team about Website
                            Builder Software pricing features and benefits in our Website Builder Buyers Guide' !!}
                        </div>
                    </div>
                    <div class="col-md-4 mt-4 mt-md-0 text-start">
                        <div class="verified-insights-card"
                            style="background-color: #f8fafc; border-radius: 8px; padding: 16px; border: 1px solid #e2e8f0; text-align: left; min-height: 120px;">
                            <div class="d-flex align-items-center justify-content-between mb-2 gap-2">
                                <p style="margin: 0; font-weight: 600; color: #002347; font-size: 16px;">
                                    {{ static_text('community_insights_title') ?: 'Real user ratings' }}</p>
                                <img src="{{ asset('front/img/top_rated_img.webp') }}" alt="Real users"
                                    width="154" height="32"
                                    style="height: 30px; width: auto; object-fit: contain;">
                            </div>
                            <p style=" margin-bottom: 8px; ">
                                {{ static_text('community_insights_desc') ?: 'Ratings and reviews come from real Localio users.' }}
                            </p>
                            <button type="button" onclick="openRankingsModal()"
                                class="learn_mre_btn" style="background:transparent;border:none;padding:0;cursor:pointer;">{{ static_text('how_rankings_work') ?: 'How rankings work' }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="top-automotive-sec top_rate_pg light  " style="padding-top:25px !important;">

        <div class="top-auto-btm">
            <div class="container">
                <h2 style="margin-bottom: 16px; margin-top: 0; ">
                    {{ $topProductContents['top_rated_listing_headline'] ?? '“Top-rated brands, products and services' }}
                </h2>
                @if(!empty($topProductContents['top_rated_listing_subheadline']))
                <div style="font-size: 16px; color: #475569; margin-bottom: 24px; margin-top: -10px;">
                    {!! $topProductContents['top_rated_listing_subheadline'] !!}
                </div>
                @endif
                <div class="top-auto-choice" style="border-top: 1px solid #e8eef6 !important;padding-top: 20px;">
                    <!-- <div class="top-rated-heading-block" style=" padding-bottom: 16px; margin-bottom: 24px;">
                        <div class="row align-items-start">
                            <div class="col-md-8 text-start">
                                <h1 style="color: #1e3050; font-weight: 700; margin-bottom: 8px;">Top-rated products</h1>
                                <p class="text-muted" style="font-size: 13px; margin-bottom: 16px;">Last updated {{ now()->subDay()->format('F j, Y') }}</p>
                                <div style="font-size: 15px; margin-bottom: 0;">
                            {!! $topProductContents['top_rated_subheadline'] ?? 'Learn more from our team about Website Builder Software pricing features and benefits in our Website Builder Buyers Guide' !!}
                        </div>
                            </div>
                            <div class="col-md-4 mt-4 mt-md-0 text-start">
                                <div class="verified-insights-card" style="background-color: #f8fafc; border-radius: 8px; padding: 16px; border: 1px solid #e2e8f0; text-align: left;">
                                    <div class="d-flex align-items-center mb-2" style="gap: 8px;">
                                        <img src="{{ asset('user-dashboard-theme/img/bell_icon.svg') }}" style="width: 20px; height: 20px;" alt="Verified">
                                        <h6 style="margin: 0; font-weight: 700; color: #1e3050; font-size: 16px;">{{ static_text('real_ratings_badge') ?: 'Real Ratings' }}</h6>
                                    </div>
                                    <p style=" margin-bottom: 8px; ">
                                        Provider data verified by our Software Research team and reviews moderated by our Reviews Verification team.
                                    </p>
                                    <a href="javascript:void(0)" onclick="openModal()" class="learn_mre_btn">Learn more</a>
                                </div>
                            </div>
                        </div>
                    </div> -->
                    <div class="auto-choice-row d-flex ">
                        <!-- Mobile Filter Backdrop Overlay -->
                        <div class="mobile-filter-backdrop d-lg-none" onclick="closeMobileFilterDrawer()"></div>

                        <div class="auto-choice-lft">
                            <!-- Mobile Filter Drawer Header -->
                            <div class="mobile-filter-header d-flex d-lg-none justify-content-between align-items-center">
                                <h3 class="m-0 fw-bold fs-6" style="color: #002347; font-size: 18px;">{{ static_text('filters') ?: 'Filters' }}</h3>
                                <button type="button" class="mobile-filter-close-btn" onclick="closeMobileFilterDrawer()" aria-label="Close filters">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <line x1="18" y1="6" x2="6" y2="18"></line>
                                        <line x1="6" y1="6" x2="18" y2="18"></line>
                                    </svg>
                                </button>
                            </div>
                            <div class="container">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                </div>
                                <div class="col-md-12">
                                    <!-- Rating Filter Section - Styled like the image -->
                                    <div class="filter-section">
                                        <p class="fw-semibold text-dark mb-2">
                                            {{ static_text('user_rating') ?: 'User rating' }}
                                        </p>

                                        <div class="form-check mb-2">
                                            <input type="checkbox" class="form-check-input"
                                                wire:model.live="selectedRatings" value="4" id="rating-4">
                                            <label class="form-check-label d-flex align-items-center gap-1"
                                                for="rating-4" style="cursor: pointer;">
                                                <i class="fas fa-star text-warning"></i>
                                                <i class="fas fa-star text-warning"></i>
                                                <i class="fas fa-star text-warning"></i>
                                                <i class="fas fa-star text-warning"></i>
                                                <i class="far fa-star text-warning"></i>
                                                <span class="ms-1"
                                                    style="font-weight: 500; font-size: 14px; color: #334155;">4+</span>
                                            </label>
                                        </div>

                                        <div class="form-check">
                                            <input type="checkbox" class="form-check-input"
                                                wire:model.live="selectedRatings" value="3" id="rating-3">
                                            <label class="form-check-label d-flex align-items-center gap-1"
                                                for="rating-3" style="cursor: pointer;">
                                                <i class="fas fa-star text-warning"></i>
                                                <i class="fas fa-star text-warning"></i>
                                                <i class="fas fa-star text-warning"></i>
                                                <i class="far fa-star text-warning"></i>
                                                <i class="far fa-star text-warning"></i>
                                                <span class="ms-1"
                                                    style="font-weight: 500; font-size: 14px; color: #334155;">3+</span>
                                            </label>
                                        </div>
                                    </div>

                                    <div class="filter-section mt-3 mb-3 pb-3 border-bottom pric_rnge">
                                        <p class="fw-semibold text-dark mb-3">
                                            <!-- {{ static_text('price_range') }} -->
                                            {{ static_text('price_range') ?: 'Price range' }}

                                        </p>

                                        <div class="price-slider-container">
                                            <div class="price-inputs d-flex gap-2 align-items-center mt-3">
                                                <div class="price-input">
                                                    <span class="currency">$</span>
                                                    <input type="number" id="minPriceInput2" wire:model.live="minPrice"
                                                        aria-label="Minimum price"
                                                        min="0" max="5000" class="form-control form-control-sm">
                                                </div>
                                                <span class="price-separator">to</span>
                                                <div class="price-input">
                                                    <span class="currency">$</span>
                                                    <input type="number" id="maxPriceInput2" wire:model.live="maxPrice"
                                                        aria-label="Maximum price"
                                                        min="0" max="5000" class="form-control form-control-sm">
                                                </div>
                                            </div>

                                            <div id="priceRangeSlider2"
                                                data-max-price="{{ $maxPriceValue ?? $maxPrice ?? 10000 }}"
                                                style="margin-top: 20px;" wire:ignore></div>
                                        </div>
                                    </div>
                                    <div class="accordion d-none" id="filterAccordion"
                                        style="border: none; width: 100%;">
                                        @foreach ($filters as $filter)
                                        @php
                                        $currentLangId = $lang_id ?? getCurrentLanguageID();
                                        $filterName =
                                        $filter->translations->where('language_id', $currentLangId)->first()
                                        ->name ?? $filter->name;
                                        $filterType = $filter->filterType
                                        ? $filter->filterType->slug
                                        : 'checkbox';
                                        @endphp

                                        <div class="filter-section">
                                            <p>
                                                {{ $filterName }}
                                            </p>

                                            <div class="accordion-body" style="padding: 0;">
                                                @if ($filterType === 'checkbox')
                                                @foreach ($filter->options as $option)
                                                @php
                                                $optionName =
                                                $option->translations
                                                ->where('language_id', $lang_id)
                                                ->first()->name ?? $option->name;
                                                @endphp
                                                <div class="form-check" style="margin-bottom: 5px;">
                                                    <input type="checkbox" class="form-check-input"
                                                        wire:model.live="selectedOptions" value="{{ $option->id }}"
                                                        id="option-{{ $option->id }}"
                                                        style="margin-right: 8px; cursor: pointer;">
                                                    <label class="form-check-label" for="option-{{ $option->id }}"
                                                        style="font-size: 13px; color: #555; cursor: pointer;">
                                                        {{ $optionName }}
                                                    </label>
                                                </div>
                                                @endforeach
                                                @elseif($filterType === 'radio')
                                                @foreach ($filter->options as $option)
                                                @php
                                                $optionName =
                                                $option->translations
                                                ->where('language_id', $lang_id)
                                                ->first()->name ?? $option->name;
                                                @endphp
                                                <div class="form-check" style="margin-bottom: 5px;">
                                                    <input type="radio" class="form-check-input"
                                                        name="filter_{{ $filter->id }}"
                                                        wire:key="radio-{{ $filter->id }}-{{ $option->id }}"
                                                        wire:click="toggleFilterOption({{ $option->id }})"
                                                        {{ in_array($option->id, $selectedOptions) ? 'checked' : '' }}
                                                        value="{{ $option->id }}" id="option-{{ $option->id }}"
                                                        style="margin-right: 8px; cursor: pointer;">
                                                    <label class="form-check-label" for="option-{{ $option->id }}"
                                                        style="font-size: 13px; color: #555; cursor: pointer;">
                                                        {{ $optionName }}
                                                    </label>
                                                </div>
                                                @endforeach
                                                @elseif($filterType === 'dropdown')
                                                @php
                                                $selected = $filter->options->firstWhere(
                                                'id',
                                                $selectedOptions[0] ?? null,
                                                );
                                                $selectedOptionName = $selected
                                                ? $selected->translations
                                                ->where('language_id', $lang_id)
                                                ->first()->name ?? $selected->name
                                                : __('Select');
                                                @endphp
                                                <div class="">
                                                    <select
                                                        class="form-select w-full p-2 border border-gray-300 rounded-md text-sm"
                                                        wire:model.live="selectedOptions.{{ $filter->id }}">
                                                        <option value="">{{ __('Select') }}</option>
                                                        @foreach ($filter->options as $option)
                                                        @php
                                                        $optionName =
                                                        $option->translations
                                                        ->where('language_id', $lang_id)
                                                        ->first()->name ?? $option->name;
                                                        @endphp
                                                        <option value="{{ $option->id }}">
                                                            {{ $optionName }}</option>
                                                        @endforeach
                                                    </select>

                                                </div>
                                                @elseif($filterType === 'toggle')
                                                @foreach ($filter->options as $option)
                                                @php
                                                $optionTranslation = $option->translations
                                                ->where('language_id', $lang_id)
                                                ->first();
                                                $optionName = $optionTranslation->name ?? $option->name;
                                                $onLabel =
                                                $optionTranslation->on_label ??
                                                ($option->on_label ?? 'On');
                                                $offLabel =
                                                $optionTranslation->off_label ??
                                                ($option->off_label ?? 'Off');
                                                $isChecked = in_array($option->id, $selectedOptions);
                                                @endphp
                                                <div class="toggle-switch mb-2">
                                                    <label class="toggle-label flex items-center cursor-pointer">
                                                        <div class="relative">
                                                            <input type="checkbox" wire:model.live="selectedOptions"
                                                                value="{{ $option->id }}" class="sr-only peer"
                                                                {{ $isChecked ? 'checked' : '' }}>

                                                            <div
                                                                class="w-12 h-6 bg-gray-300 rounded-full peer-checked:bg-green-500 transition-colors">
                                                            </div>
                                                            <div
                                                                class="absolute top-1 left-1 w-4 h-4 bg-white rounded-full transition-transform peer-checked:translate-x-6">
                                                            </div>
                                                        </div>
                                                        <div class="ml-3">
                                                            <span class="font-medium">{{ $optionName }}</span><br>
                                                            <span class="text-xs text-gray-500">
                                                                {{ $isChecked ? $onLabel : $offLabel }}
                                                            </span>
                                                        </div>
                                                    </label>
                                                </div>
                                                @endforeach
                                                @elseif($filterType === 'slider')
                                                <div x-data="{
                                                            min: {{ $filter->options->min('min_value') ?? 0 }},
                                                            max: {{ $filter->options->max('max_value') ?? 100 }},
                                                            currentMin: {{ $minPrice }},
                                                            currentMax: {{ $maxPrice }},
                                                            unit: '{{ $filter->options->first() ? $filter->options->first()->translations->where('language_id', $lang_id)->first()->unit ?? ($filter->options->first()->unit ?? '') : '' }}',

                                                            init() {
                                                                this.$nextTick(() => {
                                                                    this.setupSlider();
                                                                });
                                                            },

                                                            setupSlider() {
                                                                const slider = this.$refs.slider;
                                                                if (typeof noUiSlider !== 'undefined' && slider) {
                                                                    if (slider.noUiSlider) {
                                                                        slider.noUiSlider.destroy();
                                                                    }

                                                                    noUiSlider.create(slider, {
                                                                        start: [this.currentMin, this.currentMax],
                                                                        connect: true,
                                                                        range: {
                                                                            'min': this.min,
                                                                            'max': this.max
                                                                        }
                                                                    });

                                                                    slider.noUiSlider.on('update', (values) => {
                                                                        this.currentMin = Math.round(values[0]);
                                                                        this.currentMax = Math.round(values[1]);
                                                                    });

                                                                    slider.noUiSlider.on('end', () => {
                                                                        $wire.setPriceRange(this.currentMin, this.currentMax);
                                                                    });
                                                                }
                                                            }
                                                        }" class="range-slider py-4">
                                                    <div class="values-display flex justify-between mb-2">
                                                        <span x-text="currentMin + ' ' + unit"></span>
                                                        <span x-text="currentMax + ' ' + unit"></span>
                                                    </div>

                                                    <div x-ref="slider" class="slider-element"></div>
                                                </div>
                                                @elseif($filterType === 'color')
                                                <div class="color-options flex flex-wrap gap-2">
                                                    @foreach ($filter->options as $option)
                                                    @php
                                                    $isSelected = in_array(
                                                    $option->id,
                                                    $selectedOptions,
                                                    );
                                                    $optionTranslation = $option->translations
                                                    ->where('language_id', $lang_id)
                                                    ->first();
                                                    $colorName =
                                                    $optionTranslation->name ?? $option->name;
                                                    // Get color value from option or fallback to a default
                                                    $colorValue =
                                                    $optionTranslation->color_value ?? '#cccccc';
                                                    @endphp

                                                    <button wire:click="toggleFilterOption({{ $option->id }})"
                                                        class="color-option w-6 h-6 rounded-full border {{ $isSelected ? 'border-black' : 'border-gray-300' }}"
                                                        style="background-color: {{ $colorValue }}; position: relative;"
                                                        title="{{ $colorName }}">
                                                        @if ($isSelected)
                                                        <span
                                                            class="absolute inset-0 flex items-center justify-center text-white">
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="12"
                                                                height="12" viewBox="0 0 24 24" fill="none"
                                                                stroke="currentColor" stroke-width="2"
                                                                stroke-linecap="round" stroke-linejoin="round">
                                                                <polyline points="20 6 9 17 4 12">
                                                                </polyline>
                                                            </svg>
                                                        </span>
                                                        @endif
                                                    </button>
                                                    @endforeach
                                                </div>
                                                @endif
                                            </div>
                                        </div>
                                        @endforeach
                                    </div>
                                </div>

                            </div>

                            <!-- Mobile Filter Drawer Sticky Footer -->
                            <div class="mobile-filter-footer d-lg-none">
                                <button type="button" class="btn-show-results" onclick="closeMobileFilterDrawer()">
                                    @if(isset($products) && $products->total() > 0)
                                        Show {{ $products->total() }}+ results
                                    @else
                                        Show results
                                    @endif
                                </button>
                            </div>

                        </div>

                        @if ($products->count())
                        <div class="auto-choice-rgt ">

                            <!-- Product Count and Sort -->
                            @if ($products->count() > 0)
                            @php
                            $currentPage = $products->currentPage();
                            $perPage = $products->perPage();
                            $total = $products->total();
                            $from = ($currentPage - 1) * $perPage + 1;
                            $to = min($currentPage * $perPage, $total);
                            @endphp
                            @endif
                            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <!-- Mobile Filter Button (matching Image 2) -->
                                    <button type="button" class="mobile-filter-btn d-inline-flex d-lg-none" onclick="openMobileFilterDrawer()" aria-label="Open filters">
                                        <svg width="22" height="16" viewBox="0 0 24 18" fill="none" xmlns="http://www.w3.org/2000/svg" style="vertical-align: middle;">
                                            <path d="M2 5h10m4 0h6M12 2.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5zM2 13h4m4 0h12M6 10.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5z" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                        @php
                                            $activeFilterCount = count($selectedRatings ?? []) + count($selectedCategories ?? []) + count($selectedFeatures ?? []) + (!empty($priceRange) ? 1 : 0);
                                        @endphp
                                        @if($activeFilterCount > 0)
                                            <span class="filter-badge">{{ $activeFilterCount }}</span>
                                        @endif
                                    </button>

                                    @if ($products->count() > 0)
                                    <p class="m-0 showing-p d-none d-sm-block">
                                        Showing {{$from}}-{{$to}} of {{$total}}
                                    </p>
                                    @elseif($products->count() > 0)
                                    <p class="m-0 showing-p d-none d-sm-block">Showing {{ $products->count() }} results</p>
                                    @endif
                                </div>
                                @php
                                $sortOptionsMap = [
                                'highest_rated' => 'Highest rated',
                                'most_reviewed' => 'Most reviewed',
                                'most_recommended' => 'Most recommended',
                                'price_low_high' => 'Price: low to high',
                                'price_high_low' => 'Price: high to low',
                                'name_a_z' => 'Name: A–Z',
                                'name_z_a' => 'Name: Z–A',
                                ];
                                $currentSort = $sortBy ?? 'highest_rated';
                                $currentLabel = $sortOptionsMap[$currentSort] ?? 'Highest rated';
                                @endphp

                                <div class="dropdown d-inline-block">
                                    <button type="button" class="sorting d-inline-flex align-items-center gap-2"
                                        id="topRatedSortDropdownBtn" data-bs-toggle="dropdown" aria-expanded="false"
                                        style="background-color:#fdfdfd; color: #002347;  padding: 7px 16px; border: 1px solid #cbd5e1; outline: none; cursor: pointer;">
                                        <span>Sort: <span style="font-weight: 600;">{{ $currentLabel }}</span></span>
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14"
                                            viewBox="0 0 24 24" fill="none" stroke="#475569" stroke-width="2.5"
                                            stroke-linecap="round" stroke-linejoin="round">
                                            <polyline points="6 9 12 15 18 9" />
                                        </svg>
                                    </button>

                                    <div class="dropdown-menu dropdown-menu-end shadow-sm"
                                        aria-labelledby="topRatedSortDropdownBtn" role="menu"
                                        style="min-width: 230px; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 10px 30px rgba(0,0,0,0.15); padding: 6px 0; margin-top: 6px; overflow: hidden;">
                                        @foreach($sortOptionsMap as $val => $label)
                                        <button type="button" wire:click="setSortBy('{{ $val }}')"
                                            class="dropdown-item d-flex align-items-center justify-content-between px-3 py-2"
                                            style="font-size: 13px; color: #002347; cursor: pointer; background: {{ $currentSort === $val ? '#f8fafc' : 'transparent' }}; border: none; text-align: left;"
                                            onmouseover="this.style.backgroundColor='#f1f5f9'"
                                            onmouseout="this.style.backgroundColor='{{ $currentSort === $val ? '#f8fafc' : 'transparent' }}'">
                                            <span
                                                style="{{ $currentSort === $val ? 'font-weight: 500;' : 'font-weight: 400;' }}">{{ $label }}</span>
                                            @if($currentSort === $val)
                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                                viewBox="0 0 24 24" fill="none" stroke="#1e3050" stroke-width="2.5"
                                                stroke-linecap="round" stroke-linejoin="round"
                                                style="flex-shrink: 0; margin-left: 8px;">
                                                <polyline points="20 6 9 17 4 12" />
                                            </svg>
                                            @endif
                                        </button>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            @if ($products->count() > 0)
                            <p class="m-0 showing-p d-block d-sm-none mb-3" style="font-size: 13.5px; color: #64748b;">
                                Showing {{$from}}-{{$to}} of {{$total}}
                            </p>
                            @endif
                            @if (!empty($products))
                            @foreach ($products as $index => $item)
                            <div class="automotive-card auto-bg" wire:key="product-{{ $item->id }}">
                                <div class="auto-choice-card" style="position: relative; ">
                                    @php
                                    $topAffId = $this->topAffiliatedBusinessId;
                                    $isRecommended = $item->is_affiliate && ($item->id == $topAffId || ($topAffId ===
                                    null && $index === 0));
                                    @endphp
                                    <div class="card-compare-m">
                                        @php
                                        $activeReviews = $item->reviews ? $item->reviews->where('status', 'active') :
                                        collect();
                                        $totalRevCount = $activeReviews->count();
                                        $recCount = $activeReviews->where('recommend', 1)->count();
                                        $recPercent = $totalRevCount > 0 ? round(($recCount / $totalRevCount) * 100) :
                                        0;
                                        @endphp


                                        @if($isRecommended)
                                        <div class="best-value-inline-container" style="padding-bottom:20px">
                                            <div class="best-value-inline">
                                                <!-- <i class="fa-regular fa-thumbs-up"></i> -->
                                                <i class="far fa-star text-warning"></i>
                                                <span
                                                    style="text-transform: none !important;">{{ static_text('category_badge_label') ?: 'Top rated' }}</span>
                                            </div>
                                            <!-- start recomment this section here -->
                                            @if($totalRevCount > 0 && !empty($item->is_affiliate))
                                            <div class="d-flex align-items-center recommended-per"
                                                style="color: #002347; font-size: 13px; font-weight: 600;">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                                    viewBox="0 0 24 24" fill="none" stroke="#002347" stroke-width="2"
                                                    stroke-linecap="round" stroke-linejoin="round"
                                                    style="margin-right: 5px; flex-shrink: 0;">
                                                    <path
                                                        d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3">
                                                    </path>
                                                </svg>
                                                <span>{{ $recPercent }}%
                                                    {{ static_text('recommend_this') ?: 'of users recommend' }}</span>
                                            </div>
                                            @endif
                                            <!-- end recomment this section here -->
                                        </div>
                                        @endif

                                        <div
                                            style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: stretch; gap: 20px; width: 100%;">
                                            <!-- Left Column -->
                                            <div
                                                style="flex: 1 1 0%; display: flex; flex-direction: column; justify-content: flex-start;">
                                                <!-- Logo & Title -->
                                                <div class="auto-choice-hd"
                                                    style="border: none; padding: 0; margin-bottom: 0;">
                                                    <div class="inn_sl_hed" style="width: 100%;">
                                                        <a
                                                            href="{{ route('user.product_detail', ['locale' => app()->getLocale(), 'id' => $item->translations()->first()->slug]) }}">
                                                            <div class="top-product-logo">
                                                                <x-business-logo :business="$item" />
                                                            </div>
                                                        </a>
                                                        <div class="sl_h">
                                                            <div class="inn_h">
                                                                <div class="sl_main">
                                                                    <p class="head">
                                                                        {{ $item->translations->first()->name }}</p>
                                                                    <div class="d-none"
                                                                        wire:key="wishlist-container-{{ $item->id }}">
                                                                        @livewire('wishlist', ['productId' =>
                                                                        $item->id], key('wishlist-' . $item->id))
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            @if($item->should_show_rating)
                                                            <div class="rating-group  d-flex flex-col-mob">
                                                                <span class="rate_box_num"
                                                                    style="">{{ formatRating($item->display_rating) }}</span>
                                                                <div class="">
                                                                    <div class="rating-stars " style="gap:1px;">
                                                                        @for ($i = 1; $i <= 5; $i++) @if ($i
                                                                            <=floor($item->display_rating))
                                                                            <i class="fas fa-star text-warning"></i>
                                                                            @elseif ($i - 0.5 <= $item->display_rating)
                                                                                <i
                                                                                    class="fas fa-star-half-alt text-warning"></i>
                                                                                @else
                                                                                <i class="far fa-star text-warning"></i>
                                                                                @endif
                                                                                @endfor
                                                                    </div>
                                                                </div>
                                                                @if($item->should_show_review_count)
                                                                <span class="" style="">
                                                                    ({{ $item->approved_reviews_count }})
                                                                </span>
                                                                @endif
                                                            </div>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Short Description -->
                                                @if(!empty($item->translations->first()->short_description))
                                                <div class="mb-3 mt-1 text-start"
                                                    style="font-size: 14px; color: #002347; width: 100%;">
                                                    {{ $item->translations->first()->short_description }}
                                                </div>
                                                @endif

                                                <!-- Features -->
                                                @if (!empty($item->is_affiliate))
                                                <div class="slider_content_sec my-3"
                                                    style="width: 100% !important; max-width: 100% !important;">
                                                    <div class="main_feature_lg">
                                                        <div class="feture_box lft_check_box size18"
                                                            style="border: none; padding: 0; background: transparent; min-height: auto; width: 100% !important; max-width: 100% !important;">
                                                            <div class="usp-grid-container"
                                                                style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                                                                @if ($item->usps->count() > 0)
                                                                @foreach ($item->usps->take(4) as $usp)
                                                                <div class="d-flex align-items-center size18">
                                                                    <div class="grn_chk"
                                                                        style="width: 16px; margin-right: 8px; flex-shrink: 0;">
                                                                        <img src="{{ asset('front/img/green-tick.svg') }}" alt="Check"
                                                                            style="width: 100%; height: auto;">
                                                                    </div>
                                                                    <p class="m-0"
                                                                        style="font-size: 14px; font-weight:500 !important; color: #002347; overflow: hidden; text-overflow: ellipsis; ">
                                                                        {{ $usp->text }}</p>
                                                                </div>
                                                                @endforeach
                                                                @else
                                                                <div class="d-flex align-items-center size18">
                                                                    <div class="grn_chk"
                                                                        style="width: 16px; margin-right: 8px; flex-shrink: 0;">
                                                                        <img src="{{ asset('front/img/green-tick.svg') }}" alt="Check"
                                                                            style="width: 100%; height: auto;">
                                                                    </div>
                                                                    <p class="m-0"
                                                                        style="font-size: 14px; font-weight:500 !important; color: #002347; overflow: hidden; text-overflow: ellipsis; ">
                                                                        Free domain & SSL certificate</p>
                                                                </div>
                                                                <div class="d-flex align-items-center size18">
                                                                    <div class="grn_chk"
                                                                        style="width: 16px; margin-right: 8px; flex-shrink: 0;">
                                                                        <img src="{{ asset('front/img/green-tick.svg') }}" alt="Check"
                                                                            style="width: 100%; height: auto;">
                                                                    </div>
                                                                    <p class="m-0"
                                                                        style="font-size: 14px; font-weight:500 !important; color: #002347; overflow: hidden; text-overflow: ellipsis; ">
                                                                        Customizable automatic updates</p>
                                                                </div>
                                                                <div class="d-flex align-items-center size18">
                                                                    <div class="grn_chk"
                                                                        style="width: 16px; margin-right: 8px; flex-shrink: 0;">
                                                                        <img src="{{ asset('front/img/green-tick.svg') }}" alt="Check"
                                                                            style="width: 100%; height: auto;">
                                                                    </div>
                                                                    <p class="m-0"
                                                                        style="font-size: 14px; font-weight:500 !important; color:#002347; overflow: hidden; text-overflow: ellipsis; ">
                                                                        Scalable performance management</p>
                                                                </div>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                                @endif

                                                <!-- Compare Checkbox -->
                                            </div>

                                            <!-- Right Column -->
                                            <div class="rgt_rgt_bx"
                                                style="  flex: 0 0 250px; min-width: 250px; display: flex; flex-direction: column; justify-content: space-between; align-items: stretch; margin-top: 10px;">
                                                <!-- Buttons -->
                                                <div class="auto-choice-btn d-flex flex-column gap-2 mt-3"
                                                    style="width: 100%; margin: 0;">
                                                    @if($item->is_affiliate)
                                                    <a href="{{ $item->getEffectiveWebsiteUrl() ?: ($item->affiliate_link ?: $item->permanent_url) }}"
                                                        class="btn-orng cta cta_orange justify-content-center"
                                                        target="_blank"
                                                        style="display: flex !important; width: 100%; align-items: center;">
                                                        {{ static_text('visit_website') ?: 'Visit website' }}
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                                            viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                            stroke-width="2" stroke-linecap="round"
                                                            stroke-linejoin="round"
                                                            style="width:16px;height:16px;margin-left:6px;flex-shrink:0;">
                                                            <path d="M15 3h6v6"></path>
                                                            <path d="M10 14 21 3"></path>
                                                            <path
                                                                d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6">
                                                            </path>
                                                        </svg>
                                                    </a>
                                                    @endif
                                                    <a href="{{ route('user.product_detail', ['locale' => app()->getLocale(), 'id' => $item->translations()->first()->slug]) }}"
                                                        class="cta cta_outline justify-content-center"
                                                        style="display: flex !important; width: 100%; align-items: center; border: 1px solid #06498b; color: #06498b;">
                                                        {{ static_text('profile_and_reviews') ?: 'Profile & reviews' }}
                                                    </a>
                                                </div>

                                                @php
                                                $allPrices = $item->products
                                                ->flatMap(function ($product) {
                                                return $product->prices;
                                                })
                                                ->sortBy(function ($price) {
                                                $now = Illuminate\Support\Carbon::now();
                                                if ($price->discount_price && $price->discount_expiration_date &&
                                                $now->lte(Illuminate\Support\Carbon::parse($price->discount_expiration_date)))
                                                {
                                                return $price->discount_price;
                                                } elseif ($price->renewal_price) {
                                                return $price->renewal_price;
                                                } else {
                                                return $price->price;
                                                }
                                                });

                                                $startingPrice = $allPrices->first();
                                                $displayPrice = null;

                                                if ($startingPrice) {
                                                $now = Illuminate\Support\Carbon::now();
                                                if ($startingPrice->discount_price &&
                                                $startingPrice->discount_expiration_date &&
                                                $now->lte(Illuminate\Support\Carbon::parse($startingPrice->discount_expiration_date)))
                                                {
                                                $displayPrice = $startingPrice->discount_price;
                                                } elseif ($startingPrice->renewal_price) {
                                                $displayPrice = $startingPrice->renewal_price;
                                                } else {
                                                $displayPrice = $startingPrice->price;
                                                }
                                                }
                                                @endphp

                                                @if ($startingPrice && !empty($item->is_affiliate))
                                                <div class="text-center mt-4 w-100"
                                                    style="padding: 15px 25px; border-radius: 8px;">

                                                    <div
                                                        style="font-size: 13px; color: #002347; font-weight: 600; margin-bottom: 4px;">
                                                        Starting price
                                                    </div>

                                                    <h3
                                                        style="font-weight: 700 !important; color: #002347; font-size: 26px !important; margin-bottom: 2px;">
                                                        {{ $startingPrice->currency }}{{ number_format($displayPrice, 2) }}
                                                    </h3>

                                                    @if (
                                                    !empty($startingPrice->additional_info) &&
                                                    !in_array(
                                                    strtoupper(trim((string) $startingPrice->additional_info)),
                                                    ['NA', 'N/A', 'NULL']
                                                    )
                                                    )
                                                    <p style="font-size: 11px; margin-bottom: 0;">
                                                        {{ $startingPrice->additional_info }}
                                                    </p>
                                                    @elseif(!empty($startingPrice->time_unit) &&
                                                    !in_array(strtolower($startingPrice->time_unit), ['one_time', 'na',
                                                    'n/a', 'null']))
                                                    <p style="font-size: 11px; margin-bottom: 0;">
                                                        per {{ strtolower($startingPrice->time_unit) }}
                                                    </p>
                                                    @endif

                                                </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                    <div style="width: 100%;">
                                        <livewire:compare-products :item="$item" :key="'compare-' . $item->id" />

                                    </div>
                                </div>
                            </div>
                            @endforeach
                            @endif
                            <!-- Pagination Links -->
                            @php
                            $currentPage = $products->currentPage();
                            $lastPage = $products->lastPage() ?? 1;
                            $maxVisible = 7;

                            $startPage = max(1, $currentPage - floor($maxVisible / 2));
                            $endPage = min($lastPage, $startPage + $maxVisible - 1);

                            if ($endPage - $startPage + 1 < $maxVisible) { $startPage=max(1, $endPage - $maxVisible +
                                1); } $showLeftDots=$startPage> 2;
                                $showRightDots = $endPage < $lastPage - 1; @endphp @if ($lastPage> 1)
                                    <div class="btn-pages">
                                        {{-- Previous Button (only if there's a previous page) --}}
                                        @if ($currentPage > 1)
                                        <a href="{{ $this->getCleanUrl($currentPage - 1) }}"
                                            aria-label="Previous page"
                                            wire:click.prevent="previousPage" class="pagination-btn pagination-arrow">
                                            <i class="fa-solid fa-chevron-left"></i>
                                        </a>
                                        @endif

                                        {{-- First Page --}}
                                        @if ($startPage > 1)
                                        <a href="{{ $this->getCleanUrl(1) }}" wire:click.prevent="gotoPage(1)"
                                            class="pagination-btn {{ $currentPage == 1 ? 'active' : '' }}">1</a>

                                        @if ($showLeftDots)
                                        <span class="pagination-dots">...</span>
                                        @endif
                                        @endif

                                        {{-- Page Numbers --}}
                                        @for ($page = $startPage; $page <= $endPage; $page++) <a
                                            href="{{ $this->getCleanUrl($page) }}"
                                            wire:click.prevent="gotoPage({{ $page }})"
                                            class="pagination-btn {{ $currentPage == $page ? 'active' : '' }}">
                                            {{ $page }}</a>
                                            @endfor

                                            {{-- Last Page --}}
                                            @if ($endPage < $lastPage) @if ($showRightDots) <span
                                                class="pagination-dots">...</span>
                                                @endif

                                                <a href="{{ $this->getCleanUrl($lastPage) }}"
                                                    wire:click.prevent="gotoPage({{ $lastPage }})"
                                                    class="pagination-btn {{ $currentPage == $lastPage ? 'active' : '' }}">{{ $lastPage }}</a>
                                                @endif

                                                {{-- Next Button (only if there's a next page) --}}
                                                @if ($currentPage < $lastPage) <a
                                                    href="{{ $this->getCleanUrl($currentPage + 1) }}"
                                                    aria-label="Next page"
                                                    wire:click.prevent="nextPage"
                                                    class="pagination-btn pagination-arrow next">
                                                    <i class="fa-solid fa-chevron-right"></i>
                                                    </a>
                                                    @endif
                                    </div>
                                    @endif

                        </div>
                        @else

                        <div class="auto-choice-rgt">

                            @if($products->count() > 0)
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div class="showing_tabs">
                                    <p class="m-0" style="font-size: 13px; color:#5b6b7a;">Showing
                                        {{ $products->count() }} results </p>
                                </div>
                                <div class="d-none">
                                    <x-social-icon />
                                </div>
                            </div>
                            @endif

                            <div class="alert alert-info py-4 px-3"
                                style="background-color:#f7f9fb; border: 1px solid #e2e8f0; border-radius: 8px;">
                                @if ($this->hasActiveFilters())
                                <h4 class="mb-2 text-center fw-bold" style="color: #1e3050; font-size: 20px;">No matches
                                    found</h4>
                                <p class="m-0 text-center text-secondary" style="font-size: 15px;">Try adjusting or
                                    removing some filters to see more options.</p>
                                @else
                                <h4 class="m-0 text-center fw-bold" style="color: #1e3050; font-size: 20px;">No matches
                                    found</h4>
                                @endif
                            </div>
                        </div>
                        {{-- <div class="auto-choice-rgt" style="position: relative; min-height: 300px;">
                                <div style="position: absolute; top: 0; left: 0; z-index: 1050; margin: 1rem;">
                                    <div class="alert alert-info text-start shadow" style="max-width: 320px;">
                                        @if ($this->hasActiveFilters())
                                        <p class="mb-3">{{ static_text('no_prod_mach_fil') }}</p>
                        <button wire:click="clearFilters" class="btn btn-primary btn-sm">
                            <i class="fa fa-refresh me-1"></i> {{ static_text('reset_filter') }}
                        </button>
                        @else
                        <p class="mb-0">
                            {{ static_text('no_prod_mach_fil') ?: 'No products found matching your selected filters.' }}
                        </p>
                        @endif
                    </div>
                </div>
            </div> --}}
            @endif
        </div>
    </div>
</div>
</div>
<livewire:compare-bar />
    </section>
    @if(($products->currentPage() ?? ($page ?? 1)) == 1)
    <!-- Explore Top-Rated Categories Section -->
    @if(isset($exploreCategories) && $exploreCategories->isNotEmpty())
    <section class="explore-categories-sec py-5" style="background: #f8fafc; border-top: 1px solid #eef2f6;">
        <div class="container">
            <div class="text-start mb-4">
                <h2 style="margin-bottom: 8px;">
                    {{ $topProductContents['explore_categories_headline'] ?? 'Explore top-rated categories' }}</h2>
                <div style=" margin-bottom: 0;">{!! $topProductContents['explore_categories_subheadline'] ?? 'Discover
                    top-rated software, services, and solutions across our most popular categories.' !!}</div>
            </div>

            <div class="explore-categories-list d-flex flex-column gap-4">
                @foreach($exploreCategories as $cat)
                @php
                $trans = null;
                if (isset($cat->translations)) {
                if (is_object($cat->translations) && !($cat->translations instanceof
                \Illuminate\Database\Eloquent\Collection)) {
                $trans = $cat->translations;
                } elseif ($cat->translations instanceof \Illuminate\Database\Eloquent\Collection &&
                $cat->translations->isNotEmpty()) {
                $trans = $cat->translations->first();
                }
                }
                $catItemName = $trans->name ?? $cat->name ?? '';
                $currentLangId = $lang_id ?? (function_exists('getCurrentLanguageID') ? getCurrentLanguageID() : 1);
                $resolvedExploreLink = \App\Services\ContentTemplateService::resolveCategorySection($cat, 'explore_link', $currentLangId);
                $catItemSeeAllText = !empty($resolvedExploreLink['headline'])
                    ? $resolvedExploreLink['headline']
                    : ($trans->see_all_text ?? ('See all ' . $catItemName));
                $catItemSlug = $trans->slug ?? $cat->slug ?? (string)$cat->id;
                $catItemDesc = !empty($cat->custom_top_rated_description)
                ? $cat->custom_top_rated_description
                : (!empty($trans->top_rated_description)
                ? $trans->top_rated_description
                : ($trans->description ?? $cat->description ?? ''));
                if (empty($catItemDesc) && !empty($catItemName)) {
                $catItemDesc = 'Compare ' . $catItemName . ' providers offering different services and solutions.
                Explore providers using features, starting prices, real user reviews, and community ratings to identify
                the right match.';
                }
                @endphp
                @if(!empty($catItemName))
                <div class="subcat-block p-4"
                    style="background: #fdfdfd; border-radius: 14px; border: 1px solid #e2e8f0; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h3 style="margin: 0;">{{ $catItemName }}</h3>
                        <a href="{{ route('category.detail', ['locale' => app()->getLocale(), 'slug' => $catItemSlug]) }}"
                            class="subcat-link" onmouseover="this.style.textDecoration='underline'"
                            onmouseout="this.style.textDecoration='none'">
                            {{ !empty($catItemSeeAllText) ? $catItemSeeAllText : 'See all ' . $catItemName }}
                        </a>
                    </div>

                    <div class="category-description-text" style="margin-bottom: 20px;">{!! $catItemDesc !!}</div>

                    <div class="top-products-grid">
                        @foreach($cat->top_businesses ?? [] as $business)
                        @php
                        $hasTrackedUrl = !empty($business->getTrackedUrl());
                        @endphp
                        <a href="{{ route('user.product_detail', ['locale' => app()->getLocale(), 'id' => $business->translations->first()->slug ?? $business->slug]) }}"
                            class="top-product-card d-flex flex-column justify-content-between p-3 text-decoration-none"
                            style="background: #f8fafc !important; border: 1px solid #e2e8f0; border-radius: 8px; color: inherit; display: flex;">
                            <div class="d-flex align-items-center gap-2">
                                <div class="top-product-logo"
                                    style="width: 45px; height: 45px; flex-shrink: 0; display: flex; align-items: center; justify-content: center;">
                                    <x-business-logo :business="$business" />
                                </div>
                                <div class="top-product-info min-w-0">
                                    <p class="m-0 d-flex align-items-center gap-1">
                                        {{ $business->translations->first()->name ?? $business->name }}
                                    </p>
                                    @if($business->should_show_rating)
                                    <div class="rating-group">
                                        <span
                                            class="rate_box_num">{{ formatRating($business->display_rating) }}</span>
                                        <div class="rating-stars">
                                            @for ($i = 1; $i <= 5; $i++) @if ($i <=floor($business->display_rating))
                                                <i class="fas fa-star"></i>
                                                @elseif ($i - 0.5 <= $business->display_rating)
                                                    <i class="fas fa-star-half-alt"></i>
                                                    @else
                                                    <i class="far fa-star"></i>
                                                    @endif
                                                    @endfor
                                        </div>
                                        @if($business->should_show_review_count)
                                        <span class="">({{ $business->approved_reviews_count }})</span>
                                        @endif
                                    </div>
                                    @endif
                                </div>
                            </div>
                        </a>
                        @endforeach
                    </div>

                </div>
                @endif
                @endforeach
            </div>
        </div>
    </section>
    @endif

    <!-- Dynamic Text Sections -->
    @if(isset($textSections) && is_array($textSections) && count($textSections) > 0)
    <section class="top-rated-text-sections py-5 d-none" style="background: #ffffff; border-top: 1px solid #eef2f6;">
        <div class="container">
            <div class="row">
                <div class="">
                    @foreach($textSections as $section)
                    <div class="content-section-block mb-5">
                        @if(!empty($section['h2_title']))
                        <h2 style="margin-bottom: 16px;">
                            {{ $section['h2_title'] }}
                        </h2>
                        @endif

                        @if(!empty($section['h2_text']))
                        <div class="rich-text-content" style=" color: #5b6b7a; margin-bottom: 20px;">
                            {!! $section['h2_text'] !!}
                        </div>
                        @endif

                        @if(!empty($section['sub_sections']) && is_array($section['sub_sections']))
                        @foreach($section['sub_sections'] as $sub)
                        <div class="sub-section-block mt-4 mb-3">
                            <div
                                class="d-flex {{ (isset($sub['h3_image_position']) && $sub['h3_image_position'] == 'Right') ? 'flex-row-reverse' : 'flex-row' }} gap-3 align-items-start">
                                @if(!empty($sub['h3_image']))
                                <div class="sub-section-image flex-shrink-0">
                                    <img src="{{ asset($sub['h3_image']) }}" alt="Sub-section Image"
                                        style="width: {{ $sub['h3_image_size'] ?? '50px' }};">
                                </div>
                                @endif
                                <div class="sub-section-content flex-grow-1">
                                    @if(!empty($sub['h3_title']))
                                    <h3 style="margin-bottom: 10px;">
                                        {{ $sub['h3_title'] }}
                                    </h3>
                                    @endif
                                    @if(!empty($sub['h3_text']))
                                    <div class="rich-text-content" style="color: #5b6b7a;">
                                        {!! $sub['h3_text'] !!}
                                    </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                        @endforeach
                        @endif
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
    @endif

    <!-- Top-Rated FAQs Section -->
    @if(isset($faqs) && is_array($faqs) && count($faqs) > 0)
    <section class="top-rated-faq-sec py-5 d-none" style="background: #f8fafc; border-top: 1px solid #eef2f6;">
        <div class="container">
            <div class="row">
                <div class="">
                    <div class="text-start mb-4">
                        <h2 style="margin-bottom: 8px;">
                            {{ $topProductContents['faq_section_headline'] ?? 'Frequently asked questions' }}</h2>
                        <p style="margin-bottom: 0;">{!! $topProductContents['faq_section_subheadline'] ?? 'Everything
                            you need to know about Localio top-rated rankings and community reviews.' !!}</p>
                    </div>

                    <div class="accordion" id="topRatedFaqAccordion">
                        @foreach($faqs as $fIndex => $faq)
                        @if($loop->iteration > 10) @break @endif
                        <div class="accordion-item mb-3"
                            style="border-radius: 8px !important; border: 1px solid #e2e8f0; overflow: hidden;">
                            <h3 class="accordion-header" id="faqHeading{{ $fIndex }}">
                                <button class="accordion-button {{ $fIndex > 0 ? 'collapsed' : '' }}" type="button"
                                    data-bs-toggle="collapse" data-bs-target="#faqCollapse{{ $fIndex }}"
                                    aria-expanded="{{ $fIndex === 0 ? 'true' : 'false' }}"
                                    aria-controls="faqCollapse{{ $fIndex }}"
                                    style="font-weight: 600; font-size: 16px; color: #002347; background-color: #fff;">
                                    {{ $faq['question'] }}
                                </button>
                            </h3>
                            <div id="faqCollapse{{ $fIndex }}"
                                class="accordion-collapse collapse {{ $fIndex === 0 ? 'show' : '' }}" role="region"
                                aria-labelledby="faqHeading{{ $fIndex }}" data-bs-parent="#topRatedFaqAccordion">
                                <div class="accordion-body rich-text-content" style="background-color: #fff;">
                                    {!! $faq['answer'] !!}
                                </div>
                            </div>
                        </div>
                        @endforeach
                    </div>

                    <div class="text-center mt-4">
                        <a href="{{ route('top-rated.faqs', ['locale' => app()->getLocale()]) }}" class="btn-g-link">
                            View all FAQs
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>
    @endif
    <!-- here add discution section -->
    <section class="category-discussions-sec py-5" id="topRatedDiscussionsSection" style="background: #ffffff; border-top: 1px solid #e2e8f0;">
        <div class="container">
            <x-community-discussion :isTopRated="true" bName="Top Rated" promptPlaceholder="Ask questions or share something with other Localio users…" emptyHeadline="No discussions yet." />
        </div>
    </section>
    <!-- here end discution section -->

    <div class="subs_sec light top_rated_org_sec ">
        <x-news-letter-subscription />
    </div>
    @endif
    <script>
    function initPriceSlider() {
        setTimeout(() => {
            const slider = document.getElementById('priceRangeSlider2');
            const minInput = document.getElementById('minPriceInput2');
            const maxInput = document.getElementById('maxPriceInput2');
            // Get the dynamic maximum price from the data attribute
            const maxPriceValue = slider.dataset.maxPrice ? parseInt(slider.dataset.maxPrice) : 10000;

            if (!slider || !minInput || !maxInput || typeof noUiSlider === 'undefined') {
                console.warn("Slider init failed.");
                return;
            }

            if (slider.noUiSlider) {
                slider.noUiSlider.destroy();
            }

            noUiSlider.create(slider, {
                start: [parseInt(minInput.value) || 0, parseInt(maxInput.value) || maxPriceValue],
                connect: true,
                range: {
                    min: 0,
                    max: maxPriceValue
                },
                step: Math.max(1, Math.floor(maxPriceValue / 100)) // Dynamic step based on max price
            });

            const lowerHandle = slider.querySelector('.noUi-handle-lower');
            const upperHandle = slider.querySelector('.noUi-handle-upper');
            if (lowerHandle) lowerHandle.setAttribute('aria-label', 'Minimum price');
            if (upperHandle) upperHandle.setAttribute('aria-label', 'Maximum price');

            slider.noUiSlider.on('update', function(values) {
                const min = Math.round(values[0]);
                const max = Math.round(values[1]);
                minInput.value = min;
                maxInput.value = max;
            });

            slider.noUiSlider.on('change', function() {
                minInput.dispatchEvent(new Event('input', {
                    bubbles: true
                }));
                maxInput.dispatchEvent(new Event('input', {
                    bubbles: true
                }));
            });

            minInput.addEventListener('change', function() {
                slider.noUiSlider.set([this.value, null]);
            });

            maxInput.addEventListener('change', function() {
                slider.noUiSlider.set([null, this.value]);
            });
        }, 100); // slight delay to ensure DOM is updated
    }

    document.addEventListener('DOMContentLoaded', initPriceSlider);
    document.addEventListener('livewire:load', initPriceSlider);

    // Set up a listener for Livewire events that might update max price
    document.addEventListener('livewire:initialized', () => {
        Livewire.on('set-price-range', (data) => {
            const slider = document.getElementById('priceRangeSlider2');
            if (slider && data.maxPrice) {
                slider.dataset.maxPrice = data.maxPrice;
                // Re-initialize slider with the new max value
                initPriceSlider();
            }
        });
    });
    // Livewire.hook('message.processed', (message, component) => {
    //     initPriceSlider(); // Re-initialize after DOM is updated by Livewire
    // });
    </script>
    <script>
    window.addEventListener('scroll-to-middle', function() {
        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    });
    window.addEventListener('scroll-to-top', function() {
        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    });
    // Update browser URL when pagination changes
    window.addEventListener('update-pagination-url', function(event) {
        window.history.pushState(null, '', event.detail.url);
    });
    </script>



</div>
</div>
