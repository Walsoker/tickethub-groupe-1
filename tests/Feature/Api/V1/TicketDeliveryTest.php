<?php

use App\Jobs\GenerateTickets;
use App\Mail\OrderConfirmed;
use App\Models\Event;
use App\Models\Order;
use App\Models\TicketCategory;
use App\Models\User;
use App\Support\TicketQrCode;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\postJson;

/*
| BIL-405 : billets PDF et e-mail générés en arrière-plan par le job GenerateTickets.
*/

beforeEach(function () {
    $event = Event::factory()->published()->upcoming()->create(['title' => 'Festival des Lagunes']);
    $this->category = TicketCategory::factory()->for($event)->quota(10)->create(['name' => 'VIP', 'price' => 25000]);
    $this->buyer = User::factory()->customer()->create(['email' => 'awa@example.test']);

    Sanctum::actingAs($this->buyer);
});

function purchase(int $categoryId, array $holders, ?string $key = null): TestResponse
{
    return postJson('/api/v1/orders', [
        'ticket_category_id' => $categoryId,
        'quantity' => count($holders),
        'holders' => $holders,
    ], ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
}

it('pousse le job GenerateTickets avec la bonne commande, après le commit', function () {
    Queue::fake();

    purchase($this->category->id, ['Awa Koné', 'Yao Kouassi'])->assertCreated();

    $order = Order::sole();

    Queue::assertPushed(GenerateTickets::class, 1);
    Queue::assertPushed(GenerateTickets::class, fn (GenerateTickets $job) => $job->order->is($order) && $job->afterCommit === true);
});

it('répond sans attendre la génération des billets', function () {
    Queue::fake();
    Mail::fake();

    purchase($this->category->id, ['Awa Koné'])->assertCreated();

    // Le job est seulement déposé dans la file : aucun PDF ni e-mail pendant la requête.
    expect(Storage::disk('tickets')->allFiles())->toBe([]);
    Mail::assertNothingSent();
});

it('ne pousse pas de job pour un rejeu ni pour un achat refusé', function () {
    Queue::fake();
    $key = (string) Str::uuid();

    purchase($this->category->id, ['Awa Koné'], $key)->assertCreated();
    purchase($this->category->id, ['Awa Koné'], $key)->assertOk();

    $this->category->update(['quota' => 1]);
    purchase($this->category->id, ['Yao Kouassi'])->assertConflict();

    Queue::assertPushed(GenerateTickets::class, 1);
});

it('génère un PDF par billet puis envoie OrderConfirmed avec les PDF en pièces jointes', function () {
    Queue::fake();
    Mail::fake();

    purchase($this->category->id, ['Awa Koné', 'Yao Kouassi'])->assertCreated();
    $order = Order::sole();

    (new GenerateTickets($order))->handle();

    $disk = Storage::disk('tickets');
    expect($disk->allFiles())->toHaveCount(2);

    foreach ($order->tickets as $ticket) {
        $path = GenerateTickets::pathFor($ticket);
        $disk->assertExists($path);
        expect(substr((string) $disk->get($path), 0, 5))->toBe('%PDF-');
    }

    Mail::assertSent(OrderConfirmed::class, function (OrderConfirmed $mail) use ($order) {
        return $mail->hasTo('awa@example.test')
            && $mail->order->is($order)
            && count($mail->attachments()) === 2;
    });
});

it('ne régénère pas les PDF déjà produits lors d\'un nouvel essai', function () {
    Queue::fake();
    Mail::fake();

    purchase($this->category->id, ['Awa Koné'])->assertCreated();
    $order = Order::sole();
    $path = GenerateTickets::pathFor($order->tickets->first());

    Storage::disk('tickets')->put($path, '%PDF-déjà généré');

    (new GenerateTickets($order))->handle();

    expect(Storage::disk('tickets')->get($path))->toBe('%PDF-déjà généré');
    Mail::assertSent(OrderConfirmed::class, 1);
});

it('rédige l\'e-mail de confirmation avec l\'événement et les porteurs', function () {
    Queue::fake();

    purchase($this->category->id, ['Awa Koné', 'Yao Kouassi'])->assertCreated();
    $order = Order::sole()->load(['user', 'event', 'tickets.ticketCategory']);

    Storage::disk('tickets')->put('a.pdf', '%PDF-a');
    Storage::disk('tickets')->put('b.pdf', '%PDF-b');

    $mail = new OrderConfirmed($order, ['a.pdf', 'b.pdf']);

    $mail->assertHasSubject("Vos billets — commande n° {$order->id}");
    $mail->assertSeeInHtml('Festival des Lagunes');
    $mail->assertSeeInHtml('Awa Koné');
    $mail->assertSeeInHtml('Yao Kouassi');
    $mail->assertSeeInHtml('vos 2 billets');
});

it('prévoit 3 essais espacés, puis signale l\'échec', function () {
    Queue::fake();
    purchase($this->category->id, ['Awa Koné'])->assertCreated();
    $job = new GenerateTickets(Order::sole());

    expect($job->tries)->toBe(3)
        ->and($job->backoff())->toBe([10, 60, 300]);

    Log::shouldReceive('error')
        ->once()
        ->withArgs(fn (string $message, array $context) => $context['order_id'] === $job->order->id
            && $context['error'] === 'Mailpit injoignable');

    $job->failed(new RuntimeException('Mailpit injoignable'));
});

it('encode le code du billet dans un QR code SVG, sans extension GD', function () {
    $uri = TicketQrCode::dataUri('3f2a9c4e-0000-4000-8000-000000000000');

    expect($uri)->toStartWith('data:image/svg+xml;base64,')
        ->and(base64_decode(substr($uri, strlen('data:image/svg+xml;base64,'))))->toContain('<svg');
});
