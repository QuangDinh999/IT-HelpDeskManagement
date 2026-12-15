<?php

namespace App\Models;

use App\Support\ApiException;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    protected $fillable = [
        'ticket_code', 'requester_id', 'assignee_id', 'category_id', 'title', 'description',
        'status', 'priority', 'first_responded_at', 'resolved_at', 'due_at',
    ];

    protected $casts = [
        'status' => TicketStatus::class,
        'priority' => TicketPriority::class,
        'first_responded_at' => 'datetime',
        'resolved_at' => 'datetime',
        'due_at' => 'datetime',
    ];

    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->hasRole(RoleName::Admin)) {
            return;
        }

        $query->where(function (Builder $query) use ($user) {
            $query->where('requester_id', $user->id);
            if ($user->hasRole(RoleName::Technician)) {
                $query->orWhere('assignee_id', $user->id)
                    ->orWhere(fn (Builder $queue) => $queue->whereNull('assignee_id')->where('status', TicketStatus::New->value));
            }
        });
    }

    public static function findForApi(int $id, bool $forUpdate = false): self
    {
        $query = self::query();
        if ($forUpdate) {
            $query->lockForUpdate();
        }

        return $query->find($id) ?? throw new ApiException(404, 'TICKET_NOT_FOUND', 'Không tìm thấy ticket.');
    }

    public function ensureEditable(): void
    {
        if ($this->status->isTerminal()) {
            throw new ApiException(409, 'TICKET_NOT_EDITABLE', 'Ticket đã kết thúc.');
        }
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TicketComment::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(TicketHistory::class);
    }
}
