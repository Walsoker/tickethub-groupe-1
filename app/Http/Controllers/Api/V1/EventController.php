<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\CancelEvent;
use App\Actions\CreateEvent;
use App\Actions\GetPublishedEvent;
use App\Actions\ListPublishedEvents;
use App\Actions\PublishEvent;
use App\Actions\UpdateEvent;
use App\Http\Controllers\Controller;
use App\Http\Request\Api\V1\ListEventRequest;
use App\Http\Request\Api\V1\StoreEventRequest;
use App\Http\Request\Api\V1\UpdateEventRequest;
use App\Http\Resources\V1\EventDetailResource;
use App\Http\Resources\V1\EventResource;
use App\Http\Resources\V1\ManagedEventResource;
use App\Models\Event;
use App\Models\User;
use App\Support\EventCatalogueCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Gate;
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
    ): JsonResponse {
        /** @var array<string, mixed> $params */
        $params = $request->validated();
        $params['page'] = $request->integer('page', 1);

        $payload = EventCatalogueCache::rememberList('v1', $params, function () use ($request, $action): array {
            /** @var array<string, mixed> $data */
            $data = EventResource::collection($action->handle($request->toFilters()))
                ->response()
                ->getData(true);

            return $data;
        });

        return response()->json($payload);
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
    ): JsonResponse {
        $payload = EventCatalogueCache::rememberDetail('v1', $event, function () use ($event, $action): array {
            /** @var array<string, mixed> $data */
            $data = EventDetailResource::make($action->handle($event))
                ->response()
                ->getData(true);

            return $data;
        });

        return response()->json($payload);
    }

    /**
     * Crée un événement en brouillon pour l'organisateur connecté.
     */
    public function store(
        StoreEventRequest $request,
        CreateEvent $action
    ): JsonResponse {
        Gate::authorize('create', Event::class);

        /** @var User $user */
        $user = $request->user();

        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $event = $action->handle($user, $validated);

        return ManagedEventResource::make($event)
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Met à jour un événement existant (organisateur propriétaire ou admin).
     */
    public function update(
        UpdateEventRequest $request,
        Event $event,
        UpdateEvent $action
    ): ManagedEventResource {
        Gate::authorize('update', $event);

        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        return ManagedEventResource::make(
            $action->handle($event, $validated)
        );
    }

    /**
     * Publie un événement (exige au moins une catégorie de billets et une date future).
     */
    public function publish(
        Event $event,
        PublishEvent $action
    ): ManagedEventResource {
        Gate::authorize('publish', $event);

        return ManagedEventResource::make(
            $action->handle($event)
        );
    }

    /**
     * Annule un événement et lance un batch de remboursements en arrière-plan (202 Accepted).
     */
    public function cancel(
        Event $event,
        CancelEvent $action
    ): JsonResponse {
        Gate::authorize('cancel', $event);

        $batch = $action->handle($event);

        return response()->json([
            'batch_id' => $batch->id,
            'status_url' => "/api/v1/events/{$event->id}/cancellation",
        ], 202);
    }

    /**
     * Suit l'avancement du batch d'annulation et de remboursement d'un événement.
     *
     * @throws NotFoundHttpException
     */
    public function cancellation(Event $event): JsonResponse
    {
        Gate::authorize('cancel', $event);

        if ($event->cancellation_batch_id === null) {
            throw new NotFoundHttpException('Aucune annulation enregistrée pour cet événement.');
        }

        $batch = Bus::findBatch($event->cancellation_batch_id);

        if ($batch === null) {
            throw new NotFoundHttpException('Le lot de remboursement est introuvable.');
        }

        return response()->json([
            'batch_id' => $batch->id,
            'total' => $batch->totalJobs,
            'processed' => $batch->processedJobs(),
            'failed' => $batch->failedJobs,
            'progress' => $batch->progress(),
        ]);
    }
}
