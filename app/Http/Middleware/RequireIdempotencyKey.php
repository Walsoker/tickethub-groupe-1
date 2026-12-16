<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * BIL-404 : une requête d'achat doit porter un en-tête Idempotency-Key (généré par le client,
 * un UUID par intention d'achat). Sans lui, la requête est refusée avec une 400.
 */
class RequireIdempotencyKey
{
    public const HEADER = 'Idempotency-Key';

    public const MAX_LENGTH = 255;

    public function handle(Request $request, Closure $next): Response
    {
        $key = trim((string) $request->header(self::HEADER, ''));

        if ($key === '') {
            throw new BadRequestHttpException("L'en-tête Idempotency-Key est obligatoire : envoyez un identifiant unique (UUID) par intention d'achat.");
        }

        if (mb_strlen($key) > self::MAX_LENGTH) {
            throw new BadRequestHttpException('L\'en-tête Idempotency-Key ne doit pas dépasser '.self::MAX_LENGTH.' caractères.');
        }

        return $next($request);
    }
}
