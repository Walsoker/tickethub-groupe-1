<?php

namespace App\Actions;

use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Exceptions\NotEnoughSeatsException;
use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Support\EventCatalogueCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchaseTickets
{
    /**
     * @param  list<string>  $holders
     */
    public function handle(User $user, int $ticketCategoryId, int $quantity, array $holders): Order
    {
        $order = DB::transaction(function () use ($user, $ticketCategoryId, $quantity, $holders): Order {
            $category = TicketCategory::query()
                ->whereKey($ticketCategoryId)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var Event $event */
            $event = $category->event;

            if ($event->status !== EventStatus::Published || ! $event->starts_at->isFuture()) {
                throw ValidationException::withMessages([
                    'ticket_category_id' => [
                        "L'événement doit être publié et à venir pour acheter des billets.",
                    ],
                ]);
            }

            $remaining = max(0, $category->quota - $category->tickets()->count());

            if ($remaining < $quantity) {
                throw new NotEnoughSeatsException($remaining);
            }

            $order = Order::query()->create([
                'user_id' => $user->id,
                'event_id' => $event->id,
                'status' => OrderStatus::Paid,
                'total' => (float) $category->price * $quantity,
                'currency' => $category->currency,
                'paid_at' => now(),
            ]);

            foreach ($holders as $holderName) {
                Ticket::query()->create([
                    'order_id' => $order->id,
                    'ticket_category_id' => $category->id,
                    'code' => (string) Str::uuid(),
                    'holder_name' => $holderName,
                ]);
            }

            return $order->load('tickets');
        });

        EventCatalogueCache::flush();

        return $order;
    }
}
