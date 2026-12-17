<?php

use App\Jobs\GenerateTickets;
use App\Models\Event;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\postJson;

it('configure les files prioritaires tickets puis default dans Horizon', function () {
    expect(config('horizon.defaults.supervisor-1.queue'))
        ->toBe(['tickets', 'default']);
});

it('envoie le job GenerateTickets sur la file prioritaire tickets', function () {
    Queue::fake();

    $event = Event::factory()->published()->upcoming()->create();
    $category = TicketCategory::factory()->for($event)->quota(10)->create(['price' => 5000]);
    $buyer = User::factory()->customer()->create();

    Sanctum::actingAs($buyer);

    postJson('/api/v1/orders', [
        'ticket_category_id' => $category->id,
        'quantity' => 1,
        'holders' => ['Client Horizon'],
    ], [
        'Idempotency-Key' => (string) Str::uuid(),
    ])->assertCreated();

    Queue::assertPushedOn('tickets', GenerateTickets::class);
});

it('réserve l\'accès au tableau de bord Horizon aux administrateurs hors local', function () {
    $admin = User::factory()->admin()->create();
    $organizer = User::factory()->organizer()->create();
    $customer = User::factory()->customer()->create();

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($organizer)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser($customer)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser(null)->allows('viewHorizon'))->toBeFalse();
});
