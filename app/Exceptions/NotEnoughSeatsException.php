<?php

namespace App\Exceptions;

use RuntimeException;

class NotEnoughSeatsException extends RuntimeException
{
    public function __construct(public readonly int $remaining)
    {
        parent::__construct(
            $remaining === 0
                ? 'Plus aucune place disponible dans cette catégorie.'
                : "Il ne reste que {$remaining} place(s) disponible(s) dans cette catégorie.",
        );
    }
}
