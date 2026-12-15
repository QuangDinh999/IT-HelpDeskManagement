<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'email' => $this->email,
            'fullName' => $this->full_name,
            'phone' => $this->phone,
            'isActive' => $this->is_active,
            'lastLoginAt' => $this->last_login_at?->toIso8601String(),
            'department' => $this->department->only(['id', 'code', 'name']),
            'roles' => $this->roles->map->only(['id', 'name']),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
