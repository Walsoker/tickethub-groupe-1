<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * BIL-305 : annonce la fin de vie de la v1 sur TOUTES ses réponses, erreurs comprises
 * (404 d'une route inconnue, 405, 422, 429...).
 *
 * - Deprecation (RFC 9745) : date de dépréciation, en timestamp Unix (« @1801440000 »).
 * - Sunset (RFC 8594) : date de suppression, au format HTTP-date.
 * - Link : version qui succède à la ressource (rel="successor-version").
 *
 * Il est enregistré comme middleware global (bootstrap/app.php) et non sur le groupe
 * de routes v1 : ainsi, il s'applique aussi quand aucune route v1 ne correspond.
 */
class DeprecateApiV1
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->is('api/v1', 'api/v1/*')) {
            return $response;
        }

        $deprecatedAt = Carbon::parse(config()->string('api.v1.deprecated_at'));
        $sunsetAt = Carbon::parse(config()->string('api.v1.sunset_at'));

        $response->headers->set('Deprecation', '@'.$deprecatedAt->getTimestamp());
        $response->headers->set('Sunset', $sunsetAt->utc()->format('D, d M Y H:i:s').' GMT');
        $response->headers->set('Link', '<'.$this->successorPath($request).'>; rel="successor-version"');

        return $response;
    }

    /** Équivalent v2 de la ressource quand il existe, sinon le catalogue v2. */
    private function successorPath(Request $request): string
    {
        if (preg_match('#^api/v1/events(/\d+)?$#', $request->path(), $matches) === 1) {
            return '/api/v2/events'.($matches[1] ?? '');
        }

        return '/api/v2/events';
    }
}
