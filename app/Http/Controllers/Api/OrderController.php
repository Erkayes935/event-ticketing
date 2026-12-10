<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ExpireOrderJob;
use App\Jobs\SendETicketJob;
use App\Models\Order;
use App\Models\TicketTier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $orders = $request->user()
            ->orders()
            ->with('tickets.ticketTier.event')
            ->latest()
            ->get();

        return response()->json(['data' => $orders]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'ticket_tier_id' => 'required|exists:ticket_tiers,id',
            'quantity' => 'required|integer|min:1|max:5',
            'attendees' => 'required|array|min:1',
            'attendees.*' => 'required|string|max:255',
        ]);

        if (count($validated['attendees']) !== (int) $validated['quantity']) {
            return response()->json([
                'message' => 'Jumlah nama peserta (attendees) harus sama dengan quantity tiket.',
            ], 422);
        }

        try {
            $order = DB::transaction(function () use ($request, $validated) {
                $tier = TicketTier::with('event')
                    ->where('id', $validated['ticket_tier_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($tier->event->status !== 'published') {
                    throw new \Exception('Event tidak tersedia untuk pemesanan.');
                }

                if ($tier->available_quota < $validated['quantity']) {
                    throw new \Exception('Kuota tiket tidak mencukupi. Sisa kuota: ' . $tier->available_quota);
                }

                $tier->decrement('available_quota', $validated['quantity']);

                $expiresAt = now()->addMinutes(10);
                $order = Order::create([
                    'user_id' => $request->user()->id,
                    'order_code' => 'INV-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6)),
                    'total_amount' => $tier->price * $validated['quantity'],
                    'status' => 'pending',
                    'expires_at' => $expiresAt,
                ]);

                foreach ($validated['attendees'] as $attendeeName) {
                    $order->tickets()->create([
                        'ticket_tier_id' => $tier->id,
                        'ticket_code' => 'TIX-' . strtoupper(Str::random(10)),
                        'attendee_name' => $attendeeName,
                    ]);
                }

                ExpireOrderJob::dispatch($order->id)->delay($expiresAt);

                Cache::forget('events:published');
                Cache::forget("event:{$tier->event->slug}");

                return $order->load('tickets');
            });

            return response()->json([
                'message' => 'Pesanan berhasil dibuat. Selesaikan pembayaran sebelum ' . $order->expires_at->toDateTimeString(),
                'data' => $order,
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 400);
        }
    }
        // Customer: Simulasi Pembayaran Order
    public function pay(Request $request, string $orderCode)
    {
        try {
            $order = DB::transaction(function () use ($request, $orderCode) {
                // Kunci baris order agar tidak bentrok dengan ExpireOrderJob
                $order = Order::with('tickets')
                    ->where('order_code', $orderCode)
                    ->where('user_id', $request->user()->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($order->status === 'paid') {
                    throw new \Exception('Pesanan ini sudah dibayar sebelumnya.');
                }

                if ($order->status !== 'pending' || now()->greaterThan($order->expires_at)) {
                    throw new \Exception('Pesanan sudah kedaluwarsa atau dibatalkan.');
                }

                $order->update([
                    'status' => 'paid',
                    'paid_at' => now(),
                ]);

                // Lempar pengiriman E-Ticket ke background queue
                SendETicketJob::dispatch($order->id);

                return $order;
            });

            return response()->json([
                'message' => 'Pembayaran berhasil! E-Ticket sedang diproses dan dikirim.',
                'data' => $order,
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['message' => 'Order tidak ditemukan.'], 404);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }
}
