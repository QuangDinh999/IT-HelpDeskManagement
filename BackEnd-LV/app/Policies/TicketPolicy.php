<?php

namespace App\Policies;

use App\Models\RoleName;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;

class TicketPolicy
{
    public function view(User $user, Ticket $ticket): bool
    {
        return $ticket->requester_id === $user->id || $this->support($user, $ticket)
            || ($user->hasRole(RoleName::Technician) && $ticket->status === TicketStatus::New && $ticket->assignee_id === null);
    }

    public function update(User $user, Ticket $ticket): bool
    {
        return $user->hasRole(RoleName::Admin)
            || (! $user->hasRole(RoleName::Technician) && $ticket->requester_id === $user->id && $ticket->status->isBeforeProcessing());
    }

    public function support(User $user, Ticket $ticket): bool
    {
        return $user->hasRole(RoleName::Admin)
            || ($user->hasRole(RoleName::Technician) && $ticket->assignee_id === $user->id);
    }

    public function assign(User $user, Ticket $ticket, ?int $assigneeId): bool
    {
        if ($user->hasRole(RoleName::Admin)) {
            return true;
        }

        return $user->hasRole(RoleName::Technician) && $assigneeId !== null
            && ($ticket->assignee_id === $user->id
                || ($ticket->status === TicketStatus::New && $ticket->assignee_id === null && $assigneeId === $user->id));
    }

    public function changeStatus(User $user, Ticket $ticket, TicketStatus $status): bool
    {
        if ($status === TicketStatus::Cancelled) {
            return $user->hasRole(RoleName::Admin)
                || ($ticket->requester_id === $user->id && $ticket->status->isBeforeProcessing());
        }

        return $this->support($user, $ticket);
    }

    public function comment(User $user, Ticket $ticket, bool $internal): bool
    {
        return $this->support($user, $ticket) || (! $internal && $ticket->requester_id === $user->id);
    }
}
