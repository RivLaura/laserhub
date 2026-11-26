<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;

class AdminPagination
{
    public const int MAX_PAGE = 10_000;

    /**
     * @template TRow of array<string, mixed>
     *
     * @param  LengthAwarePaginator<int, TRow>  $paginator
     */
    public static function response(LengthAwarePaginator $paginator): JsonResponse
    {
        return response()->json([
            'data' => $paginator->items(),
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
            'first_page_url' => $paginator->url(1),
            'last_page_url' => $paginator->url(min($paginator->lastPage(), self::MAX_PAGE)),
            'prev_page_url' => $paginator->previousPageUrl(),
            'next_page_url' => $paginator->currentPage() < self::MAX_PAGE ? $paginator->nextPageUrl() : null,
        ]);
    }
}
