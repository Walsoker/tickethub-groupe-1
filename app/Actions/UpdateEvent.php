<?php

namespace App\Actions;

use App\Models\Event;

class UpdateEvent
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Event $event, array $data): Event
    {
        $event->update($data);

        return $event->refresh()->load('venue');
    }
}

