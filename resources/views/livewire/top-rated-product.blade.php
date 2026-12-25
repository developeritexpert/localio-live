<div>
    <div>
@include('User.partials.business_listing_card_styles')
@push('styles')
<style>
    [x-cloak] {
        display: none !important;
    }

    /* ---------- Top Rated Quick-Jump Categories ---------- */
    .tr-quick-sec {
        padding: 36px 0 20px;
        background: #ffffff;
    }
    .tr-section-title {
        font-size: clamp(1.35rem, 2.2vw, 1.65rem);
        font-weight: 800;
        color: var(--color-dark-blue-text, #002347);
        letter-spacing: -0.015em;
        margin: 0 0 6px;
        line-height: 1.25;
    }
    .tr-section-sub {
        font-size: 14.5px;
        color: #5b6b7a;
        margin: 0 0 20px;
        line-height: 1.5;
    }
    .tr-section-sub p {
        margin: 0;
    }
    .tr-quick-grid {
        display: grid;
        grid-template-columns: repeat(7, minmax(0, 1fr));
        gap: 14px;
    }
    .tr-quick-card {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        gap: 10px;
        padding: 18px 12px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        text-decoration: none !important;
        color: var(--color-dark-blue-text, #002347) !important;
        font-size: 13.5px;
        font-weight: 700;
        line-height: 1.25;
        min-height: 106px;
    }
    .tr-quick-card:hover {
        border-color: #93c5fd;
        box-shadow: 0 4px 12px rgba(15, 45, 90, 0.06);
    }
    .tr-quick-card .tr-quick-icon {
        width: 44px;
        height: 44px;
        border-radius: 10px;
        background: #f0f6ff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .tr-quick-card--explore {
        background: #fff9f5;
        border-color: #fdba8c;
        color: var(--color-dark-blue-text, #002347) !important;
    }
    .tr-quick-card--explore .tr-quick-icon {
        background: transparent;
        color: var(--color-primary-orange, #ff662e);
    }
    .tr-quick-card--explore:hover {
        border-color: var(--color-primary-orange, #ff662e);
        background: #fff3eb;
    }

    /* ---------- Top Rated Main Ranked List ---------- */
    .tr-list-sec {
        padding: 20px 0 40px;
        background: #ffffff;
    }
    .tr-list-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 6px 24px rgba(15, 45, 90, 0.04);
        overflow: hidden;
    }
    .tr-toolbar {
        display: grid;
        grid-template-columns: minmax(220px, 1.45fr) repeat(3, minmax(150px, 1fr)) auto;
        gap: 10px;
        padding: 16px 20px;
        background: #fcfdff;
        border-bottom: 1px solid #e8eef6;
        align-items: center;
    }
    .tr-search-wrap {
        position: relative;
    }
    .tr-search-wrap svg {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: #64748b;
        pointer-events: none;
    }
    .tr-toolbar .tr-input,
    .tr-toolbar .tr-select {
        width: 100%;
        height: 40px;
        border: 1px solid #d5dfeb;
        border-radius: 8px;
        background-color: #ffffff;
        font-size: 13.5px;
        color: var(--color-dark-blue-text, #002347);
        outline: none;
    }
    .tr-toolbar .tr-input {
        padding: 0 12px 0 36px;
    }
    .tr-toolbar .tr-select {
        padding: 0 30px 0 12px;
        font-weight: 500;
        cursor: pointer;
    }
    .tr-toolbar .tr-input:focus,
    .tr-toolbar .tr-select:focus {
        border-color: #3b82f6;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
    }
    .tr-sort-btn {
        height: 40px;
        padding: 0 14px;
        border: 1px solid #d5dfeb;
        border-radius: 8px;
        background: #ffffff;
        color: var(--color-dark-blue-text, #002347);
        font-size: 13.5px;
        white-space: nowrap;
        cursor: pointer;
    }
    .tr-sort-btn:hover {
        background: #f8fafc;
    }
    .tr-rows {
        display: flex;
        flex-direction: column;
    }
    .tr-row {
        display: grid;
        grid-template-columns: 44px 48px minmax(180px, 1.3fr) minmax(190px, 1fr) auto;
        gap: 16px;
        align-items: center;
        padding: 16px 20px;
        border-bottom: 1px solid #edf2f7;
    }
    .tr-row:last-child {
        border-bottom: none;
    }
    .tr-row:hover {
        background: #f9fbff;
    }
    .tr-rank-badge {
        width: 34px;
        height: 34px;
        border-radius: 8px;
        background: #f1f5f9;
        color: var(--color-dark-blue-text, #002347);
        font-weight: 800;
        font-size: 15px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .tr-rank-badge--top {
        background: #fff1e8;
        color: var(--color-primary-orange, #ff662e);
    }
    .tr-row-logo {
        width: 48px;
        height: 48px;
        border-radius: 10px;
        overflow: hidden;
        flex-shrink: 0;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .tr-row-logo .business-logo,
    .tr-row-logo > * {
        width: 48px !important;
        height: 48px !important;
        border-radius: 10px !important;
    }
    .tr-row-identity {
        min-width: 0;
    }
    .tr-row-name {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 16px;
        font-weight: 700;
        color: var(--color-dark-blue-text, #002347) !important;
        text-decoration: none !important;
        line-height: 1.25;
        max-width: 100%;
    }
    .tr-row-name:hover {
        color: #174889 !important;
    }
    .tr-row-name span {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .tr-row-cat {
        font-size: 13px;
        color: #64748b;
        margin-top: 2px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .tr-row-rating {
        display: flex;
        align-items: center;
        gap: 7px;
        flex-wrap: wrap;
    }
    .tr-row-score {
        font-size: 15.5px;
        font-weight: 800;
        color: var(--color-dark-blue-text, #002347);
    }
    .tr-row-stars {
        color: var(--color-primary-orange, #ff662e);
        font-size: 14px;
        display: inline-flex;
        gap: 2px;
        line-height: 1;
    }
    .tr-row-reviews {
        font-size: 13px;
        color: #5b6b7a;
        white-space: nowrap;
    }
    .tr-row-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        justify-content: flex-end;
    }
    .tr-profile-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 9px 16px;
        border: 1.5px solid #cbd5e1;
        border-radius: 8px;
        background: #ffffff;
        color: var(--color-dark-blue-text, #002347) !important;
        font-size: 13.5px;
        font-weight: 600;
        text-decoration: none !important;
        white-space: nowrap;
    }
    .tr-profile-btn:hover {
        background: #174889;
        border-color: #174889;
        color: #ffffff !important;
    }
    .tr-view-more-wrap {
        display: flex;
        justify-content: center;
        padding: 16px 20px;
        background: #fcfdff;
        border-top: 1px solid #edf2f7;
    }
    .tr-view-more-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 10px 24px;
        background: #e9f2ff;
        color: #0b4a9c;
        border: 1px solid #cfe0fa;
        border-radius: 8px;
        font-size: 14px;
        font-weight: 700;
        cursor: pointer;
    }
    .tr-view-more-btn:disabled {
        opacity: 0.65;
        cursor: wait;
    }
    .tr-view-more-btn:hover:not(:disabled) {
        background: #dbeaff;
        border-color: #93c5fd;
    }
    .tr-list-footer {
        margin-top: 16px;
    }
    .tr-active-meta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 10px 20px;
        background: #f8fafc;
        border-bottom: 1px solid #edf2f7;
        font-size: 13px;
        color: #5b6b7a;
        gap: 10px;
        flex-wrap: wrap;
    }
    .tr-clear-link {
        background: transparent;
        border: none;
        padding: 0;
        color: #174889;
        font-weight: 600;
        font-size: 13px;
        cursor: pointer;
        text-decoration: underline;
    }

    /* ---------- Explore Top-Rated Categories (3x2 grid) ---------- */
    .tr-explore-sec {
        padding: 36px 0 32px;
        background: #f8fafc;
        border-top: 1px solid #eef2f6;
    }
    .tr-explore-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 18px;
    }
    .tr-explore-card {
        display: flex;
        flex-direction: column;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 20px;
        box-shadow: 0 4px 12px rgba(15, 45, 90, 0.03);
    }
    .tr-explore-card:hover {
        border-color: #cbd5e1;
        box-shadow: 0 8px 22px rgba(15, 45, 90, 0.06);
    }
    .tr-explore-card-head {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        margin-bottom: 14px;
    }
    .tr-explore-icon {
        width: 44px;
        height: 44px;
        border-radius: 10px;
        background: #f0f6ff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .tr-explore-card-title {
        font-size: 18px;
        font-weight: 700;
        color: var(--color-dark-blue-text, #002347);
        margin: 0 0 3px;
        line-height: 1.25;
    }
    .tr-explore-card-desc,
    .tr-explore-card-desc p {
        font-size: 13px;
        color: #5b6b7a;
        line-height: 1.45;
        margin: 0;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }
    .tr-explore-biz-list {
        list-style: none;
        padding: 12px 0;
        margin: 0 0 12px;
        border-top: 1px solid #eef2f6;
        border-bottom: 1px solid #eef2f6;
        display: flex;
        flex-direction: column;
        gap: 10px;
        flex: 1;
    }
    .tr-explore-biz-link {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        text-decoration: none !important;
        color: var(--color-dark-blue-text, #002347) !important;
        font-size: 14px;
        font-weight: 600;
        line-height: 1.3;
    }
    .tr-explore-biz-link:hover .tr-explore-biz-name {
        color: #174889;
        text-decoration: underline;
    }
    .tr-explore-biz-left {
        display: flex;
        align-items: center;
        gap: 6px;
        min-width: 0;
    }
    .tr-explore-biz-rank {
        color: #64748b;
        font-weight: 600;
        flex-shrink: 0;
    }
    .tr-explore-biz-name {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .tr-explore-biz-rating {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        flex-shrink: 0;
        font-size: 13px;
        font-weight: 700;
        color: var(--color-dark-blue-text, #002347);
    }
    .tr-explore-biz-stars {
        color: var(--color-primary-orange, #ff662e);
        font-size: 11.5px;
        display: inline-flex;
        gap: 1px;
    }
    .tr-browse-link {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        color: #0b4a9c !important;
        font-size: 13.5px;
        font-weight: 700;
        text-decoration: none !important;
        margin-top: auto;
    }
    .tr-browse-link:hover {
        text-decoration: underline !important;
    }

    /* ---------- Trust Bar ---------- */
    .tr-trust-sec {
        padding: 28px 0 36px;
        background: #f8fafc;
    }
    .tr-trust-card {
        display: grid;
        grid-template-columns: minmax(190px, 0.9fr) repeat(3, minmax(0, 1fr));
        gap: 20px;
        align-items: center;
        background: linear-gradient(90deg, #eef5ff 0%, #f5f9ff 100%);
        border: 1px solid #dbe7f6;
        border-radius: 14px;
        padding: 22px 26px;
    }
    .tr-trust-title {
        font-size: 18px;
        font-weight: 800;
        color: var(--color-dark-blue-text, #002347);
        line-height: 1.25;
        margin: 0 0 6px;
    }
    .tr-trust-link {
        background: transparent;
        border: none;
        padding: 0;
        font-size: 13px;
        font-weight: 600;
        color: #0b4a9c;
        cursor: pointer;
        text-decoration: underline;
    }
    .tr-trust-item {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        border-left: 1px solid #d5e2f3;
        padding-left: 18px;
    }
    .tr-trust-icon {
        width: 36px;
        height: 36px;
        border-radius: 9px;
        background: #ffffff;
        border: 1px solid #dbe7f6;
        color: #1d65e1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .tr-trust-item h3 {
        font-size: 14.5px;
        font-weight: 700;
        color: var(--color-dark-blue-text, #002347);
        margin: 0 0 2px;
    }
    .tr-trust-item p {
        font-size: 12.5px;
        color: #5b6b7a;
        margin: 0;
        line-height: 1.4;
    }

    /* ---------- Responsive Breakpoints ---------- */
    @media (max-width: 1199.98px) {
        .tr-quick-grid {
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }
        .tr-toolbar {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .tr-search-wrap {
            grid-column: 1 / -1;
        }
    }
    @media (max-width: 991.98px) {
        .tr-explore-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .tr-row {
            grid-template-columns: 38px 46px minmax(0, 1fr) auto;
            gap: 12px;
        }
        .tr-row-rating {
            grid-column: 3 / 4;
        }
        .tr-row-actions {
            grid-column: 4 / 5;
            grid-row: 1 / 3;
        }
        .tr-trust-card {
            grid-template-columns: 1fr;
            gap: 14px;
        }
        .tr-trust-item {
            border-left: none;
            padding-left: 0;
            border-top: 1px solid #d5e2f3;
            padding-top: 12px;
        }
    }
    @media (max-width: 575.98px) {
        .tr-quick-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }
        .tr-quick-card {
            min-height: 92px;
            padding: 14px 10px;
            font-size: 12.5px;
        }
        .tr-toolbar {
            grid-template-columns: 1fr;
            padding: 12px 14px;
        }
        .tr-row {
            grid-template-columns: 32px 42px minmax(0, 1fr);
            padding: 14px;
            gap: 10px;
        }
        .tr-row-logo,
        .tr-row-logo .business-logo,
        .tr-row-logo > * {
            width: 42px !important;
            height: 42px !important;
        }
        .tr-row-rating {
            grid-column: 1 / -1;
        }
        .tr-row-actions {
            grid-column: 1 / -1;
            grid-row: auto;
            justify-content: space-between;
        }
        .tr-profile-btn {
            flex: 1;
            justify-content: center;
        }
        .tr-explore-grid {
            grid-template-columns: 1fr;
        }
    }
    strong {
        font-weight: 600;
    }
</style>
@endpush

    @php
        $currentPageNum = (int) ($products->currentPage() ?? ($page ?? 1));
        $currentPerPage = (int) ($products->perPage() ?? ($perPage ?? 4));
        $isFirstPage = $currentPageNum === 1;
        $localeCode = app()->getLocale();
        $quickCategories = isset($exploreCategories) ? $exploreCategories->take(6) : collect();
        $selectedCatObj = !empty($selectedCategoryId)
            ? collect($categoryOptions ?? [])->firstWhere('id', (int) $selectedCategoryId)
            : null;
        $subcategoryOptions = $selectedCatObj['subcategories'] ?? [];
        $currentRatingFilter = !empty($selectedRatings) ? (string) min($selectedRatings) : '';
        $hasActiveToolbarFilters = ($searchTerm !== '')
            || !empty($selectedCategoryId)
            || !empty($selectedSubcategoryId)
            || !empty($selectedRatings)
            || ($sortBy !== 'highest_rated');
    @endphp

    {{-- 1. Quick-Jump Popular Categories Row (Page 1) --}}
    @if($isFirstPage && $quickCategories->isNotEmpty())
    <section class="tr-quick-sec">
        <div class="container">
            <h2 class="tr-section-title">{{ static_text('top_rated_quick_headline') ?: 'Find top-rated solutions for your needs' }}</h2>
            <p class="tr-section-sub">{{ static_text('top_rated_quick_subheadline') ?: 'Jump to the most popular categories or explore all highly rated services on Localio.' }}</p>

            <div class="tr-quick-grid">
                @foreach($quickCategories as $qCat)
                    @php
                        $qTrans = ($qCat->translations instanceof \Illuminate\Database\Eloquent\Collection)
                            ? $qCat->translations->first()
                            : ($qCat->translations ?? null);
                        $qName = $qTrans->name ?? $qCat->name ?? '';
                        $qSlug = $qTrans->slug ?? $qCat->slug ?? (string) $qCat->id;
                    @endphp
                    @if(!empty($qName))
                    <a href="{{ route('top-rated-product', ['locale' => $localeCode, 'category' => $qSlug]) }}"
                       class="tr-quick-card">
                        <span class="tr-quick-icon">
                            <x-category-icon :category="$qCat" :size="28" />
                        </span>
                        <span>{{ $qName }}</span>
                    </a>
                    @endif
                @endforeach

                <a href="{{ url('/' . $localeCode . '/categories') }}" class="tr-quick-card tr-quick-card--explore">
                    <span class="tr-quick-icon" aria-hidden="true">
                        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                            <polyline points="12 5 19 12 12 19"></polyline>
                        </svg>
                    </span>
                    <span>{{ static_text('explore_all_categories') ?: 'Explore all categories' }}</span>
                </a>
            </div>
        </div>
    </section>
    @endif

    {{-- 2. Main Top-Rated Ranked List --}}
    <section class="tr-list-sec top_rate_pg">
        <div class="container">
            <h2 class="tr-section-title">
                {{ $topProductContents['top_rated_listing_headline'] ?? 'Top-rated digital services across all categories' }}
            </h2>
            <div class="tr-section-sub">
                {!! $topProductContents['top_rated_listing_subheadline'] ?? 'A curated selection of the highest-rated businesses on Localio, based on real user reviews.' !!}
            </div>

            <div class="tr-list-card">
                {{-- Filter Toolbar --}}
                <div class="tr-toolbar">
                    <div class="tr-search-wrap">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <input type="text"
                               class="tr-input"
                               wire:model.live.debounce.350ms="searchTerm"
                               placeholder="{{ static_text('search_top_rated_placeholder') ?: 'Search top-rated services...' }}"
                               aria-label="Search top-rated services">
                    </div>

                    <select class="tr-select" wire:model.live="selectedCategoryId" aria-label="Filter by category">
                        <option value="">{{ static_text('all_categories') ?: 'All Categories' }}</option>
                        @foreach($categoryOptions ?? [] as $catOpt)
                            <option value="{{ $catOpt['id'] }}">{{ $catOpt['name'] }}</option>
                        @endforeach
                    </select>

                    <select class="tr-select"
                            wire:model.live="selectedSubcategoryId"
                            aria-label="Filter by subcategory"
                            {{ empty($subcategoryOptions) ? 'disabled' : '' }}>
                        <option value="">{{ static_text('all_subcategories') ?: 'All Subcategories' }}</option>
                        @foreach($subcategoryOptions as $subOpt)
                            <option value="{{ $subOpt['id'] }}">{{ $subOpt['name'] }}</option>
                        @endforeach
                    </select>

                    <select class="tr-select"
                            aria-label="Filter by user rating"
                            wire:change="setRatingFilter($event.target.value)">
                        <option value="" {{ $currentRatingFilter === '' ? 'selected' : '' }}>{{ static_text('user_rating') ?: 'User Rating' }}: All</option>
                        <option value="4" {{ $currentRatingFilter === '4' ? 'selected' : '' }}>{{ static_text('user_rating') ?: 'User Rating' }}: 4.0+</option>
                        <option value="3" {{ $currentRatingFilter === '3' ? 'selected' : '' }}>{{ static_text('user_rating') ?: 'User Rating' }}: 3.0+</option>
                    </select>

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
                    <div class="dropdown">
                        <button type="button"
                                class="tr-sort-btn d-inline-flex align-items-center justify-content-between gap-2 w-100"
                                id="topRatedSortDropdownBtn"
                                data-bs-toggle="dropdown"
                                aria-expanded="false">
                            <span>Sort: <strong>{{ $currentLabel }}</strong></span>
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#475569" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="6 9 12 15 18 9"></polyline>
                            </svg>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end shadow-sm"
                             aria-labelledby="topRatedSortDropdownBtn"
                             role="menu"
                             style="min-width: 220px; border-radius: 12px; border: 1px solid #e2e8f0; padding: 6px 0; margin-top: 6px;">
                            @foreach($sortOptionsMap as $val => $label)
                                <button type="button"
                                        wire:click="setSortBy('{{ $val }}')"
                                        class="dropdown-item d-flex align-items-center justify-content-between px-3 py-2"
                                        style="font-size: 13px; color: #002347; background: {{ $currentSort === $val ? '#f8fafc' : 'transparent' }};">
                                    <span>{{ $label }}</span>
                                    @if($currentSort === $val)
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#1e3050" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                            <polyline points="20 6 9 17 4 12"></polyline>
                                        </svg>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                @if($hasActiveToolbarFilters || !empty($categorySlug))
                    <div class="tr-active-meta">
                        <span>
                            Showing {{ $products->count() ? (($currentPageNum - 1) * $currentPerPage + 1) . '–' . $products->lastItem() : '0' }} results
                            @if(!empty($categorySlug))
                                in <strong>{{ ucwords(str_replace('-', ' ', $categorySlug)) }}</strong>
                            @endif
                        </span>
                        <button type="button" class="tr-clear-link" wire:click="clearFilters">
                            {{ static_text('reset_filter') ?: 'Reset filters' }}
                        </button>
                    </div>
                @endif

                {{-- Ranked Rows --}}
                @if($products->count())
                    @php
                        $initialIds = $products->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                        $filterSig = md5(json_encode([
                            $currentPageNum,
                            $categorySlug,
                            $selectedCategoryId,
                            $selectedSubcategoryId,
                            $searchTerm,
                            $selectedRatings,
                            $selectedOptions,
                            $minPrice,
                            $maxPrice,
                            $sortBy,
                        ]));
                    @endphp
                    <div class="tr-rows" id="tr-rows-list">
                        @foreach($products as $index => $item)
                            @include('partials.top-rated-row', [
                                'item' => $item,
                                'rank' => ($currentPageNum - 1) * $currentPerPage + $index + 1,
                                'localeCode' => $localeCode,
                            ])
                        @endforeach

                        @if($hasMoreProducts)
                            @livewire('top-rated-more', [
                                'langId' => (int) ($lang_id ?? getCurrentLanguageID()),
                                'perPage' => $currentPerPage,
                                'nextPage' => $currentPageNum + 1,
                                'startRank' => ($currentPageNum - 1) * $currentPerPage + $products->count() + 1,
                                'cursor' => $nextCursor ?? null,
                                'categorySlug' => $categorySlug,
                                'selectedCategoryId' => (string) ($selectedCategoryId ?? ''),
                                'selectedSubcategoryId' => (string) ($selectedSubcategoryId ?? ''),
                                'searchTerm' => (string) ($searchTerm ?? ''),
                                'selectedRatings' => $selectedRatings ?? [],
                                'selectedOptions' => $selectedOptions ?? [],
                                'minPrice' => (int) ($minPrice ?? 0),
                                'maxPrice' => (int) ($maxPrice ?? 10000),
                                'isPriceFilterActive' => (bool) ($isPriceFilterActive ?? false),
                                'sortBy' => (string) ($sortBy ?? 'highest_rated'),
                                'seenIds' => $initialIds,
                                'localeCode' => $localeCode,
                            ], key('tr-more-init-' . $filterSig))
                        @endif
                    </div>
                @else
                    <div class="text-center py-5 px-3">
                        <h3 class="fw-bold mb-2" style="color: #002347; font-size: 19px;">No matches found</h3>
                        <p class="text-muted mb-3" style="font-size: 14.5px;">Try adjusting or removing some filters to see more top-rated services.</p>
                        @if($hasActiveToolbarFilters || !empty($categorySlug))
                            <button type="button" class="tr-view-more-btn" wire:click="clearFilters">
                                {{ static_text('reset_filter') ?: 'Reset filters' }}
                            </button>
                        @endif
                    </div>
                @endif
            </div>
        </div>
        <livewire:compare-bar />
    </section>

    @if($isFirstPage)
        {{-- 3. Explore Top-Rated Categories (3x2 grid) --}}
        @if(isset($exploreCategories) && $exploreCategories->isNotEmpty())
        <section class="tr-explore-sec">
            <div class="container">
                <h2 class="tr-section-title">{{ $topProductContents['explore_categories_headline'] ?? 'Explore top-rated categories' }}</h2>
                <div class="tr-section-sub">
                    {!! $topProductContents['explore_categories_subheadline'] ?? 'Discover highly rated options in popular categories and find the right solution faster.' !!}
                </div>

                <div class="tr-explore-grid">
                    @foreach($exploreCategories as $cat)
                        @php
                            $trans = ($cat->translations instanceof \Illuminate\Database\Eloquent\Collection)
                                ? $cat->translations->first()
                                : ($cat->translations ?? null);
                            $catItemName = $trans->name ?? $cat->name ?? '';
                            $catItemSlug = $trans->slug ?? $cat->slug ?? (string) $cat->id;
                            $catItemDesc = !empty($cat->custom_top_rated_description)
                                ? $cat->custom_top_rated_description
                                : (!empty($trans->top_rated_description)
                                    ? $trans->top_rated_description
                                    : ($trans->description ?? $cat->description ?? ''));
                            if (empty($catItemDesc) && !empty($catItemName)) {
                                $catItemDesc = 'Explore trusted and highly rated ' . $catItemName . ' providers.';
                            }
                            $topThree = collect($cat->top_businesses ?? [])->take(3);
                        @endphp
                        @if(!empty($catItemName))
                        <div class="tr-explore-card">
                            <div class="tr-explore-card-head">
                                <span class="tr-explore-icon">
                                    <x-category-icon :category="$cat" :size="26" />
                                </span>
                                <div class="min-w-0">
                                    <h3 class="tr-explore-card-title">{{ $catItemName }}</h3>
                                    <div class="tr-explore-card-desc">{{ strip_tags($catItemDesc) }}</div>
                                </div>
                            </div>

                            @if($topThree->isNotEmpty())
                            <ul class="tr-explore-biz-list">
                                @foreach($topThree as $bIdx => $business)
                                    @php
                                        $bTrans = $business->translations->first();
                                        $bName = $bTrans->name ?? $business->name ?? '';
                                        $bSlug = $bTrans->slug ?? $business->slug ?? $business->id;
                                        $bRating = (float) ($business->display_rating ?? 0);
                                    @endphp
                                    <li>
                                        <a href="{{ route('user.product_detail', ['locale' => $localeCode, 'id' => $bSlug]) }}"
                                           class="tr-explore-biz-link">
                                            <span class="tr-explore-biz-left">
                                                <span class="tr-explore-biz-rank">{{ $bIdx + 1 }}.</span>
                                                <span class="tr-explore-biz-name">{{ $bName }}</span>
                                            </span>
                                            @if($business->should_show_rating)
                                                <span class="tr-explore-biz-rating">
                                                    <span>{{ formatRating($bRating) }}</span>
                                                    <span class="tr-explore-biz-stars" aria-hidden="true">
                                                        @for($i = 1; $i <= 5; $i++)
                                                            @if($i <= floor($bRating))
                                                                <i class="fas fa-star"></i>
                                                            @elseif($i - 0.5 <= $bRating)
                                                                <i class="fas fa-star-half-alt"></i>
                                                            @else
                                                                <i class="far fa-star"></i>
                                                            @endif
                                                        @endfor
                                                    </span>
                                                </span>
                                            @endif
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                            @endif

                            <a href="{{ route('category.detail', ['locale' => $localeCode, 'slug' => $catItemSlug]) }}"
                               class="tr-browse-link">
                                <span>Browse {{ strtolower($catItemName) }}</span>
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="9 18 15 12 9 6"></polyline>
                                </svg>
                            </a>
                        </div>
                        @endif
                    @endforeach
                </div>
            </div>
        </section>
        @endif

        {{-- 4. Why Trust Localio Ratings Bar --}}
        <section class="tr-trust-sec">
            <div class="container">
                <div class="tr-trust-card">
                    <div>
                        <h2 class="tr-trust-title">{{ static_text('why_trust_localio_title') ?: 'Why trust Localio ratings?' }}</h2>
                        <button type="button" class="tr-trust-link" onclick="openRankingsModal()">
                            {{ static_text('how_rankings_work') ?: 'How rankings work' }}
                        </button>
                    </div>
                    <div class="tr-trust-item">
                        <span class="tr-trust-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                                <circle cx="9" cy="7" r="4"></circle>
                                <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                                <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                            </svg>
                        </span>
                        <div>
                            <h3>{{ static_text('trust_real_users_title') ?: 'Real user reviews' }}</h3>
                            <p>{{ static_text('trust_real_users_desc') ?: 'Ratings are based on verified user experiences.' }}</p>
                        </div>
                    </div>
                    <div class="tr-trust-item">
                        <span class="tr-trust-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                                <polyline points="9 12 11 14 15 10"></polyline>
                            </svg>
                        </span>
                        <div>
                            <h3>{{ static_text('trust_independent_title') ?: 'Independent & unbiased' }}</h3>
                            <p>{{ static_text('trust_independent_desc') ?: 'We do not rank businesses based on paid placement.' }}</p>
                        </div>
                    </div>
                    <div class="tr-trust-item">
                        <span class="tr-trust-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="23 4 23 10 17 10"></polyline>
                                <polyline points="1 20 1 14 7 14"></polyline>
                                <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
                            </svg>
                        </span>
                        <div>
                            <h3>{{ static_text('trust_updated_title') ?: 'Regularly updated' }}</h3>
                            <p>{{ static_text('trust_updated_desc') ?: 'Ratings and rankings are kept up to date.' }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- Preserved Dynamic Text Sections (hidden as before) --}}
        @if(isset($textSections) && is_array($textSections) && count($textSections) > 0)
        <section class="top-rated-text-sections py-5 d-none" style="background: #ffffff; border-top: 1px solid #eef2f6;">
            <div class="container">
                @foreach($textSections as $section)
                <div class="content-section-block mb-5">
                    @if(!empty($section['h2_title']))
                        <h2>{{ $section['h2_title'] }}</h2>
                    @endif
                    @if(!empty($section['h2_text']))
                        <div class="rich-text-content">{!! $section['h2_text'] !!}</div>
                    @endif
                </div>
                @endforeach
            </div>
        </section>
        @endif

        {{-- Preserved FAQs Section (hidden as before) --}}
        @include('partials.faq-rating-assets')
        @if(isset($faqs) && is_array($faqs) && count($faqs) > 0)
        <section class="top-rated-faq-sec py-5 d-none" style="background: #f8fafc; border-top: 1px solid #eef2f6;">
            <div class="container">
                <div class="text-start mb-4">
                    <h2>{{ $topProductContents['faq_section_headline'] ?? 'Frequently asked questions' }}</h2>
                    <p>{!! $topProductContents['faq_section_subheadline'] ?? 'Everything you need to know about Localio top-rated rankings and community reviews.' !!}</p>
                </div>
                <div class="accordion" id="topRatedFaqAccordion">
                    @foreach($faqs as $fIndex => $faq)
                        @if($loop->iteration > 10) @break @endif
                        <div class="accordion-item mb-3" style="border-radius: 8px !important; border: 1px solid #e2e8f0; overflow: hidden;">
                            <h3 class="accordion-header" id="faqHeading{{ $fIndex }}">
                                <button class="accordion-button {{ $fIndex > 0 ? 'collapsed' : '' }}" type="button"
                                    data-bs-toggle="collapse" data-bs-target="#faqCollapse{{ $fIndex }}"
                                    aria-expanded="{{ $fIndex === 0 ? 'true' : 'false' }}"
                                    aria-controls="faqCollapse{{ $fIndex }}">
                                    {{ $faq['question'] }}
                                </button>
                            </h3>
                            <div id="faqCollapse{{ $fIndex }}"
                                class="accordion-collapse collapse {{ $fIndex === 0 ? 'show' : '' }}"
                                aria-labelledby="faqHeading{{ $fIndex }}"
                                data-bs-parent="#topRatedFaqAccordion">
                                <div class="accordion-body rich-text-content">
                                    {!! $faq['answer'] !!}
                                    @include('partials.faq-rating', ['ratingKey' => \App\Services\FaqRatings::jsonKey('top', 1, (!empty($faq['_fallback']) ? 1 : $lang_id), $faq)])
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
        @endif

        {{-- 5. Community Discussions Section (reuses existing component) --}}
        <section class="category-discussions-sec py-5" id="topRatedDiscussionsSection" style="background: #ffffff; border-top: 1px solid #e2e8f0;">
            <div class="container">
                <x-community-discussion :isTopRated="true" bName="Top Rated" promptPlaceholder="Ask questions or share something with other Localio users…" emptyHeadline="No discussions yet." />
            </div>
        </section>

        {{-- 6. Newsletter Subscription --}}
        <div class="subs_sec light top_rated_org_sec">
            <x-news-letter-subscription />
        </div>
    @endif

    <script>
    window.addEventListener('scroll-to-middle', function() {
        const el = document.querySelector('.tr-list-sec');
        if (el) {
            el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } else {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    });
    window.addEventListener('scroll-to-top', function() {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
    window.addEventListener('update-pagination-url', function(event) {
        if (event.detail && event.detail.url) {
            window.history.pushState(null, '', event.detail.url);
        }
    });
    </script>
    </div>
</div>
