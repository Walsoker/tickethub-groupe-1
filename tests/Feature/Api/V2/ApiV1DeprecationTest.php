<?php

use App\Models\Event;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| BIL-305 : toutes les réponses v1, erreurs comprises, annoncent la fin de vie de la v1.
| Les réponses v2 n'ont pas ces en-têtes.
*/

function assertDeprecatedV1(TestResponse $response, string $successor = '/api/v2/events'): void
{
    $response
        ->assertHeader('Deprecation', '@1801440000')
        ->assertHeader('Sunset', 'Fri, 30 Apr 2027 23:59:59 GMT')
        ->assertHeader('Link', "<{$successor}>; rel=\"successor-version\"");
}

it('ajoute Deprecation, Sunset et Link aux réponses v1 réussies', function () {
    $event = Event::factory()->published()->upcoming()->create();

    assertDeprecatedV1(getJson('/api/v1/events')->assertOk());
    assertDeprecatedV1(getJson("/api/v1/events/{$event->id}")->assertOk(), "/api/v2/events/{$event->id}");
});

it('ajoute les en-têtes de dépréciation aux erreurs v1', function (string $method, string $uri, int $status, string $successor) {
    assertDeprecatedV1($this->json($method, $uri)->assertStatus($status), $successor);
})->with([
    '404 route inconnue' => ['GET', '/api/v1/route-inexistante', 404, '/api/v2/events'],
    '404 événement inexistant' => ['GET', '/api/v1/events/999999', 404, '/api/v2/events/999999'],
    '405 méthode non autorisée' => ['DELETE', '/api/v1/events', 405, '/api/v2/events'],
    '422 paramètre invalide' => ['GET', '/api/v1/events?sort=password', 422, '/api/v2/events'],
    '401 sans jeton' => ['POST', '/api/v1/events', 401, '/api/v2/events'],
]);

it('ajoute les en-têtes de dépréciation à une 429 de la v1', function () {
    RateLimiter::for('api', fn (Request $request) => Limit::perMinute(1)->by($request->ip()));

    getJson('/api/v1/events')->assertOk();

    assertDeprecatedV1(getJson('/api/v1/events')->assertTooManyRequests());
});

it('ajoute les en-têtes de dépréciation aux routes d\'authentification v1', function () {
    assertDeprecatedV1(postJson('/api/v1/auth/tokens', [])->assertUnprocessable());
});

it('n\'ajoute pas ces en-têtes aux réponses v2, erreurs comprises', function (string $uri, int $status) {
    getJson($uri)
        ->assertStatus($status)
        ->assertHeaderMissing('Deprecation')
        ->assertHeaderMissing('Sunset')
        ->assertHeaderMissing('Link');
})->with([
    'liste' => ['/api/v2/events', 200],
    '404' => ['/api/v2/events/999999', 404],
    '422' => ['/api/v2/events?sort=password', 422],
]);

it('n\'ajoute pas ces en-têtes hors de l\'API', function () {
    $this->get('/up')->assertOk()->assertHeaderMissing('Deprecation');
});
