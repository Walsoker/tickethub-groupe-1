<?php

namespace App\Actions;

use App\Enums\EventStatus;
use App\Models\Event;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListPublishedEvents
{
    public function handle(int $perPage = 15): LengthAwarePaginator
    {
        return Event::query()
            ->where('status', EventStatus::Published->value)
            ->where('starts_at', '>', now())
            ->with('venue')
            ->orderBy('starts_at')
            ->paginate($perPage);
    }
}
