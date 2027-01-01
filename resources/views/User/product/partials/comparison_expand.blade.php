// Keep the link crawlable. Append one bounded page near the end of the visible table.
let featureQueue = Promise.resolve();
document.querySelectorAll('.comp-feat-toggle-btn').forEach(toggle => {
    const pane = document.getElementById(toggle.dataset.pane);
    const body = pane.querySelector('tbody');
    const label = toggle.querySelector('.btn-text');
    const original = label.textContent;
    const more = document.createElement('a');
    more.href = toggle.href;
    more.className = 'btn-g-link';
    more.hidden = true;
    toggle.parentElement.before(more);
    let expanded = false, busy = false, done = false;
    const observer = 'IntersectionObserver' in window
        ? new IntersectionObserver(entries => {
            if (entries.some(e => e.isIntersecting)) append();
        }, {rootMargin:'250px'}) : null;

    async function append() {
        if (!expanded || busy || done || pane.classList.contains('d-none')) return;
        observer?.unobserve(more);
        busy = true;
        more.textContent = '...';
        const previous = featureQueue;
        let release;
        featureQueue = new Promise(resolve => { release = resolve; });
        await previous;
        try {
            if (!expanded || pane.classList.contains('d-none')) {
                more.textContent = @json(static_text('show_more') ?: 'Show more');
                if (expanded) observer?.observe(more);
                return;
            }
            const response = await fetch(more.href, {headers:{'X-Requested-With':'XMLHttpRequest', Accept:'application/json'}});
            if (!response.ok) throw new Error();
            const data = await response.json();
            const rows = document.createElement('tbody');
            rows.innerHTML = data.html;
            if (!rows.rows.length) throw new Error();
            const batch = Array.from(rows.rows);
            for (const row of batch) row.classList.add('deferred');
            for (let i=0; i<batch.length; i+=20) {
                await new Promise(resolve => requestAnimationFrame(resolve));
                body.append(...batch.slice(i,i+20));
            }
            done = !data.next;
            more.hidden = done || !expanded;
            if (!done) {
                more.href = data.next;
                more.textContent = @json(static_text('show_more') ?: 'Show more');
                if (expanded) observer?.observe(more);
            }
        } catch {
            more.textContent = @json(static_text('retry') ?: 'Retry');
        } finally {
            busy = false;
            release();
        }
    }
    more.addEventListener('click', event => { event.preventDefault(); append(); });
    toggle.addEventListener('click', event => {
        event.preventDefault();
        expanded = !expanded;
        pane.classList.toggle('collapsed-features', !expanded);
        toggle.setAttribute('aria-expanded', String(expanded));
        label.textContent = expanded ? @json(static_text('show_less') ?: 'Show less') : original;
        more.hidden = !expanded || done;
        if (!expanded) observer?.unobserve(more);
        else if (!body.querySelector('tr.deferred')) append();
        else if (!done) observer?.observe(more);
    });
});
