<?php

namespace App\Models;

enum TicketStatus: string
{
    case New = 'NEW';
    case Assigned = 'ASSIGNED';
    case InProgress = 'IN_PROGRESS';
    case WaitingForUser = 'WAITING_FOR_USER';
    case Completed = 'COMPLETED';
    case Cancelled = 'CANCELLED';

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::New => [self::Cancelled],
            self::Assigned => [self::InProgress, self::Cancelled],
            self::InProgress => [self::WaitingForUser, self::Completed, self::Cancelled],
            self::WaitingForUser => [self::InProgress, self::Cancelled],
            self::Completed, self::Cancelled => [],
        }, true);
    }

    public function isTerminal(): bool
    {
        return $this === self::Completed || $this === self::Cancelled;
    }

    public function isBeforeProcessing(): bool
    {
        return $this === self::New || $this === self::Assigned;
    }
}
