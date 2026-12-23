@php
    $windowed = isset($businessPagination);
    $end = $windowed ? $businessPagination->windowEnd : $lastPage;
    $hasNext = $windowed ? $businessPagination->hasMorePages() : $currentPage < $end;
@endphp
@if ($windowed ? ($businessPagination->isNotEmpty() && ($currentPage > 1 || $hasNext)) : $end > 1)
    @php
        // Only link to verified pages. Reviews retain their existing last-page shortcut.
        $start = max(1, min($currentPage - 3, $end - 6));
        $pages = array_unique([1, ...range($start, min($end, $start + 6))]);
        if ($windowed) {
            $compactStart = max(1, min($currentPage - 1, $end - 2));
            $compact = range($compactStart, min($end, $compactStart + 2));
        } else {
            $pages = array_unique([...$pages, $end]);
            $compact = match (true) {
                $end <= 5 => range(1, $end),
                $currentPage <= 3 => [1, 2, 3, $end],
                $currentPage >= $end - 2 => [1, $end - 2, $end - 1, $end],
                default => [1, $currentPage, $end],
            };
        }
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
                    $compactGap = !$windowed && $showCompact && $number > $previousCompact + 1;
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
            @if ($windowed && ($businessPagination->continues || $end > $previousCompact))
                <span aria-hidden="true" @class(['pagination-dots', 'compact-only' => !$businessPagination->continues])>&hellip;</span>
            @endif
            @if ($hasNext)
                <a href="{{ $pageUrl($currentPage + 1) }}" rel="next" aria-label="{{ __('Next page') }}"
                   @if ($livePagination) wire:click.prevent="nextPage" @endif
                   class="pagination-btn pagination-arrow next">
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </a>
            @endif
        </div>
    </nav>
@endif
