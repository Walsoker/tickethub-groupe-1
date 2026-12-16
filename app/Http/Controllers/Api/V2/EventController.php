<?php

namespace App\Http\Controllers\Api\V2;

use App\Actions\GetPublishedEvent;
use App\Actions\ListPublishedEvents;
use App\Http\Controllers\Controller;
use App\Http\Request\Api\V1\ListEventRequest;
use App\Http\Resources\V2\EventDetailResource;
use App\Http\Resources\V2\EventResource;
use App\Support\EventCatalogueCache;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Catalogue v2 (BIL-304) : mêmes Form Requests et mêmes Actions que la v1 ;
 * seules les routes et les Resources diffèrent (prix au format { amount, currency }).
 */
class EventController extends Controller
{
    /**
     * Liste les événements publiés à venir (v2).
     *
     * Mêmes filtres, tri, recherche et pagination que la v1. Seul le format des prix change :
     * `price_from` vaut `{ "amount": 15000, "currency": "XOF" }`.
     */
    public function index(ListEventRequest $request, ListPublishedEvents $action): JsonResponse
    {
        /** @var array<string, mixed> $params */
        $params = $request->validated();
        $params['page'] = $request->integer('page', 1);

        $payload = EventCatalogueCache::rememberList('v2', $params, function () use ($request, $action): array {
            /** @var array<string, mixed> $data */
            $data = EventResource::collection($action->handle($request->toFilters()))
                ->response()
                ->getData(true);

            return $data;
        });

        return response()->json($payload);
    }

    /**
     * Affiche le détail d'un événement publié (v2).
     *
     * Les prix des catégories de billets sont au format `{ amount, currency }`.
     * Un événement en brouillon ou inexistant renvoie une 404.
     *
     * @throws NotFoundHttpException
     */
    public function show(int $event, GetPublishedEvent $action): JsonResponse
    {
        $payload = EventCatalogueCache::rememberDetail('v2', $event, function () use ($event, $action): array {
            /** @var array<string, mixed> $data */
            $data = EventDetailResource::make($action->handle($event))
                ->response()
                ->getData(true);

            return $data;
        });

        return response()->json($payload);
    }
}
