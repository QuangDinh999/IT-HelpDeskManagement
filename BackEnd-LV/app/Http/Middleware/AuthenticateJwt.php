<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\JwtTokens;
use App\Support\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateJwt
{
    public function __construct(private readonly JwtTokens $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        $userId = $this->tokens->subject($request->bearerToken(), 'access');
        $user = $userId ? User::with('roles')->find($userId) : null;
        abort_unless($user, 401);

        if (! $user->is_active) {
            throw new ApiException(403, 'ACCOUNT_DISABLED', 'Tài khoản đã bị vô hiệu hóa.');
        }

        auth()->setUser($user);

        return $next($request);
    }
}
