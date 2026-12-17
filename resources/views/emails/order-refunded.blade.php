<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Remboursement confirmé</title>
</head>
<body>
    <h1>Votre commande a été remboursée</h1>
    <p>Bonjour {{ $order->user->name }},</p>
    <p>
        L'événement <strong>{{ $order->event->title }}</strong> ayant été annulé,
        votre commande <strong>#{{ $order->id }}</strong> d'un montant de
        <strong>{{ $order->total }} {{ $order->currency }}</strong> a été remboursée.
    </p>
    <p>L'équipe TicketHub</p>
</body>
</html>

