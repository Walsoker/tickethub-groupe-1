<?php

namespace App\Models;

use App\Enums\EventCategory;
use App\Enums\EventStatus;
use App\Support\EventCatalogueCache;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

/**
 * @property EventStatus $status
 * @property ?string $cancellation_batch_id
 * @property-read Venue $venue
 * @property-read Carbon $starts_at
 * @property-read ?Carbon $ends_at
 * @property-read int|string|null $ticket_categories_min_price
 */
#[Fillable(['organizer_id', 'venue_id', 'title', 'description', 'category', 'status', 'cancellation_batch_id', 'starts_at', 'ends_at'])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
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
            'category' => EventCategory::class,
            'status' => EventStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function ticketCategories(): HasMany
    {
        return $this->hasMany(TicketCategory::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function tickets(): HasManyThrough
    {
        return $this->hasManyThrough(Ticket::class, TicketCategory::class);
    }

    /**
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', EventStatus::Published->value);
    }

    /**
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        $query->where('starts_at', '>', now());
    }

    /**
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function inCity(Builder $query, string $city): void
    {
        $query->whereHas('venue', fn (Builder $venue) => $venue->where('city', $city));
    }

    /**
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function inCategory(Builder $query, EventCategory $category): void
    {
        $query->where('category', $category->value);
    }

    /**
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function startsAfter(Builder $query, string $date): void
    {
        $query->where('starts_at', '>=', Carbon::parse($date));
    }

    /**
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function startsBefore(Builder $query, string $date): void
    {
        $before = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1
            ? Carbon::parse($date)->endOfDay()
            : Carbon::parse($date);

        $query->where('starts_at', '<=', $before);
    }

    /**
     * Garde les événements dont au moins UNE catégorie de billets respecte
     * à la fois le budget et la disponibilité demandés (BIL-204).
     * Les deux conditions sont dans le même whereHas : une catégorie VIP
     * disponible et une catégorie Standard pas chère mais complète ne suffisent pas.
     *
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function hasTicketCategoryMatching(Builder $query, ?int $priceMax = null, bool $onlyAvailable = false): void
    {
        $query->whereHas('ticketCategories', function (Builder $category) use ($priceMax, $onlyAvailable) {
            $category
                ->when($priceMax !== null, fn (Builder $q) => $q->where('price', '<=', $priceMax))
                ->when($onlyAvailable, fn (Builder $q) => $q->whereRaw(
                    'quota > (select count(*) from tickets where tickets.ticket_category_id = ticket_categories.id)'
                ));
        });
    }

    /**
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function sortedBy(Builder $query, string $sort): void
    {
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $field = ltrim($sort, '-');

        match ($field) {
            'title' => $query->orderBy('title', $direction),
            'price' => $query->orderBy('ticket_categories_min_price', $direction),
            default => $query->orderBy('starts_at', $direction),
        };

        $query->orderBy('id');
    }

    /**
     * @param  Builder<Event>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $query->whereFullText(['title', 'description'], $term);
    }
}
