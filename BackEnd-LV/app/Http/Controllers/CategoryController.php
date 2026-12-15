<?php

namespace App\Http\Controllers;

use App\Http\Resources\DirectoryResource;
use App\Models\Category;
use App\Models\RoleName;
use App\Support\ApiInput;
use App\Support\ApiList;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Category::query();
        if (! $request->user()->hasRole(RoleName::Admin)) {
            abort_if($request->filled('isActive') && ! $request->boolean('isActive'), 403);
            $query->where('is_active', true);
        }

        return ApiList::directory($request, $query);
    }

    public function store(Request $request): JsonResponse
    {
        $category = Category::create(ApiInput::attributes(ApiInput::body($request), ['code', 'name', 'description', 'isActive']));

        return ApiResponse::data(new DirectoryResource($category->refresh()), 201);
    }
}
