<?php

use App\Enums\EventCategory;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\TicketCategory;
use App\Models\User;
use App\Models\Venue;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

it('permet à un organisateur avec ability events:write de créer un événement en brouillon', function () {
    $organizer = User::factory()->organizer()->create();
    $venue = Venue::factory()->create();

    Sanctum::actingAs($organizer, ['events:write']);

    $startsAt = now()->addMonth()->toIso8601String();
    $endsAt = now()->addMonth()->addHours(3)->toIso8601String();

    $response = postJson('/api/v1/events', [
        'venue_id' => $venue->id,
        'title' => 'Concert Afrobeat Abidjan',
        'description' => 'Une soirée inoubliable.',
        'category' => EventCategory::Concert->value,
        'starts_at' => $startsAt,
        'ends_at' => $endsAt,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.title', 'Concert Afrobeat Abidjan')
        ->assertJsonPath('data.status', EventStatus::Draft->value)
        ->assertJsonPath('data.organizer_id', $organizer->id)
        ->assertJsonPath('data.venue.id', $venue->id);

    assertDatabaseHas('events', [
        'id' => $response->json('data.id'),
        'organizer_id' => $organizer->id,
        'status' => EventStatus::Draft->value,
    ]);
});

it('refuse la gestion des événements sans jeton avec une 401', function () {
    $event = Event::factory()->draft()->upcoming()->create();

    postJson('/api/v1/events', [])
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json');

    patchJson("/api/v1/events/{$event->id}", ['title' => 'Nouveau titre'])
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json');

    postJson("/api/v1/events/{$event->id}/publish")
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json');
});

it('refuse un jeton sans ability events:write avec une 403', function () {
    $customer = User::factory()->customer()->create();
    $venue = Venue::factory()->create();

    Sanctum::actingAs($customer, []);

    postJson('/api/v1/events', [
        'venue_id' => $venue->id,
        'title' => 'Tentative client',
        'category' => EventCategory::Concert->value,
        'starts_at' => now()->addMonth()->toIso8601String(),
    ])->assertForbidden()
        ->assertHeader('Content-Type', 'application/problem+json');

    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->draft()->upcoming()->create(['organizer_id' => $organizer->id]);

    Sanctum::actingAs($organizer, []);

    patchJson("/api/v1/events/{$event->id}", ['title' => 'Sans ability'])
        ->assertForbidden()
        ->assertHeader('Content-Type', 'application/problem+json');
});

it('permet à l\'organisateur propriétaire de modifier son événement', function () {
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->draft()->upcoming()->create([
        'organizer_id' => $organizer->id,
        'title' => 'Ancien titre',
    ]);

    Sanctum::actingAs($organizer, ['events:write']);

    patchJson("/api/v1/events/{$event->id}", [
        'title' => 'Nouveau titre',
    ])->assertOk()
        ->assertJsonPath('data.title', 'Nouveau titre');

    assertDatabaseHas('events', [
        'id' => $event->id,
        'title' => 'Nouveau titre',
    ]);
});

it('interdit à un autre organisateur de modifier ou publier l\'événement d\'un concurrent', function () {
    $owner = User::factory()->organizer()->create();
    $otherOrganizer = User::factory()->organizer()->create();
    $event = Event::factory()->draft()->upcoming()->create(['organizer_id' => $owner->id]);
    TicketCategory::factory()->for($event)->create();

    Sanctum::actingAs($otherOrganizer, ['events:write']);

    patchJson("/api/v1/events/{$event->id}", ['title' => 'Piratage'])
        ->assertForbidden()
        ->assertHeader('Content-Type', 'application/problem+json');

    postJson("/api/v1/events/{$event->id}/publish")
        ->assertForbidden()
        ->assertHeader('Content-Type', 'application/problem+json');
});

it('autorise un administrateur à modifier et publier n\'importe quel événement', function () {
    $owner = User::factory()->organizer()->create();
    $admin = User::factory()->admin()->create();
    $event = Event::factory()->draft()->upcoming()->create(['organizer_id' => $owner->id]);
    TicketCategory::factory()->for($event)->create();

    Sanctum::actingAs($admin, ['events:write']);

    patchJson("/api/v1/events/{$event->id}", ['title' => 'Modifié par admin'])
        ->assertOk()
        ->assertJsonPath('data.title', 'Modifié par admin');

    postJson("/api/v1/events/{$event->id}/publish")
        ->assertOk()
        ->assertJsonPath('data.status', EventStatus::Published->value);
});

it('publie un événement ayant au moins une catégorie de billets et une date future', function () {
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->draft()->upcoming()->create(['organizer_id' => $organizer->id]);
    TicketCategory::factory()->for($event)->create();

    Sanctum::actingAs($organizer, ['events:write']);

    postJson("/api/v1/events/{$event->id}/publish")
        ->assertOk()
        ->assertJsonPath('data.status', EventStatus::Published->value);

    assertDatabaseHas('events', [
        'id' => $event->id,
        'status' => EventStatus::Published->value,
    ]);
});

it('refuse la publication sans catégorie de billets avec une 422', function () {
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->draft()->upcoming()->create(['organizer_id' => $organizer->id]);

    Sanctum::actingAs($organizer, ['events:write']);

    postJson("/api/v1/events/{$event->id}/publish")
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonValidationErrors('ticket_categories');
});

it('refuse la publication avec une date passée avec une 422', function () {
    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->draft()->past()->create(['organizer_id' => $organizer->id]);
    TicketCategory::factory()->for($event)->create();

    Sanctum::actingAs($organizer, ['events:write']);

    postJson("/api/v1/events/{$event->id}/publish")
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonValidationErrors('starts_at');
});

