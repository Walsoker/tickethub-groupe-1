<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * BIL-405 : confirmation de commande, avec un billet PDF par porteur en pièce jointe.
 * Envoyé par le job GenerateTickets, déjà exécuté en arrière-plan.
 */
class OrderConfirmed extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  list<string>  $ticketPaths  chemins des PDF sur le disque « tickets »
     */
    public function __construct(public Order $order, public array $ticketPaths) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Vos billets — commande n° {$this->order->id}",
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.order-confirmed');
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return array_map(
            fn (string $path): Attachment => Attachment::fromStorageDisk('tickets', $path)
                ->as(basename($path))
                ->withMime('application/pdf'),
            $this->ticketPaths,
        );
    }
}
