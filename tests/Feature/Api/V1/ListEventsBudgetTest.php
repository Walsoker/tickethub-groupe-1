<?php

use App\Models\Event;
use App\Models\Ticket;
use App\Models\TicketCategory;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\getJson;

/** Crée une catégorie de billets avec un prix, un quota et un nombre de billets déjà vendus. */
function ticketCategory(Event $event, int $price, int $quota, int $sold = 0): TicketCategory
{
    $category = TicketCategory::factory()->for($event)->quota($quota)->create(['price' => $price]);

    if ($sold > 0) {
        Ticket::factory()->count($sold)->for($category)->create();
    }

    return $category;
}

it('garde les événements dont au moins une catégorie respecte le budget', function () {
    $affordable = Event::factory()->published()->upcoming()->create();
    ticketCategory($affordable, price: 25000, quota: 10);
    ticketCategory($affordable, price: 5000, quota: 10);

    $tooExpensive = Event::factory()->published()->upcoming()->create();
    ticketCategory($tooExpensive, price: 15000, quota: 10);

    $exactPrice = Event::factory()->published()->upcoming()->create();
    ticketCategory($exactPrice, price: 10000, quota: 10);

    $ids = collect(getJson('/api/v1/events?filter[price_max]=10000')->assertOk()->json('data'))->pluck('id');

    expect($ids)->toContain($affordable->id, $exactPrice->id)
        ->not->toContain($tooExpensive->id);
});

it('garde les événements dont au moins une catégorie a des places restantes', function () {
    $available = Event::factory()->published()->upcoming()->create();
    ticketCategory($available, price: 5000, quota: 2, sold: 2);
    ticketCategory($available, price: 8000, quota: 3, sold: 1);

    $soldOut = Event::factory()->published()->upcoming()->create();
    ticketCategory($soldOut, price: 5000, quota: 2, sold: 2);

    $withoutCategories = Event::factory()->published()->upcoming()->create();

    getJson('/api/v1/events?filter[available]=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $available->id);

    expect($withoutCategories->id)->not->toBe($available->id);
});

it('applique budget et disponibilité à la même catégorie de billets', function () {
    // VIP disponible mais trop chère + Standard pas chère mais complète : ne doit PAS sortir.
    $trap = Event::factory()->published()->upcoming()->create();
    ticketCategory($trap, price: 50000, quota: 10, sold: 0);
    ticketCategory($trap, price: 5000, quota: 2, sold: 2);

    // Une même catégorie pas chère ET disponible : doit sortir.
    $match = Event::factory()->published()->upcoming()->create();
    ticketCategory($match, price: 5000, quota: 5, sold: 4);

    getJson('/api/v1/events?filter[price_max]=10000&filter[available]=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $match->id);
});

it('ignore filter[available]=0', function () {
    $soldOut = Event::factory()->published()->upcoming()->create();
    ticketCategory($soldOut, price: 5000, quota: 1, sold: 1);

    $ids = collect(getJson('/api/v1/events?filter[available]=0')->assertOk()->json('data'))->pluck('id');

    expect($ids)->toContain($soldOut->id);
});

it('ne fait pas dépendre le nombre de requêtes SQL du nombre d\'événements', function () {
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        getJson('/api/v1/events?filter[price_max]=10000&filter[available]=1&per_page=100')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $createEvents = function (int $count): void {
        Event::factory()->published()->upcoming()->count($count)->create()
            ->each(fn (Event $event) => ticketCategory($event, price: 5000, quota: 10, sold: 1));
    };

    $createEvents(2);
    $withFewEvents = $countQueries();

    $createEvents(8);
    $withMoreEvents = $countQueries();

    expect(getJson('/api/v1/events?filter[price_max]=10000&filter[available]=1&per_page=100')->json('meta.total'))
        ->toBe(10)
        ->and($withMoreEvents)->toBe($withFewEvents);
});

it('refuse un budget ou une disponibilité invalides avec une 422', function (string $query, string $field) {
    getJson("/api/v1/events?{$query}")
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonValidationErrors($field);
})->with([
    'budget négatif' => ['filter[price_max]=-1', 'filter.price_max'],
    'budget non numérique' => ['filter[price_max]=gratuit', 'filter.price_max'],
    'disponibilité non booléenne' => ['filter[available]=peut-etre', 'filter.available'],
]);
