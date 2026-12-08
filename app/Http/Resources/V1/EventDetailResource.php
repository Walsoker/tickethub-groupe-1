<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'category' => $this->category,
            'starts_at' => $this->starts_at->toIso8601String(),
            'ticket_categories' => TicketCategoryResource::collection(
                $this->whenLoaded('ticketCategories')
            ),
        ];
    }
}
