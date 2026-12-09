<?php

use App\Models\Event;
use App\Models\TicketCategory;

use function Pest\Laravel\getJson;

it('trie par starts_at croissant par défaut', function () {
    $later = Event::factory()->published()->create(['starts_at' => now()->addDays(20)]);
    $earlier = Event::factory()->published()->create(['starts_at' => now()->addDays(5)]);

    getJson('/api/v1/events')
        ->assertOk()
        ->assertJsonPath('data.0.id', $earlier->id)
        ->assertJsonPath('data.1.id', $later->id);
});

it('trie par starts_at et title en ordre croissant et décroissant', function () {
    $eventB = Event::factory()->published()->create([
        'title' => 'Beta Concert',
        'starts_at' => now()->addDays(10),
    ]);
    $eventA = Event::factory()->published()->create([
        'title' => 'Alpha Concert',
        'starts_at' => now()->addDays(20),
    ]);

    getJson('/api/v1/events?sort=-starts_at')
        ->assertOk()
        ->assertJsonPath('data.0.id', $eventA->id)
        ->assertJsonPath('data.1.id', $eventB->id);

    getJson('/api/v1/events?sort=title')
        ->assertOk()
        ->assertJsonPath('data.0.id', $eventA->id)
        ->assertJsonPath('data.1.id', $eventB->id);

    getJson('/api/v1/events?sort=-title')
        ->assertOk()
        ->assertJsonPath('data.0.id', $eventB->id)
        ->assertJsonPath('data.1.id', $eventA->id);
});

it('trie par prix minimum des catégories et expose price_from', function () {
    $expensive = Event::factory()->published()->upcoming()->create();
    TicketCategory::factory()->for($expensive)->create(['price' => 25000]);
    TicketCategory::factory()->for($expensive)->create(['price' => 15000]);

    $cheap = Event::factory()->published()->upcoming()->create();
    TicketCategory::factory()->for($cheap)->create(['price' => 10000]);
    TicketCategory::factory()->for($cheap)->create(['price' => 5000]);

    getJson('/api/v1/events?sort=price')
        ->assertOk()
        ->assertJsonPath('data.0.id', $cheap->id)
        ->assertJsonPath('data.0.price_from', 5000)
        ->assertJsonPath('data.1.id', $expensive->id)
        ->assertJsonPath('data.1.price_from', 15000);

    getJson('/api/v1/events?sort=-price')
        ->assertOk()
        ->assertJsonPath('data.0.id', $expensive->id)
        ->assertJsonPath('data.0.price_from', 15000)
        ->assertJsonPath('data.1.id', $cheap->id)
        ->assertJsonPath('data.1.price_from', 5000);
});

it('garantit un ordre déterministe sur id à date égale', function () {
    $sameDate = now()->addDays(15)->startOfSecond();

    $first = Event::factory()->published()->create(['starts_at' => $sameDate]);
    $second = Event::factory()->published()->create(['starts_at' => $sameDate]);
    $third = Event::factory()->published()->create(['starts_at' => $sameDate]);

    getJson('/api/v1/events?sort=starts_at')
        ->assertOk()
        ->assertJsonPath('data.0.id', $first->id)
        ->assertJsonPath('data.1.id', $second->id)
        ->assertJsonPath('data.2.id', $third->id);

    getJson('/api/v1/events?sort=-starts_at')
        ->assertOk()
        ->assertJsonPath('data.0.id', $first->id)
        ->assertJsonPath('data.1.id', $second->id)
        ->assertJsonPath('data.2.id', $third->id);
});

it('refuse un champ de tri interdit ou une tentative d\'injection SQL avec une 422', function (string $sort) {
    getJson('/api/v1/events?sort='.urlencode($sort))
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 422)
        ->assertJsonValidationErrors('sort');
})->with([
    'colonne sensible' => ['password'],
    'injection SQL' => ['id;DROP TABLE users'],
]);
