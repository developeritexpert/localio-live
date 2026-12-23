@extends('admin_layout.master')

@section('title', 'Content Generation - Businesses')

@section('content')
<div class="nk-content-inner">
    <div class="nk-content-body">

        {{-- Page Header --}}
        <div class="nk-block-head nk-block-head-sm">
            <div class="nk-block-between align-items-center">
                <div class="nk-block-head-content">
                    <h3 class="nk-block-title page-title">Content Generation</h3>
                    <p class="nk-block-des text-soft">
                        Select businesses and fields, then submit a batch to OpenAI or Claude.
                        @if($lastPollAt)
                            &bull; <span class="text-success"><em class="icon ni ni-clock me-1"></em>Last poll: {{ \Carbon\Carbon::parse($lastPollAt)->diffForHumans() }}</span>
                        @else
                            &bull; <span class="text-warning"><em class="icon ni ni-alert-circle me-1"></em>Scheduler poll not recorded yet</span>
                        @endif
                    </p>
                </div>
                <div class="nk-block-head-content d-flex gap-2">
                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#importJsonModal">
                        <em class="icon ni ni-plus-circle me-1"></em> Add Businesses (JSON)
                    </button>
                    <a href="{{ route('content-gen.poll-now') }}"  class="btn btn-info btn-sm">
                        <em class="icon ni ni-reload me-1"></em> Poll Status Now
                    </a>
                    <a href="{{ route('content-gen.batch-jobs') }}" class="btn btn-secondary btn-sm">
                        <em class="icon ni ni-list me-1"></em> <span>Batch Jobs</span>
                    </a>
                </div>
            </div>
        </div>

        @foreach($recentImports as $import)
            <div class="alert {{ $import->status === 'failed' ? 'alert-danger' : ($import->skipped ? 'alert-warning' : 'alert-info') }} mb-2" role="status">
                <strong>Import #{{ $import->id }} &middot; {{ $import->status === 'completed' && $import->skipped ? 'Completed with skips' : ucfirst($import->status) }}</strong>
                {{ $import->processed }} of {{ $import->total }} processed &middot; {{ $import->created }} created &middot;
                {{ $import->updated }} updated &middot; {{ $import->skipped }} skipped
                @if($import->status === 'failed')
                    <p>Earlier chunks were saved. Check the import ID in the server log before retrying.</p>
                @endif
                @if($import->skip_examples)
                    <details><summary>Skipped entries (first 10)</summary>
                        @foreach(json_decode($import->skip_examples, true) as $example)
                            <div>{{ $example }}</div>
                        @endforeach
                    </details>
                @endif
            </div>
        @endforeach

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
                <em class="icon ni ni-check-circle me-1"></em> {!! session('success') !!}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('warning'))
            <div class="alert alert-warning alert-dismissible fade show mb-3" role="alert">
                <em class="icon ni ni-alert-circle me-1"></em> {!! session('warning') !!}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
                <div><em class="icon ni ni-cross-circle me-1"></em> {{ session('error') }}</div>
                @if(session('duplicate_items') && is_array(session('duplicate_items')))
                    <ul class="mb-0 mt-1 ps-3" style="font-size: 12px; line-height: 1.6;">
                        @foreach(session('duplicate_items') as $dupItem)
                            <li>{{ $dupItem }}</li>
                        @endforeach
                    </ul>
                @endif
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        {{-- Status Tabs: Pending (Default) / Completed / All --}}
        <ul class="nav nav-tabs nav-tabs-mb-icon mb-3">
            <li class="nav-item {{ $activeTab === 'pending' ? 'active' : '' }}">
                <a class="nav-link {{ $activeTab === 'pending' ? 'active' : '' }}" href="{{ route('content-gen.businesses', array_merge(request()->except(['tab', 'page']), ['tab' => 'pending'])) }}">
                    <em class="icon ni ni-clock me-1 text-warning"></em>
                    <span class="fw-semibold">Pending</span>
                    <span class="badge rounded-pill bg-warning text-dark ms-1" style="font-size: 11px;">{{ $pendingCount }}</span>
                </a>
            </li>
            <li class="nav-item {{ $activeTab === 'completed' ? 'active' : '' }}">
                <a class="nav-link {{ $activeTab === 'completed' ? 'active' : '' }}" href="{{ route('content-gen.businesses', array_merge(request()->except(['tab', 'page']), ['tab' => 'completed'])) }}">
                    <em class="icon ni ni-check-circle me-1 text-success"></em>
                    <span class="fw-semibold">Completed</span>
                    <span class="badge rounded-pill bg-success ms-1" style="font-size: 11px;">{{ $completedCount }}</span>
                </a>
            </li>
            <li class="nav-item {{ $activeTab === 'all' ? 'active' : '' }}">
                <a class="nav-link {{ $activeTab === 'all' ? 'active' : '' }}" href="{{ route('content-gen.businesses', array_merge(request()->except(['tab', 'page']), ['tab' => 'all'])) }}">
                    <em class="icon ni ni-list me-1 text-primary"></em>
                    <span>All</span>
                    <span class="badge rounded-pill bg-light text-dark border ms-1" style="font-size: 11px;">{{ $allCount }}</span>
                </a>
            </li>
        </ul>

        {{-- Filters --}}
        <div class="card card-bordered mb-3">
            <div class="card-inner py-3">
                <form method="GET" action="{{ route('content-gen.businesses') }}" class="row g-2 align-items-end">
                    <input type="hidden" name="tab" value="{{ $activeTab }}">
                    @if(request('sort'))
                        <input type="hidden" name="sort" value="{{ request('sort') }}">
                    @endif
                    @if(request('dir'))
                        <input type="hidden" name="dir" value="{{ request('dir') }}">
                    @endif
                    <div class="col-lg-3 col-md-4 col-sm-6">
                        <label class="form-label mb-1 small text-soft">Category</label>
                        <select name="category_id" class="form-select form-select-sm">
                            <option value="">All categories</option>
                            @foreach($categories as $cat)
                                @php $catLabel = optional($cat->categoryTranslations->first())->name ?? ('Category #' . $cat->id); @endphp
                                <option value="{{ $cat->id }}" class="fw-bold" {{ request('category_id') == $cat->id ? 'selected' : '' }}>{{ $catLabel }}</option>
                                @if(isset($cat->children) && $cat->children->isNotEmpty())
                                    @foreach($cat->children as $sub)
                                        @php $subLabel = optional($sub->categoryTranslations->first())->name ?? ('Category #' . $sub->id); @endphp
                                        <option value="{{ $sub->id }}" {{ request('category_id') == $sub->id ? 'selected' : '' }}>&nbsp;&nbsp;— {{ $subLabel }}</option>
                                    @endforeach
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4 col-sm-6">
                        <label class="form-label mb-1 small text-soft">Status</label>
                        <select name="status" class="form-select form-select-sm">
                            <option value="">All</option>
                            <option value="1" {{ (request('status') === '1' || request('status') === 'active') ? 'selected' : '' }}>Live</option>
                            <option value="0" {{ (request('status') === '0' || request('status') === 'inactive') ? 'selected' : '' }}>Offline</option>
                        </select>
                    </div>
                    <div class="col-lg-5 col-md-4 col-sm-8">
                        <label class="form-label mb-1 small text-soft">Search business</label>
                        <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Business name...">
                    </div>
                    <div class="col-lg-2 col-md-4 col-sm-4">
                        <label class="form-label mb-1 small text-soft">Show</label>
                        <select name="per_page" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="30" {{ (request('per_page', 30) == 30) ? 'selected' : '' }}>30 entries</option>
                            <option value="100" {{ (request('per_page') == 100) ? 'selected' : '' }}>100 entries</option>
                            <option value="200" {{ (request('per_page') == 200) ? 'selected' : '' }}>200 entries</option>
                            <option value="500" {{ (request('per_page') == 500) ? 'selected' : '' }}>500 entries</option>
                        </select>
                    </div>

                    <div class="col-lg-3 col-md-4 col-sm-6">
                        <label class="form-label mb-1 small text-soft">Pros / Cons</label>
                        <select name="pro_con_filter" class="form-select form-select-sm">
                            <option value="">All ratios</option>
                            <option value="cons_gt_pros" {{ request('pro_con_filter') === 'cons_gt_pros' ? 'selected' : '' }}>More Cons than Pros</option>
                            <option value="pros_gt_cons" {{ request('pro_con_filter') === 'pros_gt_cons' ? 'selected' : '' }}>More Pros than Cons</option>
                            <option value="equal" {{ request('pro_con_filter') === 'equal' ? 'selected' : '' }}>Equal (Pros = Cons)</option>
                            <option value="both" {{ request('pro_con_filter') === 'both' ? 'selected' : '' }}>Has Both (&gt; 0)</option>
                            <option value="no_pros" {{ request('pro_con_filter') === 'no_pros' ? 'selected' : '' }}>Missing Pros (0)</option>
                            <option value="no_cons" {{ request('pro_con_filter') === 'no_cons' ? 'selected' : '' }}>Missing Cons (0)</option>
                            <option value="none" {{ request('pro_con_filter') === 'none' ? 'selected' : '' }}>No Pros &amp; No Cons (0 / 0)</option>
                        </select>
                    </div>
                    <div class="col-lg-3 col-md-4 col-sm-6">
                        <label class="form-label mb-1 small text-soft">Pros count</label>
                        <div class="input-group input-group-sm">
                            <input type="number" name="pros_min" min="0" value="{{ request('pros_min') }}" class="form-control" placeholder="Min">
                            <span class="input-group-text bg-light text-soft px-2">–</span>
                            <input type="number" name="pros_max" min="0" value="{{ request('pros_max') }}" class="form-control" placeholder="Max">
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-4 col-sm-6">
                        <label class="form-label mb-1 small text-soft">Cons count</label>
                        <div class="input-group input-group-sm">
                            <input type="number" name="cons_min" min="0" value="{{ request('cons_min') }}" class="form-control" placeholder="Min">
                            <span class="input-group-text bg-light text-soft px-2">–</span>
                            <input type="number" name="cons_max" min="0" value="{{ request('cons_max') }}" class="form-control" placeholder="Max">
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-12 d-flex justify-content-lg-end gap-2">
                        <button type="submit" class="btn btn-sm btn-primary px-3">
                            <em class="icon ni ni-filter me-1"></em> Filter
                        </button>
                        <a href="{{ route('content-gen.businesses', ['tab' => $activeTab]) }}" class="btn btn-sm btn-outline-secondary px-3">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        {{-- Bulk Batch Submit Form --}}
        <form id="batchForm" action="{{ route('content-gen.submit-batch') }}" method="POST">
            @csrf
            <input type="hidden" name="tab" value="{{ $activeTab }}">
            <p class="text-soft small mb-2">Manual submissions over 25 businesses run in the background. Wait for completion in Batch Jobs before preparing the ZIP.</p>
            <input type="hidden" name="submit_all_pending" id="submitAllPendingInput" value="0">
            <input type="hidden" name="category_id" value="{{ request('category_id') }}">
            <input type="hidden" name="status" value="{{ request('status') }}">
            <input type="hidden" name="search" value="{{ request('search') }}">
            <input type="hidden" name="pro_con_filter" value="{{ request('pro_con_filter') }}">
            <input type="hidden" name="pros_min" value="{{ request('pros_min') }}">
            <input type="hidden" name="pros_max" value="{{ request('pros_max') }}">
            <input type="hidden" name="cons_min" value="{{ request('cons_min') }}">
            <input type="hidden" name="cons_max" value="{{ request('cons_max') }}">

            {{-- Batch Controls Bar --}}
            <div class="card card-bordered mb-3">
                <div class="card-inner py-2">
                    <div class="d-flex flex-wrap align-items-center justify-content-between  pb-2 border-bottom">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <span class="text-soft small">Provider:</span>
                                <select name="provider" class="form-select form-select-sm" style="width:220px" title="Batch Generation Mode">
                                    <option value="manual" selected>Manual Batch (JSON for ChatGPT)</option>
                                    <option value="openai">OpenAI (ChatGPT API)</option>
                                    <option value="anthropic">Anthropic (Claude API)</option>
                                </select>
                            </div>
                            <div class="d-flex align-items-center gap-1">
                                <span class="text-soft small">Batch Size:</span>
                                <input type="number" name="batch_size" class="form-control form-control-sm text-center" value="{{ $batchSize ?? 1 }}" min="1" max="50" style="width:65px" title="Businesses merged per batch job">
                                <span class="text-soft small">/ batch</span>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="selectAll()">Select All</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="deselectAll()">Clear</button>
                            <button type="submit" class="btn btn-sm btn-primary" id="submitBatchBtn" disabled>
                                <em class="icon ni ni-send me-1"></em> Submit Batch (<span id="selectedCount">0</span>)
                            </button>
                            <button type="button"
                                    class="btn btn-sm btn-outline-primary"
                                    id="submitAllPendingBtn"
                                    onclick="submitAllPending()"
                                    {{ ($submittablePendingCount ?? 0) === 0 ? 'disabled' : '' }}
                                    title="Submit all pending businesses that are not currently Processing">
                                <em class="icon ni ni-send me-1"></em> Submit All Pending (<span id="submittablePendingCount">{{ $submittablePendingCount ?? 0 }}</span>)
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger" id="deleteSelectedBtn" onclick="deleteSelectedBusinesses()" disabled title="Delete selected businesses">
                                <em class="icon ni ni-trash me-1"></em> Delete Selected (<span id="selectedCountDelete">0</span>)
                            </button>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center  pt-2" style="gap: 20px;">
                        <span class="text-soft small fw-medium">Fields:</span>
                        @foreach($fields as $field)
                        <div class="form-check form-check-inline mb-0 me-0">
                            <input class="form-check-input field-checkbox" type="checkbox" name="fields[]" value="{{ $field }}" id="field_{{ $field }}" checked>
                            <label class="form-check-label small" for="field_{{ $field }}">{{ \App\Models\AiContentQueue::$fieldLabels[$field] }}</label>
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- Businesses Table --}}
            <div class="card card-bordered card-stretch">
                <div class="card-inner p-0">
                    <div class="table-responsive">
                    <table class="table table-hover align-middle content-gen-table mb-0" id="businessTable">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width:40px">
                                    <input type="checkbox" id="selectAllCheck" class="form-check-input" title="Select all on page">
                                </th>
                                <th style="min-width:190px">Business</th>
                                <th style="min-width:130px">Category</th>
                                @php
                                    $nextProsDir = ($sort === 'pros_count' && $direction === 'desc') ? 'asc' : 'desc';
                                    $nextConsDir = ($sort === 'cons_count' && $direction === 'desc') ? 'asc' : 'desc';
                                @endphp
                                <th class="text-center text-nowrap" style="min-width:125px">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <a href="{{ request()->fullUrlWithQuery(['sort' => 'pros_count', 'dir' => $nextProsDir, 'page' => 1]) }}"
                                           class="text-reset text-decoration-none" title="Sort by Pros count">
                                            Pros {{ $sort === 'pros_count' ? ($direction === 'asc' ? '↑' : '↓') : '↕' }}
                                        </a>
                                        <span class="text-muted">/</span>
                                        <a href="{{ request()->fullUrlWithQuery(['sort' => 'cons_count', 'dir' => $nextConsDir, 'page' => 1]) }}"
                                           class="text-reset text-decoration-none" title="Sort by Cons count">
                                            Cons {{ $sort === 'cons_count' ? ($direction === 'asc' ? '↑' : '↓') : '↕' }}
                                        </a>
                                    </div>
                                </th>
                                <th class="text-center" style="min-width:120px">Overall Status</th>
                                <th class="text-center" style="min-width:85px">Logo</th>
                                @foreach($fields as $field)
                                    <th class="text-center" style="min-width:105px">
                                        {{ \App\Models\AiContentQueue::$fieldLabels[$field] }}
                                        @php $cfgPrompt = $configuredPrompts[$field] ?? null; @endphp
                                        @if($cfgPrompt && $cfgPrompt->hasOpenAIPromptId())
                                            <span class="badge bg-success" style="font-size:9px" title="Saved OpenAI Prompt ID: {{ $cfgPrompt->openai_prompt_id }}">ID</span>
                                        @elseif($cfgPrompt)
                                            <span class="badge bg-info" style="font-size:9px" title="Prompt configured (custom text)">Text</span>
                                        @else
                                            <span class="badge bg-light text-muted" style="font-size:9px" title="Default prompt text will be used">Default</span>
                                        @endif
                                    </th>
                                @endforeach
                                <th class="text-center" style="min-width:200px">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($businesses as $business)
                                @php
                                    $name        = optional($business->translations->first())->name ?? 'Business #' . $business->id;
                                    $catName     = optional($business->category?->categoryTranslations?->first())->name ?? '-';
                                    $prosCount   = (int) ($business->pros_count ?? 0);
                                    $consCount   = (int) ($business->cons_count ?? 0);
                                    $moreCons    = $consCount > $prosCount;
                                    $isLive      = $business->status == 1 || $business->status === 'active';
                                    $bizFields   = $fieldStatusMap[$business->id] ?? [];

                                    $hasAny        = count($bizFields) > 0;
                                    $allComplete   = $hasAny && count(array_filter($fields, fn($f) => ($bizFields[$f]?->status ?? '') === 'completed')) === count($fields);
                                    $hasCompleted  = count(array_filter($fields, fn($f) => ($bizFields[$f]?->status ?? '') === 'completed')) > 0;
                                    $hasFailed     = count(array_filter($fields, fn($f) => ($bizFields[$f]?->status ?? '') === 'failed')) > 0;
                                    $hasProcessing = count(array_filter($fields, fn($f) => in_array($bizFields[$f]?->status ?? '', ['processing', 'pending']))) > 0;
                                @endphp
                                <tr>
                                    <td class="text-center">
                                        <input type="checkbox"
                                               name="business_ids[]"
                                               value="{{ $business->id }}"
                                               class="form-check-input business-check"
                                               onchange="updateCount()">
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="status-dot {{ $isLive ? 'bg-success' : 'bg-danger' }}" title="{{ $isLive ? 'Live' : 'Offline' }}"></span>
                                            <div>
                                                @php
                                                    $internalAdminUrl = $business->adminWebsiteUrl();
                                                @endphp
                                                @if($internalAdminUrl)
                                                    <a href="{{ $internalAdminUrl }}"
                                                       target="_blank"
                                                       rel="noopener noreferrer"
                                                       class="fw-medium text-dark text-decoration-underline"
                                                       style="text-decoration: underline !important;"
                                                       title="{{ $internalAdminUrl }}">{{ $name }}</a>
                                                @else
                                                    <span class="fw-medium text-dark">{{ $name }}</span>
                                                @endif
                                                @if(!empty($business->permanent_url))
                                                    <div>
                                                        <a href="{{ $business->permanent_url }}" target="_blank" rel="noopener noreferrer" class="text-soft small text-truncate d-inline-block" style="max-width: 220px; font-size: 11px;" title="{{ $business->permanent_url }}">
                                                            <em class="icon ni ni-link-alt me-1" style="font-size: 10px;"></em>{{ preg_replace('#^https?://(www\.)?#i', '', $business->permanent_url) }}
                                                        </a>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="text-soft">{{ $catName }}</span>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <div class="d-inline-flex align-items-center gap-1"
                                             title="{{ $moreCons ? 'More cons than pros — ' : '' }}{{ $prosCount }} Pros, {{ $consCount }} Cons">
                                            <span class="badge badge-dim bg-outline-success">{{ $prosCount }} P</span>
                                            <span class="badge badge-dim {{ $moreCons ? 'bg-danger text-white' : 'bg-outline-danger' }}">{{ $consCount }} C</span>
                                            @if($moreCons)
                                                <em class="icon ni ni-alert-circle text-danger" style="font-size: 14px;" title="More cons than pros"></em>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        @if(!$hasAny)
                                            <span class="badge badge-dim bg-light text-dark">Not started</span>
                                        @elseif($hasProcessing && !$hasFailed)
                                            <span class="badge bg-info"><em class="icon ni ni-loader me-1"></em>Processing</span>
                                        @elseif($allComplete)
                                            <span class="badge bg-success"><em class="icon ni ni-check me-1"></em>Completed</span>
                                        @elseif($hasFailed && !$allComplete)
                                            <span class="badge bg-danger"><em class="icon ni ni-cross me-1"></em>Failed</span>
                                        @else
                                            <span class="badge bg-warning text-dark">Partial</span>
                                        @endif
                                    </td>
                                    <td class="text-center" id="logo-cell-{{ $business->id }}">
                                        <input type="file" id="logo-input-{{ $business->id }}" class="d-none" accept=".svg,image/svg+xml,image/*" onchange="uploadBusinessLogo({{ $business->id }}, this)">
                                        @if($business->hasLogo())
                                            @php $rawIcon = $business->getRawOriginal('icon_id') ?? $business->icon_id; @endphp
                                            @if($rawIcon)
                                                <img src="{{ asset($rawIcon) }}" alt="Logo" class="rounded border p-1" style="width: 32px; height: 32px; object-fit: contain; background: #fff; cursor: pointer;" title="Logo uploaded. Click to change / replace logo." onclick="document.getElementById('logo-input-{{ $business->id }}').click()">
                                            @endif
                                        @else
                                            <button type="button" class="btn btn-icon btn-dim btn-outline-secondary btn-sm" title="Upload SVG Logo" onclick="document.getElementById('logo-input-{{ $business->id }}').click()" style="cursor: pointer; width: 30px; height: 30px;">
                                                <em class="icon ni ni-upload-cloud" style="font-size: 16px;"></em>
                                            </button>
                                        @endif
                                    </td>
                                    @foreach($fields as $field)
                                        @php $qi = $bizFields[$field] ?? null; @endphp
                                        <td class="text-center">
                                            @if(!$qi)
                                                @if($field === 'rating' && $business->admin_rating !== null && (float)$business->admin_rating > 0)
                                                    <span class="badge badge-dim bg-warning text-dark" title="Current admin rating: {{ number_format((float)$business->admin_rating, 1) }} (active until 10 reviews)">
                                                        <em class="icon ni ni-star-fill text-warning me-1"></em>{{ number_format((float)$business->admin_rating, 1) }}
                                                    </span>
                                                    <button type="button"
                                                        class="btn btn-icon btn-xs btn-dim btn-outline-secondary ms-1"
                                                        title="Generate rating with AI"
                                                        onclick="retryField({{ $business->id }}, 'rating')"
                                                    >
                                                        <em class="icon ni ni-reload"></em>
                                                    </button>
                                                @else
                                                    <span class="text-muted small">--</span>
                                                @endif
                                            @elseif($qi->status === 'completed')
                                                @if($field === 'rating' && $business->admin_rating !== null)
                                                    <span class="badge badge-dim bg-success" title="Admin rating: {{ number_format((float)$business->admin_rating, 1) }} (active until 10 reviews)">
                                                        <em class="icon ni ni-star-fill text-warning me-1"></em>{{ number_format((float)$business->admin_rating, 1) }}
                                                    </span>
                                                @else
                                                    <span class="badge badge-dim bg-success" title="{{ Str::limit((string)($qi->result ?? ''), 100) }}">
                                                        <em class="icon ni ni-check"></em>
                                                    </span>
                                                @endif
                                                <a href="{{ route('content-gen.view-result', $qi->id) }}" class="btn btn-icon btn-xs btn-dim btn-outline-primary ms-1" title="View Result">
                                                    <em class="icon ni ni-eye"></em>
                                                </a>
                                                <button type="button"
                                                    class="btn btn-icon btn-xs btn-dim btn-outline-secondary ms-1"
                                                    title="Re-generate"
                                                    onclick="retryField({{ $business->id }}, '{{ $field }}')"
                                                >
                                                    <em class="icon ni ni-reload"></em>
                                                </button>
                                            @elseif($qi->status === 'processing' || $qi->status === 'pending')
                                                <span class="badge badge-dim bg-info"><em class="icon ni ni-loader"></em></span>
                                            @elseif($qi->status === 'failed')
                                                <span class="badge badge-dim bg-danger" title="{{ $qi->error_message }}"><em class="icon ni ni-cross"></em></span>
                                                <button type="button"
                                                    class="btn btn-icon btn-xs btn-dim btn-outline-warning ms-1"
                                                    title="Retry"
                                                    onclick="retryField({{ $business->id }}, '{{ $field }}')"
                                                >
                                                    <em class="icon ni ni-reload"></em>
                                                </button>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="text-center">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <button type="button" class="btn btn-xs text-white fw-bold" style="background-color: #ff6a00; border-color: #ff6a00; white-space: nowrap;" onclick="generateAll({{ $business->id }})">
                                                Generate all
                                            </button>
                                            @if($hasCompleted)
                                                <button type="button" class="btn btn-xs btn-primary" title="Apply all completed fields to this business" onclick="applyAllCompleted({{ $business->id }})" style="white-space: nowrap;">
                                                    <em class="icon ni ni-save me-1"></em> Apply
                                                </button>
                                            @endif
                                            <button type="button" class="btn btn-xs btn-outline-danger" title="Delete this business entry" onclick="deleteBusiness({{ $business->id }}, '{{ addslashes($name) }}')" style="white-space: nowrap;">
                                                <em class="icon ni ni-trash"></em> Delete
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ 7 + count($fields) }}" class="text-center text-muted py-5">
                                        @if($activeTab === 'pending')
                                            <em class="icon ni ni-check-circle text-success fs-3 d-block mb-1"></em>
                                            <span class="fw-medium text-dark">No pending businesses found.</span>
                                            <p class="text-soft small mb-0 mt-1">All businesses currently have completed content generation!</p>
                                        @elseif($activeTab === 'completed')
                                            <em class="icon ni ni-info text-info fs-3 d-block mb-1"></em>
                                            <span class="fw-medium text-dark">No completed businesses found.</span>
                                            <p class="text-soft small mb-0 mt-1">Submit batch generation for pending businesses to see results here.</p>
                                        @else
                                            No businesses found.
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                    </div>
                </div>
                <div class="card-inner py-2 d-flex flex-wrap align-items-center justify-content-between  border-top">
                    <div>
                        {{ $businesses->links() }}
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="fs-12px text-muted">Show per page:</span>
                        <div class="btn-group btn-group-sm">
                            @foreach([30, 100, 200, 500] as $opt)
                                <a href="{{ request()->fullUrlWithQuery(['per_page' => $opt]) }}"
                                   class="btn {{ (request('per_page', 30) == $opt) ? 'btn-primary' : 'btn-outline-light' }}">
                                    {{ $opt }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </form>

        {{-- Retry hidden form --}}
        <form id="retryForm" action="{{ route('content-gen.retry-failed') }}" method="POST" class="d-none">
            @csrf
            <input type="hidden" name="business_id" id="retry_business_id">
            <input type="hidden" name="field" id="retry_field">
            <input type="hidden" name="provider" id="retry_provider" value="openai">
        </form>

        {{-- Apply All Completed hidden form --}}
        <form id="applyAllForm" action="{{ route('content-gen.apply-all') }}" method="POST" class="d-none">
            @csrf
            <input type="hidden" name="business_id" id="apply_business_id">
        </form>

        {{-- Single Delete hidden form --}}
        <form id="deleteBusinessForm" action="" method="POST" class="d-none">
            @csrf
            @method('DELETE')
        </form>

        {{-- Bulk Delete hidden form --}}
        <form id="deleteBulkForm" action="{{ route('content-gen.delete-bulk-businesses') }}" method="POST" class="d-none">
            @csrf
            @method('DELETE')
            <div id="bulkDeleteInputs"></div>
        </form>

    </div>
</div>

<style>
/* Only underline active tab */
.nav-tabs .nav-link:not(.active)::after,
.nav-tabs .nav-item .nav-link:not(.active)::after,
.nav-tabs .nav-item.active .nav-link:not(.active)::after {
    display: none !important;
    opacity: 0 !important;
}
.nav-tabs .nav-link.active::after {
    display: block !important;
    opacity: 1 !important;
}
.nav-tabs .nav-link:not(.active) {
    color: #526484 !important;
}
.status-dot { display:inline-block; width:8px; height:8px; border-radius:50%; flex-shrink:0; }
.content-gen-table th, .content-gen-table td { vertical-align: middle; }
.content-gen-table th { font-size:0.8rem; text-transform: uppercase; letter-spacing:.04em; color:#8094ae; font-weight:600; }
.badge-dim.bg-success { background:#d1f8eb !important; color:#1ee0ac !important; border:1px solid #aef3d8; }
.badge-dim.bg-danger  { background:#fde8e8 !important; color:#e85347 !important; border:1px solid #f8b9b9; }
.badge-dim.bg-info    { background:#dff0ff !important; color:#559bfb !important; border:1px solid #b0d4fd; }
.badge-dim.bg-light   { background:#f5f6fa !important; color:#8094ae !important; border:1px solid #dbdfea; }
</style>

<script>
function updateCount() {
    const count = document.querySelectorAll('.business-check:checked').length;
    document.getElementById('selectedCount').textContent = count;
    document.getElementById('submitBatchBtn').disabled = count === 0;
    const delBtn = document.getElementById('deleteSelectedBtn');
    if (delBtn) {
        delBtn.disabled = count === 0;
        const countDeleteSpan = document.getElementById('selectedCountDelete');
        if (countDeleteSpan) countDeleteSpan.textContent = count;
    }
}

function selectAll() {
    document.querySelectorAll('.business-check').forEach(c => c.checked = true);
    document.getElementById('selectAllCheck').checked = true;
    updateCount();
}

function deselectAll() {
    document.querySelectorAll('.business-check').forEach(c => c.checked = false);
    document.getElementById('selectAllCheck').checked = false;
    updateCount();
}

document.getElementById('selectAllCheck').addEventListener('change', function() {
    document.querySelectorAll('.business-check').forEach(c => c.checked = this.checked);
    updateCount();
});

function uploadBusinessLogo(businessId, input) {
    if (!input.files || !input.files[0]) return;
    const file = input.files[0];
    const cell = document.getElementById('logo-cell-' + businessId);
    const originalHtml = cell.innerHTML;
    cell.innerHTML = '<span class="spinner-border spinner-border-sm text-primary" role="status"></span>';

    const formData = new FormData();
    formData.append('_token', '{{ csrf_token() }}');
    formData.append('business_id', businessId);
    formData.append('logo', file);

    fetch('{{ route("content-gen.upload-logo") }}', {
        method: 'POST',
        body: formData,
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            cell.innerHTML = `
                <input type="file" id="logo-input-${businessId}" class="d-none" accept=".svg,image/svg+xml,image/*" onchange="uploadBusinessLogo(${businessId}, this)">
                <img src="${data.logo_url}" alt="Logo" class="rounded border p-1" style="width: 32px; height: 32px; object-fit: contain; background: #fff; cursor: pointer;" title="Logo uploaded. Click to change / replace logo." onclick="document.getElementById('logo-input-${businessId}').click()">
            `;
        } else {
            alert(data.message || 'Logo upload failed');
            cell.innerHTML = originalHtml;
        }
    })
    .catch(err => {
        alert('Upload failed: ' + err.message);
        cell.innerHTML = originalHtml;
    });
}

document.getElementById('submitBatchBtn').addEventListener('click', function() {
    document.getElementById('submitAllPendingInput').value = '0';
});

function submitAllPending() {
    const pendingCount = parseInt(document.getElementById('submittablePendingCount')?.textContent || '0', 10);
    if (pendingCount <= 0) {
        return;
    }
    const checkedFields = document.querySelectorAll('.field-checkbox:checked').length;
    if (checkedFields === 0) {
        alert('Please select at least one content field to generate.');
        return;
    }
    const providerEl = document.querySelector('#batchForm [name=provider]');
    const providerLabel = providerEl ? providerEl.options[providerEl.selectedIndex].text : '';
    const batchSize = document.querySelector('#batchForm [name=batch_size]')?.value || '1';
    if (confirm(`Submit all ${pendingCount} non-processing pending business(es)?\n\nProvider: ${providerLabel}\nBatch size: ${batchSize} / batch`)) {
        document.getElementById('submitAllPendingInput').value = '1';
        document.getElementById('batchForm').submit();
    }
}

function generateAll(businessId) {
    document.getElementById('submitAllPendingInput').value = '0';
    document.querySelectorAll('.business-check').forEach(c => c.checked = false);
    const bCheck = document.querySelector('.business-check[value="' + businessId + '"]');
    if (bCheck) bCheck.checked = true;
    document.querySelectorAll('.field-checkbox').forEach(c => c.checked = true);
    updateCount();
    if (confirm('Generate all fields for this business?')) {
        document.getElementById('batchForm').submit();
    }
}

function retryField(businessId, field) {
    const provider = document.querySelector('[name=provider]').value;
    if (confirm('Generate / re-generate "' + field + '" for this business?')) {
        document.getElementById('retry_business_id').value = businessId;
        document.getElementById('retry_field').value = field;
        document.getElementById('retry_provider').value = provider;
        document.getElementById('retryForm').submit();
    }
}

function applyAllCompleted(businessId) {
    if (confirm('Apply all completed AI generated content to this business record?')) {
        document.getElementById('apply_business_id').value = businessId;
        document.getElementById('applyAllForm').submit();
    }
}

function deleteBusiness(businessId, businessName) {
    const label = businessName ? `"${businessName}"` : `Business #${businessId}`;
    if (confirm(`Are you sure you want to delete ${label}?\n\nThis will permanently delete the business and all its content generation queues.`)) {
        const form = document.getElementById('deleteBusinessForm');
        form.action = '{{ url("/admin-dashboard/content-generation/businesses") }}/' + businessId;
        form.submit();
    }
}

function deleteSelectedBusinesses() {
    const checked = document.querySelectorAll('.business-check:checked');
    if (checked.length === 0) {
        alert('Please select at least one business to delete.');
        return;
    }
    if (confirm(`Are you sure you want to delete ${checked.length} selected business(es)?\n\nThis will permanently delete the businesses and all their content generation queues.`)) {
        const container = document.getElementById('bulkDeleteInputs');
        container.innerHTML = '';
        checked.forEach(cb => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'business_ids[]';
            input.value = cb.value;
            container.appendChild(input);
        });
        document.getElementById('deleteBulkForm').submit();
    }
}

function insertSampleJson() {
    const sample = JSON.stringify([
        {
            "name": "Hostgator",
            "url": "https://www.hostgator.com",
            "primary_category_id": 11
        },
        {
            "name": "Cloudflare",
            "url": "https://www.cloudflare.com",
            "primary_subcategory_id": 23
        }
    ], null, 2);
    document.getElementById('jsonInputTextarea').value = sample;
}
</script>

{{-- Add Businesses with JSON Modal --}}
<div class="modal fade" id="importJsonModal" tabindex="-1" aria-labelledby="importJsonModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-bottom">
                <h5 class="modal-title" id="importJsonModalLabel">
                    <em class="icon ni ni-plus-circle text-primary me-2"></em>Add Businesses via JSON
                </h5>
                <a href="javascript:void(0)" class="close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close">
                    <em class="icon ni ni-cross"></em>
                </a>
            </div>
            <form id="importJsonForm" action="{{ route('content-gen.import-json') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="tab" value="{{ $activeTab }}">
                <div class="modal-body p-4">
                    <p class="text-muted small mb-3">
                        Add one or multiple businesses at once by uploading a JSON/JSONL file or pasting JSON below. Each entry only requires the business <strong>Name</strong> and <strong>URL</strong> (which identifies the business exactly). Each business can independently specify its own <strong>Primary Category</strong> or <strong>Primary Subcategory</strong>. Once imported, they will appear in the table below ready to be selected for AI batch jobs.
                    </p>

                    {{-- Option 1: File Upload --}}
                    <div class="mb-3">
                        <label class="form-label fw-bold small mb-1">
                            <em class="icon ni ni-upload-cloud me-1 text-primary"></em> Upload .json or .jsonl File
                        </label>
                        <input type="file" name="json_file" id="jsonFileInput" class="form-control form-control-sm" accept=".json,.jsonl,application/json,text/plain">
                        <span class="text-muted small">Select a file from your computer (ideal for large batches of hundreds of businesses).</span>
                    </div>

                    <div class="text-center my-2 position-relative">
                        <hr class="m-0">
                        <span class="position-absolute top-50 start-50 translate-middle bg-white px-3 text-muted small fw-bold">OR PASTE JSON BELOW</span>
                    </div>

                    {{-- Option 2: Paste JSON Textarea --}}
                    <div class="mb-2 mt-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-bold small mb-0">Paste JSON / JSONL Payload</label>
                            <button type="button" class="btn btn-xs btn-outline-light text-dark" onclick="insertSampleJson()">
                                <em class="icon ni ni-copy me-1"></em> Insert Sample JSON
                            </button>
                        </div>
                        <textarea name="json_data" id="jsonInputTextarea" class="form-control font-monospace text-dark" rows="9" style="font-size: 13px; line-height: 1.5; background: #f8fafc;" placeholder='[
  {
    "name": "Hostgator",
    "url": "https://www.hostgator.com",
    "primary_category_id": 11
  },
  {
    "name": "Cloudflare",
    "url": "https://www.cloudflare.com",
    "primary_subcategory_id": 23
  }
]'></textarea>
                    </div>

                    {{-- Deduplication Toggle --}}
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="update_existing" value="1" id="updateExistingCheck">
                        <label class="form-check-label small fw-semibold text-dark" for="updateExistingCheck">
                            Update existing businesses if already in directory (matched by name or URL)
                        </label>
                    </div>

                    <div class="alert alert-light border mt-3 py-2 px-3 small text-muted">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span><em class="icon ni ni-info-fill text-info me-1"></em> <strong>Required keys:</strong> <code>name</code> (or <code>business_name</code>) and <code>url</code> (or <code>business_url</code>). Optional: <code>admin_business_url</code> (internal only, won’t be published).</span>
                            <a href="{{ route('content-gen.download-categories') }}" class="btn btn-xs btn-outline-primary" target="_blank" title="Download all Category & Subcategory IDs as JSON">
                                <em class="icon ni ni-download me-1"></em> Categories & IDs JSON
                            </a>
                        </div>
                        <div>
                            <strong>Primary Category or Subcategory:</strong> Specify <code>"primary_category_id": 11</code> (for top-level Category) or <code>"primary_subcategory_id": 23</code> (for Subcategory). Each business in the bulk upload can belong to a different category or subcategory.
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light">
                    <button type="button" class="btn btn-sm btn-light" data-dismiss="modal" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary">
                        <em class="icon ni ni-check me-1"></em> Import Businesses
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.content-gen-table th {
    white-space: nowrap;
    font-size: 11px;
    letter-spacing: 0.3px;
    padding: 10px 8px !important;
}
.content-gen-table td {
    padding: 10px 8px !important;
    vertical-align: middle;
}
</style>
@endsection
