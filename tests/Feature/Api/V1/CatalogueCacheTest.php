<?php

use App\Enums\EventCategory;
use App\Models\Event;
use App\Models\TicketCategory;
use App\Models\User;
use App\Models\Venue;
use App\Support\EventCatalogueCache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

it('sert la liste v1, la liste v2 et le détail depuis le cache après le premier appel', function () {
    $event = Event::factory()->published()->upcoming()->create();
    TicketCategory::factory()->for($event)->create(['price' => 10000, 'quota' => 50]);

    foreach ([
        '/api/v1/events',
        '/api/v2/events',
        "/api/v1/events/{$event->id}",
        "/api/v2/events/{$event->id}",
    ] as $url) {
        getJson($url)->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();

        getJson($url)->assertOk();

        expect(DB::getQueryLog())->toBeEmpty();
        DB::disableQueryLog();
    }
});

it('partage la même clé de cache pour deux URLs ayant les mêmes paramètres dans un ordre différent', function () {
    $venue = Venue::factory()->create(['city' => 'Abidjan']);
    Event::factory()->published()->upcoming()->for($venue)->create([
        'category' => EventCategory::Concert,
    ]);

    getJson('/api/v1/events?filter[city]=Abidjan&filter[category]=concert&sort=price')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    DB::flushQueryLog();
    DB::enableQueryLog();

    getJson('/api/v1/events?sort=price&filter[category]=concert&filter[city]=Abidjan')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    expect(DB::getQueryLog())->toBeEmpty();
    DB::disableQueryLog();
});

it('invalide immédiatement le cache lorsqu\'un événement est modifié ou publié', function () {
    $organizer = User::factory()->organizer()->create();
    $published = Event::factory()->published()->upcoming()->create([
        'organizer_id' => $organizer->id,
        'title' => 'Titre initial',
    ]);
    $draft = Event::factory()->draft()->upcoming()->create([
        'organizer_id' => $organizer->id,
        'title' => 'Nouvel événement',
    ]);
    TicketCategory::factory()->for($draft)->create();

    getJson('/api/v1/events')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Titre initial');

    Sanctum::actingAs($organizer, ['events:write']);

    patchJson("/api/v1/events/{$published->id}", ['title' => 'Titre mis à jour'])
        ->assertOk();

    getJson('/api/v1/events')
        ->assertOk()
        ->assertJsonPath('data.0.title', 'Titre mis à jour');

    postJson("/api/v1/events/{$draft->id}/publish")->assertOk();

    getJson('/api/v1/events')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('invalide immédiatement le cache lorsqu\'une catégorie de billets est modifiée', function () {
    $event = Event::factory()->published()->upcoming()->create();
    $category = TicketCategory::factory()->for($event)->create([
        'price' => 10000,
        'quota' => 20,
    ]);

    getJson("/api/v1/events/{$event->id}")
        ->assertOk()
        ->assertJsonPath('data.ticket_categories.0.price', 10000);

    $category->update(['price' => 15000]);

    getJson("/api/v1/events/{$event->id}")
        ->assertOk()
        ->assertJsonPath('data.ticket_categories.0.price', 15000);
});

it('expire le cache du détail au bout de 30 secondes maximum', function () {
    expect(EventCatalogueCache::DETAIL_TTL_SECONDS)->toBeLessThanOrEqual(30);

    $event = Event::factory()->published()->upcoming()->create();
    TicketCategory::factory()->for($event)->create(['quota' => 10]);

    getJson("/api/v1/events/{$event->id}")->assertOk();

    travel(31)->seconds();

    DB::flushQueryLog();
    DB::enableQueryLog();

    getJson("/api/v1/events/{$event->id}")->assertOk();

    expect(DB::getQueryLog())->not->toBeEmpty();
    DB::disableQueryLog();
});
