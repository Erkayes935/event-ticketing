<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\TicketTier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ExpireOrderJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $orderId)
    {
    }

    public function handle(): void
    {
        DB::transaction(function () {
            $order = Order::with('tickets')->where('id', $this->orderId)->lockForUpdate()->first();

            if (! $order || $order->status !== 'pending') {
                return;
            }

            $order->update(['status' => 'expired']);

            $groupedTickets = $order->tickets->groupBy('ticket_tier_id');

            foreach ($groupedTickets as $tierId => $tickets) {
                $tier = TicketTier::where('id', $tierId)->lockForUpdate()->first();
                if ($tier) {
                    $tier->increment('available_quota', $tickets->count());
                }
            }

            Cache::forget('events:published');
        });
    }
}
