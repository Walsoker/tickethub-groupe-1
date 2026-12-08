<?php

namespace App\Actions;

use App\Enums\EventStatus;
use App\Models\Event;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class GetPublishedEvent
{
    public function handle(int $eventId): Event
    {
        $event = Event::query()
            ->whereKey($eventId)
            ->where('status', EventStatus::Published->value)
            ->with([
                'ticketCategories' => fn ($query) => $query->withCount('tickets'),
            ])
            ->first();

        if (! $event) {
            throw new NotFoundHttpException('Aucun événement publié ne correspond à cet identifiant.');
        }

        return $event;
    }
}
