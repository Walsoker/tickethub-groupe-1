<?php

use App\Http\Controllers\Api\V1\EventController;
use Illuminate\Support\Facades\Route;

// Liste des événements
Route::get('events', [EventController::class, 'index'])
    ->name('events.index');

// Détail d'un événement
Route::get('events/{event}', [EventController::class, 'show'])
    ->whereNumber('event')
    ->name('events.show');
