<?php

namespace App\Models;

use App\Support\ApiException;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'department_id',
        'username',
        'email',
        'password_hash',
        'full_name',
        'phone',
        'is_active',
        'last_login_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password_hash',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'password_hash' => 'hashed',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function checkPassword(mixed $password): bool
    {
        return self::canHashPassword($password) && Hash::check($password, $this->password_hash);
    }

    public static function hashPassword(mixed $password): string
    {
        if (! self::canHashPassword($password)) {
            throw new ApiException(422, 'INVALID_PASSWORD', 'Mật khẩu phải có nội dung, tối đa 72 byte và không chứa ký tự NUL.');
        }

        return Hash::make($password);
    }

    private static function canHashPassword(mixed $password): bool
    {
        return is_string($password) && $password !== '' && strlen($password) <= 72 && ! str_contains($password, "\0");
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')->orderBy('roles.id');
    }

    public function hasRole(RoleName $role): bool
    {
        return $this->roles->contains('name', $role->value);
    }

    public function canRequestSupport(): bool
    {
        return $this->hasRole(RoleName::Admin) || ! $this->hasRole(RoleName::Technician);
    }
}
