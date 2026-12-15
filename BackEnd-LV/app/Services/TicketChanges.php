<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use BackedEnum;
use DateTimeInterface;

class TicketChanges
{
    public function recordCreation(Ticket $ticket, User $actor): void
    {
        $this->record($ticket, $actor, 'CREATED', null, null, $ticket->status);
    }

    public function update(Ticket $ticket, User $actor, array $attributes, ?string $reason = null): void
    {
        $ticket->fill($attributes);

        foreach (array_keys($ticket->getDirty()) as $field) {
            if ($field === 'resolved_at') {
                continue;
            }

            $action = match ($field) {
                'status' => 'STATUS_CHANGED',
                'assignee_id' => $ticket->assignee_id === null ? 'UNASSIGNED' : 'ASSIGNED',
                default => 'UPDATED',
            };

            $this->record($ticket, $actor, $action, $field, $ticket->getOriginal($field), $ticket->getAttribute($field), $reason);
        }

        $ticket->save();
    }

    public function status(Ticket $ticket, User $actor, TicketStatus $status, ?string $reason = null): void
    {
        $attributes = ['status' => $status];
        if ($status === TicketStatus::Completed) {
            $attributes['resolved_at'] = now();
        }

        $this->update($ticket, $actor, $attributes, $reason);
    }

    private function record(Ticket $ticket, User $actor, string $action, ?string $field, mixed $before, mixed $after, ?string $reason = null): void
    {
        $ticket->history()->create([
            'actor_id' => $actor->id,
            'action' => $action,
            'field_name' => $field,
            'old_value' => $this->toText($before),
            'new_value' => $this->toText($after),
            'description' => $reason,
        ]);
    }

    private function toText(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof DateTimeInterface => $value->format(DATE_ATOM),
            default => (string) $value,
        };
    }
}
