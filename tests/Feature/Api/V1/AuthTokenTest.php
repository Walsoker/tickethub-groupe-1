<?php

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\postJson;

it('émet un jeton avec ability events:write pour un organisateur', function () {
    $organizer = User::factory()->organizer()->create([
        'email' => 'organisateur@tickethub.test',
        'password' => 'secret1234',
    ]);

    $response = postJson('/api/v1/auth/tokens', [
        'email' => $organizer->email,
        'password' => 'secret1234',
        'device_name' => 'Postman',
    ]);

    $response->assertCreated()
        ->assertJsonStructure(['token', 'token_type', 'abilities'])
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('abilities', ['events:write']);

    $storedToken = PersonalAccessToken::findToken((string) $response->json('token'));

    expect($storedToken)->not->toBeNull()
        ->and($storedToken->tokenable_id)->toBe($organizer->id)
        ->and($storedToken->can('events:write'))->toBeTrue();
});

it('émet un jeton sans ability events:write pour un client', function () {
    $customer = User::factory()->customer()->create([
        'email' => 'client@tickethub.test',
        'password' => 'secret1234',
    ]);

    $response = postJson('/api/v1/auth/tokens', [
        'email' => $customer->email,
        'password' => 'secret1234',
        'device_name' => 'iPhone',
    ]);

    $response->assertCreated()
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('abilities', []);

    $storedToken = PersonalAccessToken::findToken((string) $response->json('token'));

    expect($storedToken)->not->toBeNull()
        ->and($storedToken->can('events:write'))->toBeFalse();
});

it('renvoie une 401 identique au format du contrat pour email inconnu ou mot de passe faux', function () {
    $user = User::factory()->customer()->create([
        'email' => 'valide@tickethub.test',
        'password' => 'bon-mot-de-passe',
    ]);

    $wrongPassword = postJson('/api/v1/auth/tokens', [
        'email' => $user->email,
        'password' => 'mauvais-mot-de-passe',
        'device_name' => 'Postman',
    ]);

    $unknownEmail = postJson('/api/v1/auth/tokens', [
        'email' => 'inconnu@tickethub.test',
        'password' => 'bon-mot-de-passe',
        'device_name' => 'Postman',
    ]);

    foreach ([$wrongPassword, $unknownEmail] as $response) {
        $response->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJson([
                'type' => 'https://api.tickethub.test/errors/unauthenticated',
                'title' => 'Authentification requise',
                'status' => 401,
                'detail' => 'Identifiants invalides.',
            ]);
    }
});

it('refuse l\'accès à la révocation sans jeton avec une 401', function () {
    deleteJson('/api/v1/auth/tokens/current')
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 401);
});

it('révoque le jeton courant et empêche sa réutilisation', function () {
    $user = User::factory()->organizer()->create();
    $newToken = $user->createToken('Postman', ['events:write']);
    $plainTextToken = $newToken->plainTextToken;

    deleteJson('/api/v1/auth/tokens/current', [], [
        'Authorization' => "Bearer {$plainTextToken}",
    ])->assertNoContent();

    assertDatabaseMissing('personal_access_tokens', [
        'id' => $newToken->accessToken->id,
    ]);

    app('auth')->forgetGuards();

    deleteJson('/api/v1/auth/tokens/current', [], [
        'Authorization' => "Bearer {$plainTextToken}",
    ])->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json');
});

it('conserve les autres jetons de l\'utilisateur lors de la révocation du jeton courant', function () {
    $user = User::factory()->organizer()->create();
    $firstToken = $user->createToken('Postman', ['events:write']);
    $secondToken = $user->createToken('Mobile', ['events:write']);

    deleteJson('/api/v1/auth/tokens/current', [], [
        'Authorization' => "Bearer {$firstToken->plainTextToken}",
    ])->assertNoContent();

    assertDatabaseMissing('personal_access_tokens', [
        'id' => $firstToken->accessToken->id,
    ]);
    assertDatabaseHas('personal_access_tokens', [
        'id' => $secondToken->accessToken->id,
    ]);

    app('auth')->forgetGuards();

    deleteJson('/api/v1/auth/tokens/current', [], [
        'Authorization' => "Bearer {$secondToken->plainTextToken}",
    ])->assertNoContent();
});

it('limite les tentatives de connexion à 5 par minute via le limiteur login', function () {
    $user = User::factory()->customer()->create([
        'email' => 'bruteforce@tickethub.test',
        'password' => 'secret1234',
    ]);

    $payload = [
        'email' => $user->email,
        'password' => 'faux-mot-de-passe',
        'device_name' => 'Script',
    ];

    for ($i = 0; $i < 5; $i++) {
        postJson('/api/v1/auth/tokens', $payload)->assertUnauthorized();
    }

    postJson('/api/v1/auth/tokens', $payload)
        ->assertTooManyRequests()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertHeader('Retry-After')
        ->assertJson([
            'type' => 'https://api.tickethub.test/errors/too-many-requests',
            'status' => 429,
        ]);
});
