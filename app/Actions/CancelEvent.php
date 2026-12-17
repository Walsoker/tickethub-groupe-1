<?php

namespace App\Actions;

use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Jobs\RefundOrder;
use App\Models\Event;
use App\Models\Order;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Validation\ValidationException;

class CancelEvent
{
    public function handle(Event $event): Batch
    {
        if ($event->status === EventStatus::Cancelled) {
            throw ValidationException::withMessages([
                'event' => ['Cet événement est déjà annulé.'],
            ]);
        }

        $event->update([
            'status' => EventStatus::Cancelled,
        ]);

        $jobs = Order::query()
            ->where('event_id', $event->id)
            ->where('status', OrderStatus::Paid->value)
            ->get()
            ->map(fn (Order $order): RefundOrder => new RefundOrder($order));

        $batch = Bus::batch($jobs)
            ->name("Annulation événement {$event->id}")
            ->allowFailures()
            ->dispatch();

        $event->update([
            'cancellation_batch_id' => $batch->id,
        ]);

        return $batch;
    }
}
