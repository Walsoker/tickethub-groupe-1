<?php

use App\Models\Event;
use App\Models\Ticket;
use App\Models\TicketCategory;

use function Pest\Laravel\getJson;

it('affiche le détail publié avec les places restantes calculées', function () {
    $event = Event::factory()->published()->upcoming()->create();
    $category = TicketCategory::factory()
        ->for($event)
        ->quota(10)
        ->create(['name' => 'VIP', 'price' => 15000]);

    Ticket::factory()->count(3)->for($category)->create();

    getJson("/api/v1/events/{$event->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $event->id)
        ->assertJsonPath('data.title', $event->title)
        ->assertJsonPath('data.ticket_categories.0.name', 'VIP')
        ->assertJsonPath('data.ticket_categories.0.price', 15000)
        ->assertJsonPath('data.ticket_categories.0.remaining', 7)
        ->assertJsonStructure([
            'data' => [
                'id',
                'title',
                'category',
                'starts_at',
                'ticket_categories' => [
                    '*' => ['name', 'price', 'remaining'],
                ],
            ],
        ]);
});

it('renvoie une erreur problem details pour un événement inexistant', function () {
    getJson('/api/v1/events/999999')
        ->assertStatus(404)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson([
            'type' => 'https://api.tickethub.test/errors/not-found',
            'title' => 'Ressource introuvable',
            'status' => 404,
        ]);
});

it('renvoie une erreur 404 pour un événement en brouillon', function () {
    $event = Event::factory()->draft()->create();

    getJson("/api/v1/events/{$event->id}")
        ->assertStatus(404)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('detail', 'Aucun événement publié ne correspond à cet identifiant.')
        ->assertJsonPath('status', 404);
});
