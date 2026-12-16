<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\PurchaseTickets;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Request\Api\V1\StoreOrderRequest;
use App\Http\Resources\V1\OrderResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class OrderController extends Controller
{
    /**
     * Achète un ou plusieurs billets sans survente (transaction + verrou pessimiste).
     *
     * L'en-tête `Idempotency-Key` est obligatoire (400 sans lui). Renvoyer la même clé avec le même
     * corps renvoie la commande déjà créée (200, en-tête `Idempotent-Replayed: true`), sans nouveau
     * billet ni nouveau débit ; la même clé avec un corps différent renvoie une 422.
     */
    public function store(StoreOrderRequest $request, PurchaseTickets $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var list<string> $holders */
        $holders = array_values($request->validated('holders'));

        $order = $action->handle(
            user: $user,
            ticketCategoryId: $request->integer('ticket_category_id'),
            quantity: $request->integer('quantity'),
            holders: $holders,
            idempotencyKey: trim((string) $request->header(RequireIdempotencyKey::HEADER)),
        );

        $response = OrderResource::make($order)->response();

        return $order->replayed
            ? $response->setStatusCode(200)->header('Idempotent-Replayed', 'true')
            : $response->setStatusCode(201);
    }
}
