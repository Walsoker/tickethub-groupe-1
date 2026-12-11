<?php

namespace App\Actions;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;

class CreateEvent
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $organizer, array $data): Event
    {
        $event = Event::query()->create([
            ...$data,
            'organizer_id' => $organizer->id,
            'status' => EventStatus::Draft,
        ]);

        return $event->load('venue');
    }
}

