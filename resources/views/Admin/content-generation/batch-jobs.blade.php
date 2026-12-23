@extends('admin_layout.master')

@section('title', 'Batch Jobs')

@section('content')
<div class="nk-content-inner">
    <div class="nk-content-body">
        <div class="nk-block-head nk-block-head-sm">
            <div class="nk-block-between align-items-center">
                <div class="nk-block-head-content">
                    <h3 class="nk-block-title page-title">Batch Jobs</h3>
                    <p class="nk-block-des text-soft">
                        Manage AI content generation batch jobs. Download input JSON for ChatGPT and upload completed JSON results.
                        @if($lastPollAt)
                            &bull; <span class="text-success"><em class="icon ni ni-clock me-1"></em>Last poll: {{ \Carbon\Carbon::parse($lastPollAt)->diffForHumans() }}</span>
                        @endif
                    </p>
                </div>
                <div class="nk-block-head-content d-flex flex-wrap gap-2">
                    {{-- Bulk Download Dropdown --}}
                    <div class="dropdown">
                        <button type="button" class="btn btn-warning btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Download batch jobs as JSON files">
                            <em class="icon ni ni-download-cloud me-1"></em> Download Batch Jobs
                        </button>
                        <div class="dropdown-menu dropdown-menu-end shadow">
                            <a class="dropdown-item d-flex align-items-center justify-content-between" href="#" onclick="prepareBatchZip('pending'); return false;">
                                <span><em class="icon ni ni-file-zip text-warning me-2 fs-5"></em> Prepare Pending ZIP</span>
                                @if(isset($onlyPendingCount) && $onlyPendingCount > 0)
                                    <span class="badge bg-warning ms-3">{{ $onlyPendingCount }}</span>
                                @endif
                            </a>
                            <a class="dropdown-item d-flex align-items-center justify-content-between" href="#" onclick="prepareBatchZip('all'); return false;">
                                <span><em class="icon ni ni-archive text-primary me-2 fs-5"></em> Prepare All Jobs ZIP</span>
                                @if(isset($totalCount) && $totalCount > 0)
                                    <span class="badge bg-secondary ms-3">{{ $totalCount }}</span>
                                @endif
                            </a>
                            <div class="dropdown-divider"></div>
                            <a class="dropdown-item d-flex align-items-center justify-content-between" href="javascript:void(0)" onclick="startDirectBulkDownload('pending')" title="Download only new pending .json files directly to your Downloads folder">
                                <span><em class="icon ni ni-files text-info me-2 fs-5"></em> Bulk Download Pending (.json files)</span>
                                @if(isset($onlyPendingCount) && $onlyPendingCount > 0)
                                    <span class="badge bg-info ms-3">{{ $onlyPendingCount }}</span>
                                @endif
                            </a>
                            <a class="dropdown-item d-flex align-items-center justify-content-between" href="javascript:void(0)" onclick="startDirectBulkDownload('all')" title="Download all .json files directly to your Downloads folder">
                                <span><em class="icon ni ni-files text-secondary me-2 fs-5"></em> Bulk Download All (.json files)</span>
                                @if(isset($totalCount) && $totalCount > 0)
                                    <span class="badge bg-secondary ms-3">{{ $totalCount }}</span>
                                @endif
                            </a>
                        </div>
                    </div>

                    <button type="button" class="btn btn-success btn-sm" onclick="openGlobalUploadModal()" title="Paste or upload ChatGPT result JSON — auto-detects batch ID">
                        <em class="icon ni ni-upload-cloud me-1"></em> Upload Batch Result
                    </button>
                    <a href="{{ route('content-gen.download-categories', ['_' => now()->timestamp]) }}" onclick="this.href='{{ route('content-gen.download-categories') }}?_=' + Date.now()" class="btn btn-primary btn-sm" title="Download all category names with their IDs as JSON">
                        <em class="icon ni ni-folder me-1"></em> Categories & IDs
                    </a>
                    <a href="{{ route('content-gen.download-countries', ['_' => now()->timestamp]) }}" onclick="this.href='{{ route('content-gen.download-countries') }}?_=' + Date.now()" class="btn btn-primary btn-sm" title="Download all supported country IDs and names as JSON">
                        <em class="icon ni ni-globe me-1"></em> Country IDs
                    </a>
                    <a href="{{ route('content-gen.download-pros-cons', ['_' => now()->timestamp]) }}" onclick="this.href='{{ route('content-gen.download-pros-cons') }}?_=' + Date.now()" class="btn btn-primary btn-sm" title="Download all Pros & Cons with their IDs in each category as JSON">
                        <em class="icon ni ni-check-circle me-1"></em> Pros & Cons & IDs
                    </a>
                    <a href="{{ route('content-gen.download-features', ['_' => now()->timestamp]) }}" onclick="this.href='{{ route('content-gen.download-features') }}?_=' + Date.now()" class="btn btn-primary btn-sm" title="Download all Features with their IDs in each category as JSON">
                        <em class="icon ni ni-grid-add me-1"></em> Features & IDs
                    </a>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="openExampleModal()">
                        <em class="icon ni ni-file-code me-1"></em> Result JSON Format
                    </button>
                    <a href="{{ route('content-gen.poll-now') }}" class="btn btn-info btn-sm">
                        <em class="icon ni ni-reload me-1"></em> Poll Status Now
                    </a>
                    <a href="{{ route('content-gen.businesses') }}" class="btn btn-primary btn-sm">
                        <em class="icon ni ni-arrow-left me-1"></em> Back to Businesses
                    </a>
                </div>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
                <em class="icon ni ni-check-circle me-1"></em> {!! session('success') !!}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
                <em class="icon ni ni-cross-circle me-1"></em> {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        <form method="POST" id="prepareBatchZipForm" action="{{ route('content-gen.batch-jobs.download-bulk') }}">
            @csrf
            <input type="hidden" name="status" value="pending">
            <input type="hidden" name="ids" disabled>
        </form>
        <div id="batchWorkHistory" data-url="{{ route('content-gen.batch-jobs.history') }}">
            @include('Admin.content-generation.batch-work', ['tasks' => app(\App\Services\BatchWorkQueue::class)->history(auth()->id())])
        </div>

        @if(!empty($activeZipImport) && (in_array($activeZipImport['status'] ?? '', ['queued', 'processing']) || (!empty($activeZipImport['completed_at']) && \Carbon\Carbon::parse($activeZipImport['completed_at'])->gt(now()->subMinutes(10)))))
            @php
                $zipIsRunning = in_array($activeZipImport['status'] ?? '', ['queued', 'processing']);
                $zipAlertClass = $zipIsRunning ? 'alert-info' : (($activeZipImport['status'] ?? '') === 'failed' ? 'alert-danger' : 'alert-success');
                $zipPct = !empty($activeZipImport['total_files'])
                    ? min(100, (int) round((($activeZipImport['processed_files'] ?? 0) / $activeZipImport['total_files']) * 100))
                    : 0;
            @endphp
            <div id="bgZipImportBanner" class="alert {{ $zipAlertClass }} mb-3" role="alert" data-import-id="{{ $activeZipImport['import_id'] }}" data-running="{{ $zipIsRunning ? '1' : '0' }}">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="small">
                        @if($zipIsRunning)
                            <span class="spinner-border spinner-border-sm me-1" role="status"></span>
                        @else
                            <em class="icon ni ni-check-circle me-1"></em>
                        @endif
                        <strong>Background ZIP Import ({{ $activeZipImport['filename'] ?? 'archive.zip' }}):</strong>
                        <span id="bgZipBannerMsg">{{ $activeZipImport['message'] ?? '' }}</span>
                    </div>
                    <span class="badge bg-white text-dark border" id="bgZipBannerStats">
                        {{ $activeZipImport['processed_files'] ?? 0 }} / {{ $activeZipImport['total_files'] ?? 0 }} ({{ $zipPct }}%)
                    </span>
                </div>
                @if($zipIsRunning)
                    <div class="progress mt-2" style="height: 8px; border-radius: 4px;">
                        <div id="bgZipBannerBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" style="width: {{ $zipPct }}%;"></div>
                    </div>
                @endif
            </div>
        @endif

        {{-- Configuration Section for Batch Size --}}
        <div class="card card-bordered mb-3">
            <div class="card-inner py-2">
                <form action="{{ route('content-gen.batch-setting') }}" method="POST" class="row g-2 align-items-center">
                    @csrf
                    <div class="col-auto">
                        <span class="fw-bold small text-dark"><em class="icon ni ni-setting me-1 text-primary"></em>Batch Configuration:</span>
                    </div>
                    <div class="col-auto">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light">Businesses per batch</span>
                            <input type="number" name="batch_size" class="form-control text-center" value="{{ $batchSize ?? 1 }}" min="1" max="50" style="width: 70px;">
                            <button type="submit" class="btn btn-primary">Save Setting</button>
                        </div>
                    </div>
                    <div class="col-auto">
                        <span class="text-soft small">Each batch job merges N businesses into one downloadable JSON for ChatGPT prompt testing and optimization.</span>
                    </div>
                </form>
            </div>
        </div>

        {{-- Bulk Selection Action Bar --}}
        <div id="bulkSelectionBar" class="alert alert-primary py-2 px-3 mb-3 d-none align-items-center justify-content-between shadow-sm">
            <div class="d-flex align-items-center">
                <em class="icon ni ni-check-circle-fill text-primary fs-5 me-2"></em>
                <span class="fw-bold text-dark"><span id="selectedCount">0</span> batch job(s) selected</span>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-xs btn-primary" onclick="downloadSelected('zip')" title="Download selected jobs as a ZIP archive">
                    <em class="icon ni ni-file-zip me-1"></em> Download Selected (ZIP)
                </button>
                <button type="button" class="btn btn-xs btn-info" onclick="downloadSelected('direct')" title="Download selected jobs as individual .json files directly">
                    <em class="icon ni ni-files me-1"></em> Download Selected (.json)
                </button>
                <button type="button" class="btn btn-xs btn-danger" onclick="confirmDeleteSelected()" title="Delete selected jobs and queue items">
                    <em class="icon ni ni-trash me-1"></em> Delete Selected
                </button>
                <button type="button" class="btn btn-xs btn-outline-secondary" onclick="clearJobSelection()">
                    Clear Selection
                </button>
            </div>
        </div>

        {{-- Navigation Tabs: Pending / Processing / Completed / All --}}
        <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">
            <ul class="nav nav-tabs nav-tabs-mb-icon nav-tabs-card">
                <li class="nav-item">
                    <a class="nav-link {{ ($tab ?? 'pending') === 'pending' ? 'active' : '' }}" href="{{ route('content-gen.batch-jobs', ['tab' => 'pending', 'per_page' => $jobs->perPage()]) }}">
                        <em class="icon ni ni-clock me-1"></em>
                        <span>Pending</span>
                        <span class="badge rounded-pill bg-warning text-dark ms-1">{{ $onlyPendingCount ?? 0 }}</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ ($tab ?? '') === 'processing' ? 'active' : '' }}" href="{{ route('content-gen.batch-jobs', ['tab' => 'processing', 'per_page' => $jobs->perPage()]) }}">
                        <em class="icon ni ni-loader me-1"></em>
                        <span>Processing</span>
                        <span class="badge rounded-pill bg-info ms-1">{{ $processingCount ?? 0 }}</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ ($tab ?? '') === 'completed' ? 'active' : '' }}" href="{{ route('content-gen.batch-jobs', ['tab' => 'completed', 'per_page' => $jobs->perPage()]) }}">
                        <em class="icon ni ni-check-circle me-1"></em>
                        <span>Completed</span>
                        <span class="badge rounded-pill bg-success ms-1">{{ $completedCount ?? 0 }}</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ ($tab ?? '') === 'all' ? 'active' : '' }}" href="{{ route('content-gen.batch-jobs', ['tab' => 'all', 'per_page' => $jobs->perPage()]) }}">
                        <em class="icon ni ni-list me-1"></em>
                        <span>All Batches</span>
                        <span class="badge rounded-pill bg-light text-muted ms-1">{{ $totalCount ?? 0 }}</span>
                    </a>
                </li>
            </ul>
            <form method="GET" action="{{ route('content-gen.batch-jobs') }}" class="d-flex align-items-center gap-2 ms-auto">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label for="batch-jobs-per-page" class="form-label mb-0">Show</label>
                <select id="batch-jobs-per-page" name="per_page" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                    @foreach($pageSizes as $size)
                        <option value="{{ $size }}" @selected($jobs->perPage() === $size)>{{ $size }} entries</option>
                    @endforeach
                </select>
            </form>
        </div>

        {{-- Batch Jobs Table --}}
        <div class="card card-bordered card-stretch">
            <div class="card-inner p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th width="35" class="text-center">
                                    <input type="checkbox" id="selectAllJobsCheck" class="form-check-input" title="Select all on this page" onchange="toggleSelectAllJobs(this)">
                                </th>
                                <th>#</th>
                                <th>Provider</th>
                                <th>Batch ID</th>
                                <th>Fields</th>
                                <th>Status</th>
                                <th>Items</th>
                                <th>Submitted</th>
                                <th>Completed</th>
                                <th class="text-end" style="min-width: 280px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($jobs as $job)
                                <tr>
                                    <td class="text-center">
                                        <input type="checkbox" class="form-check-input job-check" value="{{ $job->id }}" onchange="onJobSelectionChange()">
                                    </td>
                                    <td class="text-muted small">{{ $job->id }}</td>
                                    <td>
                                        @if($job->provider === 'manual')
                                            <span class="badge bg-primary">Manual (ChatGPT)</span>
                                        @elseif($job->provider === 'openai')
                                            <span class="badge bg-success">OpenAI API</span>
                                        @else
                                            <span class="badge bg-warning text-dark">Anthropic API</span>
                                        @endif
                                    </td>
                                    <td><code class="small">{{ $job->batch_id ?? '-' }}</code></td>
                                    <td>
                                        @if(str_starts_with($job->prompt_type ?? '', 'feature:'))
                                            <span class="badge badge-dim bg-primary me-1"><em class="icon ni ni-spark me-1"></em>Feature</span>
                                            @php
                                                $fFields = explode(',', str_replace('feature:', '', $job->prompt_type));
                                            @endphp
                                            @foreach($fFields as $f)
                                                <span class="badge badge-dim bg-secondary mb-1" style="font-size: 11px;">
                                                    {{ \App\Http\Controllers\Admin\ContentGenerationController::$featureFieldLabels[trim($f)] ?? trim($f) }}
                                                </span>
                                            @endforeach
                                        @elseif($job->prompt_type)
                                            <span class="badge badge-dim bg-info me-1"><em class="icon ni ni-building me-1"></em>Business</span>
                                            @foreach(explode(',', $job->prompt_type ?? '') as $f)
                                                <span class="badge badge-dim bg-secondary mb-1" style="font-size: 11px;">
                                                    {{ \App\Models\AiContentQueue::$fieldLabels[trim($f)] ?? trim($f) }}
                                                </span>
                                            @endforeach
                                        @else
                                            <span class="text-soft small">All</span>
                                        @endif
                                    </td>
                                    <td>
                                        @php
                                            $badgeClass = match($job->status) {
                                                'completed'  => 'bg-success',
                                                'processing' => 'bg-info',
                                                'failed'     => 'bg-danger',
                                                default      => 'bg-secondary',
                                            };
                                        @endphp
                                        <span class="badge {{ $badgeClass }}">{{ ucfirst($job->status) }}</span>
                                    </td>
                                    <td>
                                        <span class="text-success fw-bold">{{ $job->completed_items }}</span>
                                        / {{ $job->total_items }}
                                        @if($job->failed_items > 0)
                                            <span class="text-danger ms-1">({{ $job->failed_items }} failed)</span>
                                        @endif
                                    </td>
                                    <td class="text-soft small">{{ $job->submitted_at ? $job->submitted_at->diffForHumans() : '-' }}</td>
                                    <td class="text-soft small">{{ $job->completed_at ? $job->completed_at->diffForHumans() : '-' }}</td>
                                    <td class="text-end text-nowrap">
                                        {{-- Download JSON file [ID].json --}}
                                        @php
                                            $cleanId = $job->batch_id ? preg_replace('/^BATCH-(?:FEAT-)?MANUAL-/i', '', $job->batch_id) : $job->id;
                                        @endphp
                                        <a href="{{ route('content-gen.batch-jobs.download', $job->id) }}" class="btn btn-xs btn-outline-primary me-1" title="Download {{ $cleanId }}.json">
                                            <em class="icon ni ni-download me-1"></em> Download
                                        </a>

                                        {{-- Copy JSON for ChatGPT --}}
                                        <button type="button" class="btn btn-xs btn-info me-1" onclick="copyBatchJson({{ $job->id }}, this)" title="Copy batch JSON for ChatGPT to clipboard">
                                            <em class="icon ni ni-copy me-1"></em> Copy JSON
                                        </button>

                                        {{-- View Items --}}
                                        <a href="{{ route('content-gen.batch-job-items', $job->id) }}" class="btn btn-xs btn-secondary me-1" title="View individual queue items">
                                            <em class="icon ni ni-list-check me-1"></em> Items ({{ $job->queue_items_count }})
                                        </a>

                                        {{-- Delete Batch Job --}}
                                        <button type="button" class="btn btn-xs btn-danger" onclick="confirmDeleteBatch({{ $job->id }}, '{{ $job->batch_id }}')" title="Delete this batch job">
                                            <em class="icon ni ni-trash me-1"></em> Delete
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="10" class="text-center text-muted py-5">No batch jobs yet. Go to <a href="{{ route('content-gen.businesses') }}">Businesses</a> to create one.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($jobs->hasPages())
                <div class="card-inner">{{ $jobs->links() }}</div>
            @endif
        </div>
    </div>
</div>

{{-- Hidden Delete Batch Form --}}
<form id="deleteBatchForm" action="" method="POST" style="display: none;">
    @csrf
    @method('DELETE')
</form>

{{-- Hidden Bulk Delete Batch Form --}}
<form id="bulkDeleteForm" action="{{ route('content-gen.batch-jobs.bulk-delete') }}" method="POST" style="display: none;">
    @csrf
    <input type="hidden" name="ids" id="bulkDeleteIds" value="">
</form>

{{-- Direct Multi-File Download Progress Modal --}}
<div class="modal fade" id="directDownloadModal" tabindex="-1" role="dialog" data-bs-backdrop="static" data-backdrop="static" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header border-bottom">
                <h5 class="modal-title">
                    <em class="icon ni ni-download-cloud text-primary me-2"></em>Downloading Batch Job Files
                </h5>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="fw-bold small text-dark" id="directDownloadStatus">
                        <span class="spinner-border spinner-border-sm me-1 text-primary"></span> Preparing files...
                    </span>
                    <span class="badge bg-primary" id="directDownloadPercent">0%</span>
                </div>
                <div class="progress mb-3" style="height: 14px; border-radius: 6px;">
                    <div id="directDownloadBar" class="progress-bar progress-bar-striped progress-bar-animated bg-success" role="progressbar" style="width: 0%;"></div>
                </div>
                <div class="small text-muted d-flex justify-content-between">
                    <span id="directDownloadCurrentFile">Initializing...</span>
                    <span id="directDownloadStats" class="fw-semibold">0 / 0</span>
                </div>
                <div class="alert alert-light border mt-3 py-2 px-3 small text-muted">
                    <em class="icon ni ni-info me-1 text-info"></em>
                    Files are saved directly to your browser's default Downloads folder as <code>[ID].json</code>.
                </div>
            </div>
            <div class="modal-footer border-top bg-light">
                <button type="button" class="btn btn-sm btn-secondary" id="btnCancelDirectDownload" onclick="cancelDirectDownload()">Cancel</button>
                <button type="button" class="btn btn-sm btn-success d-none" id="btnCloseDirectDownload" onclick="closeDirectDownloadModal()">Done</button>
            </div>
        </div>
    </div>
</div>

{{-- Upload Batch Result Modal --}}
<div class="modal fade" id="uploadResultModal" tabindex="-1" role="dialog" aria-labelledby="uploadResultModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header border-bottom">
                <h5 class="modal-title" id="uploadResultModalLabel">
                    <em class="icon ni ni-upload-cloud text-success me-2"></em>Upload / Paste Batch Result JSON
                </h5>
                <a href="javascript:void(0)" class="close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close" onclick="closeUploadModal()">
                    <em class="icon ni ni-cross"></em>
                </a>
            </div>
            <form id="uploadResultForm" action="{{ route('content-gen.batch-jobs.upload-global-result') }}" method="POST" enctype="multipart/form-data" novalidate>
                @csrf
                <div class="modal-body p-4">
                    <div class="alert alert-info py-2 px-3 mb-3 small d-flex align-items-center">
                        <em class="icon ni ni-info-fill fs-5 me-2 text-info"></em>
                        <div>
                            <strong>Automatic Batch Detection:</strong> Paste your completed JSON result from ChatGPT below. Localio automatically detects the <code>batch_id</code> (or matches the businesses) and applies the generated content directly.
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-bold small mb-0">
                                <em class="icon ni ni-files me-1 text-primary"></em> Upload JSON File(s) or .ZIP Archive
                            </label>
                            <span class="badge bg-outline-info" style="font-size: 11px;">
                                Supports hundreds of .json files or .zip archive
                            </span>
                        </div>
                        <input type="file" name="result_files[]" id="resultFilesInput" class="form-control form-control-sm" accept=".json,.zip,application/json,application/zip" multiple>
                        
                        <div id="fileSelectionInfo" class="mt-2 p-2 bg-light rounded border d-none">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="fw-bold small text-dark">
                                    <em class="icon ni ni-check-circle-fill text-success me-1"></em> <span id="fileCountBadge">0</span> file(s) selected
                                </span>
                                <div>
                                    <span class="badge bg-white border text-muted me-1" id="fileSizeBadge">0 KB</span>
                                    <button type="button" class="btn btn-xs btn-outline-danger py-0 px-1" id="btnClearFiles">Clear</button>
                                </div>
                            </div>
                            <div id="fileNamesList" class="custom-scrollbar text-muted" style="max-height: 85px; overflow-y: auto; font-size: 11px; line-height: 1.4;">
                            </div>
                            <div id="uploadPacingControls" class="row g-2 align-items-center mt-2 pt-2 border-top d-none">
                                <div class="col-sm-6">
                                    <label for="uploadFilesPerRequest" class="form-label small text-muted mb-0">Files per request (conservative)</label>
                                    <select id="uploadFilesPerRequest" class="form-select form-select-sm">
                                        <option value="1">1 file / request</option>
                                        <option value="2" selected>2 files / request (Recommended)</option>
                                    </select>
                                </div>
                                <div class="col-sm-6">
                                    <label for="uploadRequestDelayMs" class="form-label small text-muted mb-0">Delay between requests (ms)</label>
                                    <input type="number" id="uploadRequestDelayMs" class="form-control form-control-sm" value="500" min="200" max="10000" step="50">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="uploadProgressContainer" class="mb-3 p-3 bg-lighter rounded border d-none">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="fw-bold small text-primary" id="uploadProgressStatus">
                                <span class="spinner-border spinner-border-sm me-1" role="status"></span> Uploading & processing batch files...
                            </span>
                            <span class="badge bg-primary" id="uploadProgressPercent">0%</span>
                        </div>
                        <div class="progress mb-2" style="height: 14px; border-radius: 6px;">
                            <div id="uploadProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-success" role="progressbar" style="width: 0%;"></div>
                        </div>
                        <div class="small text-muted d-flex justify-content-between mb-2" id="uploadProgressDetail">
                            <span id="uploadProgressText">Processing...</span>
                            <span id="uploadProgressStats"></span>
                        </div>
                        <div id="uploadCountersRow" class="d-flex flex-wrap gap-2 small">
                            <span class="badge bg-white text-dark border">Total: <span id="uploadCountTotal">0</span></span>
                            <span class="badge bg-success text-white">Succeeded: <span id="uploadCountSuccess">0</span></span>
                            <span class="badge bg-danger text-white">Failed: <span id="uploadCountFailed">0</span></span>
                            <span class="badge bg-secondary text-white">Remaining: <span id="uploadCountRemaining">0</span></span>
                        </div>
                        <div id="uploadFailedSummary" class="mt-2 p-2 bg-white border border-danger rounded small text-danger d-none" style="max-height: 90px; overflow-y: auto; font-size: 11px;"></div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label fw-bold small mb-0">Or Paste JSON Text</label>
                        <button type="button" class="btn btn-xs btn-light text-dark" onclick="insertSampleResult()">
                            <em class="icon ni ni-copy me-1"></em> Insert Sample Result
                        </button>
                    </div>
                    <textarea name="result_text" id="resultTextInput" class="form-control font-monospace text-dark" rows="12" style="font-size: 12px; line-height: 1.4; background: #f8fafc;" placeholder="Paste the output JSON from ChatGPT here..."></textarea>

                    <div class="mt-3 p-2 bg-light rounded border d-flex justify-content-between align-items-center small text-muted">
                        <span><em class="icon ni ni-info me-1 text-primary"></em> Supports either direct array <code>[...]</code> or wrapped <code>{"businesses": [...]}</code>. Markdown backticks (```json) are automatically stripped.</span>
                        <a href="javascript:void(0)" onclick="openExampleModal()" class="text-primary fw-bold text-nowrap ms-2">View Format Example</a>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light">
                    <button type="button" class="btn btn-sm btn-light" id="btnCloseUploadModal" data-dismiss="modal" data-bs-dismiss="modal" onclick="closeUploadModal()">Close</button>
                    <button type="button" class="btn btn-sm btn-outline-danger d-none" id="btnCancelActiveUpload">
                        <em class="icon ni ni-stop-circle me-1"></em> Stop Upload
                    </button>
                    <button type="button" class="btn btn-sm btn-warning d-none" id="btnRetryFailedFiles">
                        <em class="icon ni ni-reload me-1"></em> Retry Failed Files (<span id="retryFailedCountLabel">0</span>)
                    </button>
                    <button type="submit" id="btnSubmitUpload" class="btn btn-sm btn-success">
                        <em class="icon ni ni-check me-1"></em> Process & Apply Result
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Example Format Modal --}}
<div class="modal fade" id="exampleFormatModal" tabindex="-1" role="dialog" aria-labelledby="exampleFormatModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header border-bottom">
                <h5 class="modal-title" id="exampleFormatModalLabel">
                    <em class="icon ni ni-file-code text-primary me-2"></em>Expected Output JSON Schema & Example
                </h5>
                <a href="javascript:void(0)" class="close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close" onclick="closeExampleModal()">
                    <em class="icon ni ni-cross"></em>
                </a>
            </div>
            <div class="modal-body p-4">
                <ul class="nav nav-tabs nav-tabs-mb-icon mb-3" id="formatExampleTabs">
                    <li class="nav-item">
                        <a class="nav-link active" href="javascript:void(0)" onclick="switchExampleTab('business')">
                            <em class="icon ni ni-building me-1"></em> Businesses Output Format
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="javascript:void(0)" onclick="switchExampleTab('feature')">
                            <em class="icon ni ni-spark me-1"></em> Features Output Format
                        </a>
                    </li>
                </ul>

                {{-- Business Format Panel --}}
                <div id="businessFormatPanel">
                    <div class="alert alert-primary py-2 px-3 mb-3 small">
                        <div class="fw-bold mb-1"><em class="icon ni ni-layers me-1"></em> Categories & Subcategories Format:</div>
                        <div>Specify the primary category or subcategory, plus any secondary category and subcategory IDs:</div>
                        <ul class="mb-0 ps-3 mt-1">
                            <li><strong>Case 1: Primary category is a Category:</strong><br>
                                <code>"categories": { "primary_category_id": 11, "primary_subcategory_id": null, "category_ids": [11, 30], "subcategory_ids": [19, 20, 23, 32, 33, 50] }</code>
                            </li>
                            <li class="mt-2"><strong>Case 2: Primary category is a Subcategory:</strong><br>
                                <code>"categories": { "primary_category_id": null, "primary_subcategory_id": 23, "category_ids": [], "subcategory_ids": [23, 20] }</code>
                            </li>
                        </ul>
                    </div>
                    <div class="alert alert-info py-2 px-3 mb-3 small">
                        <div class="fw-bold mb-1"><em class="icon ni ni-info-fill me-1"></em> Availability in Active Countries:</div>
                        <ul class="mb-0 ps-3">
                            <li><strong>Available globally in all countries:</strong> <code>"active_countries": {"active_all_countries": true}</code></li>
                            <li><strong>Restricted to specific countries only (by Country ID):</strong> <code>"active_countries": {"active_all_countries": false, "country_ids": [1, 2, 3, 4, 5]}</code> <span class="text-muted">(Use "Country IDs" button above to view all country IDs)</span></li>
                        </ul>
                    </div>
                    <div class="alert alert-warning py-2 px-3 mb-3 small">
                        <div class="fw-bold mb-1"><em class="icon ni ni-alert-circle me-1"></em> Pros, Cons & Features Strict Selection (By ID):</div>
                        <ul class="mb-0 ps-3">
                            <li><strong>Pros & Cons:</strong> Select strictly from the available category pro/con IDs: <code>"pros_cons": {"pro_ids": [20, 22, 24], "con_ids": [21, 23]}</code> (or <code>"pros": [20, 22]</code>, <code>"cons": [21]</code>). Arbitrary free-form pros and cons cannot be added.</li>
                            <li><strong>Features:</strong> Assign by existing category feature IDs: <code>"features": [1007, 1008, 1012]</code> (or <code>"feature_ids": [1007, 1008]</code>).</li>
                        </ul>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <p class="text-muted small mb-0">
                            Ask ChatGPT to output a JSON array of businesses matching this exact structure:
                        </p>
                        <button type="button" class="btn btn-xs btn-primary" onclick="copyExampleJson()">
                            <em class="icon ni ni-copy me-1"></em> Copy Example JSON
                        </button>
                    </div>
                    <pre class="bg-dark text-light p-3 rounded" style="max-height: 440px; overflow-y: auto; font-size: 12px; line-height: 1.5;"><code id="exampleJsonCode">{{ $batchResultExample ?? '' }}</code></pre>
                </div>

                {{-- Feature Format Panel --}}
                <div id="featureFormatPanel" style="display:none;">
                    <div class="alert alert-primary py-2 px-3 mb-3 small">
                        <div class="fw-bold mb-1"><em class="icon ni ni-spark me-1"></em> Category Feature Content Schema:</div>
                        <span class="text-muted">Supports either nested <code>"header": {"page_title": "...", "description": "..."}</code> or flat <code>{"page_title": "...", "description": "..."}</code>.</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <p class="text-muted small mb-0">
                            Ask ChatGPT to output a JSON array of features matching this exact structure:
                        </p>
                        <button type="button" class="btn btn-xs btn-primary" onclick="copyExampleJson()">
                            <em class="icon ni ni-copy me-1"></em> Copy Example JSON
                        </button>
                    </div>
                    <pre class="bg-dark text-light p-3 rounded" style="max-height: 440px; overflow-y: auto; font-size: 12px; line-height: 1.5;"><code id="featureExampleJsonCode">{{ $featureBatchResultExample ?? '' }}</code></pre>
                </div>
            </div>
            <div class="modal-footer border-top bg-light">
                <button type="button" class="btn btn-sm btn-light" data-dismiss="modal" data-bs-dismiss="modal" onclick="closeExampleModal()">Close</button>
                <button type="button" class="btn btn-sm btn-primary" onclick="copyExampleJson()">
                    <em class="icon ni ni-copy me-1"></em> Copy JSON
                </button>
            </div>
        </div>
    </div>
</div>

<script>
const sampleResultJson = `{!! addslashes($batchResultExample ?? '') !!}`;
const sampleFeatureResultJson = `{!! addslashes($featureBatchResultExample ?? '') !!}`;
let currentModalIsFeature = false;

function resetUploadModalState(label = 'Auto-detect from files') {
    if (window.LocalioBatchUploader && window.LocalioBatchUploader.state && window.LocalioBatchUploader.state.isUploading) {
        window.LocalioBatchUploader.cancelActiveUpload();
    }
    if (window.LocalioBatchUploader && window.LocalioBatchUploader.resetState) {
        window.LocalioBatchUploader.resetState();
    }
    const labelEl = document.getElementById('uploadModalBatchId');
    if (labelEl) labelEl.textContent = label;
    const textInput = document.getElementById('resultTextInput');
    if (textInput) textInput.value = '';
    const fileInput = document.getElementById('resultFilesInput');
    if (fileInput) fileInput.value = '';
    const fileInfo = document.getElementById('fileSelectionInfo');
    if (fileInfo) fileInfo.classList.add('d-none');
    const pacingControls = document.getElementById('uploadPacingControls');
    if (pacingControls) pacingControls.classList.add('d-none');
    const fileNamesList = document.getElementById('fileNamesList');
    if (fileNamesList) fileNamesList.innerHTML = '';
    const progressContainer = document.getElementById('uploadProgressContainer');
    if (progressContainer) progressContainer.classList.add('d-none');
    const progressBar = document.getElementById('uploadProgressBar');
    if (progressBar) {
        progressBar.style.width = '0%';
        progressBar.className = 'progress-bar progress-bar-striped progress-bar-animated bg-success';
    }
    const progressPercent = document.getElementById('uploadProgressPercent');
    if (progressPercent) progressPercent.textContent = '0%';
    const progressText = document.getElementById('uploadProgressText');
    if (progressText) progressText.textContent = 'Processing...';
    const progressStats = document.getElementById('uploadProgressStats');
    if (progressStats) progressStats.textContent = '';
    const failedSummary = document.getElementById('uploadFailedSummary');
    if (failedSummary) {
        failedSummary.classList.add('d-none');
        failedSummary.innerHTML = '';
    }
    ['uploadCountTotal', 'uploadCountSuccess', 'uploadCountFailed', 'uploadCountRemaining'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.textContent = '0';
    });
    const btnCancel = document.getElementById('btnCancelActiveUpload');
    if (btnCancel) {
        btnCancel.classList.add('d-none');
        btnCancel.disabled = false;
    }
    const btnRetry = document.getElementById('btnRetryFailedFiles');
    if (btnRetry) btnRetry.classList.add('d-none');
    const btnSubmit = document.getElementById('btnSubmitUpload');
    if (btnSubmit) {
        btnSubmit.disabled = false;
        btnSubmit.innerHTML = '<em class="icon ni ni-check me-1"></em> Process & Apply Result';
    }
}

function openGlobalUploadModal() {
    currentModalIsFeature = false;
    resetUploadModalState('Auto-detect from files');
    const form = document.getElementById('uploadResultForm');
    form.action = "{{ route('content-gen.batch-jobs.upload-global-result') }}";
    if (window.jQuery && typeof $('#uploadResultModal').modal === 'function') {
        $('#uploadResultModal').modal('show');
    } else if (window.bootstrap && bootstrap.Modal) {
        new bootstrap.Modal(document.getElementById('uploadResultModal')).show();
    } else {
        const el = document.getElementById('uploadResultModal');
        el.classList.add('show');
        el.style.display = 'block';
    }
}

function confirmDeleteBatch(jobId, batchId) {
    const label = batchId ? `batch "${batchId}"` : `batch #${jobId}`;
    if (confirm(`Are you sure you want to delete ${label}? All queue items for this batch job will be permanently removed.`)) {
        const form = document.getElementById('deleteBatchForm');
        form.action = `/admin-dashboard/content-generation/batch-jobs/${jobId}`;
        form.submit();
    }
}
let currentExampleTab = 'business';

function openUploadModal(jobId, batchId, isFeature = false) {
    currentModalIsFeature = isFeature;
    const label = (batchId || ('#' + jobId)) + (isFeature ? ' (Features)' : ' (Businesses)');
    resetUploadModalState(label);
    const form = document.getElementById('uploadResultForm');
    form.action = `/admin-dashboard/content-generation/batch-jobs/${jobId}/upload-result`;
    if (window.jQuery && typeof $('#uploadResultModal').modal === 'function') {
        $('#uploadResultModal').modal('show');
    } else if (window.bootstrap && bootstrap.Modal) {
        new bootstrap.Modal(document.getElementById('uploadResultModal')).show();
    } else {
        const el = document.getElementById('uploadResultModal');
        el.classList.add('show');
        el.style.display = 'block';
    }
}

// Configurable upload pacing, backoff & retry module (exposed on window.LocalioBatchUploader)
const LocalioBatchUploader = (function() {
    const DEFAULT_CONFIG = {
        filesPerRequest: 2,
        requestDelayMs: 500,
        maxRetries: 3,
        baseBackoffMs: 1500,
        maxBackoffMs: 30000,
        maxRetryAfterMs: 120000,
        jitterMs: 250,
        zipChunkSizeBytes: 1024 * 1024,
        pollIntervalMs: 15000,
        retryableStatuses: [429, 502, 503, 504],
    };

    const state = {
        isUploading: false,
        cancelRequested: false,
        failedEntries: [],
        lastCompletedKey: null,
        sessionToken: 0,
    };

    function resetState() {
        state.isUploading = false;
        state.cancelRequested = false;
        state.failedEntries = [];
        state.lastCompletedKey = null;
        state.sessionToken++;
    }

    function cancelActiveUpload() {
        if (state.isUploading) {
            state.cancelRequested = true;
        }
    }

    function sleepMs(ms, sleepFn) {
        if (ms <= 0) return Promise.resolve();
        if (typeof sleepFn === 'function') return sleepFn(ms);
        return new Promise(resolve => setTimeout(resolve, ms));
    }

    function parseRetryAfterMs(headerVal, nowMs) {
        if (headerVal === null || headerVal === undefined) return null;
        const trimmed = String(headerVal).trim();
        if (!trimmed) return null;
        if (/^\d+(\.\d+)?$/.test(trimmed)) {
            return Math.max(0, Math.ceil(parseFloat(trimmed) * 1000));
        }
        const parsedDate = Date.parse(trimmed);
        if (!Number.isNaN(parsedDate)) {
            const refNow = typeof nowMs === 'number' ? nowMs : Date.now();
            return Math.max(0, parsedDate - refNow);
        }
        return null;
    }

    function isRetryableHttpStatus(status, cfg) {
        const list = (cfg && cfg.retryableStatuses) || DEFAULT_CONFIG.retryableStatuses;
        return status === 0 || list.includes(Number(status));
    }

    function computeBackoffMs(retryAttemptIndex, retryAfterHeader, cfg, nowMs) {
        const merged = Object.assign({}, DEFAULT_CONFIG, cfg || {});
        const expDelay = Math.min(
            merged.maxBackoffMs,
            merged.baseBackoffMs * Math.pow(2, Math.max(0, retryAttemptIndex))
        );
        const jitter = merged.jitterMs > 0 ? Math.round(Math.random() * merged.jitterMs) : 0;
        const calculated = expDelay + jitter;
        const retryAfterMs = parseRetryAfterMs(retryAfterHeader, nowMs);
        if (retryAfterMs !== null) {
            return Math.min(merged.maxRetryAfterMs, Math.max(calculated, retryAfterMs));
        }
        return calculated;
    }

    function buildSelectionSignature(files, actionUrl) {
        return String(actionUrl || '') + '::' + files.map(f => `${f.name}:${f.size}:${f.lastModified || 0}`).join('|');
    }

    function matchChunkFileOutcome(chunkFiles, httpOk, httpStatus, payloadJson) {
        const errorsList = payloadJson && Array.isArray(payloadJson.errors) ? payloadJson.errors : [];
        const failedMap = new Map();

        errorsList.forEach(errMsg => {
            const msgStr = String(errMsg || 'Processing error');
            const matchedFile = chunkFiles.find(f => msgStr.startsWith(f.name + ':') || msgStr.startsWith(f.name + ' '));
            if (matchedFile && !failedMap.has(matchedFile.name)) {
                failedMap.set(matchedFile.name, msgStr);
            }
        });

        const fallbackError = errorsList[0]
            || (payloadJson && payloadJson.message ? String(payloadJson.message) : `HTTP error ${httpStatus}`);

        const succeeded = [];
        const failed = [];

        if (!httpOk || !payloadJson || !payloadJson.success) {
            chunkFiles.forEach(file => {
                failed.push({
                    file,
                    error: failedMap.get(file.name) || fallbackError,
                });
            });
            return { succeeded, failed };
        }

        chunkFiles.forEach(file => {
            if (failedMap.has(file.name)) {
                failed.push({ file, error: failedMap.get(file.name) });
            } else {
                succeeded.push(file);
            }
        });

        return { succeeded, failed };
    }

    async function fetchWithRetry(url, options, runtimeCfg) {
        const cfg = Object.assign({}, DEFAULT_CONFIG, runtimeCfg || {});
        const fetchImpl = cfg.fetchFn || (typeof fetch === 'function' ? fetch.bind(globalThis) : null);
        if (!fetchImpl) throw new Error('Fetch implementation unavailable.');

        let attempt = 0;
        while (true) {
            if (typeof cfg.shouldCancel === 'function' && cfg.shouldCancel()) {
                return { cancelled: true };
            }

            let response;
            let parsedJson = null;
            let networkErr = null;

            try {
                response = await fetchImpl(url, options);
                if (typeof response.json === 'function') {
                    parsedJson = await response.json().catch(() => null);
                }
            } catch (err) {
                networkErr = err;
            }

            const status = response ? Number(response.status) : 0;
            const retryable = Boolean(networkErr) || isRetryableHttpStatus(status, cfg);

            if (!retryable) {
                return {
                    cancelled: false,
                    ok: Boolean(response && response.ok),
                    status,
                    json: parsedJson,
                    attempts: attempt + 1,
                };
            }

            if (attempt >= cfg.maxRetries) {
                const retryMsg = networkErr
                    ? networkErr.message
                    : (parsedJson && parsedJson.message) || `Server returned HTTP ${status} after ${attempt + 1} attempt(s)`;
                return {
                    cancelled: false,
                    ok: false,
                    status,
                    json: parsedJson,
                    errorMessage: retryMsg,
                    attempts: attempt + 1,
                    exhaustedRetries: true,
                };
            }

            const retryHeader = response && response.headers && typeof response.headers.get === 'function'
                ? response.headers.get('Retry-After')
                : null;
            const waitMs = computeBackoffMs(attempt, retryHeader, cfg);

            if (typeof cfg.onRetryWait === 'function') {
                cfg.onRetryWait({ attempt: attempt + 1, maxRetries: cfg.maxRetries, status, waitMs });
            }

            await sleepMs(waitMs, cfg.sleepFn);
            if (typeof cfg.shouldCancel === 'function' && cfg.shouldCancel()) {
                return { cancelled: true };
            }
            attempt++;
        }
    }

    async function runSequentialJsonUpload({
        files,
        actionUrl,
        csrfToken,
        config,
        fetchFn,
        sleepFn,
        onProgress,
        onRetryWait,
        sessionState,
    }) {
        const localState = sessionState || state;
        if (localState.isUploading) {
            return { blockedDuplicate: true, reason: 'An upload is already in progress.' };
        }

        const cfg = Object.assign({}, DEFAULT_CONFIG, config || {});
        const filesPerReq = Math.max(1, Math.min(5, parseInt(cfg.filesPerRequest, 10) || DEFAULT_CONFIG.filesPerRequest));
        const delayMs = Math.max(0, parseInt(cfg.requestDelayMs, 10) || 0);
        const total = files.length;

        localState.isUploading = true;
        localState.cancelRequested = false;
        localState.failedEntries = [];
        const myToken = ++localState.sessionToken;

        let succeeded = 0;
        let failed = 0;
        let duplicateSkipped = 0;
        let appliedItems = 0;
        let appliedFields = 0;
        let completedBatches = 0;
        const totalBatches = Math.ceil(total / filesPerReq);

        try {
            for (let i = 0; i < total; i += filesPerReq) {
                if (localState.cancelRequested || localState.sessionToken !== myToken) {
                    break;
                }

                const slice = files.slice(i, i + filesPerReq);
                const formData = new FormData();
                if (csrfToken) formData.append('_token', csrfToken);
                slice.forEach(f => formData.append('result_files[]', f));

                const batchNum = Math.floor(i / filesPerReq) + 1;
                if (typeof onProgress === 'function') {
                    onProgress({
                        phase: 'sending',
                        batchNum,
                        totalBatches,
                        sliceSize: slice.length,
                        total,
                        succeeded,
                        failed,
                        remaining: Math.max(0, total - succeeded - failed),
                    });
                }

                const reqRes = await fetchWithRetry(
                    actionUrl,
                    {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: formData,
                    },
                    Object.assign({}, cfg, {
                        fetchFn,
                        sleepFn,
                        shouldCancel: () => localState.cancelRequested || localState.sessionToken !== myToken,
                        onRetryWait: (info) => {
                            if (typeof onRetryWait === 'function') {
                                onRetryWait(Object.assign({ batchNum, totalBatches }, info));
                            }
                        },
                    })
                );

                if (reqRes.cancelled) {
                    break;
                }

                completedBatches++;
                const outcome = matchChunkFileOutcome(slice, reqRes.ok, reqRes.status, reqRes.json);
                succeeded += outcome.succeeded.length;
                failed += outcome.failed.length;
                if (outcome.failed.length > 0) {
                    localState.failedEntries.push(...outcome.failed);
                }

                if (reqRes.json && reqRes.ok && reqRes.json.success) {
                    duplicateSkipped += Number(reqRes.json.skipped_duplicates || 0);
                    appliedItems += Number(reqRes.json.total_applied_items || 0);
                    appliedFields += Number(reqRes.json.total_applied_fields || 0);
                }

                if (typeof onProgress === 'function') {
                    onProgress({
                        phase: 'chunk_done',
                        batchNum,
                        totalBatches,
                        total,
                        succeeded,
                        failed,
                        remaining: Math.max(0, total - succeeded - failed),
                        failedEntries: localState.failedEntries.slice(),
                    });
                }

                const hasMore = (i + filesPerReq) < total;
                if (hasMore && !localState.cancelRequested && localState.sessionToken === myToken && delayMs > 0) {
                    await sleepMs(delayMs, sleepFn);
                }
            }

            const cancelled = Boolean(localState.cancelRequested);
            const remaining = Math.max(0, total - succeeded - failed);
            if (!cancelled && failed === 0 && succeeded === total) {
                localState.lastCompletedKey = buildSelectionSignature(files, actionUrl);
            }

            return {
                blockedDuplicate: false,
                cancelled,
                total,
                succeeded,
                failed,
                remaining,
                duplicateSkipped,
                appliedItems,
                appliedFields,
                completedBatches,
                totalBatches,
                failedEntries: localState.failedEntries.slice(),
            };
        } finally {
            if (localState.sessionToken === myToken) {
                localState.isUploading = false;
            }
        }
    }

    return {
        DEFAULT_CONFIG,
        state,
        resetState,
        cancelActiveUpload,
        parseRetryAfterMs,
        isRetryableHttpStatus,
        computeBackoffMs,
        buildSelectionSignature,
        matchChunkFileOutcome,
        fetchWithRetry,
        runSequentialJsonUpload,
    };
})();

if (typeof window !== 'undefined') {
    window.LocalioBatchUploader = LocalioBatchUploader;
}

// Multi-file upload handlers and batch processor
document.addEventListener("DOMContentLoaded", function() {
    const fileInput = document.getElementById("resultFilesInput");
    const fileInfo = document.getElementById("fileSelectionInfo");
    const pacingControls = document.getElementById("uploadPacingControls");
    const filesPerReqSelect = document.getElementById("uploadFilesPerRequest");
    const reqDelayInput = document.getElementById("uploadRequestDelayMs");
    const fileCountBadge = document.getElementById("fileCountBadge");
    const fileSizeBadge = document.getElementById("fileSizeBadge");
    const fileNamesList = document.getElementById("fileNamesList");
    const btnClearFiles = document.getElementById("btnClearFiles");
    const form = document.getElementById("uploadResultForm");
    const textInput = document.getElementById("resultTextInput");
    const btnSubmit = document.getElementById("btnSubmitUpload");
    const btnCancelUpload = document.getElementById("btnCancelActiveUpload");
    const btnRetryFailed = document.getElementById("btnRetryFailedFiles");
    const retryFailedCountLabel = document.getElementById("retryFailedCountLabel");

    function updateProgressCounters(total, succeeded, failed, remaining, failedEntries) {
        const elTotal = document.getElementById("uploadCountTotal");
        const elSuccess = document.getElementById("uploadCountSuccess");
        const elFailed = document.getElementById("uploadCountFailed");
        const elRemain = document.getElementById("uploadCountRemaining");
        const failedSummary = document.getElementById("uploadFailedSummary");
        if (elTotal) elTotal.textContent = String(total);
        if (elSuccess) elSuccess.textContent = String(succeeded);
        if (elFailed) elFailed.textContent = String(failed);
        if (elRemain) elRemain.textContent = String(remaining);
        if (failedSummary) {
            if (failedEntries && failedEntries.length > 0) {
                const lines = failedEntries.slice(0, 15).map(entry => {
                    const name = entry.file ? entry.file.name : 'file';
                    const err = String(entry.error || 'Failed').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    return `<div>&bull; <strong>${name}</strong>: ${err}</div>`;
                });
                if (failedEntries.length > 15) {
                    lines.push(`<div>...and ${failedEntries.length - 15} more failed file(s).</div>`);
                }
                failedSummary.innerHTML = lines.join('');
                failedSummary.classList.remove("d-none");
            } else {
                failedSummary.classList.add("d-none");
                failedSummary.innerHTML = '';
            }
        }
    }

    function readUiPacingConfig() {
        const filesPerRequest = filesPerReqSelect ? Math.max(1, Math.min(2, parseInt(filesPerReqSelect.value, 10) || 2)) : 2;
        const requestDelayMs = reqDelayInput ? Math.max(200, Math.min(10000, parseInt(reqDelayInput.value, 10) || 500)) : 500;
        return { filesPerRequest, requestDelayMs };
    }

    async function executeJsonFileQueue(filesToUpload, isRetryMode = false) {
        if (!filesToUpload || filesToUpload.length === 0) return;
        const actionUrl = form.action;
        const token = form.querySelector("input[name='_token']").value;

        if (!isRetryMode) {
            const sig = LocalioBatchUploader.buildSelectionSignature(filesToUpload, actionUrl);
            if (LocalioBatchUploader.state.lastCompletedKey === sig) {
                if (!confirm("These exact files were already uploaded cleanly in this session. Upload them again?")) {
                    return;
                }
            }
        }

        const progressContainer = document.getElementById("uploadProgressContainer");
        const progressBar = document.getElementById("uploadProgressBar");
        const progressPercent = document.getElementById("uploadProgressPercent");
        const progressStatus = document.getElementById("uploadProgressStatus");
        const progressText = document.getElementById("uploadProgressText");
        const progressStats = document.getElementById("uploadProgressStats");

        progressContainer.classList.remove("d-none");
        progressBar.className = "progress-bar progress-bar-striped progress-bar-animated bg-success";
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> Uploading...`;
        if (btnRetryFailed) btnRetryFailed.classList.add("d-none");
        if (btnCancelUpload) {
            btnCancelUpload.classList.remove("d-none");
            btnCancelUpload.disabled = false;
        }

        const pacing = readUiPacingConfig();
        updateProgressCounters(filesToUpload.length, 0, 0, filesToUpload.length, []);

        const summary = await LocalioBatchUploader.runSequentialJsonUpload({
            files: filesToUpload,
            actionUrl,
            csrfToken: token,
            config: pacing,
            onProgress: (info) => {
                const handled = info.succeeded + info.failed;
                const pct = info.total > 0 ? Math.min(100, Math.round((handled / info.total) * 100)) : 0;
                progressBar.style.width = pct + "%";
                progressPercent.textContent = pct + "%";
                progressStats.textContent = `Request ${info.batchNum} / ${info.totalBatches}`;
                if (info.phase === 'sending') {
                    progressStatus.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status"></span> Sending request ${info.batchNum} of ${info.totalBatches} (${info.sliceSize} file(s))...`;
                    progressText.textContent = `Sequential upload (${pacing.filesPerRequest} file(s)/req, ${pacing.requestDelayMs}ms delay)...`;
                } else {
                    updateProgressCounters(info.total, info.succeeded, info.failed, info.remaining, info.failedEntries);
                }
            },
            onRetryWait: (retryInfo) => {
                const sec = (retryInfo.waitMs / 1000).toFixed(1);
                progressStatus.innerHTML = `<span class="spinner-border spinner-border-sm me-1 text-warning" role="status"></span> HTTP ${retryInfo.status || 'network'} received — retrying request ${retryInfo.batchNum} in ${sec}s (${retryInfo.attempt}/${retryInfo.maxRetries})...`;
            },
        });

        if (summary.blockedDuplicate) {
            return;
        }

        if (btnCancelUpload) {
            btnCancelUpload.classList.add("d-none");
            btnCancelUpload.disabled = false;
        }
        updateProgressCounters(summary.total, summary.succeeded, summary.failed, summary.remaining, summary.failedEntries);

        const donePct = summary.total > 0 ? Math.min(100, Math.round(((summary.succeeded + summary.failed) / summary.total) * 100)) : 100;
        progressBar.style.width = donePct + "%";
        progressPercent.textContent = donePct + "%";

        if (summary.cancelled) {
            progressBar.className = "progress-bar bg-warning";
            progressStatus.innerHTML = `<em class="icon ni ni-alert-circle-fill text-warning me-1"></em> Upload stopped by user between requests.`;
            progressText.textContent = `${summary.succeeded} succeeded, ${summary.failed} failed, ${summary.remaining} remaining.`;
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = `<em class="icon ni ni-check me-1"></em> Process & Apply Result`;
        } else if (summary.failed === 0) {
            progressBar.className = "progress-bar bg-success";
            progressStatus.innerHTML = `<em class="icon ni ni-check-circle-fill text-success me-1"></em> All ${summary.total} batch file(s) processed successfully!`;
            progressText.textContent = `Applied ${summary.succeeded} file(s) (${summary.appliedItems} records, ${summary.appliedFields} fields)` + (summary.duplicateSkipped > 0 ? `, ${summary.duplicateSkipped} duplicate(s) skipped.` : '.') + ' Reloading...';
            setTimeout(() => window.location.reload(), 1500);
        } else {
            progressBar.className = "progress-bar bg-warning";
            progressStatus.innerHTML = `<em class="icon ni ni-alert-fill text-warning me-1"></em> Completed with ${summary.failed} failed file(s).`;
            progressText.textContent = `${summary.succeeded} succeeded cleanly. Click "Retry Failed Files" below to retry only failed items.`;
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = `<em class="icon ni ni-check me-1"></em> Process & Apply Result`;
        }

        if (btnRetryFailed && retryFailedCountLabel) {
            if (summary.failedEntries.length > 0) {
                retryFailedCountLabel.textContent = String(summary.failedEntries.length);
                btnRetryFailed.classList.remove("d-none");
            } else {
                btnRetryFailed.classList.add("d-none");
            }
        }
    }

    if (fileInput) {
        fileInput.addEventListener("change", function() {
            LocalioBatchUploader.state.lastCompletedKey = null;
            LocalioBatchUploader.state.failedEntries = [];
            if (btnRetryFailed) btnRetryFailed.classList.add("d-none");
            const files = Array.from(this.files);
            if (files.length > 0) {
                fileCountBadge.textContent = files.length;
                const totalBytes = files.reduce((acc, f) => acc + f.size, 0);
                fileSizeBadge.textContent = totalBytes > 1048576 
                    ? (totalBytes / 1048576).toFixed(2) + " MB" 
                    : (totalBytes / 1024).toFixed(1) + " KB";

                const previewLimit = 100;
                const shown = files.slice(0, previewLimit).map((f, i) => `<div>${i + 1}. <span class="text-dark fw-semibold">${f.name}</span> (${(f.size / 1024).toFixed(1)} KB)</div>`);
                if (files.length > previewLimit) {
                    shown.push(`<div class="text-muted fst-italic">...and ${files.length - previewLimit} more file(s) selected.</div>`);
                }
                fileNamesList.innerHTML = shown.join("");
                fileInfo.classList.remove("d-none");
                if (pacingControls) {
                    const hasZip = files.some(f => f.name.toLowerCase().endsWith('.zip'));
                    pacingControls.classList.toggle("d-none", hasZip);
                }
            } else {
                fileInfo.classList.add("d-none");
                if (pacingControls) pacingControls.classList.add("d-none");
                fileNamesList.innerHTML = "";
            }
        });
    }

    if (btnClearFiles && fileInput) {
        btnClearFiles.addEventListener("click", function() {
            fileInput.value = "";
            fileInfo.classList.add("d-none");
            if (pacingControls) pacingControls.classList.add("d-none");
            fileNamesList.innerHTML = "";
            LocalioBatchUploader.state.lastCompletedKey = null;
            LocalioBatchUploader.state.failedEntries = [];
            if (btnRetryFailed) btnRetryFailed.classList.add("d-none");
        });
    }

    if (btnCancelUpload) {
        btnCancelUpload.addEventListener("click", function() {
            LocalioBatchUploader.cancelActiveUpload();
            btnCancelUpload.disabled = true;
            const progressStatus = document.getElementById("uploadProgressStatus");
            if (progressStatus) {
                progressStatus.innerHTML = `<span class="spinner-border spinner-border-sm me-1 text-warning" role="status"></span> Stopping after current request finishes...`;
            }
        });
    }

    if (btnRetryFailed) {
        btnRetryFailed.addEventListener("click", async function() {
            if (LocalioBatchUploader.state.isUploading) return;
            const failedFiles = LocalioBatchUploader.state.failedEntries.map(e => e.file).filter(Boolean);
            if (failedFiles.length === 0) return;
            await executeJsonFileQueue(failedFiles, true);
        });
    }

    if (form) {
        form.addEventListener("submit", async function(e) {
            if (LocalioBatchUploader.state.isUploading) {
                e.preventDefault();
                return;
            }

            const files = fileInput && fileInput.files ? Array.from(fileInput.files) : [];
            const textVal = textInput ? textInput.value.trim() : "";

            if (files.length === 0 && !textVal) {
                e.preventDefault();
                alert("Please select at least one JSON file or paste the JSON text.");
                return;
            }

            // Handle .zip upload via 1 MB chunked upload with retry/backoff + background Artisan processing
            const zipFile = files.find(f => f.name.toLowerCase().endsWith('.zip'));
            if (zipFile) {
                e.preventDefault();

                const progressContainer = document.getElementById("uploadProgressContainer");
                const progressBar = document.getElementById("uploadProgressBar");
                const progressPercent = document.getElementById("uploadProgressPercent");
                const progressStatus = document.getElementById("uploadProgressStatus");
                const progressText = document.getElementById("uploadProgressText");
                const progressStats = document.getElementById("uploadProgressStats");
                const token = form.querySelector("input[name='_token']").value;

                progressContainer.classList.remove("d-none");
                progressBar.className = "progress-bar progress-bar-striped progress-bar-animated bg-success";
                btnSubmit.disabled = true;
                btnSubmit.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> Uploading ZIP...`;
                if (btnRetryFailed) btnRetryFailed.classList.add("d-none");
                if (btnCancelUpload) {
                    btnCancelUpload.classList.remove("d-none");
                    btnCancelUpload.disabled = false;
                }

                LocalioBatchUploader.state.isUploading = true;
                LocalioBatchUploader.state.cancelRequested = false;
                const pacing = readUiPacingConfig();
                updateProgressCounters(1, 0, 0, 1, []);

                try {
                    const chunkSizeBytes = LocalioBatchUploader.DEFAULT_CONFIG.zipChunkSizeBytes;
                    const totalChunks = Math.max(1, Math.ceil(zipFile.size / chunkSizeBytes));
                    let importId = "";

                    for (let c = 0; c < totalChunks; c++) {
                        if (LocalioBatchUploader.state.cancelRequested) {
                            throw new Error('ZIP upload cancelled by user.');
                        }
                        const start = c * chunkSizeBytes;
                        const end = Math.min(zipFile.size, start + chunkSizeBytes);
                        const blob = zipFile.slice(start, end);

                        const fd = new FormData();
                        fd.append("_token", token);
                        if (importId) fd.append("import_id", importId);
                        fd.append("chunk_index", c);
                        fd.append("chunk", blob, zipFile.name + ".part" + c);

                        progressStatus.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status"></span> Uploading ZIP chunk ${c + 1} of ${totalChunks}...`;
                        progressText.textContent = `Transferring ${zipFile.name}...`;

                        const chunkRes = await LocalioBatchUploader.fetchWithRetry(
                            "{{ route('content-gen.batch-jobs.upload-zip-chunk') }}",
                            {
                                method: "POST",
                                headers: { "Accept": "application/json", "X-Requested-With": "XMLHttpRequest" },
                                body: fd
                            },
                            {
                                shouldCancel: () => LocalioBatchUploader.state.cancelRequested,
                                onRetryWait: (info) => {
                                    progressStatus.innerHTML = `<span class="spinner-border spinner-border-sm me-1 text-warning"></span> HTTP ${info.status || 'network'} on chunk ${c + 1}, retrying in ${(info.waitMs / 1000).toFixed(1)}s...`;
                                },
                            }
                        );
                        if (chunkRes.cancelled) {
                            throw new Error('ZIP upload cancelled by user.');
                        }
                        const chunkJson = chunkRes.json;
                        if (!chunkRes.ok || !chunkJson || !chunkJson.success) {
                            throw new Error((chunkJson && chunkJson.message) || chunkRes.errorMessage || `Failed uploading chunk ${c + 1}`);
                        }
                        importId = chunkJson.import_id;

                        const upPct = Math.round(((c + 1) / totalChunks) * 30);
                        progressBar.style.width = upPct + "%";
                        progressPercent.textContent = upPct + "%";
                        progressStats.textContent = `Chunk ${c + 1} / ${totalChunks}`;

                        if (c + 1 < totalChunks && !LocalioBatchUploader.state.cancelRequested) {
                            await new Promise(r => setTimeout(r, Math.min(pacing.requestDelayMs, 500)));
                        }
                    }

                    progressStatus.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status"></span> Starting background processor...`;
                    const startRes = await LocalioBatchUploader.fetchWithRetry(
                        "{{ route('content-gen.batch-jobs.start-zip-import') }}",
                        {
                            method: "POST",
                            headers: {
                                "Accept": "application/json",
                                "Content-Type": "application/json",
                                "X-CSRF-TOKEN": token,
                                "X-Requested-With": "XMLHttpRequest"
                            },
                            body: JSON.stringify({
                                import_id: importId,
                                filename: zipFile.name,
                                total_chunks: totalChunks
                            })
                        },
                        { shouldCancel: () => LocalioBatchUploader.state.cancelRequested }
                    );
                    const startJson = startRes.json;
                    if (startRes.cancelled) {
                        throw new Error('ZIP upload cancelled by user.');
                    }
                    if (!startRes.ok || !startJson || !startJson.success) {
                        throw new Error((startJson && startJson.message) || startRes.errorMessage || "Failed to start background ZIP processing.");
                    }

                    if (btnCancelUpload) btnCancelUpload.classList.add("d-none");
                    btnSubmit.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> Processing in Background...`;
                    updateProgressCounters(startJson.total_files || 0, 0, 0, startJson.total_files || 0, []);

                    // Poll background worker status (15s interval, skip when tab hidden, backoff on transient errors)
                    const statusUrlBase = "{{ url('/admin-dashboard/content-generation/batch-jobs/zip-import') }}";
                    let pollFailures = 0;
                    let pollBusy = false;
                    const pollTimer = setInterval(async () => {
                        if (typeof document !== 'undefined' && document.hidden) return;
                        if (pollBusy) return;
                        pollBusy = true;
                        try {
                            const stRes = await fetch(`${statusUrlBase}/${encodeURIComponent(importId)}/status?_=${Date.now()}`, {
                                cache: "no-store",
                                headers: { "Accept": "application/json", "X-Requested-With": "XMLHttpRequest" }
                            });
                            if (!stRes.ok) {
                                pollFailures++;
                                if (pollFailures >= 5) clearInterval(pollTimer);
                                return;
                            }
                            const stJson = await stRes.json();
                            if (!stJson.success || !stJson.status) return;
                            pollFailures = 0;

                            const st = stJson.status;
                            const totalFiles = st.total_files || 1;
                            const procFiles = st.processed_files || 0;
                            const procPct = 30 + Math.round((procFiles / totalFiles) * 70);

                            progressBar.style.width = Math.min(100, procPct) + "%";
                            progressPercent.textContent = Math.min(100, procPct) + "%";
                            progressStats.textContent = `${procFiles} / ${totalFiles} files`;
                            progressText.textContent = `Applied: ${st.applied_files || 0} | Duplicates skipped: ${st.skipped_duplicates || 0} | Failed: ${st.failed_files || 0}`;
                            updateProgressCounters(
                                totalFiles,
                                (st.applied_files || 0) + (st.skipped_duplicates || 0),
                                st.failed_files || 0,
                                Math.max(0, totalFiles - procFiles),
                                []
                            );

                            if (st.status === "completed") {
                                clearInterval(pollTimer);
                                LocalioBatchUploader.state.isUploading = false;
                                progressBar.style.width = "100%";
                                progressPercent.textContent = "100%";
                                progressStatus.innerHTML = `<em class="icon ni ni-check-circle-fill text-success me-1"></em> Background ZIP import finished!`;
                                progressText.textContent = st.message || "Done. Reloading...";
                                setTimeout(() => window.location.reload(), 1800);
                            } else if (st.status === "failed") {
                                clearInterval(pollTimer);
                                LocalioBatchUploader.state.isUploading = false;
                                progressBar.className = "progress-bar bg-danger";
                                progressStatus.innerHTML = `<em class="icon ni ni-cross-circle-fill text-danger me-1"></em> Background ZIP import failed!`;
                                progressText.textContent = (st.errors && st.errors.length) ? st.errors.slice(0, 3).join("; ") : (st.message || "Failed.");
                                btnSubmit.disabled = false;
                                btnSubmit.innerHTML = `<em class="icon ni ni-check me-1"></em> Retry Upload`;
                            } else {
                                progressStatus.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status"></span> Processing in background (${procFiles} / ${totalFiles})...`;
                            }
                        } catch (pollErr) {
                            pollFailures++;
                            console.warn("ZIP status poll error:", pollErr);
                        } finally {
                            pollBusy = false;
                        }
                    }, LocalioBatchUploader.DEFAULT_CONFIG.pollIntervalMs);
                } catch (zipErr) {
                    LocalioBatchUploader.state.isUploading = false;
                    if (btnCancelUpload) btnCancelUpload.classList.add("d-none");
                    progressBar.className = "progress-bar bg-danger";
                    progressStatus.innerHTML = `<em class="icon ni ni-cross-circle-fill text-danger me-1"></em> ${zipErr.message === 'ZIP upload cancelled by user.' ? 'ZIP upload stopped.' : 'ZIP upload failed!'}`;
                    progressText.textContent = zipErr.message;
                    btnSubmit.disabled = false;
                    btnSubmit.innerHTML = `<em class="icon ni ni-check me-1"></em> Retry Upload`;
                }
                return;
            }

            // Handle multi-JSON upload via sequential paced uploader (configurable 1-2 files/req + 500ms delay + retry/backoff)
            if (files.length > 0) {
                e.preventDefault();
                await executeJsonFileQueue(files, false);
                return;
            }

            // Pasted JSON fallback: lock button against duplicate submit
            LocalioBatchUploader.state.isUploading = true;
            btnSubmit.disabled = true;
            btnSubmit.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> Submitting...`;
        });
    }

    // Auto-poll active background ZIP import banner if running (15s interval, skips hidden tabs)
    const bgBanner = document.getElementById("bgZipImportBanner");
    if (bgBanner && bgBanner.dataset.running === "1" && bgBanner.dataset.importId) {
        const importId = bgBanner.dataset.importId;
        const statusUrlBase = "{{ url('/admin-dashboard/content-generation/batch-jobs/zip-import') }}";
        let bannerPollFailures = 0;
        let bannerBusy = false;
        const bannerTimer = setInterval(async () => {
            if (typeof document !== 'undefined' && document.hidden) return;
            if (bannerBusy) return;
            bannerBusy = true;
            try {
                const res = await fetch(`${statusUrlBase}/${encodeURIComponent(importId)}/status?_=${Date.now()}`, {
                    cache: "no-store",
                    headers: { "Accept": "application/json", "X-Requested-With": "XMLHttpRequest" }
                });
                if (!res.ok) {
                    bannerPollFailures++;
                    if (bannerPollFailures >= 5) clearInterval(bannerTimer);
                    return;
                }
                const json = await res.json();
                if (!json.success || !json.status) return;
                bannerPollFailures = 0;
                const st = json.status;
                const pct = st.total_files ? Math.min(100, Math.round(((st.processed_files || 0) / st.total_files) * 100)) : 0;
                const msgEl = document.getElementById("bgZipBannerMsg");
                const statsEl = document.getElementById("bgZipBannerStats");
                const barEl = document.getElementById("bgZipBannerBar");
                if (msgEl) msgEl.textContent = st.message || "";
                if (statsEl) statsEl.textContent = `${st.processed_files || 0} / ${st.total_files || 0} (${pct}%)`;
                if (barEl) barEl.style.width = pct + "%";
                if (st.status === "completed" || st.status === "failed") {
                    clearInterval(bannerTimer);
                    setTimeout(() => window.location.reload(), 1200);
                }
            } catch (e) {
                bannerPollFailures++;
            } finally {
                bannerBusy = false;
            }
        }, LocalioBatchUploader.DEFAULT_CONFIG.pollIntervalMs);
    }
});

function closeUploadModal() {
    resetUploadModalState();
    if (window.jQuery && typeof $('#uploadResultModal').modal === 'function') {
        $('#uploadResultModal').modal('hide');
    }
    const el = document.getElementById('uploadResultModal');
    if (el) {
        el.classList.remove('show');
        el.style.display = 'none';
        el.setAttribute('aria-hidden', 'true');
    }
    document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
    document.body.classList.remove('modal-open');
    document.body.style.overflow = '';
    document.body.style.paddingRight = '';
}

function openExampleModal() {
    if (window.jQuery && typeof $('#exampleFormatModal').modal === 'function') {
        $('#exampleFormatModal').modal('show');
    } else if (window.bootstrap && bootstrap.Modal) {
        new bootstrap.Modal(document.getElementById('exampleFormatModal')).show();
    } else {
        const el = document.getElementById('exampleFormatModal');
        el.classList.add('show');
        el.style.display = 'block';
    }
}

function closeExampleModal() {
    if (window.jQuery && typeof $('#exampleFormatModal').modal === 'function') {
        $('#exampleFormatModal').modal('hide');
    }
    const el = document.getElementById('exampleFormatModal');
    if (el) {
        el.classList.remove('show');
        el.style.display = 'none';
        el.setAttribute('aria-hidden', 'true');
    }
    document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
    document.body.classList.remove('modal-open');
    document.body.style.overflow = '';
    document.body.style.paddingRight = '';
}

// Global modal dismiss handler for DashLite / Bootstrap 4 & 5 compatibility
if (window.jQuery) {
    $(document).on('click', '[data-bs-dismiss="modal"], [data-dismiss="modal"], .btn-close, .close', function(e) {
        const modal = $(this).closest('.modal');
        if (modal.length) {
            modal.modal('hide');
            modal.removeClass('show').css('display', 'none').attr('aria-hidden', 'true');
            $('.modal-backdrop').remove();
            $('body').removeClass('modal-open').css({'overflow': '', 'padding-right': ''});
        }
    });
}

function copyBatchJson(jobId, btn) {
    const originalHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<em class="icon ni ni-loader me-1"></em> Copying...';

    fetch(`/admin-dashboard/content-generation/batch-jobs/${jobId}/json`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(res => {
        if (!res.ok) throw new Error('HTTP error ' + res.status);
        return res.json();
    })
    .then(data => {
        const text = typeof data === 'string' ? data : JSON.stringify(data, null, 2);
        if (navigator.clipboard && navigator.clipboard.writeText) {
            return navigator.clipboard.writeText(text);
        } else {
            const textarea = document.createElement('textarea');
            textarea.value = text;
            textarea.style.position = 'fixed';
            textarea.style.opacity = '0';
            document.body.appendChild(textarea);
            textarea.select();
            document.execCommand('copy');
            document.body.removeChild(textarea);
            return Promise.resolve();
        }
    })
    .then(() => {
        btn.classList.remove('btn-info');
        btn.classList.add('btn-success');
        btn.innerHTML = '<em class="icon ni ni-check me-1"></em> Copied!';
        setTimeout(() => {
            btn.classList.remove('btn-success');
            btn.classList.add('btn-info');
            btn.innerHTML = originalHtml;
            btn.disabled = false;
        }, 2000);
    })
    .catch(err => {
        alert('Failed to copy JSON: ' + err.message);
        btn.innerHTML = originalHtml;
        btn.disabled = false;
    });
}

function insertSampleResult() {
    document.getElementById('resultTextInput').value = currentModalIsFeature ? sampleFeatureResultJson : sampleResultJson;
}

function switchExampleTab(tab) {
    currentExampleTab = tab;
    const links = document.querySelectorAll('#formatExampleTabs .nav-link');
    if (tab === 'feature') {
        document.getElementById('businessFormatPanel').style.display = 'none';
        document.getElementById('featureFormatPanel').style.display = 'block';
        if (links[0]) links[0].classList.remove('active');
        if (links[1]) links[1].classList.add('active');
    } else {
        document.getElementById('businessFormatPanel').style.display = 'block';
        document.getElementById('featureFormatPanel').style.display = 'none';
        if (links[0]) links[0].classList.add('active');
        if (links[1]) links[1].classList.remove('active');
    }
}

function copyExampleJson() {
    const textToCopy = currentExampleTab === 'feature' ? sampleFeatureResultJson : sampleResultJson;
    navigator.clipboard.writeText(textToCopy).then(() => {
        alert('Example JSON copied to clipboard!');
    }).catch(err => {
        const textarea = document.createElement('textarea');
        textarea.value = textToCopy;
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand('copy');
        document.body.removeChild(textarea);
        alert('Example JSON copied to clipboard!');
    });
}

// ==========================================
// Batch Jobs Selection & Bulk Download Logic
// ==========================================
function prepareBatchZip(status, ids = null) {
    if (!confirm('Prepare a ZIP in the background? You can close this page and come back to Batch Jobs later.')) return;
    const form = document.getElementById('prepareBatchZipForm');
    form.elements.status.value = status;
    form.elements.ids.disabled = !ids;
    form.elements.ids.value = ids ? ids.join(',') : '';
    form.submit();
}

(function monitorBatchWork() {
    const panel = document.getElementById('batchWorkHistory');
    if (!panel || !panel.querySelector('[data-working]')) return;
    setTimeout(async () => {
        if (!document.hidden) {
            try {
                const res = await fetch(panel.dataset.url, {cache: 'no-store', headers: {'X-Requested-With': 'XMLHttpRequest'}});
                if (res.ok && !res.redirected) panel.innerHTML = await res.text();
            } catch (err) { console.warn('Task progress unavailable', err); }
        }
        monitorBatchWork();
    }, 45000);
})();

let isDirectDownloadCancelled = false;

function triggerBlobDownload(jsonObj, filename) {
    const text = typeof jsonObj === 'string' ? jsonObj : JSON.stringify(jsonObj, null, 2);
    const blob = new Blob([text], { type: 'application/json;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function openDirectDownloadModal() {
    if (window.jQuery && typeof $('#directDownloadModal').modal === 'function') {
        $('#directDownloadModal').modal('show');
    } else if (window.bootstrap && bootstrap.Modal) {
        new bootstrap.Modal(document.getElementById('directDownloadModal')).show();
    } else {
        const el = document.getElementById('directDownloadModal');
        if (el) {
            el.classList.add('show');
            el.style.display = 'block';
        }
    }
}

function closeDirectDownloadModal() {
    if (window.jQuery && typeof $('#directDownloadModal').modal === 'function') {
        $('#directDownloadModal').modal('hide');
    }
    const el = document.getElementById('directDownloadModal');
    if (el) {
        el.classList.remove('show');
        el.style.display = 'none';
        el.setAttribute('aria-hidden', 'true');
    }
    document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
    document.body.classList.remove('modal-open');
    document.body.style.overflow = '';
}

function cancelDirectDownload() {
    isDirectDownloadCancelled = true;
    const statusEl = document.getElementById('directDownloadStatus');
    if (statusEl) {
        statusEl.innerHTML = '<span class="text-danger"><em class="icon ni ni-cross-circle me-1"></em> Cancelling...</span>';
    }
}

async function startDirectBulkDownload(status = 'pending', customIds = null) {
    isDirectDownloadCancelled = false;
    openDirectDownloadModal();

    const statusEl = document.getElementById('directDownloadStatus');
    const barEl = document.getElementById('directDownloadBar');
    const pctEl = document.getElementById('directDownloadPercent');
    const fileEl = document.getElementById('directDownloadCurrentFile');
    const statsEl = document.getElementById('directDownloadStats');
    const btnCancel = document.getElementById('btnCancelDirectDownload');
    const btnClose = document.getElementById('btnCloseDirectDownload');

    statusEl.innerHTML = '<span class="spinner-border spinner-border-sm me-1 text-primary"></span> Contacting server...';
    fileEl.textContent = 'Fetching batch jobs list...';
    barEl.style.width = '0%';
    pctEl.textContent = '0%';
    statsEl.textContent = '0 / 0';
    btnCancel.classList.remove('d-none');
    btnClose.classList.add('d-none');

    let url = "{{ route('content-gen.batch-jobs.bulk-payloads') }}";
    const body = new FormData();
    body.set('_token', document.querySelector('#prepareBatchZipForm input[name="_token"]').value);
    if (customIds) body.set('ids', customIds.join(','));
    else body.set('status', status);

    try {
        const response = await fetch(url, {
            method: 'POST', body, cache: 'no-store',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await response.json();
        if (data.prepareZip) {
            closeDirectDownloadModal();
            prepareBatchZip(status, customIds);
            return;
        }
        if (!response.ok) throw new Error(data.message || 'Unable to download selection.');

        if (!data.success || !data.items || data.items.length === 0) {
            statusEl.innerHTML = '<span class="text-warning"><em class="icon ni ni-alert-circle me-1"></em> No batch jobs found to download.</span>';
            fileEl.textContent = 'Zero files matched criteria.';
            btnCancel.classList.add('d-none');
            btnClose.classList.remove('d-none');
            return;
        }

        const items = data.items;
        const total = items.length;
        statsEl.textContent = `0 / ${total}`;

        for (let i = 0; i < total; i++) {
            if (isDirectDownloadCancelled) {
                statusEl.innerHTML = '<span class="text-warning"><em class="icon ni ni-alert-circle me-1"></em> Download stopped by user.</span>';
                fileEl.textContent = `Downloaded ${i} of ${total} files.`;
                btnCancel.classList.add('d-none');
                btnClose.classList.remove('d-none');
                return;
            }

            const item = items[i];
            fileEl.textContent = `Saving ${item.filename}...`;
            statusEl.innerHTML = `<span class="spinner-border spinner-border-sm me-1 text-primary"></span> Downloading file ${i + 1} of ${total}...`;

            triggerBlobDownload(item.payload, item.filename);

            const pct = Math.round(((i + 1) / total) * 100);
            barEl.style.width = pct + '%';
            pctEl.textContent = pct + '%';
            statsEl.textContent = `${i + 1} / ${total}`;

            // Small delay between downloads so the browser can queue the files safely
            await new Promise(r => setTimeout(r, 120));
        }

        barEl.style.width = '100%';
        pctEl.textContent = '100%';
        statusEl.innerHTML = '<span class="text-success"><em class="icon ni ni-check-circle-fill me-1"></em> All files downloaded successfully!</span>';
        fileEl.textContent = `Saved ${total} .json file(s) to your Downloads folder.`;
        btnCancel.classList.add('d-none');
        btnClose.classList.remove('d-none');
    } catch (err) {
        statusEl.innerHTML = '<span class="text-danger"><em class="icon ni ni-cross-circle me-1"></em> Error downloading files!</span>';
        fileEl.textContent = err.message;
        btnCancel.classList.add('d-none');
        btnClose.classList.remove('d-none');
    }
}

function getSelectedJobIds() {
    return Array.from(document.querySelectorAll('.job-check:checked')).map(cb => cb.value);
}

function toggleSelectAllJobs(master) {
    const checkboxes = document.querySelectorAll('.job-check');
    checkboxes.forEach(cb => cb.checked = master.checked);
    onJobSelectionChange();
}

function onJobSelectionChange() {
    const selected = getSelectedJobIds();
    const bar = document.getElementById('bulkSelectionBar');
    const countEl = document.getElementById('selectedCount');
    const master = document.getElementById('selectAllJobsCheck');
    const allCbs = document.querySelectorAll('.job-check');

    if (countEl) countEl.textContent = selected.length;

    if (master && allCbs.length > 0) {
        master.checked = selected.length === allCbs.length;
        master.indeterminate = selected.length > 0 && selected.length < allCbs.length;
    }

    if (bar) {
        if (selected.length > 0) {
            bar.classList.remove('d-none');
            bar.classList.add('d-flex');
        } else {
            bar.classList.add('d-none');
            bar.classList.remove('d-flex');
        }
    }
}

function clearJobSelection() {
    document.querySelectorAll('.job-check').forEach(cb => cb.checked = false);
    const master = document.getElementById('selectAllJobsCheck');
    if (master) {
        master.checked = false;
        master.indeterminate = false;
    }
    onJobSelectionChange();
}

function downloadSelected(type) {
    const selected = getSelectedJobIds();
    if (selected.length === 0) {
        alert('Please select at least one batch job.');
        return;
    }

    if (type === 'zip') {
        prepareBatchZip('selected', selected);
    } else {
        startDirectBulkDownload('custom', selected);
    }
}

function confirmDeleteSelected() {
    const selected = getSelectedJobIds();
    if (selected.length === 0) {
        alert('Please select at least one batch job to delete.');
        return;
    }

    if (confirm(`Are you sure you want to delete ${selected.length} selected batch job(s)? All associated queue items will be permanently removed.`)) {
        document.getElementById('bulkDeleteIds').value = selected.join(',');
        document.getElementById('bulkDeleteForm').submit();
    }
}
</script>
@endsection
