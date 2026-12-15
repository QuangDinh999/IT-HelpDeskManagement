<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class KnowledgeArticle extends Model
{
    protected $guarded = [];

    public function scopeReadableBy(Builder $query, User $user): void
    {
        $query->whereNull('withdrawn_at');
        if (! $user->hasRole(RoleName::Admin) && ! $user->hasRole(RoleName::Technician)) {
            $query->where('visibility', 'ALL_AUTHENTICATED');
        }
    }
}
