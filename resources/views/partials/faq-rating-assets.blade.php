@once
<style>
    .faq-rating {display:flex;align-items:center;flex-wrap:wrap;gap:6px;margin-top:12px;color:inherit;font-size:inherit;font-weight:inherit;line-height:inherit}
    .faq-rating button {display:inline-flex;align-items:center;justify-content:center;background:#f8fafc;color:#174889;border:1px solid #dbe4f0;border-radius:6px;font:inherit;font-size:12px;font-weight:500;line-height:1.1;min-width:0;padding:4px 10px;transition:background-color .15s ease,color .15s ease,border-color .15s ease}
    .faq-rating button:enabled:hover,.faq-rating button:focus-visible {border-color:#007BFF;background:#eaf2ff;color:#0056b3}
    .faq-rating button[aria-pressed="true"] {background:#214787;color:white;border-color:#214787;opacity:1}
    .faq-rating button:disabled {cursor:default}
    .faq-rating [role=status]:empty {display:none}
    @media (max-width: 575.98px) {
        .faq-rating {gap:5px;margin-top:10px;font-size:12px !important;font-weight:400 !important;line-height:1.5 !important}
        .faq-rating button {font-size:11px !important;font-weight:500 !important;line-height:1.1 !important;min-width:0 !important;padding:3px 9px !important;border-radius:5px !important}
    }
</style>
<script>
(() => {
    if (window.localioFaqRatings) return;
    window.localioFaqRatings = true;
    const signedIn = @json(auth()->check());
    const votes = new Map(), busy = new Set(), checked = new Set();
    const selector = '[data-faq-key]';
    const login = () => window.Livewire.dispatch('show-login-modal');
    async function post(url, body) {
        const response = await fetch(url, {
            method: 'POST', cache: 'no-store', credentials: 'same-origin',
            headers: {'Accept':'application/json','Content-Type':'application/json',
                'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},
            body: JSON.stringify(body)
        });
        if (response.status === 401) return null;
        if (!response.ok && response.status !== 409) throw new Error();
        return response.json();
    }
    function paint(row) {
        const key = row.dataset.faqKey;
        for (const button of row.querySelectorAll('button')) {
            button.disabled = votes.has(key) || busy.has(key);
            button.setAttribute('aria-pressed', String(votes.get(key) === (button.value === '1')));
        }
    }
    async function init() {
        if (!signedIn) return;
        const rows = [...document.querySelectorAll(selector)];
        const keys = [...new Set(rows.map(row => row.dataset.faqKey))].filter(key => !checked.has(key));
        keys.forEach(key => {checked.add(key); busy.add(key)});
        rows.forEach(paint);
        while (keys.length) {
            const batch = keys.splice(0,250);
            try {
                const data = await post(@json(route('faq.ratings.states', [], false)), {keys:batch});
                if (data) Object.entries(data.votes).forEach(([key,value]) => votes.set(key,value));
            } catch {
                batch.forEach(key => checked.delete(key));
            } finally {
                batch.forEach(key => busy.delete(key));
                document.querySelectorAll(selector).forEach(paint);
            }
        }
    }
    document.addEventListener('click', async event => {
        const button = event.target.closest('[data-faq-key] button');
        if (!button) return;
        if (!signedIn) return login();
        const row = button.closest(selector), key = row.dataset.faqKey;
        if (busy.has(key) || votes.has(key)) return;
        busy.add(key);
        paint(row);
        const message = row.querySelector('[role=status]');
        message.textContent = '';
        try {
            const data = await post(@json(route('business.faq.vote', [], false)), {key,is_helpful:button.value === '1'});
            if (!data) return login();
            votes.set(key,data.vote);
        } catch {
            message.textContent = @json(__('Unable to save your rating. Please try again.'));
        } finally {
            busy.delete(key);
            document.querySelectorAll(selector).forEach(paint);
        }
    });
    document.addEventListener('DOMContentLoaded', init);
    document.addEventListener('livewire:init', () => Livewire.hook('morphed', init));
})();
</script>
@endonce
