<script>
document.addEventListener('DOMContentLoaded', () => {
    const id = @js($this->getId());
    const component = () => window.Livewire?.find(id);
    const initialPage = @js((int) $page);
    const entry = page => ({ ...history.state, categoryListing: { id, page } });
    history.replaceState(entry(initialPage), '', location.href);

    window.addEventListener('update-pagination-url', ({ detail }) => {
        if (!component() || !detail?.url) return;
        const url = new URL(detail.url, location.origin);
        if (url.origin === location.origin && url.href !== location.href) {
            history.pushState(entry(detail.page), '', url.href);
        }
    });

    window.addEventListener('popstate', event => {
        const state = event.state?.categoryListing;
        if (state?.id === id && component()) {
            component().$call('restoreListing', state.page, location.search.slice(1));
        }
    });

    const slider = document.getElementById('priceRangeSlider2');
    const min = document.getElementById('minPriceInput2');
    const max = document.getElementById('maxPriceInput2');
    if (!slider || !min || !max || !window.noUiSlider || !component()) return;
    const wire = component();
    noUiSlider.create(slider, {
        start: [wire.minPrice, wire.maxPrice], connect: true,
        range: { min: 0, max: Number(slider.dataset.maxPrice) }, step: 1
    });
    slider.noUiSlider.on('slide', ([low, high]) => {
        min.value = Math.round(low);
        max.value = Math.round(high);
    });
    slider.noUiSlider.on('change', ([low, high]) => {
        wire.$call('setPriceRange', Math.round(low), Math.round(high));
    });
    const sync = () => slider.noUiSlider.set([wire.minPrice, wire.maxPrice], false);
    wire.$watch('minPrice', sync);
    wire.$watch('maxPrice', sync);
});
</script>
