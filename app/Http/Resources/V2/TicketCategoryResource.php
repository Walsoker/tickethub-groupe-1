<?php

namespace App\Http\Resources\V2;

use App\Models\TicketCategory;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TicketCategory
 */
class TicketCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            /** Prix au format { amount, currency } : amount en plus petite unité de la devise (ISO 4217). */
            'price' => Money::format($this->price, $this->currency),
            'remaining' => max(0, $this->quota - (int) $this->tickets_count),
        ];
    }
}
