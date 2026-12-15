<?php

namespace App\Http\Controllers;

use App\Http\Resources\DirectoryResource;
use App\Models\Department;
use App\Support\ApiException;
use App\Support\ApiInput;
use App\Support\ApiList;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepartmentController extends Controller
{
    private const FIELDS = ['code', 'name', 'description', 'isActive'];

    public function index(Request $request): JsonResponse
    {
        return ApiList::directory($request, Department::query());
    }

    public function store(Request $request): JsonResponse
    {
        $department = Department::create(ApiInput::attributes(ApiInput::body($request), self::FIELDS));

        return ApiResponse::data(new DirectoryResource($department->refresh()), 201);
    }

    public function show(int $id): JsonResponse
    {
        return ApiResponse::data(new DirectoryResource($this->findDepartment($id)));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $department = $this->findDepartment($id);
        $department->update(ApiInput::attributes(ApiInput::body($request), self::FIELDS));

        return ApiResponse::data(new DirectoryResource($department));
    }

    private function findDepartment(int $id): Department
    {
        return Department::find($id) ?? throw new ApiException(404, 'DEPARTMENT_NOT_FOUND', 'Không tìm thấy phòng ban.');
    }
}
