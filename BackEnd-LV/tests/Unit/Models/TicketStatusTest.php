<?php

namespace Tests\Unit\Models;

use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Support\ApiException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TicketStatusTest extends TestCase
{
    #[DataProvider('transitions')]
    public function test_only_workflow_transitions_are_allowed(TicketStatus $from, TicketStatus $to, bool $allowed): void
    {
        self::assertSame($allowed, $from->canTransitionTo($to));
    }

    public static function transitions(): iterable
    {
        // Assignment/unassignment uses the assignee endpoint, not status changes.
        $allowed = [
            'NEW' => ['CANCELLED'],
            'ASSIGNED' => ['IN_PROGRESS', 'CANCELLED'],
            'IN_PROGRESS' => ['WAITING_FOR_USER', 'COMPLETED', 'CANCELLED'],
            'WAITING_FOR_USER' => ['IN_PROGRESS', 'CANCELLED'],
            'COMPLETED' => [],
            'CANCELLED' => [],
        ];
        foreach (TicketStatus::cases() as $from) {
            foreach (TicketStatus::cases() as $to) {
                yield $from->value.' to '.$to->value => [$from, $to, in_array($to->value, $allowed[$from->value], true)];
            }
        }
    }

    #[DataProvider('states')]
    public function test_lifecycle_flags_and_editability(TicketStatus $status, bool $terminal, bool $early): void
    {
        self::assertSame($terminal, $status->isTerminal());
        self::assertSame($early, $status->isBeforeProcessing());
        $ticket = new Ticket(['status' => $status]);
        if (! $terminal) {
            $ticket->ensureEditable();
            self::assertSame($status, $ticket->status);

            return;
        }
        try {
            $ticket->ensureEditable();
            self::fail('A terminal ticket must reject further mutations.');
        } catch (ApiException $exception) {
            self::assertSame(409, $exception->status);
            self::assertSame('TICKET_NOT_EDITABLE', $exception->errorCode);
        }
    }

    public static function states(): iterable
    {
        yield 'new' => [TicketStatus::New, false, true];
        yield 'assigned' => [TicketStatus::Assigned, false, true];
        yield 'processing' => [TicketStatus::InProgress, false, false];
        yield 'waiting' => [TicketStatus::WaitingForUser, false, false];
        yield 'completed' => [TicketStatus::Completed, true, false];
        yield 'cancelled' => [TicketStatus::Cancelled, true, false];
    }
}
