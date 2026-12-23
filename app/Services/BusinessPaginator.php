<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

final class BusinessPaginator extends Paginator
{
    public int $windowEnd;
    public bool $continues;

    // SQL rankings return IDs only. PHP-only sorts supply their already ordered collection.
    public static function window(Builder|Collection $ranking, int $page, int $perPage): self
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;
        $width = max(4, 8 - $page);
        $limit = $width * $perPage;

        // One extra ID beyond the visible window verifies the trailing ellipsis.
        if (!is_int($offset)) {
            $items = collect();
        } elseif ($ranking instanceof Builder) {
            $items = $ranking->offset($offset)->limit($limit + 1)->pluck('id');
        } else {
            $items = $ranking->slice($offset, $limit + 1)->values();
        }

        $window = new self($items->take($perPage), $perPage, $page, [
            'path' => request()->url(),
            'query' => request()->query(),
        ]);
        $window->hasMorePagesWhen($items->count() > $perPage);
        $window->continues = $items->count() > $limit;
        $window->windowEnd = $page + intdiv(max(0, min($limit, $items->count()) - 1), $perPage);

        return $window;
    }
}
