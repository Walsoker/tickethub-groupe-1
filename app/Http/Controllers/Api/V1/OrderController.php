<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\PurchaseTickets;
use App\Http\Controllers\Controller;
use App\Http\Request\Api\V1\StoreOrderRequest;
use App\Http\Resources\V1\OrderResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class OrderController extends Controller
{
    /**
     * Achète un ou plusieurs billets sans survente (transaction + verrou pessimiste).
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
        );

        return OrderResource::make($order)
            ->response()
            ->setStatusCode(201);
    }
}
