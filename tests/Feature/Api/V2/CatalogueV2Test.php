<?php

use App\Models\Event;
use App\Models\Ticket;
use App\Models\TicketCategory;

use function Pest\Laravel\getJson;

/*
| BIL-304 : le catalogue v2 expose les prix au format { amount, currency }.
| Les tests v1 ne sont pas modifiés : ils prouvent que la v1 n'est pas cassée.
*/

it('expose price_from au format { amount, currency } dans la liste v2', function () {
    $event = Event::factory()->published()->upcoming()->create();
    TicketCategory::factory()->for($event)->create(['price' => 25000]);
    TicketCategory::factory()->for($event)->create(['price' => 15000]);

    $withoutCategories = Event::factory()->published()->create(['starts_at' => now()->addYear()]);

    getJson('/api/v2/events')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [['id', 'title', 'category', 'starts_at', 'price_from', 'venue' => ['id', 'name', 'city']]],
            'links', 'meta',
        ])
        ->assertJsonPath('data.0.id', $event->id)
        ->assertJsonPath('data.0.price_from', ['amount' => 15000, 'currency' => 'XOF'])
        ->assertJsonPath('data.1.id', $withoutCategories->id)
        ->assertJsonPath('data.1.price_from', null);
});

it('expose les prix des catégories au format { amount, currency } dans le détail v2', function () {
    $event = Event::factory()->published()->upcoming()->create();
    $vip = TicketCategory::factory()->for($event)->quota(10)->create(['name' => 'VIP', 'price' => 50000]);
    Ticket::factory()->count(4)->for($vip)->create();

    getJson("/api/v2/events/{$event->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $event->id)
        ->assertJsonPath('data.ticket_categories.0.name', 'VIP')
        ->assertJsonPath('data.ticket_categories.0.price', ['amount' => 50000, 'currency' => 'XOF'])
        ->assertJsonPath('data.ticket_categories.0.remaining', 6);
});

it('garde en v1 le format de prix historique', function () {
    $event = Event::factory()->published()->upcoming()->create();
    TicketCategory::factory()->for($event)->create(['price' => 15000]);

    getJson('/api/v1/events')->assertOk()->assertJsonPath('data.0.price_from', 15000);
    getJson("/api/v1/events/{$event->id}")->assertOk()->assertJsonPath('data.ticket_categories.0.price', 15000);
});

it('applique en v2 les mêmes filtres, tris et validations que la v1', function () {
    $cheap = Event::factory()->published()->upcoming()->create();
    TicketCategory::factory()->for($cheap)->create(['price' => 5000]);
    $expensive = Event::factory()->published()->upcoming()->create();
    TicketCategory::factory()->for($expensive)->create(['price' => 30000]);

    getJson('/api/v2/events?filter[price_max]=10000&sort=-price')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $cheap->id);

    getJson('/api/v2/events?sort=password')
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonValidationErrors('sort');
});

it('renvoie une 404 au format du contrat pour un événement v2 en brouillon', function () {
    $draft = Event::factory()->draft()->create();

    getJson("/api/v2/events/{$draft->id}")
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 404);
});

it('n\'expose pas en v2 les routes d\'écriture de la v1', function () {
    $this->postJson('/api/v2/events', [])->assertStatus(405);
});

it('documente les deux versions dans OpenAPI', function () {
    app()->detectEnvironment(fn () => 'local');

    $paths = array_keys(getJson('/docs/api.json')->assertOk()->json('paths'));

    expect($paths)->toContain('/v1/events', '/v1/events/{event}', '/v2/events', '/v2/events/{event}');
});
