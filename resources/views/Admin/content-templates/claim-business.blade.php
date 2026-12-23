@extends('admin_layout.master')
@section('content')
<div class="nk-block nk-block-lg">
    {{-- Header Banner --}}
    <div class="nk-block-head d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div class="nk-block-head-content">
            <h4 class="title nk-block-title mb-1 d-flex align-items-center flex-wrap">
                <span><em class="icon ni ni-template text-primary me-2"></em>Content Templates &mdash; Claim Business Page</span>
                @if(isset($selectedLanguage))
                    <span class="badge bg-primary ms-2 font-weight-normal fs-12px">{{ $selectedLanguage->name }} ({{ $selectedLanguage->lang_code }})</span>
                @endif
            </h4>
            <div class="text-muted small">
                Manage all headings, descriptions, bullet points, steps, and cards displayed on the Claim your Business Profile page. Changes invalidate the page cache immediately.
            </div>
        </div>
        <div class="nk-block-head-content d-flex align-items-center gap-2 mt-2 mt-md-0">
            <a href="{{ route('admin.meta-tags.claim-business', ['lang_id' => $lang_id]) }}" class="btn btn-outline-primary btn-sm">
                <em class="icon ni ni-tags me-1"></em> SEO Title &amp; Description
            </a>
            <a href="{{ url('/' . ($selectedLanguage->lang_code ?? 'en-us') . '/claim-business') }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary btn-sm">
                <em class="icon ni ni-external me-1"></em> View Page
            </a>
            <div class="d-flex align-items-center ms-2">
                <label class="form-label me-2 mb-0 font-weight-bold small text-nowrap">Language:</label>
                <select class="form-select form-select-sm" id="langSelect" style="min-width: 200px;" onchange="window.location.href='{{ route('admin.content-templates.claim-business') }}?lang_id=' + this.value">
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

    {{-- Template Sections Table --}}
    <div class="card card-bordered">
        <div class="card-inner p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 190px;">Section</th>
                            <th style="min-width: 260px;">Primary Text</th>
                            <th style="min-width: 260px;">Secondary Text</th>
                            <th class="text-end" style="width: 130px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($fieldDefs as $fieldKey => $def)
                            @php
                                $fieldTemplates = $templates->get($fieldKey) ?? collect();
                                $primaryTpl = $fieldTemplates->first();
                                $isBullets = ($fieldKey === 'claim_why_bullets');
                                $isCombined = ($def['type'] ?? 'single') === 'combined';
                            @endphp
                            <tr>
                                <td>
                                    <span class="badge badge-dim bg-primary mb-1">{{ $def['label'] }}</span>
                                    <div class="text-muted small" style="font-size: 11px;">{{ $def['description'] }}</div>
                                </td>
                                <td>
                                    <div class="small fw-semibold text-soft mb-1">{{ $def['field1_label'] ?? 'Headline' }}</div>
                                    @if($primaryTpl)
                                        @if($isBullets)
                                            <ul class="mb-0 ps-3 small text-dark">
                                                @foreach(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $primaryTpl->headline))) as $line)
                                                    <li>{{ $line }}</li>
                                                @endforeach
                                            </ul>
                                        @else
                                            <div class="small text-dark">{{ $primaryTpl->headline }}</div>
                                        @endif
                                    @else
                                        <span class="text-muted small fst-italic">Using default</span>
                                    @endif
                                </td>
                                <td>
                                    @if($isCombined)
                                        <div class="small fw-semibold text-soft mb-1">{{ $def['field2_label'] ?? 'Subtitle' }}</div>
                                        <div class="small text-dark">{{ $primaryTpl?->subtext ?: '-' }}</div>
                                    @else
                                        <span class="text-muted small">&mdash;</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    <button type="button"
                                            class="btn btn-sm btn-outline-primary"
                                            data-field-key="{{ $fieldKey }}"
                                            data-field-label="{{ $def['label'] }}"
                                            data-field1-label="{{ $def['field1_label'] ?? 'Headline' }}"
                                            data-field2-label="{{ $def['field2_label'] ?? 'Subtitle' }}"
                                            data-is-combined="{{ $isCombined ? '1' : '0' }}"
                                            data-is-multiline="{{ $isBullets ? '1' : '0' }}"
                                            data-template-id="{{ $primaryTpl?->id ?? '' }}"
                                            data-headline="{{ $primaryTpl?->headline ?? '' }}"
                                            data-subtext="{{ $primaryTpl?->subtext ?? '' }}"
                                            onclick="openClaimTemplateModal(this)">
                                        <em class="icon ni ni-edit me-1"></em> Edit
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- Edit / Create Template Modal --}}
<div class="modal fade" id="claimTemplateModal" tabindex="-1" aria-labelledby="claimTemplateModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form id="claimTemplateForm" method="POST" action="{{ route('admin.content-templates.update') }}">
                @csrf
                <input type="hidden" name="section_group" value="claim_business">
                <input type="hidden" name="lang_id" value="{{ $lang_id }}">
                <input type="hidden" name="field_key" id="tplFieldKey" value="">
                <input type="hidden" name="template_id" id="tplId" value="">

                <div class="modal-header">
                    <h5 class="modal-title" id="claimTemplateModalTitle">Edit Template Section</h5>
                    <button type="button" class="close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold" id="tplField1Label">Primary Text</label>
                        <input type="text" name="headline" id="tplHeadlineInput" class="form-control">
                        <textarea id="tplHeadlineTextarea" class="form-control d-none" rows="5"></textarea>
                        <small class="text-muted d-none" id="tplMultilineHint">Enter one bullet point per line.</small>
                    </div>
                    <div class="mb-3" id="tplSubtextWrap">
                        <label class="form-label fw-bold" id="tplField2Label">Secondary Text</label>
                        <textarea name="subtext" id="tplSubtextInput" class="form-control" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-dismiss="modal" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <em class="icon ni ni-save me-1"></em> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openClaimTemplateModal(btn) {
    const form = document.getElementById('claimTemplateForm');
    const tplId = btn.dataset.templateId || '';
    const isCombined = btn.dataset.isCombined === '1';
    const isMultiline = btn.dataset.isMultiline === '1';

    form.action = tplId
        ? "{{ route('admin.content-templates.update') }}"
        : "{{ route('admin.content-templates.store') }}";

    document.getElementById('tplId').value = tplId;
    document.getElementById('tplFieldKey').value = btn.dataset.fieldKey || '';
    document.getElementById('claimTemplateModalTitle').textContent = 'Edit ' + (btn.dataset.fieldLabel || 'Template');
    document.getElementById('tplField1Label').textContent = btn.dataset.field1Label || 'Primary Text';
    document.getElementById('tplField2Label').textContent = btn.dataset.field2Label || 'Secondary Text';

    const inputEl = document.getElementById('tplHeadlineInput');
    const areaEl = document.getElementById('tplHeadlineTextarea');
    const hintEl = document.getElementById('tplMultilineHint');

    if (isMultiline) {
        inputEl.classList.add('d-none');
        inputEl.removeAttribute('name');
        areaEl.classList.remove('d-none');
        areaEl.setAttribute('name', 'headline');
        areaEl.value = btn.dataset.headline || '';
        hintEl.classList.remove('d-none');
    } else {
        areaEl.classList.add('d-none');
        areaEl.removeAttribute('name');
        inputEl.classList.remove('d-none');
        inputEl.setAttribute('name', 'headline');
        inputEl.value = btn.dataset.headline || '';
        hintEl.classList.add('d-none');
    }

    const subWrap = document.getElementById('tplSubtextWrap');
    const subEl = document.getElementById('tplSubtextInput');
    if (isCombined) {
        subWrap.classList.remove('d-none');
        subEl.value = btn.dataset.subtext || '';
    } else {
        subWrap.classList.add('d-none');
        subEl.value = '';
    }

    const modalEl = document.getElementById('claimTemplateModal');
    if (window.jQuery && typeof window.jQuery(modalEl).modal === 'function') {
        window.jQuery(modalEl).modal('show');
    } else if (window.bootstrap && bootstrap.Modal && typeof bootstrap.Modal.getOrCreateInstance === 'function') {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    } else if (window.bootstrap && bootstrap.Modal) {
        new bootstrap.Modal(modalEl).show();
    }
}
</script>
@endsection
