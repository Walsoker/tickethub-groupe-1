<?php

namespace App\Jobs;

use App\Mail\OrderConfirmed;
use App\Models\Order;
use App\Models\Ticket;
use App\Support\TicketQrCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * BIL-405 : génère un PDF par billet (avec le QR code de son code) dans storage/app/tickets,
 * puis envoie l'e-mail OrderConfirmed avec les PDF en pièces jointes.
 *
 * Lancé après le commit de l'achat (afterCommit) et exécuté par le worker (service queue).
 */
class GenerateTickets implements ShouldQueue
{
    use Queueable;

    /** Nombre d'essais avant de ranger le job dans failed_jobs. */
    public int $tries = 3;

    public function __construct(public Order $order) {}

    /**
     * Secondes d'attente avant chaque nouvel essai.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(): void
    {
        $order = $this->order->loadMissing(['user', 'event.venue', 'tickets.ticketCategory']);
        $disk = Storage::disk('tickets');
        $paths = [];

        foreach ($order->tickets as $ticket) {
            $path = self::pathFor($ticket);

            // Un nouvel essai ne refait pas les PDF déjà générés.
            if (! $disk->exists($path)) {
                $disk->put($path, Pdf::loadView('tickets.pdf', [
                    'order' => $order,
                    'ticket' => $ticket,
                    'qrCode' => TicketQrCode::dataUri($ticket->code),
                ])->output());
            }

            $paths[] = $path;
        }

        Mail::to($order->user)->send(new OrderConfirmed($order, $paths));
    }

    /**
     * Appelée quand les trois essais ont échoué : le job est rangé dans failed_jobs
     * et pourra être relancé avec php artisan queue:retry.
     */
    public function failed(?Throwable $exception): void
    {
        Log::error('Billets non envoyés : le job GenerateTickets a échoué après tous ses essais.', [
            'order_id' => $this->order->id,
            'user_id' => $this->order->user_id,
            'error' => $exception?->getMessage(),
        ]);
    }

    public static function pathFor(Ticket $ticket): string
    {
        return "order-{$ticket->order_id}/ticket-{$ticket->code}.pdf";
    }
}
