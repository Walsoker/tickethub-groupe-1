<?php

namespace App\Models;

use App\Support\EventCatalogueCache;
use Database\Factories\TicketCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Catégorie de billets d'un événement (Standard, VIP…).
 * Places restantes = quota - nombre de billets émis.
 *
 * @property-read int $tickets_count
 */
#[Fillable(['event_id', 'name', 'price', 'currency', 'quota'])]
class TicketCategory extends Model
{
    /** @use HasFactory<TicketCategoryFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saved(fn () => EventCatalogueCache::flush());
        static::deleted(fn () => EventCatalogueCache::flush());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'quota' => 'integer',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }
}
