<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;

class ApiResponse
{
    public static function error(string $code, string $message, int $status, array $fields = []): JsonResponse
    {
        return response()->json([
            'error' => ['code' => $code, 'message' => $message, 'fields' => (object) $fields],
            'request_id' => request()->attributes->get('request_id'),
        ], $status);
    }

    public static function page(LengthAwarePaginator $page): JsonResponse
    {
        return response()->json(['data' => $page->items(), 'meta' => [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
        ]]);
    }
}
