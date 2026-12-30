<form id="category-jobs" class="card card-bordered mb-3" method="POST" action="{{ route('translations.templates.submit-category') }}">
    @csrf
    <div class="card-inner py-3">
        <div class="d-flex flex-wrap align-items-center gap-3">
            <strong id="category-count" aria-live="polite">Select sections below</strong>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="category-clear">Clear selection</button>
            <button class="btn btn-sm btn-primary" id="category-submit" disabled>Create JSON batches</button>
        </div>
        <p class="small text-muted my-2">Select up to 25 sections across pages. Existing text and queued translations are skipped. Each JSON job contains up to 25 translations.</p>
        <label><input class="form-check-input" id="category-locales" type="checkbox" checked> All target languages</label>
        <div class="row g-2 mt-1">
            @foreach($targets as $code)
                <label class="col-6 col-md-3 col-xl-2 small">
                    <input type="checkbox" class="form-check-input" name="target_locales[]" value="{{ $code }}" checked> {{ $code }}
                </label>
            @endforeach
        </div>
        <div id="category-ids"></div>
        <div class="text-danger small" role="alert" id="category-error"></div>
    </div>
</form>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const byId = id => document.getElementById(id);
    const form = byId('category-jobs');
    const page = byId('category-page');
    const all = byId('category-locales');
    const rows = [...document.querySelectorAll('.category-row')];
    const locales = [...form.querySelectorAll('[name="target_locales[]"]')];
    const key = 'category-sections:' + @json(auth()->id());
    let saved;
    try { saved = JSON.parse(sessionStorage.getItem(key)); } catch {}
    const ids = new Set(saved?.ids || []);
    if (saved?.codes) locales.forEach(box => box.checked = saved.codes.includes(box.value));
    function update() {
        rows.forEach(box => box.checked = ids.has(box.value));
        const visible = rows.filter(box => box.checked).length;
        const codes = locales.filter(box => box.checked).map(box => box.value);
        page.disabled = !rows.length;
        page.checked = visible > 0 && visible === rows.length;
        page.indeterminate = visible > 0 && !page.checked;
        all.checked = codes.length === locales.length;
        all.indeterminate = codes.length > 0 && !all.checked;
        byId('category-count').textContent = ids.size + ' selected (' + (ids.size-visible) + ' off page) · ' + codes.length + ' languages';
        byId('category-submit').disabled = !ids.size || !codes.length;
        byId('category-ids').replaceChildren(...[...ids].map(value => Object.assign(document.createElement('input'),
            {type: 'hidden', name: 'sections[]', value})));
        try { sessionStorage.setItem(key, JSON.stringify({ids: [...ids], codes})); } catch {}
    }
    function select(boxes, checked) {
        const next = new Set(ids);
        boxes.forEach(box => checked ? next.add(box.value) : next.delete(box.value));
        byId('category-error').textContent = next.size > 25 ? 'Select at most 25 sections. Clear earlier selections or submit them first.' : '';
        if (next.size <= 25) {
            ids.clear();
            next.forEach(id => ids.add(id));
        }
        update();
    }
    rows.forEach(box => box.onchange = () => select([box], box.checked));
    page.onchange = () => select(rows, page.checked);
    locales.forEach(box => box.onchange = update);
    all.onchange = () => { locales.forEach(box => box.checked = all.checked); update(); };
    byId('category-clear').onclick = () => { ids.clear(); select([], false); };
    form.onsubmit = () => {
        byId('category-submit').disabled = true;
        try { sessionStorage.removeItem(key); } catch {}
    };
    update();
});
</script>
