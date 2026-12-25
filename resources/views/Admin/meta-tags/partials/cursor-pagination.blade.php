@php
    $allowedSizes = $allowedPerPage ?? [10, 20, 100, 500];
    $currentPerPage = $perPage ?? 10;
    $pageItemCount = $paginator->count();
    $label = $itemLabel ?? 'records';
    $baseQuery = request()->except(['cursor', 'page', 'per_page']);

    $win = $paginationWindow ?? [
        'current' => method_exists($paginator, 'currentPage') ? $paginator->currentPage() : 1,
        'pages' => [method_exists($paginator, 'currentPage') ? $paginator->currentPage() : 1],
        'has_prev' => !$paginator->onFirstPage(),
        'has_next' => $paginator->hasMorePages(),
        'has_more_beyond' => false,
        'show_leading_ellipsis' => false,
        'show_first' => false,
    ];

    $pageUrl = static function (int $pageNum) use ($baseQuery): string {
        $params = array_merge($baseQuery, ['page' => $pageNum]);
        return url()->current() . '?' . http_build_query($params);
    };
@endphp

<div class="d-flex flex-wrap align-items-center gap-3">
    <div class="d-inline-flex align-items-center gap-2">
        <select
            id="metaPerPageSelect"
            class="form-select form-select-sm w-auto"
            aria-label="Records per page"
            onchange="const params = new URLSearchParams(@js($baseQuery)); params.set('per_page', this.value); params.set('page', '1'); window.location.search = params.toString();"
        >
            @foreach ($allowedSizes as $size)
                <option value="{{ $size }}" {{ (int) $currentPerPage === (int) $size ? 'selected' : '' }}>{{ $size }} per page</option>
            @endforeach
        </select>
        <span class="text-muted small text-nowrap">
            Showing {{ $pageItemCount }} {{ $label }}
        </span>
    </div>

    <nav aria-label="Pagination" class="meta-window-pagination">
        <ul class="pagination mb-0">
            {{-- Previous Arrow --}}
            @if ($win['has_prev'])
                <li class="page-item">
                    <a class="page-link" href="{{ $pageUrl($win['current'] - 1) }}" rel="prev" aria-label="Previous">&lsaquo;</a>
                </li>
            @else
                <li class="page-item disabled" aria-disabled="true" aria-label="Previous">
                    <span class="page-link" aria-hidden="true">&lsaquo;</span>
                </li>
            @endif

            {{-- First page shortcut when window has scrolled past page 1 --}}
            @if (!empty($win['show_first']))
                <li class="page-item">
                    <a class="page-link" href="{{ $pageUrl(1) }}">1</a>
                </li>
                @if (!empty($win['show_leading_ellipsis']))
                    <li class="page-item disabled" aria-disabled="true">
                        <span class="page-link">...</span>
                    </li>
                @endif
            @endif

            {{-- Rolling numbered page buttons (no global COUNT required) --}}
            @foreach ($win['pages'] as $pageNum)
                @if ((int) $pageNum === (int) $win['current'])
                    <li class="page-item active" aria-current="page">
                        <span class="page-link">{{ $pageNum }}</span>
                    </li>
                @else
                    <li class="page-item">
                        <a class="page-link" href="{{ $pageUrl((int) $pageNum) }}">{{ $pageNum }}</a>
                    </li>
                @endif
            @endforeach

            {{-- Trailing ellipsis when more pages exist beyond the lookahead window --}}
            @if (!empty($win['has_more_beyond']))
                <li class="page-item disabled" aria-disabled="true">
                    <span class="page-link">...</span>
                </li>
            @endif

            {{-- Next Arrow --}}
            @if ($win['has_next'])
                <li class="page-item">
                    <a class="page-link" href="{{ $pageUrl($win['current'] + 1) }}" rel="next" aria-label="Next">&rsaquo;</a>
                </li>
            @else
                <li class="page-item disabled" aria-disabled="true" aria-label="Next">
                    <span class="page-link" aria-hidden="true">&rsaquo;</span>
                </li>
            @endif
        </ul>
    </nav>
</div>

@once
    <style>
        .meta-window-pagination .pagination {
            margin-bottom: 0;
        }
        .meta-window-pagination .page-link {
            min-width: 36px;
            text-align: center;
        }
    </style>
@endonce
