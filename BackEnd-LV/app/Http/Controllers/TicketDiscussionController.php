<?php

namespace App\Http\Controllers;

use App\Http\Resources\TicketCommentResource;
use App\Http\Resources\TicketHistoryResource;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\TicketStatus;
use App\Services\TicketChanges;
use App\Support\ApiException;
use App\Support\ApiInput;
use App\Support\ApiList;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TicketDiscussionController extends Controller
{
    private const SORT_COLUMNS = ['id' => 'id', 'createdAt' => 'created_at'];

    public function commentUpdates(Request $request): JsonResponse
    {
        $cursors = $request->query('readAfter');
        if (! is_array($cursors) || count($cursors) < 1 || count($cursors) > 100) {
            throw new ApiException(422, 'INVALID_READ_CURSOR', 'Cần cung cấp mốc đã đọc cho từ 1 đến 100 ticket.');
        }
        foreach ($cursors as $ticketId => $cursor) {
            if (! preg_match('/^[1-9][0-9]{0,17}$/D', (string) $ticketId)
                || ! is_string($cursor) || ! preg_match('/^(0|[1-9][0-9]{0,17})$/D', $cursor)) {
                throw new ApiException(422, 'INVALID_READ_CURSOR', 'ID ticket hoặc mốc bình luận đã đọc không hợp lệ.');
            }
        }

        $tickets = Ticket::visibleTo($request->user())->whereIn('id', array_keys($cursors))->get(['id', 'assignee_id']);
        if ($tickets->isEmpty()) {
            return ApiResponse::data([]);
        }
        $supportIds = $tickets->filter(fn (Ticket $ticket) => Gate::allows('support', $ticket))->modelKeys();
        $counts = TicketComment::query()->where('author_id', '!=', $request->user()->id)
            ->where(function ($query) use ($tickets, $cursors) {
                foreach ($tickets as $ticket) {
                    $query->orWhere(fn ($query) => $query->where('ticket_id', $ticket->id)->where('id', '>', $cursors[$ticket->id]));
                }
            })
            ->where(fn ($query) => $query->where('is_internal', false)->orWhereIn('ticket_id', $supportIds))
            ->select('ticket_id')->selectRaw('COUNT(*) as unread_count')->groupBy('ticket_id')->pluck('unread_count', 'ticket_id');

        return ApiResponse::data($tickets->map(fn (Ticket $ticket) => [
            'ticketId' => $ticket->id,
            'unreadCount' => (int) ($counts[$ticket->id] ?? 0),
        ])->values());
    }

    public function comments(Request $request, int $id): JsonResponse
    {
        $ticket = Ticket::findForApi($id);
        Gate::authorize('view', $ticket);

        $query = $ticket->comments()->getQuery()->with('author');
        if (Gate::denies('support', $ticket)) {
            $query->where('is_internal', false);
        }

        $sync = null;
        if ($request->has('readAfterId')) {
            $readAfter = $request->query('readAfterId');
            if (! is_string($readAfter) || ! preg_match('/^(0|[1-9][0-9]{0,17})$/D', $readAfter)) {
                throw new ApiException(422, 'INVALID_READ_CURSOR', 'Mốc bình luận đã đọc phải là số nguyên không âm.');
            }
            // Bound all counts and pagination to the same visible snapshot.
            $latestId = (string) ((clone $query)->max('id') ?? 0);
            $query->where('id', '<=', $latestId);
            $sync = [
                'latestId' => $latestId,
                'unreadCount' => (clone $query)->where('id', '>', $readAfter)->where('author_id', '!=', $request->user()->id)->count(),
                'canReadInternal' => Gate::allows('support', $ticket),
                'ticket' => (new TicketResource($ticket))->resolve($request),
            ];
        }
        $response = ApiList::page($request, $query, self::SORT_COLUMNS, TicketCommentResource::class, 'createdAt,asc');
        if ($sync !== null) {
            $response->setData([...$response->getData(true), 'sync' => $sync]);
        }

        return $response;
    }

    public function storeComment(Request $request, int $id, TicketChanges $changes): JsonResponse
    {
        $body = ApiInput::body($request);
        $internal = filter_var($body['isInternal'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($internal === null) {
            throw new ApiException(422, 'INVALID_COMMENT_VISIBILITY', 'Cần chỉ định bình luận công khai hoặc ghi chú nội bộ.');
        }

        return DB::transaction(function () use ($request, $id, $body, $internal, $changes) {
            $ticket = Ticket::findForApi($id, forUpdate: true);
            Gate::authorize('view', $ticket);
            $ticket->ensureEditable();
            Gate::authorize('comment', [$ticket, $internal]);

            $actor = $request->user();
            $comment = $ticket->comments()->create([
                'author_id' => $actor->id,
                'content' => $body['content'] ?? null,
                'is_internal' => $internal,
            ]);

            if (! $internal) {
                if ($actor->id === $ticket->requester_id && $ticket->status === TicketStatus::WaitingForUser) {
                    $changes->status($ticket, $actor, TicketStatus::InProgress);
                } elseif ($actor->id !== $ticket->requester_id && $ticket->first_responded_at === null) {
                    $ticket->update(['first_responded_at' => $comment->created_at]);
                }
            }

            return ApiResponse::data(new TicketCommentResource($comment->load('author')), 201);
        });
    }

    public function history(Request $request, int $id): JsonResponse
    {
        $ticket = Ticket::findForApi($id);
        Gate::authorize('view', $ticket);

        $query = $ticket->history()->getQuery()->with('actor');

        return ApiList::page($request, $query, self::SORT_COLUMNS, TicketHistoryResource::class, 'createdAt,asc');
    }
}
