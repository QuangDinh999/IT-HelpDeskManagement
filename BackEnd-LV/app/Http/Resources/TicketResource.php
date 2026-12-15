<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ticketCode' => $this->ticket_code,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status->value,
            'priority' => $this->priority->value,
            'requester' => self::person($this->requester),
            'assignee' => self::person($this->assignee),
            'category' => $this->category->only(['id', 'code', 'name']),
            'firstRespondedAt' => $this->first_responded_at?->toIso8601String(),
            'resolvedAt' => $this->resolved_at?->toIso8601String(),
            'dueAt' => $this->due_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }

    public static function person(?User $user): ?array
    {
        return $user === null ? null : ['id' => $user->id, 'fullName' => $user->full_name];
    }
}
