<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property OrderStatus $status
 * @property ?string $idempotency_key
 * @property ?string $request_hash
 * @property-read User $user
 * @property-read Event $event
 * @property-read ?Carbon $paid_at
 * @property-read Collection<int, Ticket> $tickets
 */
#[Fillable(['user_id', 'idempotency_key', 'request_hash', 'event_id', 'status', 'total', 'currency', 'paid_at'])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /**
     * BIL-404 : vrai quand la commande est renvoyée pour une clé d'idempotence déjà vue
     * (aucune commande créée). Ce n'est pas une colonne.
     */
    public bool $replayed = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'total' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
