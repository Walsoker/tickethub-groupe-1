<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\GetPublishedEvent;
use App\Actions\ListPublishedEvents;
use App\Http\Controllers\Controller;
use App\Http\Request\Api\V1\ListEventRequest;
use App\Http\Resources\V1\EventDetailResource;
use App\Http\Resources\V1\EventResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EventController extends Controller
{
    /**
     * Liste les événements publiés à venir.
     */
    public function index(
        ListEventRequest $request,
        ListPublishedEvents $action
    ): AnonymousResourceCollection {
        $events = $action->handle(
            (int) $request->validated('per_page', 15)
        );

        return EventResource::collection($events);
    }

    /**
     * Affiche le détail d'un événement publié.
     */
    public function show(
        int $event,
        GetPublishedEvent $action
    ): EventDetailResource {
        return EventDetailResource::make(
            $action->handle($event)
        );
    }
}
