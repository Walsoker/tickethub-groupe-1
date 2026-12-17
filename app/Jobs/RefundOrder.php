<?php

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Mail\OrderRefunded;
use App\Models\Order;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class RefundOrder implements ShouldQueue
{
    use Batchable, Queueable;

    public int $tries = 3;

    public function __construct(public Order $order) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $order = $this->order->fresh(['user', 'event']);

        if ($order === null || $order->status === OrderStatus::Refunded) {
            return;
        }

        $order->update([
            'status' => OrderStatus::Refunded,
        ]);

        Mail::to($order->user)->send(new OrderRefunded($order));
    }
}
