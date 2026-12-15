<?php

namespace App\Http\Controllers;

use App\Http\Resources\RoleResource;
use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\RoleName;
use App\Models\User;
use App\Services\JwtTokens;
use App\Support\ApiException;
use App\Support\ApiInput;
use App\Support\ApiList;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    private const FIELDS = ['username', 'email', 'fullName', 'phone', 'departmentId'];

    public function index(Request $request): JsonResponse
    {
        $query = User::with('department', 'roles');
        ApiList::search($query, $request, ['username', 'email', 'full_name']);

        if ($departmentId = $request->integer('departmentId')) {
            $query->where('department_id', $departmentId);
        }
        if ($roleId = $request->integer('roleId')) {
            $query->whereHas('roles', fn (Builder $query) => $query->whereKey($roleId));
        }
        if ($request->filled('isActive')) {
            $query->where('is_active', $request->boolean('isActive'));
        }

        return ApiList::page($request, $query, [
            'id' => 'id', 'username' => 'username', 'fullName' => 'full_name', 'email' => 'email',
            'createdAt' => 'created_at', 'updatedAt' => 'updated_at', 'lastLoginAt' => 'last_login_at',
        ], UserResource::class);
    }

    public function store(Request $request): JsonResponse
    {
        $body = ApiInput::body($request);
        $roleIds = $this->roleIds($body);
        $attributes = ApiInput::attributes($body, self::FIELDS) + ['password_hash' => User::hashPassword($body['password'] ?? null)];

        return DB::transaction(function () use ($attributes, $roleIds) {
            $user = User::create($attributes);
            $user->roles()->sync($roleIds);

            return $this->response($user->refresh(), 201);
        });
    }

    public function show(int $id): JsonResponse
    {
        return $this->response($this->findUser(User::query(), $id));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $this->findUser(User::query(), $id);
        $user->update(ApiInput::attributes(ApiInput::body($request), self::FIELDS));

        return $this->response($user);
    }

    public function status(Request $request, int $id, JwtTokens $tokens): JsonResponse
    {
        $isActive = ApiInput::body($request)['isActive'] ?? null;
        if (! in_array($isActive, [true, false, 1, 0, '1', '0'], true)) {
            throw new ApiException(422, 'ACCOUNT_STATUS_REQUIRED', 'Cần chỉ định trạng thái tài khoản.');
        }

        return DB::transaction(function () use ($id, $isActive, $tokens) {
            $adminRole = $this->lockAdminRole();
            $user = $this->findUser(User::lockForUpdate(), $id);

            if (! $isActive) {
                $this->ensureAnotherAdmin($user, $adminRole);
                $tokens->revokeAll($user);
            }

            $user->update(['is_active' => (bool) $isActive]);

            return $this->response($user);
        });
    }

    public function replaceRoles(Request $request, int $id): JsonResponse
    {
        $roleIds = $this->roleIds(ApiInput::body($request));

        return DB::transaction(function () use ($id, $roleIds) {
            $adminRole = $this->lockAdminRole();
            $user = $this->findUser(User::lockForUpdate(), $id);

            if (! in_array($adminRole->id, $roleIds, true)) {
                $this->ensureAnotherAdmin($user, $adminRole);
            }

            $user->roles()->sync($roleIds);

            return $this->response($user);
        });
    }

    public function roles(): JsonResponse
    {
        return ApiResponse::data(RoleResource::collection(Role::orderBy('id')->get()));
    }

    private function lockAdminRole(): Role
    {
        return Role::where('name', RoleName::Admin->value)->lockForUpdate()->firstOrFail();
    }

    private function roleIds(array $body): array
    {
        $roles = $body['roleIds'] ?? [];
        if (! is_array($roles) || $roles === []) {
            throw new ApiException(422, 'ROLE_REQUIRED', 'Tài khoản cần ít nhất một vai trò.');
        }

        $ids = array_map(fn ($id) => filter_var($id, FILTER_VALIDATE_INT), array_values($roles));
        if (in_array(false, $ids, true)) {
            throw new ApiException(422, 'INVALID_ROLE', 'Vai trò phải được chỉ định bằng ID.');
        }

        return $ids;
    }

    private function ensureAnotherAdmin(User $user, Role $adminRole): void
    {
        if (! $user->is_active || ! $user->roles()->whereKey($adminRole->id)->exists()) {
            return;
        }

        $hasAnotherAdmin = User::whereKeyNot($user->id)->where('is_active', true)
            ->whereRelation('roles', 'roles.id', $adminRole->id)->exists();

        if (! $hasAnotherAdmin) {
            throw new ApiException(409, 'LAST_ACTIVE_ADMIN', 'Hệ thống phải có ít nhất một quản trị viên hoạt động.');
        }
    }

    private function findUser(Builder $query, int $id): User
    {
        return $query->find($id) ?? throw new ApiException(404, 'USER_NOT_FOUND', 'Không tìm thấy người dùng.');
    }

    private function response(User $user, int $status = 200): JsonResponse
    {
        return ApiResponse::data(new UserResource($user->load('department', 'roles')), $status);
    }
}
