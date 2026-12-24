<div class="nk-block nk-block-lg all-business">
    <div class="nk-block-head nk-block-head-sm">
        <div class="nk-block-between">
            <div class="nk-block-head-content">
                <h3 class="nk-block-title page-title">{{ $affiliateOnly ? 'Affiliated Businesses' : 'Business' }}</h3>
            </div>
            
            <div class="nk-block-head-content">
                <div class="toggle-wrap nk-block-tools-toggle">
                    <a href="#" class="btn btn-icon btn-trigger toggle-expand me-n1" data-target="pageMenu">
                        <em class="icon ni ni-more-v"></em>
                    </a>
                    {{-- @if ($addbusiness) --}}
                    <div class="toggle-expand-content" data-content="pageMenu">
                        <ul class="nk-block-tools g-3">
                            <li class="nk-block-tools-opt">
                                <a href="#" class="toggle btn btn-icon btn-primary d-md-none">
                                    <em class="icon ni ni-plus"></em>
                                </a>
                                {{-- @if (getCurrentLanguageID() === 1) --}}
                                {{-- <button class="btn btn-primary d-none d-md-inline-flex btn-localio">
                                        <span>Add Businesses</span>
                                    </button> --}}
                                <a type="button" href="{{ route('edit.business') }}"
                                    class="btn btn-primary d-none d-md-inline-flex btn-localio">
                                    <span>Add Businesses</span>
                                </a>

                                {{-- @endif --}}
                            </li>
                        </ul>
                    </div>
                    {{-- @endif --}}
                </div>
            </div>
        </div>
    </div>


    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <select wire:model.live="perPage" class="form-select w-auto" aria-label="Businesses per page">
                @foreach ([10, 25, 50, 100] as $size)
                    <option value="{{ $size }}">{{ $size }} per page</option>
                @endforeach
            </select>
            <select wire:model.live="selectedCategory" class="form-select w-auto" aria-label="Filter by category" style="max-width: 240px;">
                <option value="">All Categories</option>
                @foreach ($filterCategories as $cat)
                    <option value="{{ $cat['id'] }}">{{ $cat['name'] }}</option>
                @endforeach
            </select>
            <select wire:model.live="selectedSubCategory" class="form-select w-auto" aria-label="Filter by subcategory" style="max-width: 260px;">
                <option value="">All Subcategories</option>
                @foreach ($filterSubCategories as $subcat)
                    <option value="{{ $subcat['id'] }}">{{ $subcat['name'] }}</option>
                @endforeach
            </select>
            @if ($hasActiveFilters)
                <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="resetFilters">
                    Clear
                </button>
            @endif
        </div>
        <input type="search" class="form-control w-auto" wire:model.live.debounce.350ms="search"
            aria-label="Search businesses" placeholder="Search businesses">
    </div>
    @if ($businesses->isNotEmpty())
        <div class="card card-bordered card-preview">
            <div class="card-inner">
                <div class="table-responsive">
                <table class="nowrap nk-tb-list nk-tb-ulist">
                    <thead>
                        <tr class="nk-tb-item nk-tb-head">
                            @foreach (['name' => 'Name', 'status' => 'Status', 'category' => 'Primary Category', 'secondary' => 'Secondary Categories'] as $column => $label)
                                <th class="nk-tb-col" aria-sort="{{ $sort === $column ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                    <button type="button" class="btn p-0 sub-text" wire:click="sortBy('{{ $column }}')">
                                        {{ $label }} {{ $sort === $column ? ($direction === 'asc' ? '↑' : '↓') : '↕' }}
                                    </button>
                                </th>
                            @endforeach
                            @if ($affiliateOnly)
                                <th class="nk-tb-col text-nowrap" aria-sort="{{ $sort === 'affiliate_priority' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                    <button type="button" class="btn p-0 sub-text" wire:click="sortBy('affiliate_priority')" title="1 = most important, 10 = least important">
                                        Priority {{ $sort === 'affiliate_priority' ? ($direction === 'asc' ? '↑' : '↓') : '↕' }}
                                    </button>
                                </th>
                                <th class="nk-tb-col">
                                    <span class="sub-text">Markets</span>
                                </th>
                                <th class="nk-tb-col text-nowrap" aria-sort="{{ $sort === 'rating' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                    <button type="button" class="btn p-0 sub-text" wire:click="sortBy('rating')">
                                        Rating {{ $sort === 'rating' ? ($direction === 'asc' ? '↑' : '↓') : '↕' }}
                                    </button>
                                </th>
                            @else
                                <th class="nk-tb-col text-nowrap" aria-sort="{{ in_array($sort, ['pros_count', 'cons_count'], true) ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <button type="button" class="btn p-0 sub-text" wire:click="sortBy('pros_count')" title="Sort by Pros count">
                                            Pros {{ $sort === 'pros_count' ? ($direction === 'asc' ? '↑' : '↓') : '↕' }}
                                        </button>
                                        <span class="sub-text">/</span>
                                        <button type="button" class="btn p-0 sub-text" wire:click="sortBy('cons_count')" title="Sort by Cons count">
                                            Cons {{ $sort === 'cons_count' ? ($direction === 'asc' ? '↑' : '↓') : '↕' }}
                                        </button>
                                    </div>
                                </th>
                                @foreach (['is_affiliate' => 'Affiliate', 'updated_at' => 'Last Updated'] as $column => $label)
                                    <th class="nk-tb-col" aria-sort="{{ $sort === $column ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                        <button type="button" class="btn p-0 sub-text" wire:click="sortBy('{{ $column }}')">
                                            {{ $label }} {{ $sort === $column ? ($direction === 'asc' ? '↑' : '↓') : '↕' }}
                                        </button>
                                    </th>
                                @endforeach
                            @endif
                            <th class="nk-tb-col tb-tnx-action">
                                <span>Action</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($businesses as $business)
                            <tr class="nk-tb-item" wire:key="business-{{ $business->id }}">
                                <td class="nk-tb-col">
                                    @php
                                        $businessName = $business->translations->first()?->name ?? 'N/A';
                                        $internalBusinessUrl = $business->adminWebsiteUrl();
                                        $primaryCatTrans = $business->category?->categoryTranslations
                                            ? ($business->category->categoryTranslations->firstWhere('lang_id', $langId)
                                                ?? $business->category->categoryTranslations->firstWhere('lang_id', 1)
                                                ?? $business->category->categoryTranslations->first())
                                            : null;
                                        $primaryCatName = $primaryCatTrans?->name ?? 'N/A';
                                    @endphp
                                    <div class="user-card">
                                        <div class="user-info">
                                            @if ($internalBusinessUrl)
                                                <a href="{{ $internalBusinessUrl }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="tb-lead text-decoration-underline"
                                                    style="text-decoration: underline !important;"
                                                    title="{{ $internalBusinessUrl }}">{{ $businessName }}</a>
                                            @else
                                                <span class="tb-lead">{{ $businessName }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="nk-tb-col">
                                    <div class="user-card">
                                        <div class="user-info">
                                            <span class="tb-lead">
                                                {{ $business->status == 1 ? 'Published' : 'Unpublished' }}
                                            </span>
                                        </div>
                                    </div>
                                </td>

                                <td class="nk-tb-col">
                                    <div class="user-card">
                                        <div class="user-info">
                                            <span class="tb-lead">{{ $primaryCatName }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="nk-tb-col" style="white-space: normal; min-width: 180px; max-width: 320px;">
                                    <div class="user-card">
                                        <div class="user-info">
                                            @php
                                                $secondaryCats = $business->subCategories
                                                    ->filter(fn($sc) => !empty($sc->parent_id))
                                                    ->map(function ($sc) use ($langId) {
                                                        $scTrans = $sc->categoryTranslations->firstWhere('lang_id', $langId)
                                                            ?? $sc->categoryTranslations->firstWhere('lang_id', 1)
                                                            ?? $sc->categoryTranslations->first();
                                                        return $scTrans?->name;
                                                    })
                                                    ->filter()
                                                    ->values();
                                            @endphp
                                            <span class="tb-lead" style="font-weight: 500; font-size: 13px;">
                                                {{ $secondaryCats->isNotEmpty() ? $secondaryCats->join(', ') : 'N/A' }}
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                @if ($affiliateOnly)
                                    @php
                                        $priorityVal = (int) ($business->affiliate_priority ?? 10);
                                        if ($priorityVal < 1 || $priorityVal > 10) {
                                            $priorityVal = 10;
                                        }
                                        $isEditingThisPriority = $editingPriorityBusinessId === (int) $business->id;
                                        $marketLabel = (int) ($business->active_all_countries ?? 0) === 1
                                            ? 'Worldwide'
                                            : ($business->countries->pluck('name')->filter()->values()->join(', ') ?: 'None');
                                        $displayRating = $business->display_rating;
                                    @endphp
                                    <td class="nk-tb-col text-nowrap">
                                        @if ($isEditingThisPriority)
                                            <div class="d-inline-flex align-items-center gap-1">
                                                <input
                                                    type="number"
                                                    min="1"
                                                    max="10"
                                                    step="1"
                                                    class="form-control form-control-sm text-center @error('editingPriorityValue') is-invalid @enderror"
                                                    style="width: 68px;"
                                                    wire:model="editingPriorityValue"
                                                    wire:keydown.enter="savePriority"
                                                    wire:keydown.escape="cancelEditingPriority"
                                                    aria-label="Priority (1 to 10)"
                                                    autofocus
                                                >
                                                <button type="button" class="btn btn-sm btn-primary py-1 px-2" wire:click="savePriority" title="Save priority" aria-label="Save priority">
                                                    <em class="icon ni ni-check"></em>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-secondary py-1 px-2" wire:click="cancelEditingPriority" title="Cancel" aria-label="Cancel">
                                                    <em class="icon ni ni-cross"></em>
                                                </button>
                                            </div>
                                            @error('editingPriorityValue')
                                                <div class="text-danger fs-11 mt-1">{{ $message }}</div>
                                            @enderror
                                        @else
                                            <button
                                                type="button"
                                                class="btn btn-xs btn-outline-light text-dark d-inline-flex align-items-center gap-1"
                                                wire:click="startEditingPriority({{ $business->id }})"
                                                title="Click to edit priority (1 = most important, 10 = least important)"
                                                style="min-width: 52px; justify-content: center; border-color: #dbdfea; font-weight: 600;"
                                            >
                                                <span>{{ $priorityVal }}</span>
                                                <em class="icon ni ni-edit text-muted" style="font-size: 12px;"></em>
                                            </button>
                                        @endif
                                    </td>
                                    <td class="nk-tb-col" style="white-space: normal; min-width: 140px; max-width: 260px;">
                                        <span class="tb-lead" style="font-weight: 500; font-size: 13px;">{{ $marketLabel }}</span>
                                    </td>
                                    <td class="nk-tb-col text-nowrap">
                                        @if ($displayRating !== null && $displayRating > 0)
                                            <span class="tb-lead d-inline-flex align-items-center gap-1" style="font-weight: 600;">
                                                <em class="icon ni ni-star-fill text-warning"></em>
                                                {{ number_format((float) $displayRating, 1) }}
                                            </span>
                                        @else
                                            <span class="text-muted">N/A</span>
                                        @endif
                                    </td>
                                @else
                                    <td class="nk-tb-col text-nowrap">
                                        @php
                                            $prosCount = (int) ($business->pros_count ?? 0);
                                            $consCount = (int) ($business->cons_count ?? 0);
                                        @endphp
                                        <div class="d-flex align-items-center gap-1" title="{{ $prosCount }} Pros, {{ $consCount }} Cons">
                                            <span class="badge badge-dim bg-outline-success">{{ $prosCount }} P</span>
                                            <span class="badge badge-dim bg-outline-danger">{{ $consCount }} C</span>
                                        </div>
                                    </td>
                                    <td class="nk-tb-col">
                                        <div class="user-card">
                                            <div class="user-info">
                                                <span class="tb-lead">
                                    @if($business->is_affiliate)
                                        <em class=" ni ni-check-circle text-success fs-5"></em>
                                    @else
                                        <em class=" ni ni-cross-circle text-danger fs-5"></em>
                                    @endif
                                 </span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="nk-tb-col" data-order="{{ $business->updated_at?->timestamp ?? 0 }}">
                                        <div class="user-card">
                                            <div class="user-info">
                                                <span class="tb-lead" title="{{ $business->updated_at }}">
                                                    {{ $business->updated_at ? $business->updated_at->format('M d, Y') : 'N/A' }}
                                                </span>
                                            </div>
                                        </div>
                                    </td>
                                @endif

                                <td class="nk-tb-col nk-tb-col-tools">
                                    <ul class="nk-tb-actions gx-1">
                                        <li>
                                            <div class="drodown">
                                                <a href="#" class="dropdown-toggle btn btn-icon btn-trigger"
                                                    data-bs-toggle="dropdown"><em class="icon ni ni-more-h"></em></a>
                                                <div class="dropdown-menu dropdown-menu-end"
                                                    style="list-style: none; padding: 0; margin: 0; height:auto">
                                                    <ul class="link-list-opt no-bdr">
                                                        <li>
                                                            <a href="{{ route('edit.business', $business->id) }}">
                                                                <em class="icon ni ni-edit-fill"></em></em>Edit
                                                            </a>

                                                        </li>
                                                        <li>
                                                            <a href="{{ route('admin.business.faq', $business->id) }}">
                                                                <em class="icon ni ni-help-fill"></em>Manage FAQs
                                                            </a>
                                                        </li>

                                                        <li>
                                                            <a wire:click.prevent="openFeaturesModal({{ $business->id }})">
                                                                <em class="icon ni ni-layers-fill"></em>Features
                                                            </a>
                                                        </li>



                                                        <li>
                                                            <a wire:click="translateBusiness({{ $business->id }})">
                                                                <em class="icon ni ni-globe"></em></em>Translate
                                                            </a>
                                                        </li>

                                                        <li>
                                                            <form method="POST" action="{{ route('delete.business', $business->id) }}"
                                                                  onsubmit="return confirm('Permanently delete this business?')">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit" class="dropdown-item">
                                                                    <em class="icon ni ni-trash-fill"></em>Delete
                                                                </button>
                                                            </form>
                                                        </li>

                                                        <li>
                                                            <a href="{{ route('admin.integration.edit', $business->id) }}">
                                                                <em class="icon ni ni-setting-fill"></em>Integration
                                                            </a>
                                                        </li>

                                                    </ul>
                                                </div>
                                            </div>
                                        </li>
                                    </ul>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            </div>
        </div>

        {{-- Features Modal --}}
        @if($showFeaturesModal)
        <div class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,0.5); z-index: 1055;">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Assign Features: {{ $featureBusinessName }}</h5>
                        <button type="button" class="btn-close" wire:click="closeFeaturesModal"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted fs-12 mb-3">Only features corresponding to categories assigned to this business are available below.</p>
                        
                        <div class="form-group mb-4">
                            <label class="form-label font-weight-bold">Available Category Features</label>
                            <div class="row g-2" style="max-height: 220px; overflow-y: auto; border: 1px solid #e5e7eb; padding: 12px; border-radius: 6px; background-color: #fcfcfc;">
                                @forelse($businessCategoryFeatures as $feat)
                                    <div class="col-md-6 mb-2">
                                        <div class="custom-control custom-checkbox">
                                            <input type="checkbox" class="custom-control-input" id="feat_ls_{{ $feat['id'] }}" value="{{ $feat['id'] }}" wire:model.live="selectedBusinessFeatureIds">
                                            <label class="custom-control-label font-weight-normal" for="feat_ls_{{ $feat['id'] }}">
                                                {{ $feat['translations'][0]['name'] ?? ($feat['name'] ?? 'Feature #'.$feat['id']) }}
                                            </label>
                                        </div>
                                    </div>
                                @empty
                                    <div class="col-12 text-muted">No features found for this business's assigned categories.</div>
                                @endforelse
                            </div>
                        </div>

                        <div class="form-group mb-3 d-none">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label font-weight-bold mb-0">Fast JSON Feature Upload & Assign</label>
                                <button type="button" class="btn btn-xs btn-outline-secondary" onclick="copyAssignExampleFormat()">
                                    <em class="icon ni ni-copy"></em> Copy Example Format
                                </button>
                            </div>
                            <small class="text-muted d-block mb-1">Paste JSON array of features to quickly match and select existing features.</small>
                            <textarea class="form-control" id="assign_feature_json" wire:model="featureJsonData" rows="4" placeholder='[
  { "name": "Free Chat Support" },
  { "name": "Long Battery Life" }
]'></textarea>
                            <button type="button" class="btn btn-sm btn-outline-secondary mt-2" wire:click="fastAssignFeatureJson">Fast Parse & Assign JSON</button>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" wire:click="closeFeaturesModal">Cancel</button>
                        <button type="button" class="btn btn-primary" style="background:#F9633B" wire:click="saveBusinessFeatures">Save Features</button>
                    </div>
                </div>
            </div>
        </div>
        @endif

        {{-- translating modal --}}
            <div wire:ignore.self class="modal fade" id="translateModal" tabindex="-1" aria-labelledby="translateModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="translateModalLabel">Translate Business Content</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" wire:click="closeModal"></button>
                        </div>

                        <div class="modal-body">
                            <!-- Validation Errors Display -->
                            @if ($errors->any())
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <ul class="mb-0">
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                            @endif

                            <div class="row gy-4">
                                <!-- Business Info -->
                                <div class="col-12">
                                    <div class="form-group">
                                        <label class="form-label">Business Name</label>
                                        @if($selectedBusiness && $selectedBusiness->translations->isNotEmpty())
                                            <input type="text" class="form-control" value="{{ $selectedBusiness->translations->first()->name }}" readonly>
                                        @else
                                            <input type="text" class="form-control" value="" readonly>
                                        @endif
                                    </div>
                                </div>

                                <!-- Source Language -->
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label class="form-label">Source Language</label>
                                        <select class="form-select" wire:model="sourceLanguage" wire:loading.attr="disabled">
                                            @foreach($sourceLanguages as $language)
                                                <option value="{{ $language['lang_code'] }}">{{ $language['name'] }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>

                                <!-- Target Languages Selection -->
                                <div class="col-12">
                                    <div class="form-group">
                                        <label class="form-label">Target Languages</label>
                                        <!-- Select All Option -->
                                        <div class="form-check mb-3">
                                            <input type="checkbox"
                                                   class="form-check-input"
                                                   id="selectAll"
                                                   wire:model.defer="selectAllLanguages"
                                                   wire:click="toggleAllLanguages"
                                                   wire:loading.attr="disabled">
                                            <label class="form-check-label fw-bold" for="selectAll">Select All Languages</label>
                                        </div>

                                        <!-- Individual Languages -->
                                        <div class="row">
                                            @if(!empty($targetLanguages))
                                                @foreach($targetLanguages as $language)
                                                    <div class="col-md-4 col-sm-6">
                                                        <div class="form-check mb-2">
                                                            <input type="checkbox"
                                                                   class="form-check-input"
                                                                   id="lang_{{ $language['id'] }}"
                                                                   value="{{ $language['id'] }}"
                                                                   wire:model="selectedLanguages"
                                                                   wire:loading.attr="disabled">
                                                            <label class="form-check-label" for="lang_{{ $language['id'] }}">{{ $language['name'] }}</label>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            @else
                                                <p class="text-muted">No target languages available</p>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <!-- Translation Progress -->
                                @if($isTranslating)
                                    <div class="col-12">
                                        <div class="alert alert-info d-flex align-items-center">
                                            <div class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></div>
                                            <div>
                                                <strong>Translating content...</strong> Please wait and do not close this window.
                                            </div>
                                        </div>
                                        <!-- Progress indicator -->
                                        <div class="progress">
                                            <div class="progress-bar progress-bar-striped progress-bar-animated"
                                                 role="progressbar"
                                                 style="width: 100%"
                                                 aria-valuenow="100"
                                                 aria-valuemin="0"
                                                 aria-valuemax="100">
                                            </div>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div class="modal-footer bg-light">
                            <button type="button"
                                    class="btn btn-outline-secondary"
                                    data-bs-dismiss="modal"
                                    wire:click="closeModal"
                                    wire:loading.attr="disabled"
                                    @if($isTranslating) disabled @endif>
                                Cancel
                            </button>
                            <button type="button"
                                    class="btn btn-primary"
                                    wire:click="startTranslation"
                                    wire:loading.attr="disabled"
                                    wire:target="startTranslation"
                                    @if($isTranslating ) disabled @endif>

                                <span wire:loading.remove wire:target="startTranslation">
                                    @if($isTranslating)
                                        <span class="spinner-border spinner-border-sm me-1"></span> Translating...
                                    @else
                                        <em class="icon ni ni-globe me-1"></em> Start Translation
                                    @endif
                                </span>

                                <span wire:loading wire:target="startTranslation">
                                    <span class="spinner-border spinner-border-sm me-1"></span> Translating...
                                </span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
    @else
        <div class="text-center">
            {{ $affiliateOnly ? 'No affiliated businesses found' : 'No businesses found' }}
        </div>
    @endif
    <div class="mt-3">{{ $businesses->links() }}</div>

</div>

<script>
    document.addEventListener('livewire:init', function() {
        // Main initialization with sufficient delay for DOM to be ready
        setTimeout(initAllSelect2, 500);
        setTimeout(initFeaturesSelect2, 100);
        document.addEventListener("livewire:load", () => {
            initAllSelect2();
        });

        Livewire.hook('message.processed', (message, component) => {
            initAllSelect2();
        });
        Livewire.on('categoryChanged', (categoryFeatures) => {
            initAllSelect2();
            setTimeout(() => {
                updateFeaturesDropdown(categoryFeatures);

                // console.log('running initFeaturesSelect2');

                initFeaturesSelect2();
            }, 200);
        });

        Livewire.on('featuresLoaded', () => {
            console.log('Features loaded event received');
            // Small delay to ensure DOM is updated
            setTimeout(() => {
                initFeaturesSelect2();
            }, 300);
        });

        // Handle form showing and editing events
        Livewire.on('showForm', () => setTimeout(initAllSelect2, 300));
        Livewire.on('businessLoaded', () => setTimeout(initAllSelect2, 300));
        Livewire.hook('morph.updated', (el) => {
            if (!(el instanceof Element)) return;
            if (el.querySelector('.features') || el.classList.contains('features')) {
                console.log('Livewire updated .features, reinitializing Select2');
                setTimeout(() => {
                    initFeaturesSelect2();
                }, 50);
            }
        });
        // Handle validation errors specifically
        Livewire.hook('message.processed', (message, component) => {
            if (message.response && message.response.serverMemo && message.response.serverMemo.errors) {
                const hasErrors = Object.keys(message.response.serverMemo.errors).length > 0;
                if (hasErrors) {
                    console.log('Validation errors detected, reinitializing...');
                    setTimeout(initAllSelect2, 200);
                }
            }
        });

        // Clean up on page navigation
        document.addEventListener('livewire:navigating', destroyAllSelect2);
    });
    /**
     * Initialize all Select2 elements on the page
     */
    function initAllSelect2() {
        // $('.features, .pricing-options, .lang-supported').select2();
        $('.pricing-options, .lang-supported').select2();

        // $('.features').on('change', function() {
        //     let data = $(this).val();
        //     Livewire.find(document.querySelector('[wire\\:id]').getAttribute('wire:id')).set('selectedFeatures',
        //         data);
        // });

        $('.pricing-options').on('change', function() {
            let data = $(this).val();
            Livewire.find(document.querySelector('[wire\\:id]').getAttribute('wire:id')).set(
                'selectedPricingOptions', data);
        });

        $('.lang-supported').on('change', function() {
            let data = $(this).val();
            Livewire.find(document.querySelector('[wire\\:id]').getAttribute('wire:id')).set('lang_supported',
                data);
        });
    }

    function initFeaturesSelect2() {

        const $el = $('.features');

        console.log($el);

        // issue here
        // If Select2 is already initialized, skip
        // if ($el.hasClass('select2-hidden-accessible')) return;
        if ($el.hasClass('select2-hidden-accessible')){

            $el.select2('destroy');
        }

        // Initialize Select2 with dynamic options
        $el.select2({
            placeholder: 'Select feature(s)',
            allowClear: true,
            width: '100%',
        });

        // Listen for changes and update Livewire model
        $el.off('change').on('change', function() {
            const selected = $(this).val();

            console.log('selected value');
            console.log(selected);

            @this.set('selectedFeatures', selected)

        });
    }

    function updateFeaturesDropdown(features) {
        const $featuresSelect = $('.features');
        if (!$featuresSelect.length) return;

        // Clear previous options
        $featuresSelect.empty();

        // Check if features are available and populate them
        if (features && features[0] && features[0].length > 0) {
            features[0].forEach((feature) => {
                // Make sure translations exist
                if (feature.translations && feature.translations.length > 0) {
                    const translation = feature.translations[0].name;
                    $featuresSelect.append(new Option(translation, feature.id));
                } else {
                    // If translations are missing, append "Unnamed Feature"
                    $featuresSelect.append(new Option('Unnamed Feature', feature.id));
                }
            });
        } else {
            // If no features are available, add a placeholder
            $featuresSelect.append(new Option('No features available', '', true, false));
        }

        // Reinitialize Select2 with the new options
        $featuresSelect.select2({
            placeholder: 'Select feature(s)',
            allowClear: true,
            width: '100%',
        });

        // Re-apply the selected values (preserve selections)
        const currentValues = $featuresSelect.val() || [];
        $featuresSelect.val(currentValues).trigger('change');
    }
    /**
     * Initialize a generic Select2 element with Livewire 3 binding
     */
    // function initSelect2(selector, wireModelName) {
    //     const elements = document.querySelectorAll(selector);
    //     if (!elements.length) {
    //         console.log(`No elements found for selector: ${selector}`);
    //         return;
    //     }

    //     elements.forEach(element => {
    //         // Skip already initialized elements
    //         if ($(element).hasClass('select2-hidden-accessible')) {
    //             return;
    //         }

    //         // Get the Livewire component
    //         const livewireComponent = getLivewireComponent(element);
    //         if (!livewireComponent) return;

    //         try {
    //             $(element).select2({
    //                 placeholder: element.getAttribute('placeholder') || 'Select options',
    //                 allowClear: true,
    //                 width: '100%',
    //                 dropdownParent: $(element).parent()
    //             });

    //             // Set initial values
    //             const initialValues = getInitialValues(livewireComponent, element, wireModelName);
    //             if (initialValues && initialValues.length > 0) {
    //                 $(element).val(initialValues).trigger('change.select2');
    //             }

    //             // Bind change event using Livewire 3 $wire API
    //             $(element).off('change').on('change', function() {
    //                 const values = $(this).val() || [];

    //                 // If wire:model directive is present, prefer that
    //                 const wireModel = element.getAttribute('wire:model') ||
    //                     element.getAttribute('wire:model.live') ||
    //                     wireModelName;

    //                 if (wireModel) {
    //                     livewireComponent.set(wireModel, values);

    //                     // For hidden input compatibility
    //                     const hiddenInput = document.getElementById(wireModelName + 'Input');
    //                     if (hiddenInput) {
    //                         hiddenInput.value = JSON.stringify(values);
    //                         hiddenInput.dispatchEvent(new Event('input', {
    //                             bubbles: true
    //                         }));
    //                     }
    //                 }
    //             });
    //         } catch (error) {
    //             console.error(`Error initializing Select2 for ${selector}:`, error);
    //         }
    //     });
    // }

    /**
     * Helper to get initial values from various sources
     */
    function getInitialValues(component, element, wireModelName) {
        // Try multiple sources for the initial value

        // 1. Check for wire:model attribute value
        const wireModel = element.getAttribute('wire:model') ||
            element.getAttribute('wire:model.live');

        if (wireModel && component.$wire.get(wireModel)) {
            return component.$wire.get(wireModel);
        }

        // 2. Check component property with provided wireModelName
        if (wireModelName && component.$wire.get(wireModelName)) {
            return component.$wire.get(wireModelName);
        }

        // 3. Check for selected options in the select element
        const selectedOptions = Array.from(element.selectedOptions || [])
            .map(option => option.value);

        if (selectedOptions.length > 0) {
            return selectedOptions;
        }

        // 4. Check hidden input with same name
        const hiddenInput = document.getElementById(wireModelName + 'Input');
        if (hiddenInput && hiddenInput.value) {
            try {
                return JSON.parse(hiddenInput.value);
            } catch (e) {
                console.error('Error parsing hidden input value:', e);
            }
        }

        return [];
    }

    /**
     * Helper to get the Livewire component from an element
     */
    function getLivewireComponent(element) {
        const closestEl = element.closest('[wire\\:id]');
        if (!closestEl) {
            console.warn('Could not find parent Livewire component');
            return null;
        }

        const componentId = closestEl.getAttribute('wire:id');
        return Livewire.find(componentId);
    }

    /**
     * Destroy a specific Select2 instance
     */
    function destroySelect2(selector) {
        try {
            const elements = document.querySelectorAll(selector);
            elements.forEach(element => {
                if ($(element).hasClass('select2-hidden-accessible')) {
                    $(element).select2('destroy');
                    console.log(`Destroyed Select2 for ${selector}`);
                }
            });
        } catch (e) {
            console.error(`Error destroying Select2 for ${selector}:`, e);
        }
    }
    /**
     * Destroy all Select2 instances
     */
    function destroyAllSelect2() {
        try {
            $('select.select2-hidden-accessible').each(function() {
                $(this).select2('destroy');
            });
            console.log('All Select2 instances destroyed');
        } catch (e) {
            console.error('Error destroying Select2 instances:', e);
        }
    }
</script>
{{-- @push('scripts') --}}
<script>
    document.addEventListener('livewire:init', () => {
        class BusinessFAQReorderManager {
            constructor() {
                this.draggedElement = null;
                this.draggedOver = null;

                // Bind all handlers as arrow functions to preserve `this`
                this.handleDragStart = (e) => {
                    this.draggedElement = e.target.closest('.faq-row');
                    this.draggedElement.classList.add('dragging');
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('text/html', this.draggedElement.outerHTML);
                };

                this.handleDragEnd = () => {
                    if (this.draggedElement) {
                        this.draggedElement.classList.remove('dragging');
                    }

                    document.querySelectorAll('.faq-row').forEach(row => {
                        row.classList.remove('drag-over', 'drag-over-bottom');
                    });

                    this.draggedElement = null;
                    this.draggedOver = null;
                };

                this.handleDragOver = (e) => {
                    e.preventDefault();
                    e.dataTransfer.dropEffect = 'move';
                };

                this.handleDragEnter = (e) => {
                    e.preventDefault();
                    const targetRow = e.target.closest('.faq-row');

                    if (targetRow && targetRow !== this.draggedElement) {
                        this.draggedOver = targetRow;

                        document.querySelectorAll('.faq-row').forEach(row => {
                            row.classList.remove('drag-over', 'drag-over-bottom');
                        });

                        const rect = targetRow.getBoundingClientRect();
                        const mouseY = e.clientY;
                        const middle = rect.top + rect.height / 2;

                        if (mouseY < middle) {
                            targetRow.classList.add('drag-over');
                        } else {
                            targetRow.classList.add('drag-over-bottom');
                        }
                    }
                };

                this.handleDragLeave = (e) => {
                    const targetRow = e.target.closest('.faq-row');
                    if (targetRow) {
                        targetRow.classList.remove('drag-over', 'drag-over-bottom');
                    }
                };

                this.handleDrop = (e) => {
                    e.preventDefault();

                    if (!this.draggedElement || !this.draggedOver) return;

                    const targetRow = this.draggedOver;
                    const tbody = targetRow.closest('tbody');

                    const rect = targetRow.getBoundingClientRect();
                    const mouseY = e.clientY;
                    const middle = rect.top + rect.height / 2;

                    if (mouseY < middle) {
                        tbody.insertBefore(this.draggedElement, targetRow);
                    } else {
                        tbody.insertBefore(this.draggedElement, targetRow.nextSibling);
                    }

                    this.updatePositions(tbody);
                    this.saveOrder(tbody);

                    document.querySelectorAll('.faq-row').forEach(row => {
                        row.classList.remove('drag-over', 'drag-over-bottom', 'dragging');
                    });
                };

                this.init();
            }

            init() {
                this.setupEventListeners();
            }

            setupEventListeners() {
                Livewire.hook('morph.updated', () => {
                    this.initializeDragAndDrop();
                });

                this.initializeDragAndDrop();
            }

            initializeDragAndDrop() {
                document.querySelectorAll('.faq-row').forEach(row => {
                    row.removeEventListener('dragstart', this.handleDragStart);
                    row.removeEventListener('dragend', this.handleDragEnd);
                    row.removeEventListener('dragover', this.handleDragOver);
                    row.removeEventListener('dragenter', this.handleDragEnter);
                    row.removeEventListener('dragleave', this.handleDragLeave);
                    row.removeEventListener('drop', this.handleDrop);

                    row.addEventListener('dragstart', this.handleDragStart);
                    row.addEventListener('dragend', this.handleDragEnd);
                    row.addEventListener('dragover', this.handleDragOver);
                    row.addEventListener('dragenter', this.handleDragEnter);
                    row.addEventListener('dragleave', this.handleDragLeave);
                    row.addEventListener('drop', this.handleDrop);
                });
            }

            updatePositions(tbody) {
                const rows = tbody.querySelectorAll('.faq-row');
                const orderedIds = [];

                rows.forEach((row, index) => {
                    const position = index + 1;
                    row.setAttribute('data-position', position);

                    const badge = row.querySelector('.position-badge');
                    if (badge) {
                        badge.textContent = `#${position}`;
                    }

                    orderedIds.push(row.getAttribute('data-faq-id'));
                });

                return orderedIds;
            }

            saveOrder(tbody) {
                const orderedIds = this.updatePositions(tbody);
                @this.call('reorderFAQs', orderedIds);
            }
        }

        // Initialize if FAQ rows exist
        if (document.querySelector('.faq-row')) {
            window.businessFAQManager = new BusinessFAQReorderManager();
        }
    });
</script>
<script>
    function initCkEditor() {
        const el = document.querySelector('#editor');
        if (!el) return;

        if (el.classList.contains('ck-loaded')) return;
        el.classList.add('ck-loaded');

        ClassicEditor
            .create(el)
            .then(editor => {
                // Store editor instance for cleanup
                window.ckEditorInstance = editor;

                editor.model.document.on('change:data', () => {
                    @this.set('content', editor.getData());
                });
            })
            .catch(error => {
                console.error('CKEditor init error:', error);
            });
    }

    // Cleanup function
    function cleanupCkEditor() {
        if (window.ckEditorInstance) {
            window.ckEditorInstance.destroy();
            window.ckEditorInstance = null;
        }
        const el = document.querySelector('#editor');
        if (el) {
            el.classList.remove('ck-loaded');
        }
    }

    document.addEventListener('livewire:load', initCkEditor);
    document.addEventListener('livewire:update', () => {
        console.log('livewire update running');
        cleanupCkEditor();
        initCkEditor();
    });
</script>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const translateModalEl = document.getElementById('translateModal');
        const translateModal = new bootstrap.Modal(translateModalEl);

        // Show modal via Livewire
        Livewire.on('show-translate-modal', () => {
            translateModal.show();
        });

        // Hide modal via Livewire
        Livewire.on('hide-translate-modal', () => {
            translateModal.hide();
        });

        // Handle translation completion
        Livewire.on('translation-completed', () => {
            // Auto-hide modal after successful translation
            setTimeout(() => {
                translateModal.hide();
            }, 1500);
        });

        // Handle toast notifications using your existing system
        window.addEventListener('show-toast', event => {
            const type = event.detail[0].type || 'info';
            const message = event.detail[0].message || 'No message provided';

            toastr.clear();
            NioApp.Toast(message, type, {
                position: 'top-right'
            });
        });
    });

    function copyAssignExampleFormat() {
        const exampleFormat = `[\n  { "name": "Free Chat Support" },\n  { "name": "Long Battery Life" }\n]`;
        navigator.clipboard.writeText(exampleFormat).then(() => {
            NioApp.Toast('Example JSON format copied to clipboard!', 'info', { position: 'top-right' });
        }).catch(err => {
            const textarea = document.getElementById('assign_feature_json');
            if (textarea) {
                textarea.value = exampleFormat;
                textarea.dispatchEvent(new Event('input'));
            }
            NioApp.Toast('Example JSON inserted!', 'info', { position: 'top-right' });
        });
    }
</script>



{{-- @endpush --}}
