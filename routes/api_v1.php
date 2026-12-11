<?php

use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\TokenController;
use Illuminate\Support\Facades\Route;

// Liste des événements
Route::get('events', [EventController::class, 'index'])
    ->name('events.index');

// Détail d'un événement
Route::get('events/{event}', [EventController::class, 'show'])
    ->whereNumber('event')
    ->name('events.show');

// Authentification par jetons Sanctum
Route::post('auth/tokens', [TokenController::class, 'store'])
    ->middleware('throttle:login')
    ->name('auth.tokens.store');

Route::delete('auth/tokens/current', [TokenController::class, 'destroy'])
    ->middleware('auth:sanctum')
    ->name('auth.tokens.destroy');
