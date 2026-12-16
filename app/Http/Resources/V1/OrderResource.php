<?php

namespace App\Http\Resources\V1;

use App\Models\Order;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'status' => $this->status,
            'total' => $this->total,
            'currency' => $this->currency,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'tickets' => $this->tickets->map(fn (Ticket $ticket): array => [
                'id' => $ticket->id,
                'ticket_category_id' => $ticket->ticket_category_id,
                'code' => $ticket->code,
                'holder_name' => $ticket->holder_name,
            ])->all(),
        ];
    }
}
