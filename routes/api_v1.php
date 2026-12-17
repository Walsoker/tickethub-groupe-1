<?php

use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\TokenController;
use App\Http\Middleware\RequireIdempotencyKey;
use Illuminate\Support\Facades\Route;

// Liste des événements
Route::get('events', [EventController::class, 'index'])
    ->name('events.index');

// Détail d'un événement
Route::get('events/{event}', [EventController::class, 'show'])
    ->whereNumber('event')
    ->name('events.show');

// Gestion des événements par un organisateur (ou admin)
Route::middleware(['auth:sanctum', 'ability:events:write'])->group(function () {
    Route::post('events', [EventController::class, 'store'])
        ->name('events.store');

    Route::patch('events/{event}', [EventController::class, 'update'])
        ->whereNumber('event')
        ->name('events.update');

    Route::post('events/{event}/publish', [EventController::class, 'publish'])
        ->whereNumber('event')
        ->name('events.publish');

    Route::post('events/{event}/cancel', [EventController::class, 'cancel'])
        ->whereNumber('event')
        ->name('events.cancel');

    Route::get('events/{event}/cancellation', [EventController::class, 'cancellation'])
        ->whereNumber('event')
        ->name('events.cancellation');
});

// Authentification par jetons Sanctum
Route::post('auth/tokens', [TokenController::class, 'store'])
    ->middleware('throttle:login')
    ->name('auth.tokens.store');

Route::delete('auth/tokens/current', [TokenController::class, 'destroy'])
    ->middleware('auth:sanctum')
    ->name('auth.tokens.destroy');

// Achat de billets (clients authentifiés), idempotent grâce à l'en-tête Idempotency-Key
Route::post('orders', [OrderController::class, 'store'])
    ->middleware(['auth:sanctum', RequireIdempotencyKey::class])
    ->name('orders.store');
