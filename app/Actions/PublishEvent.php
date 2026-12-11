<?php

namespace App\Actions;

use App\Enums\EventStatus;
use App\Models\Event;
use Illuminate\Validation\ValidationException;

class PublishEvent
{
    public function handle(Event $event): Event
    {
        $errors = [];

        if (! $event->ticketCategories()->exists()) {
            $errors['ticket_categories'] = [
                'Un événement doit posséder au moins une catégorie de billets pour être publié.',
            ];
        }

        if (! $event->starts_at->isFuture()) {
            $errors['starts_at'] = [
                "La date de début de l'événement doit être dans le futur pour être publié.",
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $event->update([
            'status' => EventStatus::Published,
        ]);

        return $event->refresh()->load('venue');
    }
}

