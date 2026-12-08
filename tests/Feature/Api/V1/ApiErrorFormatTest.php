<?php

use Illuminate\Support\Facades\Route;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

it('renvoie une 404 au format du contrat pour une route inconnue', function () {
    getJson('/api/v1/route-inexistante')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertExactJson([
            'type' => 'https://api.tickethub.test/errors/not-found',
            'title' => 'Ressource introuvable',
            'status' => 404,
            'detail' => "La ressource demandée n'existe pas.",
        ]);
});

it('renvoie une 405 au format du contrat pour une méthode non autorisée', function () {
    postJson('/api/v1/events/1')
        ->assertStatus(405)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertHeader('Allow')
        ->assertJson([
            'type' => 'https://api.tickethub.test/errors/method-not-allowed',
            'title' => 'Méthode non autorisée',
            'status' => 405,
        ])
        ->assertJsonStructure(['type', 'title', 'status', 'detail']);
});

it('détaille les champs fautifs dans errors pour une 422', function () {
    getJson('/api/v1/events?per_page=500')
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson([
            'type' => 'https://api.tickethub.test/errors/validation-failed',
            'title' => 'Données invalides',
            'status' => 422,
        ])
        ->assertJsonStructure(['type', 'title', 'status', 'detail', 'errors' => ['per_page']]);
});

it('ne divulgue ni trace ni message interne pour une 500 quand APP_DEBUG=false', function () {
    config(['app.debug' => false]);

    Route::get('api/v1/_test/boom', function () {
        throw new RuntimeException('SQLSTATE secret : mot de passe en clair');
    });

    $response = getJson('/api/v1/_test/boom')
        ->assertStatus(500)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertExactJson([
            'type' => 'https://api.tickethub.test/errors/server-error',
            'title' => 'Erreur interne du serveur',
            'status' => 500,
            'detail' => 'Une erreur inattendue est survenue. Réessayez plus tard.',
        ]);

    expect($response->getContent())
        ->not->toContain('secret')
        ->not->toContain('trace')
        ->not->toContain('RuntimeException');
});

it('ne modifie pas le rendu des erreurs des pages web', function () {
    $response = $this->get('/page-web-inexistante')->assertNotFound();

    expect($response->headers->get('Content-Type'))
        ->not->toBe('application/problem+json');
});
