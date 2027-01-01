// One request per distinct search page, with a small, per-document result cache.
const choices = new Map();
let searchTimer, pendingSearch, queuedSearch;
const loadChoices = (start = 0) => {
    if (!itemsList || !searchInput || dropdown.style.display !== 'block') return;
    const term = searchInput.value.trim();
    const key = JSON.stringify([term, start]);
    if (pendingSearch) {
        queuedSearch = pendingSearch.key === key ? undefined : start;
        return;
    }
    const stale = () => term !== searchInput.value.trim();
    const show = data => {
        if (stale()) return;
        if (!start) itemsList.replaceChildren();
        itemsList.querySelector('[data-more]')?.remove();
        for (const item of data.items) {
            const row = document.createElement('div');
            row.className = 'add-comp-item-row';
            row.dataset.id = item.id;
            row.innerHTML = '<div class="item-left"><span class="item-name"></span></div><span class="item-add-icon"><i class="fas fa-plus"></i></span>';
            const name = row.querySelector('.item-name');
            name.title = name.textContent = item.name;
            const logo = document.createElement(item.icon ? 'img' : 'div');
            logo.className = item.icon ? 'item-logo' : 'item-logo item-logo-initial';
            if (item.icon) {
                logo.src = item.icon;
                logo.alt = item.name;
                logo.loading = 'lazy';
            } else {
                logo.textContent = item.name.trim().slice(0,1).toUpperCase();
            }
            name.before(logo);
            itemsList.append(row);
        }
        if (!start && !data.items.length) itemsList.textContent = @json(static_text('no_other_products_in_category') ?: 'No other products found in this category');
        if (data.next !== null) more(data.next, @json(static_text('show_more') ?: 'Show more'));
    };
    const more = (offset, label) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-link w-100';
        button.textContent = label;
        button.dataset.more = offset;
        itemsList.append(button);
    };
    if (choices.has(key)) {
        show(choices.get(key));
        pendingSearch = null;
        return;
    }
    if (!start) itemsList.textContent = '...';
    const params = new URLSearchParams({comparison_search:term, start});
    pendingSearch = {key};
    fetch('?' + params, {headers:{'X-Requested-With':'XMLHttpRequest', Accept:'application/json'}})
        .then(response => {
            if (!response.ok) throw new Error();
            return response.json();
        }).then(data => {
            if (stale()) return;
            show(data);
            choices.set(key, data);
            if (choices.size > 12) choices.delete(choices.keys().next().value);
        }).catch(() => {
            if (stale()) return;
            if (!start) itemsList.replaceChildren();
            itemsList.querySelector('[data-more]')?.remove();
            more(start, @json(static_text('retry') ?: 'Retry'));
        }).finally(() => {
            pendingSearch = null;
            if (queuedSearch !== undefined) {
                const next = queuedSearch;
                queuedSearch = undefined;
                loadChoices(next);
            }
        });
};
if (searchInput && itemsList) {
    searchInput.maxLength = 80;
    searchInput.addEventListener('input', () => {
        queuedSearch = undefined;
        clearTimeout(searchTimer);
        itemsList.textContent = '...';
        searchTimer = setTimeout(() => loadChoices(), 350);
    });
    itemsList.addEventListener('click', event => {
        const button = event.target.closest('[data-more]');
        if (button) return loadChoices(Number(button.dataset.more));
        const row = event.target.closest('.add-comp-item-row');
        if (row) submitAddToComparison(row.dataset.id);
    });
}
