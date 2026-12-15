<?php

namespace App\Services;

use App\Http\Resources\UserResource;
use App\Models\RefreshToken;
use App\Models\User;
use DomainException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Str;
use LogicException;
use UnexpectedValueException;

class JwtTokens
{
    public function issue(User $user, ?string $deviceInfo): array
    {
        $accessTtl = config('jwt.access_ttl') * 60;
        $refreshTtl = config('jwt.refresh_ttl') * 60;

        if ($accessTtl < 1 || $refreshTtl <= $accessTtl) {
            throw new LogicException('JWT TTLs must be positive and the refresh TTL must exceed the access TTL.');
        }

        $accessToken = $this->encode($user, 'access', $accessTtl);
        $refreshToken = $this->encode($user, 'refresh', $refreshTtl);

        RefreshToken::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $refreshToken),
            'expires_at' => now()->addSeconds($refreshTtl),
            'device_info' => $deviceInfo === null ? null : Str::substr($deviceInfo, 0, 500),
        ]);

        return [
            'accessToken' => $accessToken,
            'refreshToken' => $refreshToken,
            'tokenType' => 'Bearer',
            'expiresIn' => $accessTtl,
            'user' => new UserResource($user->loadMissing('department', 'roles')),
        ];
    }

    public function subject(?string $token, string $type): ?int
    {
        if ($token === null || strlen($token) > 4096) {
            return null;
        }

        try {
            $claims = JWT::decode($token, new Key($this->signingKey(), 'HS256'));
        } catch (DomainException|UnexpectedValueException) {
            return null;
        }

        if (($claims->iss ?? null) !== config('app.url') || ($claims->type ?? null) !== $type || ! isset($claims->exp)) {
            return null;
        }

        $id = filter_var($claims->sub ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? null : $id;
    }

    public function revokeAll(User $user): void
    {
        RefreshToken::where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    private function encode(User $user, string $type, int $ttl): string
    {
        $issuedAt = now()->timestamp;

        return JWT::encode([
            'iss' => config('app.url'),
            'sub' => (string) $user->id,
            'iat' => $issuedAt,
            'exp' => $issuedAt + $ttl,
            'jti' => (string) Str::uuid(),
            'type' => $type,
        ], $this->signingKey(), 'HS256');
    }

    private function signingKey(): string
    {
        $key = config('jwt.secret');

        if (blank($key) && app()->environment('local', 'testing')) {
            $appKey = config('app.key');

            if (filled($appKey)) {
                $key = hash_hmac('sha256', 'helpdesk-jwt', $appKey, true);
            }
        }

        if (! is_string($key) || strlen($key) < 32) {
            throw new LogicException('JWT_SECRET must be at least 32 bytes.');
        }

        return $key;
    }
}
