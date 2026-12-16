<?php

use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\postJson;

it('empêche la survente sur un quota de 1 : deux achats successifs renvoient 201 puis 409', function () {
    $event = Event::factory()->published()->upcoming()->create();
    $category = TicketCategory::factory()->for($event)->quota(1)->create(['price' => 10000]);

    $firstBuyer = User::factory()->customer()->create();
    $secondBuyer = User::factory()->customer()->create();

    Sanctum::actingAs($firstBuyer);

    postJson('/api/v1/orders', [
        'ticket_category_id' => $category->id,
        'quantity' => 1,
        'holders' => ['Awa Koné'],
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()
        ->assertJsonPath('data.status', OrderStatus::Paid->value)
        ->assertJsonPath('data.tickets.0.holder_name', 'Awa Koné');

    Sanctum::actingAs($secondBuyer);

    postJson('/api/v1/orders', [
        'ticket_category_id' => $category->id,
        'quantity' => 1,
        'holders' => ['Kouassi Yao'],
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertConflict()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson([
            'type' => 'https://api.tickethub.test/errors/conflict',
            'title' => 'Conflit',
            'status' => 409,
            'remaining' => 0,
        ]);

    assertDatabaseCount('tickets', 1);
});

it('renvoie une 409 avec le nombre exact de places restantes quand le stock est insuffisant', function () {
    $event = Event::factory()->published()->upcoming()->create();
    $category = TicketCategory::factory()->for($event)->quota(3)->create(['price' => 5000]);
    Ticket::factory()->count(2)->for($category)->create();

    $buyer = User::factory()->customer()->create();
    Sanctum::actingAs($buyer);

    postJson('/api/v1/orders', [
        'ticket_category_id' => $category->id,
        'quantity' => 2,
        'holders' => ['Porteur 1', 'Porteur 2'],
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertConflict()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 409)
        ->assertJsonPath('remaining', 1);
});

it('crée la commande et les billets avec UUID et noms des porteurs', function () {
    $event = Event::factory()->published()->upcoming()->create();
    $category = TicketCategory::factory()->for($event)->quota(10)->create(['price' => 7500]);
    $buyer = User::factory()->customer()->create();

    Sanctum::actingAs($buyer);

    $response = postJson('/api/v1/orders', [
        'ticket_category_id' => $category->id,
        'quantity' => 2,
        'holders' => ['Alice Touré', 'Moussa Diallo'],
    ], ['Idempotency-Key' => (string) Str::uuid()]);

    $response->assertCreated()
        ->assertJsonCount(2, 'data.tickets')
        ->assertJsonPath('data.event_id', $event->id)
        ->assertJsonPath('data.status', OrderStatus::Paid->value)
        ->assertJsonPath('data.total', '15000.00');

    assertDatabaseHas('orders', [
        'id' => $response->json('data.id'),
        'user_id' => $buyer->id,
        'event_id' => $event->id,
        'status' => OrderStatus::Paid->value,
    ]);

    assertDatabaseHas('tickets', ['holder_name' => 'Alice Touré']);
    assertDatabaseHas('tickets', ['holder_name' => 'Moussa Diallo']);
});

it('refuse l\'achat sans jeton d\'authentification avec une 401', function () {
    $event = Event::factory()->published()->upcoming()->create();
    $category = TicketCategory::factory()->for($event)->quota(5)->create();

    postJson('/api/v1/orders', [
        'ticket_category_id' => $category->id,
        'quantity' => 1,
        'holders' => ['Anonyme'],
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json');
});

it('refuse une quantité hors [1, 6] ou un nombre de porteurs incohérent avec une 422', function () {
    $event = Event::factory()->published()->upcoming()->create();
    $category = TicketCategory::factory()->for($event)->quota(10)->create();
    $buyer = User::factory()->customer()->create();

    Sanctum::actingAs($buyer);

    postJson('/api/v1/orders', [
        'ticket_category_id' => $category->id,
        'quantity' => 7,
        'holders' => ['A', 'B', 'C', 'D', 'E', 'F', 'G'],
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonValidationErrors('quantity');

    postJson('/api/v1/orders', [
        'ticket_category_id' => $category->id,
        'quantity' => 2,
        'holders' => ['Un seul porteur'],
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonValidationErrors('holders');
});

it('refuse l\'achat pour un événement en brouillon ou déjà passé avec une 422', function () {
    $buyer = User::factory()->customer()->create();
    Sanctum::actingAs($buyer);

    $draftEvent = Event::factory()->draft()->upcoming()->create();
    $draftCategory = TicketCategory::factory()->for($draftEvent)->quota(5)->create();

    postJson('/api/v1/orders', [
        'ticket_category_id' => $draftCategory->id,
        'quantity' => 1,
        'holders' => ['Client'],
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonValidationErrors('ticket_category_id');

    $pastEvent = Event::factory()->published()->past()->create();
    $pastCategory = TicketCategory::factory()->for($pastEvent)->quota(5)->create();

    postJson('/api/v1/orders', [
        'ticket_category_id' => $pastCategory->id,
        'quantity' => 1,
        'holders' => ['Client'],
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonValidationErrors('ticket_category_id');
});
