<?php

use App\Http\Controllers\Api\V2\EventController;
use Illuminate\Support\Facades\Route;

/*
| API v2 — préfixe /api/v2, noms de routes « v2. ».
| Changement cassant par rapport à la v1 : les prix sont au format { amount, currency }.
| Les Form Requests et les Actions sont partagées avec la v1.
*/

// Liste des événements
Route::get('events', [EventController::class, 'index'])
    ->name('events.index');

// Détail d'un événement
Route::get('events/{event}', [EventController::class, 'show'])
    ->whereNumber('event')
    ->name('events.show');
