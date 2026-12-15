<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\JwtTokens;
use App\Support\ApiException;
use App\Support\ApiInput;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    public function __construct(private readonly JwtTokens $tokens) {}

    public function login(Request $request): JsonResponse
    {
        $body = ApiInput::body($request);
        $login = is_string($body['login'] ?? null) ? $body['login'] : '';

        return DB::transaction(function () use ($request, $body, $login) {
            $user = User::where('email', $login)->lockForUpdate()->first()
                ?? User::where('username', $login)->lockForUpdate()->first();

            if (! $user?->checkPassword($body['password'] ?? null)) {
                throw new ApiException(401, 'INVALID_CREDENTIALS', 'Thông tin đăng nhập không hợp lệ.');
            }

            $this->requireActive($user);
            $user->update(['last_login_at' => now()]);

            return $this->tokenResponse($user, $request);
        });
    }

    public function refresh(Request $request): JsonResponse
    {
        $rawToken = $this->refreshTokenFrom($request);
        $userId = $this->tokens->subject($rawToken, 'refresh');

        if ($userId === null) {
            $this->invalidRefreshToken();
        }

        return DB::transaction(function () use ($rawToken, $userId, $request) {
            $user = User::lockForUpdate()->find($userId);
            $token = RefreshToken::where('token_hash', hash('sha256', $rawToken))->first();

            if (! $user || ! $token || $token->user_id !== $user->id || $token->revoked_at || $token->expires_at->isPast()) {
                $this->invalidRefreshToken();
            }

            $this->requireActive($user);
            $token->update(['revoked_at' => now()]);

            return $this->tokenResponse($user, $request);
        });
    }

    public function logout(Request $request): JsonResponse
    {
        $rawToken = $this->refreshTokenFrom($request);

        return DB::transaction(function () use ($request, $rawToken) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $token = RefreshToken::where('token_hash', hash('sha256', $rawToken))->first();

            if (! $token) {
                $this->invalidRefreshToken();
            }

            abort_unless($token->user_id === $user->id, 403);

            $token->revoked_at ??= now();
            $token->save();

            return ApiResponse::data(['message' => 'Đã đăng xuất.']);
        });
    }

    public function logoutAll(Request $request): JsonResponse
    {
        DB::transaction(function () use ($request) {
            $this->tokens->revokeAll(User::lockForUpdate()->findOrFail($request->user()->id));
        });

        return ApiResponse::data(['message' => 'Đã đăng xuất tất cả phiên.']);
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::data(new UserResource($request->user()->loadMissing('department')));
    }

    public function changePassword(Request $request): JsonResponse
    {
        $body = ApiInput::body($request);

        DB::transaction(function () use ($request, $body) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $this->requireActive($user);

            if (! $user->checkPassword($body['currentPassword'] ?? null)) {
                throw new ApiException(422, 'INVALID_PASSWORD', 'Mật khẩu hiện tại không đúng.');
            }

            $user->update(['password_hash' => User::hashPassword($body['newPassword'] ?? null)]);
            $this->tokens->revokeAll($user);
        });

        return ApiResponse::data(['message' => 'Đã đổi mật khẩu.']);
    }

    private function tokenResponse(User $user, Request $request): JsonResponse
    {
        return ApiResponse::data($this->tokens->issue($user, $request->userAgent()))->header('Cache-Control', 'no-store');
    }

    private function refreshTokenFrom(Request $request): string
    {
        $token = ApiInput::body($request)['refreshToken'] ?? null;
        if (! is_string($token) || $token === '') {
            $this->invalidRefreshToken();
        }

        return $token;
    }

    private function requireActive(User $user): void
    {
        if (! $user->is_active) {
            throw new ApiException(403, 'ACCOUNT_DISABLED', 'Tài khoản đã bị vô hiệu hóa.');
        }
    }

    private function invalidRefreshToken(): never
    {
        throw new ApiException(401, 'INVALID_REFRESH_TOKEN', 'Refresh token không hợp lệ hoặc đã hết hạn.');
    }
}
