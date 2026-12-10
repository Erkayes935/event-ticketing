<?php

namespace App\Jobs;

use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendETicketJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $orderId)
    {
    }

    public function handle(): void
    {
        $order = Order::with(['user', 'tickets.ticketTier.event'])->find($this->orderId);

        if (! $order || $order->status !== 'paid') {
            return;
        }

        // Simulasi generate & kirim E-Ticket ke email customer (tercatat di storage/logs/laravel.log)
        $ticketCodes = $order->tickets->pluck('ticket_code')->implode(', ');
        Log::info("E-TICKET TERKIRIM ke {$order->user->email} untuk Order {$order->order_code}. Kode Tiket: [{$ticketCodes}]");
    }
}
