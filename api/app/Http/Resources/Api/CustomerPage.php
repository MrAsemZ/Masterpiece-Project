<?php

namespace App\Http\Resources\Api;

use Illuminate\Pagination\LengthAwarePaginator;

class CustomerPage
{
    public static function make(LengthAwarePaginator $page, callable $transform): array
    {
        return [
            'data' => $page->getCollection()->map($transform)->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ];
    }
}
