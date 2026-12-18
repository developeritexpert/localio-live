@if ($lastPage > 1)
    @php
        // The compact range is a subset of the desktop links. Render each URL only once.
        $start = max(1, min($currentPage - 3, $lastPage - 6));
        $pages = array_unique([1, ...range($start, min($lastPage, $start + 6)), $lastPage]);
        $compact = match (true) {
            $lastPage <= 5 => range(1, $lastPage),
            $currentPage <= 3 => [1, 2, 3, $lastPage],
            $currentPage >= $lastPage - 2 => [1, $lastPage - 2, $lastPage - 1, $lastPage],
            default => [1, $currentPage, $lastPage],
        };
        $previousDesktop = $previousCompact = 0;
    @endphp
    <nav class="listing-pagination" aria-label="{{ __('Pagination') }}">
        <div class="btn-pages">
            @if ($currentPage > 1)
                <a href="{{ $pageUrl($currentPage - 1) }}" rel="prev" aria-label="{{ __('Previous page') }}"
                   @if ($livePagination) wire:click.prevent="previousPage" @endif
                   class="pagination-btn pagination-arrow">
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                </a>
            @endif
            @foreach ($pages as $number)
                @php
                    $showCompact = in_array($number, $compact);
                    $desktopGap = $number > $previousDesktop + 1;
                    $compactGap = $showCompact && $number > $previousCompact + 1;
                    $previousDesktop = $number;
                    if ($showCompact) $previousCompact = $number;
                @endphp
                @if ($desktopGap || $compactGap)
                    <span aria-hidden="true" @class(['pagination-dots', 'compact-only' => !$desktopGap, 'wide-only' => !$compactGap])>&hellip;</span>
                @endif
                <a href="{{ $pageUrl($number) }}"
                   @if ($livePagination) wire:click.prevent="gotoPage({{ $number }})" @endif
                   @if ($number == $currentPage) aria-current="page" @endif
                   @class(['pagination-btn', 'active' => $number == $currentPage, 'wide-only' => !$showCompact])>
                    {{ $number }}
                </a>
            @endforeach
            @if ($currentPage < $lastPage)
                <a href="{{ $pageUrl($currentPage + 1) }}" rel="next" aria-label="{{ __('Next page') }}"
                   @if ($livePagination) wire:click.prevent="nextPage" @endif
                   class="pagination-btn pagination-arrow next">
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </a>
            @endif
        </div>
    </nav>
@endif
