@extends('admin_layout.master')
@section('content')
<div class="nk-block nk-block-lg">
    {{-- Header Banner --}}
    <div class="nk-block-head d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div class="nk-block-head-content">
            <h4 class="title nk-block-title mb-1 d-flex align-items-center flex-wrap">
                <span><em class="icon ni ni-tags text-primary me-2"></em>Meta Tags &mdash; Claim Business Page</span>
                @if(isset($selectedLanguage))
                    <span class="badge bg-primary ms-2 font-weight-normal fs-12px">{{ $selectedLanguage->name }} ({{ $selectedLanguage->lang_code }})</span>
                @endif
            </h4>
            <div class="text-muted small">
                Manage the SEO <code>&lt;title&gt;</code> and <code>&lt;meta name="description"&gt;</code> tags for the Claim your Business Profile page per language.
            </div>
        </div>
        <div class="nk-block-head-content d-flex align-items-center gap-2 mt-2 mt-md-0">
            <a href="{{ route('admin.content-templates.claim-business', ['lang_id' => $lang_id]) }}" class="btn btn-outline-secondary btn-sm">
                <em class="icon ni ni-template me-1"></em> Content Template
            </a>
            <div class="d-flex align-items-center ms-2">
                <label class="form-label me-2 mb-0 font-weight-bold small text-nowrap">Language:</label>
                <select class="form-select form-select-sm" id="langSelect" style="min-width: 200px;" onchange="window.location.href='{{ route('admin.meta-tags.claim-business') }}?lang_id=' + this.value">
                    @foreach ($languages as $lang)
                        <option value="{{ $lang->id }}" {{ $lang_id == $lang->id ? 'selected' : '' }}>
                            {{ $lang->name }} ({{ $lang->lang_code }})
                        </option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
            <em class="icon ni ni-check-circle me-1"></em> {{ session('success') }}
            <button type="button" class="close" data-dismiss="alert" data-bs-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="close" data-dismiss="alert" data-bs-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
    @endif

    {{-- Live Preview Card --}}
    <div class="card card-bordered mb-4 bg-light border-0 shadow-sm">
        <div class="card-inner py-3">
            <div class="text-muted small fw-bold mb-2">Live Search Engine Preview ({{ $selectedLanguage->lang_code ?? 'en-us' }})</div>
            <div class="bg-white border rounded p-3" style="max-width: 680px;">
                <div class="text-success small mb-1">{{ url('/' . ($selectedLanguage->lang_code ?? 'en-us') . '/claim-business') }}</div>
                <div class="fw-semibold fs-16px mb-1" style="color: #1a0dab;">{{ $preview['title'] ?? '' }}</div>
                <div class="text-muted small">{{ $preview['description'] ?? '' }}</div>
            </div>
        </div>
    </div>

    {{-- Edit Form --}}
    <div class="card card-bordered">
        <div class="card-inner">
            <form action="{{ route('admin.meta-tags.rules.update') }}" method="POST">
                @csrf
                <input type="hidden" name="entity_type" value="claim_business">
                <input type="hidden" name="lang_id" value="{{ $lang_id }}">
                <input type="hidden" name="title_secondary" value="{{ old('title_secondary', $rule->title_secondary) }}">
                <input type="hidden" name="title_tertiary" value="{{ old('title_tertiary', $rule->title_tertiary) }}">
                <input type="hidden" name="title_quaternary" value="{{ old('title_quaternary', $rule->title_quaternary) }}">
                <input type="hidden" name="description_secondary" value="{{ old('description_secondary', $rule->description_secondary) }}">
                <input type="hidden" name="description_tertiary" value="{{ old('description_tertiary', $rule->description_tertiary) }}">
                <input type="hidden" name="description_quaternary" value="{{ old('description_quaternary', $rule->description_quaternary) }}">

                <div class="row g-3">
                    <div class="col-md-9">
                        <label class="form-label fw-bold">Meta Title <span class="text-danger">*</span></label>
                        <input type="text" name="title_primary" class="form-control" maxlength="255"
                               value="{{ old('title_primary', $rule->title_primary) }}" required>
                        <small class="text-muted">Supports placeholders: <code>[year]</code>, <code>[website]</code>, <code>[country1]</code>, <code>[country2]</code>.</small>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Title Char Limit</label>
                        <input type="number" name="title_char_limit" class="form-control" min="10" max="255"
                               value="{{ old('title_char_limit', $rule->title_char_limit ?? 60) }}" required>
                    </div>

                    <div class="col-md-9">
                        <label class="form-label fw-bold">Meta Description <span class="text-danger">*</span></label>
                        <textarea name="description_primary" class="form-control" rows="3" required>{{ old('description_primary', $rule->description_primary) }}</textarea>
                        <small class="text-muted">Recommended length: 120&ndash;160 characters.</small>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Description Char Limit</label>
                        <input type="number" name="description_char_limit" class="form-control" min="20" max="500"
                               value="{{ old('description_char_limit', $rule->description_char_limit ?? 160) }}" required>
                    </div>

                    <div class="col-12 d-flex justify-content-end gap-2 mt-3">
                        <a href="{{ url('/' . ($selectedLanguage->lang_code ?? 'en-us') . '/claim-business') }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary">
                            <em class="icon ni ni-external me-1"></em> View Page
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <em class="icon ni ni-save me-1"></em> Save Meta Tags
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
