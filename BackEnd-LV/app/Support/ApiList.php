<?php

namespace App\Support;

use App\Http\Resources\DirectoryResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ApiList
{
    public static function page(Request $request, Builder $query, array $columns, string $resource, string $defaultSort = 'createdAt,desc'): JsonResponse
    {
        [$defaultField, $defaultDirection] = explode(',', $defaultSort);
        $sort = $request->query('sort');
        [$field, $direction] = array_pad(explode(',', is_string($sort) ? $sort : '', 2), 2, null);
        $column = $columns[$field] ?? $columns[$defaultField];
        $direction = in_array($direction, ['asc', 'desc'], true) ? $direction : $defaultDirection;

        $query->orderBy($column, $direction);
        if ($column !== 'id') {
            $query->orderBy('id', $direction);
        }

        $page = min(max($request->integer('page'), 0), 2147483646);
        $size = min(max($request->integer('size', 20), 1), 100);

        return ApiResponse::page($query->paginate($size, ['*'], 'page', $page + 1), $resource);
    }

    public static function search(Builder $query, Request $request, array $columns): void
    {
        $keyword = $request->query('keyword');
        if (is_string($keyword) && $keyword !== '') {
            $operator = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->whereAny($columns, $operator, "%{$keyword}%");
        }
    }

    public static function directory(Request $request, Builder $query): JsonResponse
    {
        self::search($query, $request, ['code', 'name']);
        if ($request->filled('isActive')) {
            $query->where('is_active', $request->boolean('isActive'));
        }

        return self::page($request, $query, [
            'id' => 'id', 'code' => 'code', 'name' => 'name', 'createdAt' => 'created_at', 'updatedAt' => 'updated_at',
        ], DirectoryResource::class, 'name,asc');
    }
}
