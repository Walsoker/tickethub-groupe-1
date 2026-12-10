<?php

use App\Enums\EventCategory;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\Venue;

use function Pest\Laravel\getJson;

/*
| BIL-206 : verrouille le contrat de GET /api/v1/events par des tests paramétrés.
*/

/**
 * Trois événements aux dates, titres et prix volontairement « croisés »,
 * pour qu'aucun tri ne donne le même ordre qu'un autre par hasard.
 *
 * @return array{alpha: Event, bravo: Event, charlie: Event}
 */
function eventsToSort(): array
{
    $make = function (string $title, int $daysAhead, int $minPrice): Event {
        $event = Event::factory()->published()->create([
            'title' => $title,
            'starts_at' => now()->addDays($daysAhead)->startOfMinute(),
        ]);
        TicketCategory::factory()->for($event)->create(['price' => $minPrice]);
        TicketCategory::factory()->for($event)->create(['price' => $minPrice + 20000]);

        return $event;
    };

    return [
        'alpha' => $make('Alpha Blondy en concert', daysAhead: 30, minPrice: 10000),
        'bravo' => $make('Bravo Festival', daysAhead: 10, minPrice: 25000),
        'charlie' => $make('Charlie Jazz Club', daysAhead: 20, minPrice: 5000),
    ];
}

it('trie réellement les résultats selon chaque tri autorisé', function (string $sort, array $expectedOrder) {
    $events = eventsToSort();

    $ids = collect(getJson("/api/v1/events?sort={$sort}")->assertOk()->json('data'))->pluck('id')->all();

    expect($ids)->toBe(array_map(fn (string $key) => $events[$key]->id, $expectedOrder));
})->with([
    'starts_at croissant' => ['starts_at', ['bravo', 'charlie', 'alpha']],
    'starts_at décroissant' => ['-starts_at', ['alpha', 'charlie', 'bravo']],
    'title croissant' => ['title', ['alpha', 'bravo', 'charlie']],
    'title décroissant' => ['-title', ['charlie', 'bravo', 'alpha']],
    'price croissant' => ['price', ['charlie', 'alpha', 'bravo']],
    'price décroissant' => ['-price', ['bravo', 'alpha', 'charlie']],
]);

it('applique starts_at croissant quand aucun tri n\'est demandé', function () {
    $events = eventsToSort();

    expect(collect(getJson('/api/v1/events')->assertOk()->json('data'))->pluck('id')->all())
        ->toBe([$events['bravo']->id, $events['charlie']->id, $events['alpha']->id]);
});

it('combine ville, catégorie, dates, budget, disponibilité et tri', function () {
    $abidjan = Venue::factory()->create(['city' => 'Abidjan']);
    $bouake = Venue::factory()->create(['city' => 'Bouaké']);

    $concert = fn (Venue $venue, int $daysAhead, array $overrides = []) => Event::factory()->published()->for($venue)->create([
        'category' => EventCategory::Concert,
        'starts_at' => now()->addDays($daysAhead),
        ...$overrides,
    ]);

    $category = function (Event $event, int $price, int $quota, int $sold = 0): void {
        $ticketCategory = TicketCategory::factory()->for($event)->quota($quota)->create(['price' => $price]);
        Ticket::factory()->count($sold)->for($ticketCategory)->create();
    };

    // Correspondent à tous les critères.
    $later = $concert($abidjan, 25);
    $category($later, price: 8000, quota: 10, sold: 3);
    $sooner = $concert($abidjan, 15);
    $category($sooner, price: 10000, quota: 5);

    // Chacun échoue sur un seul critère.
    $otherCity = $concert($bouake, 15);
    $category($otherCity, price: 5000, quota: 10);

    $otherCategory = $concert($abidjan, 15, ['category' => EventCategory::Sport]);
    $category($otherCategory, price: 5000, quota: 10);

    $outOfDates = $concert($abidjan, 60);
    $category($outOfDates, price: 5000, quota: 10);

    $tooExpensive = $concert($abidjan, 15);
    $category($tooExpensive, price: 30000, quota: 10);

    $cheapButSoldOut = $concert($abidjan, 15);
    $category($cheapButSoldOut, price: 5000, quota: 2, sold: 2);
    $category($cheapButSoldOut, price: 40000, quota: 10);

    $draft = $concert($abidjan, 15, ['status' => 'draft']);
    $category($draft, price: 5000, quota: 10);

    $query = http_build_query([
        'filter' => [
            'city' => 'Abidjan',
            'category' => 'concert',
            'starts_after' => now()->addDays(5)->toDateString(),
            'starts_before' => now()->addDays(40)->toDateString(),
            'price_max' => 10000,
            'available' => 1,
        ],
        'sort' => '-starts_at',
    ]);

    getJson("/api/v1/events?{$query}")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $later->id)
        ->assertJsonPath('data.0.price_from', 8000)
        ->assertJsonPath('data.0.venue.city', 'Abidjan')
        ->assertJsonPath('data.1.id', $sooner->id)
        ->assertJsonPath('meta.total', 2);
});
