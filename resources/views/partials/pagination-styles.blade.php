<style>
    .listing-pagination {
        container-type: inline-size;
        width: 100%;
        min-width: 0;
    }
    .listing-pagination .compact-only { display: none; }
    .listing-pagination .pagination-btn:focus-visible {
        outline: 2px solid currentColor;
        outline-offset: 2px;
    }

    /* Compact the row by available space, including listings next to a sidebar. */
    @container (max-width: 660px) {
        .listing-pagination .btn-pages { gap: 6px !important; }
        .listing-pagination .btn-pages .wide-only { display: none !important; }
        .listing-pagination .compact-only { display: inline; }
        .listing-pagination .btn-pages .pagination-btn {
            flex: 0 0 auto;
            box-sizing: border-box;
            width: auto !important;
            min-width: 40px;
            height: 40px !important;
            padding: 0 3px !important;
            font-size: 13px !important;
            line-height: 1;
            font-variant-numeric: tabular-nums;
            border-radius: 999px !important;
        }
        .listing-pagination .btn-pages .pagination-dots { padding: 0 !important; font-size: 14px !important; }
    }
    @container (max-width: 330px) {
        .listing-pagination .btn-pages { gap: 4px !important; }
        .listing-pagination .btn-pages .pagination-btn {
            min-width: 38px;
            height: 38px !important;
            font-size: 12px !important;
        }
    }
    @container (max-width: 300px) {
        .listing-pagination .btn-pages { gap: 2px !important; }
    }
    @container (max-width: 282px) {
        .listing-pagination .btn-pages .pagination-dots,
        .listing-pagination .btn-pages a.pagination-btn:not(.active):not(.pagination-arrow) { display: none !important; }
    }

    /* Older mobile browsers still get a compact, non-shrinking row. */
    @supports not (container-type: inline-size) {
        @media (max-width: 991.98px) {
            .listing-pagination .btn-pages { gap: 4px !important; flex-wrap: wrap; }
            .listing-pagination .btn-pages .wide-only { display: none !important; }
            .listing-pagination .compact-only { display: inline; }
            .listing-pagination .btn-pages .pagination-btn {
                flex: none;
                min-width: 38px;
                width: auto !important;
                height: 38px !important;
                font-size: 12px !important;
            }
        }
    }

    /* Keep Laravel and Livewire's own page links, buttons and event handlers. */
    @media (max-width: 991.98px) {
        nav ul.pagination {
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            gap: 4px;
            padding-inline: 0;
        }
        nav ul.pagination > .page-item { flex: 0 0 auto; margin: 0; }
        nav ul.pagination > .page-item > .page-link {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            min-width: 38px;
            min-height: 38px;
            width: auto;
            padding: 0 6px;
            margin: 0;
            font-size: 13px;
        }
        @supports selector(li:has(+ li)) {
            nav ul.pagination:has(> .active) > .page-item:not(:first-child, :last-child, .active, .active + li, :has(+ .active)),
            nav ul.pagination:has(> .active) > .page-item.disabled { display: none; }
        }
    }
</style>
