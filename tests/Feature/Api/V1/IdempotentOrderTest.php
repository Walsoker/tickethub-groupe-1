<?php

use App\Actions\PurchaseTickets;
use App\Models\Event;
use App\Models\Order;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\postJson;

/*
| BIL-404 : l'achat est idempotent grâce à l'en-tête Idempotency-Key.
*/

beforeEach(function () {
    $event = Event::factory()->published()->upcoming()->create();
    $this->category = TicketCategory::factory()->for($event)->quota(10)->create(['price' => 5000]);
    $this->buyer = User::factory()->customer()->create();

    Sanctum::actingAs($this->buyer);
});

function orderBody(int $categoryId, array $holders = ['Awa Koné']): array
{
    return ['ticket_category_id' => $categoryId, 'quantity' => count($holders), 'holders' => $holders];
}

it('refuse un achat sans Idempotency-Key avec une 400 au format du contrat', function (array $headers) {
    postJson('/api/v1/orders', orderBody($this->category->id), $headers)
        ->assertStatus(400)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson([
            'type' => 'https://api.tickethub.test/errors/bad-request',
            'status' => 400,
        ])
        ->assertJsonPath('detail', fn (string $detail) => str_contains($detail, 'Idempotency-Key'));

    assertDatabaseCount('orders', 0);
})->with([
    'en-tête absent' => [[]],
    'en-tête vide' => [['Idempotency-Key' => '   ']],
    'en-tête trop long' => [['Idempotency-Key' => str_repeat('a', 256)]],
]);

it('renvoie la même commande pour la même clé, sans nouveau billet ni nouveau débit', function () {
    $key = (string) Str::uuid();

    $first = postJson('/api/v1/orders', orderBody($this->category->id, ['Awa Koné', 'Yao Kouassi']), ['Idempotency-Key' => $key])
        ->assertCreated();

    $replay = postJson('/api/v1/orders', orderBody($this->category->id, ['Awa Koné', 'Yao Kouassi']), ['Idempotency-Key' => $key])
        ->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true');

    expect($replay->json('data'))->toBe($first->json('data'));

    assertDatabaseCount('orders', 1);
    assertDatabaseCount('tickets', 2);
    expect(Order::sole()->idempotency_key)->toBe($key);
});

it('refuse la même clé avec un corps différent avec une 422', function () {
    $key = (string) Str::uuid();

    postJson('/api/v1/orders', orderBody($this->category->id, ['Awa Koné']), ['Idempotency-Key' => $key])
        ->assertCreated();

    postJson('/api/v1/orders', orderBody($this->category->id, ['Autre porteur']), ['Idempotency-Key' => $key])
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonValidationErrors('idempotency_key');

    assertDatabaseCount('orders', 1);
    assertDatabaseCount('tickets', 1);
});

it('crée une nouvelle commande pour une nouvelle clé', function () {
    postJson('/api/v1/orders', orderBody($this->category->id), ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    postJson('/api/v1/orders', orderBody($this->category->id), ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    assertDatabaseCount('orders', 2);
    assertDatabaseCount('tickets', 2);
});

it('garde les clés propres à chaque utilisateur', function () {
    $key = (string) Str::uuid();

    postJson('/api/v1/orders', orderBody($this->category->id), ['Idempotency-Key' => $key])->assertCreated();

    Sanctum::actingAs(User::factory()->customer()->create());

    postJson('/api/v1/orders', orderBody($this->category->id), ['Idempotency-Key' => $key])->assertCreated();

    assertDatabaseCount('orders', 2);
});

it('laisse la base refuser un doublon envoyé au même instant', function () {
    $key = (string) Str::uuid();
    $body = orderBody($this->category->id);

    $order = app(PurchaseTickets::class)->handle($this->buyer, $body['ticket_category_id'], $body['quantity'], $body['holders'], $key);

    // Simule une requête concurrente qui aurait passé la vérification avant le commit de la première.
    expect(fn () => Order::query()->create([
        'user_id' => $this->buyer->id,
        'idempotency_key' => $key,
        'event_id' => $order->event_id,
        'status' => 'paid',
        'total' => 5000,
    ]))->toThrow(UniqueConstraintViolationException::class);
});
