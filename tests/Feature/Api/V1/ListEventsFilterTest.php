<?php

use App\Enums\EventCategory;
use App\Models\Event;
use App\Models\Venue;

use function Pest\Laravel\getJson;

it('filtre les événements par ville', function () {
    $abidjan = Venue::factory()->create(['city' => 'Abidjan']);
    $bouake = Venue::factory()->create(['city' => 'Bouaké']);

    $matching = Event::factory()->published()->upcoming()->for($abidjan)->create();
    Event::factory()->published()->upcoming()->for($bouake)->create();

    getJson('/api/v1/events?filter[city]=Abidjan')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $matching->id)
        ->assertJsonPath('data.0.venue.city', 'Abidjan');
});

it('filtre les événements par catégorie', function () {
    $concert = Event::factory()->published()->upcoming()->create(['category' => EventCategory::Concert]);
    Event::factory()->published()->upcoming()->create(['category' => EventCategory::Sport]);

    getJson('/api/v1/events?filter[category]=concert')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $concert->id);
});

it('filtre les événements par plage de dates starts_after et starts_before', function () {
    $tooEarly = Event::factory()->published()->create(['starts_at' => now()->addDays(5)]);
    $inRange = Event::factory()->published()->create(['starts_at' => now()->addDays(20)]);
    $tooLate = Event::factory()->published()->create(['starts_at' => now()->addDays(45)]);

    $after = now()->addDays(10)->toDateString();
    $before = now()->addDays(30)->toDateString();

    getJson("/api/v1/events?filter[starts_after]={$after}&filter[starts_before]={$before}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $inRange->id);

    getJson("/api/v1/events?filter[starts_before]={$before}")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $tooEarly->id)
        ->assertJsonPath('data.1.id', $inRange->id);

    expect($tooLate->id)->not->toBe($inRange->id);
});

it('combine les filtres ville, catégorie et dates', function () {
    $abidjan = Venue::factory()->create(['city' => 'Abidjan']);
    $bouake = Venue::factory()->create(['city' => 'Bouaké']);

    $matching = Event::factory()->published()->for($abidjan)->create([
        'category' => EventCategory::Concert,
        'starts_at' => now()->addDays(15),
    ]);

    Event::factory()->published()->for($bouake)->create([
        'category' => EventCategory::Concert,
        'starts_at' => now()->addDays(15),
    ]);

    Event::factory()->published()->for($abidjan)->create([
        'category' => EventCategory::Sport,
        'starts_at' => now()->addDays(15),
    ]);

    Event::factory()->published()->for($abidjan)->create([
        'category' => EventCategory::Concert,
        'starts_at' => now()->addDays(60),
    ]);

    $after = now()->addDays(10)->toDateString();
    $before = now()->addDays(25)->toDateString();

    getJson("/api/v1/events?filter[city]=Abidjan&filter[category]=concert&filter[starts_after]={$after}&filter[starts_before]={$before}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $matching->id);
});

it('refuse une clé de filtre inconnue avec une 422 au format du contrat', function () {
    getJson('/api/v1/events?filter[organizer_id]=1')
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 422)
        ->assertJsonValidationErrors('filter');
});

it('refuse une catégorie hors enum avec une 422 au format du contrat', function () {
    getJson('/api/v1/events?filter[category]=cinema')
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 422)
        ->assertJsonValidationErrors('filter.category');
});

it('refuse une date invalide ou une plage inversée avec une 422', function () {
    getJson('/api/v1/events?filter[starts_after]=pas-une-date')
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonValidationErrors('filter.starts_after');

    $after = now()->addDays(20)->toDateString();
    $before = now()->addDays(10)->toDateString();

    getJson("/api/v1/events?filter[starts_after]={$after}&filter[starts_before]={$before}")
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonValidationErrors('filter.starts_before');
});
