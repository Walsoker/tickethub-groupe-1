{{-- BIL-405 : un billet PDF (rendu par dompdf : CSS simple, police DejaVu Sans pour les accents). --}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Billet {{ $ticket->code }}</title>
    <style>
        body { font-family: "DejaVu Sans", sans-serif; color: #1f2937; font-size: 12px; margin: 0; }
        .ticket { border: 2px solid #1f2937; border-radius: 8px; padding: 24px; margin: 24px; }
        .brand { font-size: 11px; letter-spacing: 2px; text-transform: uppercase; color: #6b7280; }
        h1 { font-size: 22px; margin: 6px 0 16px; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 4px 0; }
        .label { color: #6b7280; width: 120px; }
        .qr { text-align: center; width: 190px; }
        .code { font-family: "DejaVu Sans Mono", monospace; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body>
<div class="ticket">
    <div class="brand">TicketHub · Billet électronique</div>
    <h1>{{ $order->event->title }}</h1>
    <table>
        <tr>
            <td>
                <table>
                    <tr><td class="label">Porteur</td><td><strong>{{ $ticket->holder_name }}</strong></td></tr>
                    <tr><td class="label">Catégorie</td><td>{{ $ticket->ticketCategory->name }}</td></tr>
                    <tr><td class="label">Date</td><td>{{ $order->event->starts_at->timezone('Africa/Abidjan')->format('d/m/Y à H:i') }}</td></tr>
                    <tr><td class="label">Lieu</td><td>{{ $order->event->venue?->name }}, {{ $order->event->venue?->city }}</td></tr>
                    <tr><td class="label">Commande</td><td>n° {{ $order->id }}</td></tr>
                </table>
            </td>
            <td class="qr">
                <img src="{{ $qrCode }}" width="160" height="160" alt="QR code du billet">
                <div class="code">{{ $ticket->code }}</div>
            </td>
        </tr>
    </table>
</div>
</body>
</html>
