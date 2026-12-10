<?php

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

beforeEach(function () {
    // Scramble n'ouvre la documentation qu'en environnement local (middleware RestrictedDocsAccess).
    app()->detectEnvironment(fn () => 'local');
});

it('publie la documentation sur /docs/api', function () {
    get('/docs/api')->assertOk();
});

it('décrit les deux endpoints du catalogue et chaque filtre avec son type', function () {
    $spec = getJson('/docs/api.json')->assertOk()->json();

    expect($spec['paths'])->toHaveKeys(['/v1/events', '/v1/events/{event}']);

    $parameters = collect($spec['paths']['/v1/events']['get']['parameters'])->keyBy('name');

    expect($parameters->keys()->all())->toContain(
        'filter[city]', 'filter[category]', 'filter[starts_after]', 'filter[starts_before]',
        'filter[price_max]', 'filter[available]', 'q', 'sort', 'per_page',
    )
        ->and($parameters['filter[price_max]']['schema']['type'])->toBe('integer')
        ->and($parameters['filter[available]']['schema']['type'])->toBe('boolean')
        ->and($parameters['sort']['schema']['enum'])->toBe(['starts_at', '-starts_at', 'title', '-title', 'price', '-price'])
        ->and($spec['components']['schemas']['EventCategory']['enum'])->toBe(['concert', 'sport', 'conference', 'theatre', 'festival']);
});

it('documente les réponses 404 et 422 au format du contrat', function () {
    $spec = getJson('/docs/api.json')->assertOk()->json();

    expect($spec['paths']['/v1/events']['get']['responses']['422']['$ref'])
        ->toBe('#/components/responses/ProblemValidationError')
        ->and($spec['paths']['/v1/events/{event}']['get']['responses']['404']['$ref'])
        ->toBe('#/components/responses/ProblemNotFound');

    $validation = $spec['components']['responses']['ProblemValidationError']['content']['application/problem+json']['schema'];
    $notFound = $spec['components']['responses']['ProblemNotFound']['content']['application/problem+json']['schema'];

    expect($validation['required'])->toBe(['type', 'title', 'status', 'detail', 'errors'])
        ->and($notFound['required'])->toBe(['type', 'title', 'status', 'detail']);
});
