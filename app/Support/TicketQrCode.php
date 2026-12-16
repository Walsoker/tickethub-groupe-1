<?php

namespace App\Support;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * QR code d'un billet, au format SVG : l'image Docker du projet n'a pas l'extension GD,
 * nécessaire à la sortie PNG par défaut, alors que dompdf affiche le SVG sans elle.
 */
class TicketQrCode
{
    /**
     * @return string URI data:image/svg+xml;base64,... à placer dans un <img src="...">
     */
    public static function dataUri(string $code): string
    {
        return (new QRCode(new QROptions([
            'outputType' => 'svg',
            'outputBase64' => true,
        ])))->render($code);
    }
}
