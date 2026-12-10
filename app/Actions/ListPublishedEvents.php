<?php

namespace App\Actions;

use App\DTOs\EventFilters;
use App\Enums\EventCategory;
use App\Models\Event;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ListPublishedEvents
{
    /**
     * @return LengthAwarePaginator<int, Event>
     */
    public function handle(EventFilters $filters = new EventFilters): LengthAwarePaginator
    {
        return Event::query()
            ->published()
            ->upcoming()
            ->when($filters->city, fn (Builder $query, string $city) => $query->inCity($city))
            ->when($filters->category, fn (Builder $query, EventCategory $category) => $query->inCategory($category))
            ->when($filters->startsAfter, fn (Builder $query, string $date) => $query->startsAfter($date))
            ->when($filters->startsBefore, fn (Builder $query, string $date) => $query->startsBefore($date))
            ->when(
                $filters->priceMax !== null || $filters->onlyAvailable,
                fn (Builder $query) => $query->hasTicketCategoryMatching($filters->priceMax, $filters->onlyAvailable),
            )
            ->when($filters->search, fn (Builder $query, string $term) => $query->search($term))
            ->with('venue')
            ->withMin('ticketCategories', 'price')
            ->sortedBy($filters->sort)
            ->paginate($filters->perPage);
    }
}
