<?php

use App\Enums\EventCategory;
use App\Models\Event;
use App\Models\Venue;

use function Pest\Laravel\getJson;

it('recherche les événements par mots-clés dans le titre et la description', function () {
    $matchTitle = Event::factory()->published()->upcoming()->create([
        'title' => 'Soirée Jazz Symphonique',
        'description' => 'Un concert exceptionnel en plein air.',
    ]);

    $matchDescription = Event::factory()->published()->upcoming()->create([
        'title' => 'Nuit des Musiques Actuelles',
        'description' => 'Au programme : improvisations jazz et percussions.',
    ]);

    Event::factory()->published()->upcoming()->create([
        'title' => 'Tournoi de Football',
        'description' => 'Compétition régionale au stade municipal.',
    ]);

    getJson('/api/v1/events?q=jazz')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonFragment(['id' => $matchTitle->id])
        ->assertJsonFragment(['id' => $matchDescription->id]);
});

it('combine la recherche plein texte avec les autres filtres', function () {
    $abidjan = Venue::factory()->create(['city' => 'Abidjan']);
    $bouake = Venue::factory()->create(['city' => 'Bouaké']);

    $matching = Event::factory()->published()->upcoming()->for($abidjan)->create([
        'title' => 'Festival Jazz Lagune',
        'description' => 'Trois jours de musique live.',
        'category' => EventCategory::Concert,
    ]);

    Event::factory()->published()->upcoming()->for($bouake)->create([
        'title' => 'Festival Jazz Savane',
        'description' => 'Trois jours de musique live.',
        'category' => EventCategory::Concert,
    ]);

    Event::factory()->published()->upcoming()->for($abidjan)->create([
        'title' => 'Conférence Jazz et Histoire',
        'description' => 'Table ronde culturelle.',
        'category' => EventCategory::Conference,
    ]);

    getJson('/api/v1/events?q=jazz&filter[city]=Abidjan&filter[category]=concert')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $matching->id);
});

it('refuse une recherche q trop courte avec une 422 au format du contrat', function () {
    getJson('/api/v1/events?q=ab')
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 422)
        ->assertJsonValidationErrors('q');
});
