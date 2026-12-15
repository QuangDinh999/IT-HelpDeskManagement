<?php

namespace App\Http\Controllers;

use App\Http\Resources\TicketAssigneeResource;
use App\Http\Resources\TicketResource;
use App\Models\Category;
use App\Models\RoleName;
use App\Models\Ticket;
use App\Models\TicketPriority;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\TicketChanges;
use App\Support\ApiException;
use App\Support\ApiInput;
use App\Support\ApiList;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class TicketController extends Controller
{
    private const RELATIONS = ['requester', 'assignee', 'category'];

    private const FIELDS = ['title', 'description', 'categoryId', 'priority'];

    public function __construct(private readonly TicketChanges $changes) {}

    public function index(Request $request): JsonResponse
    {
        $query = Ticket::visibleTo($request->user())->with(self::RELATIONS);
        ApiList::search($query, $request, ['ticket_code', 'title', 'description']);

        foreach (['status' => 'status', 'priority' => 'priority', 'categoryId' => 'category_id', 'assigneeId' => 'assignee_id'] as $field => $column) {
            if (is_scalar($value = $request->query($field))) {
                $query->where($column, $value);
            }
        }

        if (is_string($from = $request->query('createdFrom')) && $from !== '') {
            $query->where('created_at', '>=', Carbon::parse($from)->utc());
        }
        if (is_string($to = $request->query('createdTo')) && $to !== '') {
            $end = Carbon::parse($to)->utc();
            $dateOnly = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $to);
            $query->where('created_at', $dateOnly ? '<' : '<=', $dateOnly ? $end->addDay() : $end);
        }

        return ApiList::page($request, $query, [
            'id' => 'id', 'ticketCode' => 'ticket_code', 'title' => 'title', 'status' => 'status',
            'priority' => 'priority', 'createdAt' => 'created_at', 'updatedAt' => 'updated_at', 'dueAt' => 'due_at',
        ], TicketResource::class);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->canRequestSupport(), 403);
        $attributes = ApiInput::attributes(ApiInput::body($request), self::FIELDS);
        $attributes['priority'] = $this->priority($attributes['priority'] ?? null, $actor->hasRole(RoleName::Admin));

        return DB::transaction(function () use ($attributes, $actor) {
            $this->requireActiveCategory($attributes['category_id'] ?? null);

            // The row ID is allocated by the database, including when requests create tickets concurrently.
            $ticket = Ticket::create($attributes + [
                'requester_id' => $actor->id,
                'status' => TicketStatus::New,
                'ticket_code' => 'TMP-'.Str::random(24),
            ]);
            $ticket->update(['ticket_code' => sprintf('HD-%s-%06d', $ticket->created_at->year, $ticket->id)]);
            $this->changes->recordCreation($ticket, $actor);

            return $this->response($ticket, 201);
        });
    }

    public function show(int $id): JsonResponse
    {
        $ticket = Ticket::findForApi($id);
        Gate::authorize('view', $ticket);

        return $this->response($ticket);
    }

    public function assignees(Request $request, int $id): JsonResponse
    {
        $ticket = Ticket::findForApi($id);
        Gate::authorize('view', $ticket);
        Gate::authorize('support', $ticket);
        $ticket->ensureEditable();

        $query = User::query()->where('is_active', true)
            ->whereRelation('roles', 'name', RoleName::Technician->value)
            ->with('department:id,name')->select(['id', 'full_name', 'department_id']);
        if ($ticket->assignee_id !== null) {
            $query->whereKeyNot($ticket->assignee_id);
        }
        ApiList::search($query, $request, ['full_name']);

        return ApiList::page($request, $query, ['id' => 'id', 'fullName' => 'full_name'], TicketAssigneeResource::class, 'fullName,asc');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $attributes = ApiInput::attributes(ApiInput::body($request), [...self::FIELDS, 'dueAt']);

        return DB::transaction(function () use ($request, $id, $attributes) {
            $ticket = Ticket::findForApi($id, forUpdate: true);
            Gate::authorize('view', $ticket);
            $ticket->ensureEditable();
            Gate::authorize('update', $ticket);

            $admin = $request->user()->hasRole(RoleName::Admin);
            abort_if(array_key_exists('due_at', $attributes) && ! $admin, 403);
            if (isset($attributes['due_at'])) {
                $attributes['due_at'] = Carbon::parse($attributes['due_at'])->utc();
            }
            if (array_key_exists('priority', $attributes)) {
                $attributes['priority'] = $this->priority($attributes['priority'], $admin || $ticket->priority === TicketPriority::Urgent);
            }

            if (array_key_exists('category_id', $attributes) && $attributes['category_id'] != $ticket->category_id) {
                $this->requireActiveCategory($attributes['category_id']);
            }

            $this->changes->update($ticket, $request->user(), $attributes);

            return $this->response($ticket);
        });
    }

    public function assign(Request $request, int $id): JsonResponse
    {
        $body = ApiInput::body($request);
        $assigneeId = isset($body['assigneeId']) ? filter_var($body['assigneeId'], FILTER_VALIDATE_INT) : null;
        if (! array_key_exists('assigneeId', $body) || $assigneeId === false) {
            throw new ApiException(422, 'INVALID_ASSIGNEE', 'Cần gửi ID kỹ thuật viên hoặc null để hủy phân công.');
        }

        return DB::transaction(function () use ($request, $id, $assigneeId) {
            $ticket = Ticket::findForApi($id, forUpdate: true);
            Gate::authorize('view', $ticket);
            $ticket->ensureEditable();
            Gate::authorize('assign', [$ticket, $assigneeId]);

            if ($assigneeId !== null) {
                $assignee = User::lockForUpdate()->find($assigneeId);
                if (! $assignee || ! $assignee->is_active || ! $assignee->hasRole(RoleName::Technician)) {
                    throw new ApiException(422, 'INVALID_ASSIGNEE', 'Người phụ trách phải là kỹ thuật viên đang hoạt động.');
                }
            }

            $status = match (true) {
                $ticket->status === TicketStatus::New && $assigneeId !== null => TicketStatus::Assigned,
                $ticket->status === TicketStatus::Assigned && $assigneeId === null => TicketStatus::New,
                $assigneeId !== null => $ticket->status,
                default => throw new ApiException(409, 'TICKET_NOT_EDITABLE', 'Chỉ có thể hủy phân công khi ticket ở trạng thái ASSIGNED.'),
            };

            $this->changes->update($ticket, $request->user(), ['assignee_id' => $assigneeId, 'status' => $status]);

            return $this->response($ticket);
        });
    }

    public function status(Request $request, int $id): JsonResponse
    {
        $body = ApiInput::body($request);
        $status = TicketStatus::tryFrom(is_string($body['status'] ?? null) ? $body['status'] : '')
            ?? throw new ApiException(422, 'INVALID_STATUS', 'Trạng thái ticket không hợp lệ.');
        $reason = is_string($body['reason'] ?? null) ? $body['reason'] : null;
        if ($status === TicketStatus::Cancelled && blank($reason)) {
            throw new ApiException(422, 'CANCELLATION_REASON_REQUIRED', 'Cần lý do để hủy ticket.');
        }

        return DB::transaction(function () use ($request, $id, $reason, $status) {
            $ticket = Ticket::findForApi($id, forUpdate: true);
            Gate::authorize('view', $ticket);

            if (! $ticket->status->canTransitionTo($status)) {
                throw new ApiException(409, 'INVALID_STATUS_TRANSITION', 'Không thể chuyển sang trạng thái yêu cầu.');
            }

            Gate::authorize('changeStatus', [$ticket, $status]);
            $this->changes->status($ticket, $request->user(), $status, $reason);

            return $this->response($ticket);
        });
    }

    private function requireActiveCategory(mixed $id): void
    {
        if (! is_scalar($id) || ! Category::whereKey($id)->where('is_active', true)->sharedLock()->first()) {
            throw new ApiException(422, 'CATEGORY_UNAVAILABLE', 'Danh mục phải tồn tại và đang hoạt động.');
        }
    }

    private function priority(mixed $value, bool $canSetUrgent): TicketPriority
    {
        $priority = TicketPriority::tryFrom(is_string($value) ? $value : '')
            ?? throw new ApiException(422, 'INVALID_PRIORITY', 'Mức ưu tiên không hợp lệ.');
        if (! $canSetUrgent && $priority === TicketPriority::Urgent) {
            throw new ApiException(422, 'PRIORITY_NOT_ALLOWED', 'Bạn không có quyền đặt mức URGENT.');
        }

        return $priority;
    }

    private function response(Ticket $ticket, int $status = 200): JsonResponse
    {
        return ApiResponse::data(new TicketResource($ticket->load(self::RELATIONS)), $status);
    }
}
