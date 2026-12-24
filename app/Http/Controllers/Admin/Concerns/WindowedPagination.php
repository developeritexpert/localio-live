<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Http\Request;

trait WindowedPagination
{
    private const DEFAULT_PER_PAGE = 10;
    private const ALLOWED_PER_PAGE = [10, 20, 100, 500];

    protected function resolvePerPage(Request $request): int
    {
        $perPage = (int) $request->get('per_page', self::DEFAULT_PER_PAGE);
        return in_array($perPage, self::ALLOWED_PER_PAGE, true) ? $perPage : self::DEFAULT_PER_PAGE;
    }

    /**
     * Windowed lookahead pagination:
     * - Zero COUNT(*) queries (never scans the whole table).
     * - Fetches only perPage + 1 rows for the current page.
     * - When perPage <= 20 and more pages exist, probes up to 4 pages ahead
     *   using a tiny ID-only PK scan (<= 81 integers) to build rolling page buttons
     *   (e.g. 1 2 3 4 5, then 3 4 5 6 7) without computing a global last page.
     */
    protected function paginateWindowed($query, int $perPage, Request $request): array
    {
        $currentPage = max(1, (int) $request->get('page', 1));
        $paginator = (clone $query)
            ->orderBy('id', 'asc')
            ->simplePaginate($perPage, ['*'], 'page', $currentPage)
            ->withQueryString();

        $windowPages = [];
        $hasMoreBeyondWindow = false;
        $hasNext = $paginator->hasMorePages();

        $startPage = max(1, $currentPage - 2);
        $endPage = $currentPage;

        if ($hasNext) {
            $maxEnd = max(5, $currentPage + 2);
            $aheadNeeded = max(1, $maxEnd - $currentPage);

            if ($perPage <= 20 && $paginator->isNotEmpty()) {
                $lastId = (int) $paginator->last()->id;
                $probeLimit = ($aheadNeeded * $perPage) + 1;
                $table = $query->getModel()->getTable();
                $extraCount = (clone $query)
                    ->setEagerLoads([])
                    ->select("{$table}.id")
                    ->where("{$table}.id", '>', $lastId)
                    ->orderBy("{$table}.id", 'asc')
                    ->limit($probeLimit)
                    ->toBase()
                    ->get()
                    ->count();

                $extraPages = (int) ceil(min($extraCount, $aheadNeeded * $perPage) / $perPage);
                $endPage = max($currentPage + 1, $currentPage + $extraPages);
                $hasMoreBeyondWindow = $extraCount > ($aheadNeeded * $perPage);
            } else {
                // For large page sizes (100 / 500), avoid any extra probe query.
                $endPage = $currentPage + 1;
                $hasMoreBeyondWindow = true;
            }
        }

        if (($endPage - $startPage) < 4) {
            $startPage = max(1, $endPage - 4);
        }

        for ($p = $startPage; $p <= $endPage; $p++) {
            $windowPages[] = $p;
        }

        return [
            'paginator' => $paginator,
            'window' => [
                'current' => $currentPage,
                'pages' => $windowPages,
                'has_prev' => $currentPage > 1,
                'has_next' => $hasNext,
                'has_more_beyond' => $hasMoreBeyondWindow,
                'show_leading_ellipsis' => $startPage > 2,
                'show_first' => $startPage > 1,
            ],
        ];
    }
}
