{{-- BIL-405 : e-mail de confirmation, billets PDF en pièces jointes. --}}
<!DOCTYPE html>
<html lang="fr">
<body style="font-family: Arial, sans-serif; color: #1f2937;">
    <p>Bonjour {{ $order->user->name }},</p>

    <p>Votre commande n° {{ $order->id }} pour <strong>{{ $order->event->title }}</strong> est confirmée.</p>

    <p>
        Date : {{ $order->event->starts_at->timezone('Africa/Abidjan')->format('d/m/Y à H:i') }}<br>
        Montant : {{ number_format((float) $order->total, 0, ',', ' ') }} {{ $order->currency }}
    </p>

    <p>Vous trouverez {{ count($ticketPaths) > 1 ? 'vos '.count($ticketPaths).' billets' : 'votre billet' }} en pièce jointe, au format PDF :</p>
    <ul>
        @foreach ($order->tickets as $ticket)
            <li>{{ $ticket->holder_name }} — {{ $ticket->ticketCategory->name }}</li>
        @endforeach
    </ul>

    <p>Présentez le QR code de chaque billet à l'entrée.</p>

    <p>L'équipe TicketHub</p>
</body>
</html>
