<?php

use function Pest\Laravel\getJson;

/*
| BIL-206 : verrouille la liste blanche des paramètres de GET /api/v1/events.
| Chaque paramètre invalide doit être refusé avec une 422 au format du contrat,
| et l'erreur doit viser le bon champ.
*/

it('refuse les paramètres invalides', function (string $query, string $field) {
    getJson("/api/v1/events?{$query}")
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 422)
        ->assertJsonPath('type', 'https://api.tickethub.test/errors/validation-failed')
        ->assertJsonValidationErrors($field);
})->with([
    'tri interdit' => ['sort=password', 'sort'],
    'tri avec injection SQL' => ['sort='.urlencode('id;DROP TABLE users'), 'sort'],
    'tri sur une colonne non exposée' => ['sort=organizer_id', 'sort'],
    'catégorie inconnue' => ['filter[category]=cinema', 'filter.category'],
    'filtre inconnu' => ['filter[organizer_id]=1', 'filter'],
    'filtre passé en texte au lieu d\'un tableau' => ['filter=Abidjan', 'filter'],
    'date de début invalide' => ['filter[starts_after]=pas-une-date', 'filter.starts_after'],
    'plage de dates inversée' => ['filter[starts_after]=2027-06-01&filter[starts_before]=2027-01-01', 'filter.starts_before'],
    'budget négatif' => ['filter[price_max]=-500', 'filter.price_max'],
    'budget non entier' => ['filter[price_max]=10.5', 'filter.price_max'],
    'disponibilité non booléenne' => ['filter[available]=oui', 'filter.available'],
    'ville trop longue' => ['filter[city]='.str_repeat('a', 101), 'filter.city'],
    'recherche trop courte' => ['q=ja', 'q'],
    'per_page à zéro' => ['per_page=0', 'per_page'],
    'per_page au-delà de 100' => ['per_page=101', 'per_page'],
]);
