<?php

namespace App\Http\Resources\V2;

use App\Models\Event;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Événement du catalogue, contrat v2 : les prix sont au format { amount, currency }.
 *
 * @mixin Event
 */
class EventResource extends JsonResource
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
            /** Prix minimum des catégories de billets, ou null si l'événement n'en a aucune. */
            'price_from' => $this->ticket_categories_min_price !== null
                ? Money::format($this->ticket_categories_min_price)
                : null,
            'venue' => [
                'id' => $this->venue->id,
                'name' => $this->venue->name,
                'city' => $this->venue->city,
            ],
        ];
    }
}
