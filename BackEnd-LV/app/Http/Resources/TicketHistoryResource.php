<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ticketId' => $this->ticket_id,
            'actor' => TicketResource::person($this->actor),
            'action' => $this->action,
            'fieldName' => $this->field_name,
            'oldValue' => $this->old_value,
            'newValue' => $this->new_value,
            'description' => $this->description,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
