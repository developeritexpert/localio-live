<section class="sfwr_sec cat_page_secs light p_120" style="background: #f8fafc !important; padding-top: 32px !important;">
<style>
    /* Header Banner */
    .cat-hero-banner {
        background: linear-gradient(105deg, #f3f7fd 0%, #eaf2ff 60%, #e4eeff 100%);
        border: 1px solid #e2eaf6;
        border-radius: 16px;
        padding: 28px 32px;
        margin-bottom: 24px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 24px;
        overflow: hidden;
    }
    .cat-hero-copy { flex: 1 1 auto; min-width: 0; }
    .cat-hero-title {
        margin: 0 0 8px;
        font-size: 32px;
        font-weight: 700;
        line-height: 1.2;
        color: #002347;
    }
    .cat-hero-subtitle {
        margin: 0 0 20px;
        font-size: 15px;
        line-height: 1.5;
        color: #334155;
        max-width: 600px;
    }
    .cat-hero-features {
        display: flex;
        flex-wrap: wrap;
        gap: 18px 28px;
    }
    .cat-hero-feat {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }
    .cat-hero-feat-icon {
        width: 38px;
        height: 38px;
        flex: 0 0 38px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
    }
    .cat-hero-feat-icon.is-orange { background: #fff1eb; color: var(--color-primary-orange, #fb5c28); }
    .cat-hero-feat-icon.is-blue { background: #dbeafe; color: #007BFF; }
    .cat-hero-feat-title {
        margin: 0;
        font-size: 14px;
        font-weight: 700;
        line-height: 1.25;
        color: #002347;
    }
    .cat-hero-feat-text {
        margin: 2px 0 0;
        font-size: 12px;
        line-height: 1.3;
        color: #64748b;
    }
    .cat-hero-media {
        flex: 0 0 auto;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .cat-hero-media img {
        max-height: 175px;
        width: auto;
        max-width: 260px;
        object-fit: contain;
        display: block;
    }

    /* Sidebar Box */
    .cat-sidebar-box {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 12px;
        box-shadow: 0 2px 10px rgba(0, 35, 71, 0.04);
    }
    .cat-sidebar-head {
        display: flex;
        align-items: center;
        gap: 9px;
        padding: 10px 12px;
        margin-bottom: 6px;
        border-radius: 9px;
        background: #eaf2ff;
        color: #0056b3;
        font-size: 14px;
        font-weight: 700;
    }
    .cat-sidebar-list {
        list-style: none;
        padding: 0;
        margin: 0;
    }
    .cat-sidebar-list li {
        margin: 0;
    }
    .cat-sidebar-link {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 8px 12px;
        border-radius: 8px;
        color: #334155;
        font-size: 14px;
        font-weight: 500;
        line-height: 1.35;
        text-decoration: none;
        transition: background-color 0.15s ease, color 0.15s ease;
    }
    .cat-sidebar-link:hover,
    .cat-sidebar-link:focus-visible {
        background: #f1f5f9;
        color: #002347;
        text-decoration: none;
    }
    .cat-sidebar-icon {
        width: 20px;
        height: 20px;
        flex: 0 0 20px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: #64748b;
    }
    .cat-sidebar-icon img {
        width: 18px;
        height: 18px;
        object-fit: contain;
        display: block;
    }

    /* Search Bar & Popular Pills */
    .cat-search-wrap {
        position: relative;
        margin-bottom: 16px;
    }
    .cat-search-wrap i {
        position: absolute;
        left: 15px;
        top: 50%;
        transform: translateY(-50%);
        color: #64748b;
        font-size: 15px;
        pointer-events: none;
    }
    .cat-search-input {
        width: 100%;
        height: 46px;
        padding: 0 40px 0 42px;
        border: 1px solid #d5dfec;
        border-radius: 10px;
        background: #ffffff;
        color: #002347;
        font-size: 15px;
        outline: none;
    }
    .cat-search-input:focus {
        border-color: #007BFF;
        box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.12);
    }
    .cat-search-clear {
        position: absolute;
        right: 10px;
        top: 50%;
        transform: translateY(-50%);
        border: 0;
        background: transparent;
        color: #64748b;
        font-size: 16px;
        cursor: pointer;
        padding: 4px 8px;
        display: none;
    }
    .cat-popular-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
        margin-bottom: 22px;
    }
    .cat-popular-label {
        font-size: 14px;
        font-weight: 700;
        color: #002347;
        margin-right: 4px;
        white-space: nowrap;
    }
    .cat-popular-pill {
        display: inline-flex;
        align-items: center;
        padding: 6px 14px;
        border-radius: 999px;
        border: 1px solid #dbe4f0;
        background: #ffffff;
        color: #174889;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        white-space: nowrap;
    }
    .cat-popular-pill:hover,
    .cat-popular-pill:focus-visible {
        border-color: #007BFF;
        background: #eaf2ff;
        color: #0056b3;
        text-decoration: none;
    }
    .cat-popular-pill.is-view-all {
        background: #002347;
        border-color: #002347;
        color: #ffffff;
    }

    /* Category Box Card */
    .cat-card-block {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 22px 24px;
        margin-bottom: 20px;
    }
    .cat-card-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        margin-bottom: 12px;
    }
    .cat-card-title-wrap {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
    }
    .cat-card-icon {
        width: 46px;
        height: 46px;
        flex: 0 0 46px;
        border-radius: 12px;
        background: #D9E7FE;
        color: #007BFF;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
    }
    .cat-card-icon img {
        width: 26px;
        height: 26px;
        object-fit: contain;
        display: block;
    }
    .cat-card-title {
        margin: 0 !important;
        padding: 0 !important;
        font-size: 22px !important;
        font-weight: 700 !important;
        line-height: 1.2 !important;
        color: #002347 !important;
        display: inline-flex;
        align-items: center;
        text-align: left;
    }
    .cat-see-all {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 14px;
        font-weight: 600;
        color: #0056b3;
        text-decoration: none;
        white-space: nowrap;
        flex-shrink: 0;
    }
    .cat-see-all:hover {
        color: #003d80;
        text-decoration: underline;
    }
    .cat-card-desc {
        margin: 0 0 14px;
        font-size: 14px;
        line-height: 1.5;
        color: #334155;
    }
    .cat-subcat-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 16px;
    }
    .cat-subcat-pill {
        display: inline-flex;
        align-items: center;
        padding: 6px 12px;
        border: 1px solid #dbe4f0;
        border-radius: 8px;
        background: #f8fafc;
        color: #174889;
        font-size: 13px;
        font-weight: 500;
        text-decoration: none;
        line-height: 1.2;
    }
    .cat-subcat-pill:hover,
    .cat-subcat-pill:focus-visible {
        border-color: #007BFF;
        background: #eaf2ff;
        color: #0056b3;
        text-decoration: none;
    }

    .top-products-grid .top-product-card {
        cursor: pointer !important;
        text-decoration: none !important;
        color: inherit !important;
    }
    .top-products-grid .top-product-card:hover {
        box-shadow: 0px 0px 16px 0px rgb(0 0 0 / 10%);
        border-color: #cbd5e1 !important;
        text-decoration: none !important;
    }
    .cat-empty-search {
        display: none;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 32px 20px;
        text-align: center;
        color: #64748b;
    }

    @media (max-width: 991.98px) {
        .cat-hero-banner { padding: 22px 20px; }
        .cat-hero-media { display: none; }
        .cat-hero-title { font-size: 26px; }
    }
    @media (max-width: 575.98px) {
        .cat-card-block { padding: 18px 16px; }
        .cat-card-head { flex-wrap: wrap; }
        .cat-card-title { font-size: 19px; }
        .cat-popular-row { flex-wrap: nowrap; overflow-x: auto; padding-bottom: 4px; }
    }
</style>

@php
    $resolveCatIcon = static function ($cat): ?string {
        if ($cat && $cat->relationLoaded('iconMedia') && $cat->iconMedia) {
            $dir = trim((string) ($cat->iconMedia->dir_path ?? ''), '/');
            $file = trim((string) ($cat->iconMedia->file_name ?? ''), '/');
            if ($file !== '') {
                return asset(($dir !== '' ? $dir . '/' : '') . $file);
            }
        }
        return null;
    };

    $heroTitle = trim((string) ($categoriesContents['heading'] ?? '')) ?: 'Browse all categories';
    $heroDesc = trim((string) ($categoriesContents['description'] ?? ''))
        ?: 'Explore all digital service categories on Localio. Find top-rated tools, compare options, and choose the right solution for your needs.';
    $bannerSrc = $headerImage && !empty($headerImage->meta_value)
        ? asset($headerImage->meta_value)
        : asset('front/img/ctgry-bannr.png');

    // Popular shortcuts reuse the existing $categories collection ordered by sub_categories_count DESC (zero hardcoded IDs, zero extra queries).
    $popularCategories = collect($categories)->take(6);
    $totalCategories = collect($categories)->count();
@endphp

    <div class="container">
        {{-- Hero Header Banner --}}
        <div class="cat-hero-banner">
            <div class="cat-hero-copy">
                <h1 class="cat-hero-title">{{ $heroTitle }}</h1>
                <p class="cat-hero-subtitle">{{ $heroDesc }}</p>
                <div class="cat-hero-features">
                    <div class="cat-hero-feat">
                        <span class="cat-hero-feat-icon is-orange" aria-hidden="true"><i class="fas fa-star"></i></span>
                        <div>
                            <p class="cat-hero-feat-title">Real user ratings</p>
                            <p class="cat-hero-feat-text">Trusted community scores</p>
                        </div>
                    </div>
                    <div class="cat-hero-feat">
                        <span class="cat-hero-feat-icon is-blue" aria-hidden="true"><i class="fas fa-layer-group"></i></span>
                        <div>
                            <p class="cat-hero-feat-title">Compare top options</p>
                            <p class="cat-hero-feat-text">Side-by-side highlights</p>
                        </div>
                    </div>
                    <div class="cat-hero-feat">
                        <span class="cat-hero-feat-icon is-blue" aria-hidden="true"><i class="fas fa-th-large"></i></span>
                        <div>
                            <p class="cat-hero-feat-title">Discover by category</p>
                            <p class="cat-hero-feat-text">Find the right fit faster</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="sfwr_content">
            <div class="row gy-4">
                {{-- Left Sidebar --}}
                <div class="col-lg-3 mb-4">
                    <div class="cat-sidebar-box">
                        <div class="cat-sidebar-head">
                            <i class="fas fa-th-large" aria-hidden="true"></i>
                            <span>All categories ({{ $totalCategories }})</span>
                        </div>
                        <ul class="cat-sidebar-list" id="catSidebarList">
                            @foreach ($categories as $category)
                            @php
                                $catItemName = null;
                                $catItemSlug = null;
                                if (isset($category->translations)) {
                                    if (is_object($category->translations) && !empty($category->translations->name)) {
                                        $catItemName = $category->translations->name;
                                        $catItemSlug = $category->translations->slug ?? null;
                                    } elseif ($category->translations instanceof \Illuminate\Database\Eloquent\Collection && $category->translations->isNotEmpty()) {
                                        $catItemName = $category->translations->first()->name ?? null;
                                        $catItemSlug = $category->translations->first()->slug ?? null;
                                    }
                                }
                                if (empty($catItemName) && method_exists($category, 'translation') && $category->translation) {
                                    $catItemName = $category->translation->name ?? null;
                                    $catItemSlug = $category->translation->slug ?? null;
                                }
                                if (empty($catItemName)) {
                                    $catItemName = $category->name ?? null;
                                }
                                if (empty($catItemSlug)) {
                                    $catItemSlug = $category->slug ?? (string) $category->id;
                                }
                                $sideIconUrl = $resolveCatIcon($category);
                            @endphp
                            @if(!empty($catItemName))
                            <li wire:key="cat-{{ $category->id }}" data-cat-filter-item data-search="{{ mb_strtolower($catItemName) }}">
                                <a href="{{ route('category.detail', ['locale' => app()->getLocale(), 'slug' => $catItemSlug]) }}" class="cat-sidebar-link">
                                    <span class="cat-sidebar-icon" aria-hidden="true">
                                        @if ($sideIconUrl)
                                            <img src="{{ $sideIconUrl }}" alt="" loading="lazy" decoding="async" width="18" height="18">
                                        @else
                                            <i class="far fa-folder"></i>
                                        @endif
                                    </span>
                                    <span>{{ $catItemName }}</span>
                                </a>
                            </li>
                            @endif
                            @endforeach
                        </ul>
                    </div>
                </div>

                {{-- Right Main Content --}}
                <div class="col-lg-9 position-relative">
                    {{-- Client-side Category Search (zero AJAX / DB queries per keystroke) --}}
                    <div class="cat-search-wrap">
                        <i class="fas fa-search" aria-hidden="true"></i>
                        <input type="search" id="catPageSearch" class="cat-search-input" placeholder="Search categories..." autocomplete="off" aria-label="Search categories">
                        <button type="button" id="catPageSearchClear" class="cat-search-clear" aria-label="Clear search">&times;</button>
                    </div>

                    {{-- Popular Categories Shortcuts (reuses existing sub_categories_count ordering) --}}
                    @if ($popularCategories->isNotEmpty())
                    <div class="cat-popular-row" id="catPopularRow">
                        <span class="cat-popular-label">Popular categories</span>
                        @foreach ($popularCategories as $popCat)
                            @php
                                $popTrans = (isset($popCat->translations) && is_object($popCat->translations) && !empty($popCat->translations->name))
                                    ? $popCat->translations
                                    : ($popCat->translations instanceof \Illuminate\Database\Eloquent\Collection ? $popCat->translations->first() : null);
                                $popName = $popTrans?->name ?? $popCat->name ?? null;
                                $popSlug = $popTrans?->slug ?? $popCat->slug ?? (string) $popCat->id;
                            @endphp
                            @if (!empty($popName))
                                <a href="{{ route('category.detail', ['locale' => app()->getLocale(), 'slug' => $popSlug]) }}"
                                   class="cat-popular-pill"
                                   data-cat-popular-item
                                   data-search="{{ mb_strtolower($popName) }}">{{ $popName }}</a>
                            @endif
                        @endforeach
                    </div>
                    @endif

                    {{-- Category Boxes --}}
                    <div class="parent-cat-main subcat_grid" id="catBoxesGrid" wire:loading.class="subcat_fade">
                        @forelse ($subCategories as $subcat)
                        @php
                            $catSlug = null;
                            if (isset($subcat->translations) && is_object($subcat->translations) && !empty($subcat->translations->slug)) {
                                $catSlug = $subcat->translations->slug;
                            } elseif (isset($subcat->translations) && $subcat->translations instanceof \Illuminate\Database\Eloquent\Collection && $subcat->translations->isNotEmpty()) {
                                $catSlug = $subcat->translations->first()->slug ?? null;
                            }
                            if (empty($catSlug) && method_exists($subcat, 'translation') && $subcat->translation) {
                                $catSlug = $subcat->translation->slug ?? null;
                            }
                            if (empty($catSlug)) {
                                $catSlug = $subcat->slug ?? (string) $subcat->id;
                            }

                            $catName = null;
                            if (isset($subcat->translations) && is_object($subcat->translations) && !empty($subcat->translations->name)) {
                                $catName = $subcat->translations->name;
                            } elseif (isset($subcat->translations) && $subcat->translations instanceof \Illuminate\Database\Eloquent\Collection && $subcat->translations->isNotEmpty()) {
                                $catName = $subcat->translations->first()->name ?? null;
                            }
                            if (empty($catName) && method_exists($subcat, 'translation') && $subcat->translation) {
                                $catName = $subcat->translation->name ?? null;
                            }
                            if (empty($catName)) {
                                $catName = $subcat->name ?? null;
                            }

                            $descText = '';
                            if (isset($subcat->translations) && is_object($subcat->translations) && !empty($subcat->translations->all_categories_description)) {
                                $descText = $subcat->translations->all_categories_description;
                            } elseif (isset($subcat->translations) && $subcat->translations instanceof \Illuminate\Database\Eloquent\Collection && $subcat->translations->isNotEmpty() && !empty($subcat->translations->first()->all_categories_description)) {
                                $descText = $subcat->translations->first()->all_categories_description;
                            } elseif (method_exists($subcat, 'translation') && $subcat->translation && !empty($subcat->translation->all_categories_description)) {
                                $descText = $subcat->translation->all_categories_description;
                            } elseif (isset($subcat->translations) && is_object($subcat->translations) && !empty($subcat->translations->description)) {
                                $descText = $subcat->translations->description;
                            } elseif (isset($subcat->translations) && $subcat->translations instanceof \Illuminate\Database\Eloquent\Collection && $subcat->translations->isNotEmpty()) {
                                $descText = $subcat->translations->first()->description ?? '';
                            } elseif (method_exists($subcat, 'translation') && $subcat->translation) {
                                $descText = $subcat->translation->description ?? '';
                            }
                            $desc = strip_tags($descText);
                            if (empty($desc) && !empty($catName)) {
                                $desc = $catName . ' solutions designed to help you manage your workflow efficiently.';
                            }

                            $cardIconUrl = $resolveCatIcon($subcat);
                            $shortcuts = $subcat->shortcut_subcategories ?? [];
                            $searchBlob = mb_strtolower($catName . ' ' . implode(' ', array_column($shortcuts, 'name')));
                        @endphp
                        @if(!empty($catName))
                        <div class="cat-card-block" wire:key="sub-{{ $subcat->id }}" data-cat-box data-search="{{ $searchBlob }}">
                            <div class="cat-card-head">
                                <div class="cat-card-title-wrap">
                                    <div class="cat-card-icon" aria-hidden="true">
                                        @if ($cardIconUrl)
                                            <img src="{{ $cardIconUrl }}" alt="" loading="lazy" decoding="async" width="26" height="26">
                                        @else
                                            <i class="fas fa-th-large"></i>
                                        @endif
                                    </div>
                                    <h2 class="cat-card-title">{{ $catName }}</h2>
                                </div>
                                <a href="{{ route('category.detail', ['locale' => app()->getLocale(), 'slug' => $catSlug]) }}" class="cat-see-all">
                                    <span>See all {{ $catName }}</span>
                                    <i class="fas fa-chevron-right" style="font-size: 11px;" aria-hidden="true"></i>
                                </a>
                            </div>

                            <p class="cat-card-desc">{{ $desc }}</p>

                            @if (!empty($shortcuts))
                            <div class="cat-subcat-pills">
                                @foreach ($shortcuts as $sc)
                                    <a href="{{ route('category.detail', ['locale' => app()->getLocale(), 'slug' => $sc['slug']]) }}" class="cat-subcat-pill">
                                        {{ $sc['name'] }}
                                    </a>
                                @endforeach
                            </div>
                            @endif

                            <div class="top-products-grid">
                                @foreach($subcat->top_businesses ?? [] as $business)
                                @php
                                    $bizTranslation = $business->translations->first();
                                    $displayRating = $business->display_rating;
                                    $bizName = $bizTranslation->name ?? $business->name ?? null;
                                    $bizSlug = $bizTranslation->slug ?? $business->slug ?? null;
                                @endphp
                                @if(!empty($bizName))
                                <a href="{{ route('user.product_detail', ['locale' => app()->getLocale(), 'id' => $bizSlug]) }}"
                                   class="top-product-card d-flex align-items-center gap-2 p-3 text-decoration-none"
                                   style="background: #ffffff !important; border: 1px solid #e2e8f0; border-radius: 10px;">
                                    <div class="top-product-medium-logo">
                                        <x-business-logo :business="$business" :name="$bizName" />
                                    </div>
                                    <div class="top-product-info min-w-0 flex-grow-1">
                                        <h3 class="m-0 fw-bold" style="font-size: 14px !important; line-height: 1.2 !important; color: #002347;">
                                            {{ $bizName }}
                                        </h3>
                                        @if($displayRating !== null && $displayRating > 0)
                                        <div class="d-flex flex-wrap align-items-center gap-1 mt-1" style="font-size: 11px; color: #777;">
                                            <span class="fw-medium text-dark">{{ formatRating($displayRating) }}</span>
                                            <div class="d-flex" style="color: var(--color-primary-orange, #fb5c28);">
                                                @php $rating = round($displayRating); @endphp
                                                @for($i = 1; $i <= 5; $i++)
                                                    @if($i <= $rating)
                                                        <i class="fas fa-star" style="margin-right:1px;"></i>
                                                    @else
                                                        <i class="far fa-star" style="margin-right:1px; color:#fdd5c6;"></i>
                                                    @endif
                                                @endfor
                                            </div>
                                            @if($business->should_show_review_count)
                                            <span class="fw-medium text-dark">({{ $business->approved_reviews_count }})</span>
                                            @endif
                                        </div>
                                        @endif
                                    </div>
                                    <span class="comparison-box-arrow flex-shrink-0 d-inline-flex align-items-center justify-content-center ms-1" style="color: #1e3050;" aria-hidden="true">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <polyline points="9 18 15 12 9 6"></polyline>
                                        </svg>
                                    </span>
                                </a>
                                @endif
                                @endforeach
                            </div>
                        </div>
                        @endif
                        @empty
                        <p>No categories found.</p>
                        @endforelse
                        <div class="cat-empty-search" id="catEmptySearch">No matching categories found.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

<script>
(function () {
    const input = document.getElementById('catPageSearch');
    const clearBtn = document.getElementById('catPageSearchClear');
    const emptyEl = document.getElementById('catEmptySearch');
    if (!input) return;

    function applyFilter() {
        const q = (input.value || '').trim().toLowerCase();
        if (clearBtn) clearBtn.style.display = q ? 'block' : 'none';

        let visibleBoxes = 0;
        document.querySelectorAll('[data-cat-box]').forEach(el => {
            const match = !q || (el.dataset.search || '').includes(q);
            el.style.display = match ? '' : 'none';
            if (match) visibleBoxes++;
        });
        document.querySelectorAll('[data-cat-filter-item]').forEach(el => {
            const match = !q || (el.dataset.search || '').includes(q);
            el.style.display = match ? '' : 'none';
        });
        if (emptyEl) emptyEl.style.display = (q && visibleBoxes === 0) ? 'block' : 'none';
    }

    input.addEventListener('input', applyFilter);
    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            input.value = '';
            applyFilter();
            input.focus();
        });
    }
})();
</script>
</section>
