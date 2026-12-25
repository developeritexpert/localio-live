<script>
(function () {
    if (window.__localioSubcatExpandBound) return;
    window.__localioSubcatExpandBound = true;

    function setButtonState(btn, expanded) {
        btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        const icon = btn.querySelector('.subcat-toggle-icon');
        if (icon) {
            icon.classList.toggle('ni-chevron-right', !expanded);
            icon.classList.toggle('ni-chevron-down', expanded);
        }
    }

    function insertLoadMoreRow(afterEl, parentId, url, nextPage, colspan) {
        const tr = document.createElement('tr');
        tr.className = 'subcategory-load-more bg-light';
        tr.setAttribute('data-parent-group', parentId);
        tr.innerHTML = `<td colspan="${colspan}" class="py-2 ps-4 border-start border-3 border-primary">
            <button type="button" class="btn btn-xs btn-outline-primary btn-load-more-subcats"
                    data-parent-id="${parentId}" data-url="${url}" data-next-page="${nextPage}" data-colspan="${colspan}">
                Load more subcategories
            </button>
        </td>`;
        afterEl.insertAdjacentElement('afterend', tr);
    }

    async function fetchAndInsert(btn, page, replaceLoadMoreRow) {
        const parentId = btn.dataset.parentId;
        const baseUrl = btn.dataset.url;
        const colspan = parseInt(btn.dataset.colspan || '4', 10);
        const sep = baseUrl.includes('?') ? '&' : '?';

        btn.disabled = true;
        try {
            const resp = await fetch(`${baseUrl}${sep}page=${page}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                credentials: 'same-origin',
            });
            if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
            const data = await resp.json();

            const anchor = replaceLoadMoreRow
                ? btn.closest('tr')
                : btn.closest('tr');

            const tmp = document.createElement('tbody');
            tmp.innerHTML = data.html || '';
            const newRows = Array.from(tmp.children);

            let lastInserted = anchor;
            newRows.forEach(row => {
                lastInserted.insertAdjacentElement('afterend', row);
                lastInserted = row;
            });

            if (replaceLoadMoreRow && anchor) {
                anchor.remove();
            }

            if (data.has_more && data.next_page) {
                insertLoadMoreRow(lastInserted, parentId, baseUrl, data.next_page, colspan);
            }

            if (window.jQuery && typeof window.jQuery.fn.tooltip === 'function') {
                window.jQuery('[data-toggle="tooltip"], [data-bs-toggle="tooltip"]').tooltip();
            }
            return true;
        } catch (err) {
            console.error('Failed to load subcategories:', err);
            return false;
        } finally {
            btn.disabled = false;
        }
    }

    document.addEventListener('click', async function (e) {
        const toggleBtn = e.target.closest('.btn-toggle-subcats');
        if (toggleBtn) {
            const parentId = toggleBtn.dataset.parentId;
            const table = toggleBtn.closest('table');
            if (!table) return;
            const existing = table.querySelectorAll(`tr[data-parent-group="${parentId}"]`);
            const isExpanded = toggleBtn.getAttribute('aria-expanded') === 'true';

            if (isExpanded) {
                existing.forEach(row => row.classList.add('d-none'));
                setButtonState(toggleBtn, false);
                return;
            }

            if (existing.length > 0) {
                existing.forEach(row => row.classList.remove('d-none'));
                setButtonState(toggleBtn, true);
                return;
            }

            const ok = await fetchAndInsert(toggleBtn, 1, false);
            if (ok) {
                setButtonState(toggleBtn, true);
            }
            return;
        }

        const moreBtn = e.target.closest('.btn-load-more-subcats');
        if (moreBtn) {
            const nextPage = parseInt(moreBtn.dataset.nextPage || '2', 10);
            await fetchAndInsert(moreBtn, nextPage, true);
        }
    });
})();
</script>
