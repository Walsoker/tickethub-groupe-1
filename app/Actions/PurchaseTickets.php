<?php

namespace App\Actions;

use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Exceptions\NotEnoughSeatsException;
use App\Jobs\GenerateTickets;
use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Support\EventCatalogueCache;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchaseTickets
{
    /**
     * Achète des billets. Avec une clé d'idempotence (BIL-404), un renvoi de la même demande
     * renvoie la commande déjà créée au lieu d'en créer une nouvelle.
     *
     * @param  list<string>  $holders
     */
    public function handle(User $user, int $ticketCategoryId, int $quantity, array $holders, ?string $idempotencyKey = null): Order
    {
        $requestHash = self::requestHash($ticketCategoryId, $quantity, $holders);

        if ($idempotencyKey !== null && ($existing = $this->findReplay($user, $idempotencyKey, $requestHash)) !== null) {
            return $existing;
        }

        try {
            $order = $this->purchase($user, $ticketCategoryId, $quantity, $holders, $idempotencyKey, $requestHash);
        } catch (UniqueConstraintViolationException $e) {
            // Deux envois simultanés de la même clé : la base a refusé le second,
            // on renvoie la commande créée par le premier.
            if ($idempotencyKey === null) {
                throw $e;
            }

            return $this->findReplay($user, $idempotencyKey, $requestHash) ?? throw $e;
        }

        EventCatalogueCache::flush();

        return $order;
    }

    /**
     * Empreinte du corps de la requête, pour reconnaître une même clé envoyée avec un autre achat.
     *
     * @param  list<string>  $holders
     */
    public static function requestHash(int $ticketCategoryId, int $quantity, array $holders): string
    {
        return hash('sha256', (string) json_encode([
            'ticket_category_id' => $ticketCategoryId,
            'quantity' => $quantity,
            'holders' => $holders,
        ]));
    }

    /**
     * Commande déjà créée avec cette clé par cet utilisateur, ou null.
     * Même clé avec un corps différent : 422.
     */
    private function findReplay(User $user, string $idempotencyKey, string $requestHash): ?Order
    {
        $order = Order::query()
            ->where('user_id', $user->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($order === null) {
            return null;
        }

        if (! hash_equals((string) $order->request_hash, $requestHash)) {
            throw ValidationException::withMessages([
                'idempotency_key' => [
                    "Cette clé d'idempotence a déjà servi pour un autre achat : générez une nouvelle clé pour une nouvelle intention d'achat.",
                ],
            ]);
        }

        $order->replayed = true;

        return $order->load('tickets');
    }

    /**
     * @param  list<string>  $holders
     */
    private function purchase(User $user, int $ticketCategoryId, int $quantity, array $holders, ?string $idempotencyKey, string $requestHash): Order
    {
        return DB::transaction(function () use ($user, $ticketCategoryId, $quantity, $holders, $idempotencyKey, $requestHash): Order {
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
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $idempotencyKey === null ? null : $requestHash,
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

            // BIL-405 / BIL-501 : PDF et e-mail en arrière-plan sur la file prioritaire « tickets ».
            // afterCommit() ne dépose le job dans la file qu'une fois la commande enregistrée.
            GenerateTickets::dispatch($order)->onQueue('tickets')->afterCommit();

            return $order->load('tickets');
        });
    }
}
