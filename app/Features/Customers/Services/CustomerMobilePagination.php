<?php

namespace App\Features\Customers\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class CustomerMobilePagination
{
    public static function page(LengthAwarePaginator $page, callable $map): array
    {
        return ['items' => collect($page->items())->map($map)->values()->all(),
            'page' => $page->currentPage(), 'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(), 'total' => $page->total()];
    }
}
