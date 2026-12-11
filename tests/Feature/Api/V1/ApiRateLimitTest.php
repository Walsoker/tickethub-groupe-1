<?php

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

it('configure la limite de débit API à 60 requêtes par minute par défaut', function () {
    expect(config('api.rate_limit'))->toBe(60);
});

it('renvoie une 429 au format du contrat avec Retry-After quand le limiteur api est dépassé', function () {
    RateLimiter::for('api', fn (Request $request) => Limit::perMinute(2)->by(
        (string) ($request->user()?->id ?: $request->ip()),
    ));

    getJson('/api/v1/events')->assertOk();
    getJson('/api/v1/events')->assertOk();

    getJson('/api/v1/events')
        ->assertTooManyRequests()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertHeader('Retry-After')
        ->assertJson([
            'type' => 'https://api.tickethub.test/errors/too-many-requests',
            'title' => 'Trop de requêtes',
            'status' => 429,
        ]);
});

it('applique le limiteur api indépendamment par utilisateur authentifié', function () {
    RateLimiter::for('api', fn (Request $request) => Limit::perMinute(1)->by(
        (string) ($request->user()?->id ?: $request->ip()),
    ));

    $firstUser = User::factory()->customer()->create();
    $secondUser = User::factory()->customer()->create();

    Sanctum::actingAs($firstUser);
    getJson('/api/v1/events')->assertOk();
    getJson('/api/v1/events')->assertTooManyRequests();

    Sanctum::actingAs($secondUser);
    getJson('/api/v1/events')->assertOk();
});

