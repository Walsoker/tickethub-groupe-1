<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Rend toute erreur des routes /api/* au format du contrat
 * (inspiré de la RFC 9457 « Problem Details »).
 */
class ApiProblemRenderer
{
    private const TYPE_BASE = 'https://api.tickethub.test/errors/';

    /**
     * Type et titre par statut HTTP.
     *
     * @var array<int, array{0: string, 1: string}>
     */
    private const PROBLEMS = [
        400 => ['bad-request', 'Requête invalide'],
        401 => ['unauthenticated', 'Authentification requise'],
        403 => ['forbidden', 'Accès refusé'],
        404 => ['not-found', 'Ressource introuvable'],
        405 => ['method-not-allowed', 'Méthode non autorisée'],
        409 => ['conflict', 'Conflit'],
        422 => ['validation-failed', 'Données invalides'],
        429 => ['too-many-requests', 'Trop de requêtes'],
        500 => ['server-error', 'Erreur interne du serveur'],
    ];

    /**
     * Messages par défaut, utilisés quand l'exception n'en fournit pas
     * de destiné au client.
     *
     * @var array<int, string>
     */
    private const DEFAULT_DETAILS = [
        401 => 'Vous devez être authentifié pour accéder à cette ressource.',
        403 => "Vous n'avez pas le droit d'effectuer cette action.",
        404 => "La ressource demandée n'existe pas.",
        405 => "Cette méthode HTTP n'est pas autorisée sur cette ressource.",
        409 => "L'opération entre en conflit avec l'état actuel de la ressource.",
        422 => 'Les données envoyées ne sont pas valides.',
        429 => 'Trop de requêtes, réessayez plus tard.',
        500 => 'Une erreur inattendue est survenue. Réessayez plus tard.',
    ];

    public function __invoke(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        $status = $this->statusFor($exception);
        [$slug, $title] = self::PROBLEMS[$status] ?? ['http-error', 'Erreur HTTP'];

        $body = [
            'type' => self::TYPE_BASE.$slug,
            'title' => $title,
            'status' => $status,
            'detail' => $this->detailFor($exception, $status),
        ];

        if ($exception instanceof ValidationException) {
            $body['errors'] = $exception->errors();
        }

        if ($exception instanceof NotEnoughSeatsException) {
            $body['remaining'] = $exception->remaining;
        }

        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
        $headers['Content-Type'] = 'application/problem+json';

        return new JsonResponse($body, $status, $headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function statusFor(Throwable $exception): int
    {
        return match (true) {
            $exception instanceof ValidationException => 422,
            $exception instanceof NotEnoughSeatsException => 409,
            $exception instanceof ModelNotFoundException => 404,
            $exception instanceof AuthenticationException => 401,
            $exception instanceof AuthorizationException => $exception->status() ?? 403,
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            default => 500,
        };
    }

    private function detailFor(Throwable $exception, int $status): string
    {
        $default = self::DEFAULT_DETAILS[$status] ?? 'Une erreur est survenue.';

        // Une 500 ne doit jamais exposer de message interne au client.
        if ($status >= 500 || $exception instanceof ValidationException) {
            return $default;
        }

        // Message volontairement destiné au client (ex. : abort(404, '...') dans une action).
        if ($exception instanceof NotFoundHttpException && $this->isFrameworkRouteMessage($exception)) {
            return $default;
        }

        if ($exception instanceof NotEnoughSeatsException) {
            return $exception->getMessage();
        }

        if ($exception instanceof HttpExceptionInterface && $exception->getMessage() !== '') {
            return $exception->getMessage();
        }

        return $default;
    }

    /** Message anglais généré par le routeur (« The route x could not be found. »). */
    private function isFrameworkRouteMessage(NotFoundHttpException $exception): bool
    {
        return $exception->getPrevious() !== null
            || str_starts_with($exception->getMessage(), 'The route ');
    }
}
