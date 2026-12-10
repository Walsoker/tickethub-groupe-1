<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\GetPublishedEvent;
use App\Actions\ListPublishedEvents;
use App\Http\Controllers\Controller;
use App\Http\Request\Api\V1\ListEventRequest;
use App\Http\Resources\V1\EventDetailResource;
use App\Http\Resources\V1\EventResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class EventController extends Controller
{
    /**
     * Liste les événements publiés à venir.
     *
     * Filtres, tri et recherche combinables. Exemple :
     * `/api/v1/events?filter[city]=Abidjan&filter[category]=concert&filter[price_max]=10000&filter[available]=1&q=jazz&sort=price`.
     * Tout paramètre inconnu ou hors liste est refusé avec une 422.
     */
    public function index(
        ListEventRequest $request,
        ListPublishedEvents $action
    ): AnonymousResourceCollection {
        $events = $action->handle($request->toFilters());

        return EventResource::collection($events);
    }

    /**
     * Affiche le détail d'un événement publié.
     *
     * Renvoie l'événement avec ses catégories de billets (`name`, `price`, `remaining`).
     * Un événement en brouillon ou inexistant renvoie une 404.
     *
     * @throws NotFoundHttpException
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
