<?php

use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Jobs\RefundOrder;
use App\Mail\OrderRefunded;
use App\Models\Event;
use App\Models\Order;
use App\Models\User;
use Illuminate\Bus\PendingBatch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

it('annule un événement en 202 Accepted et lance un batch de RefundOrder pour chaque commande payée', function () {
    Bus::fake();

    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->published()->upcoming()->create(['organizer_id' => $organizer->id]);

    $paidFirst = Order::factory()->paid()->for($event)->create();
    $paidSecond = Order::factory()->paid()->for($event)->create();
    Order::factory()->for($event)->create(['status' => OrderStatus::Pending]);
    Order::factory()->for($event)->create(['status' => OrderStatus::Cancelled]);

    Sanctum::actingAs($organizer, ['events:write']);

    postJson("/api/v1/events/{$event->id}/cancel")
        ->assertAccepted()
        ->assertJsonStructure(['batch_id', 'status_url'])
        ->assertJsonPath('status_url', "/api/v1/events/{$event->id}/cancellation");

    assertDatabaseHas('events', [
        'id' => $event->id,
        'status' => EventStatus::Cancelled->value,
    ]);

    Bus::assertBatched(function (PendingBatch $batch) use ($paidFirst, $paidSecond): bool {
        $orderIds = $batch->jobs
            ->filter(fn (object $job): bool => $job instanceof RefundOrder)
            ->map(fn (RefundOrder $job): int => $job->order->id)
            ->all();

        return $batch->allowsFailures()
            && count($orderIds) === 2
            && in_array($paidFirst->id, $orderIds, true)
            && in_array($paidSecond->id, $orderIds, true);
    });
});

it('autorise un administrateur à annuler n\'importe quel événement mais refuse les autres utilisateurs', function () {
    Bus::fake();

    $owner = User::factory()->organizer()->create();
    $otherOrganizer = User::factory()->organizer()->create();
    $customer = User::factory()->customer()->create();
    $admin = User::factory()->admin()->create();
    $event = Event::factory()->published()->upcoming()->create(['organizer_id' => $owner->id]);

    Sanctum::actingAs($otherOrganizer, ['events:write']);
    postJson("/api/v1/events/{$event->id}/cancel")
        ->assertForbidden()
        ->assertHeader('Content-Type', 'application/problem+json');

    Sanctum::actingAs($customer, []);
    postJson("/api/v1/events/{$event->id}/cancel")
        ->assertForbidden()
        ->assertHeader('Content-Type', 'application/problem+json');

    Sanctum::actingAs($admin, ['events:write']);
    postJson("/api/v1/events/{$event->id}/cancel")
        ->assertAccepted();
});

it('retourne l\'avancement du lot via GET /api/v1/events/{event}/cancellation', function () {
    Mail::fake();

    $organizer = User::factory()->organizer()->create();
    $event = Event::factory()->published()->upcoming()->create(['organizer_id' => $organizer->id]);

    Order::factory()->paid()->count(2)->for($event)->create();

    Sanctum::actingAs($organizer, ['events:write']);

    $cancelResponse = postJson("/api/v1/events/{$event->id}/cancel")->assertAccepted();
    $batchId = $cancelResponse->json('batch_id');

    getJson("/api/v1/events/{$event->id}/cancellation")
        ->assertOk()
        ->assertJson([
            'batch_id' => $batchId,
            'total' => 2,
            'processed' => 2,
            'failed' => 0,
            'progress' => 100,
        ]);

    Mail::assertSent(OrderRefunded::class, 2);
});

it('rend le job RefundOrder idempotent sur une commande déjà remboursée', function () {
    Mail::fake();

    $event = Event::factory()->published()->upcoming()->create();
    $order = Order::factory()->paid()->for($event)->create();

    $job = new RefundOrder($order);
    $job->handle();

    assertDatabaseHas('orders', [
        'id' => $order->id,
        'status' => OrderStatus::Refunded->value,
    ]);
    Mail::assertSent(OrderRefunded::class, 1);

    // Deuxième exécution (ex. retry ou relance manuelle depuis Horizon) : ne fait rien.
    $job->handle();

    Mail::assertSent(OrderRefunded::class, 1);
});
