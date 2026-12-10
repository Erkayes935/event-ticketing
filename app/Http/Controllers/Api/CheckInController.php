<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CheckInController extends Controller
{
    public function verify(Request $request)
    {
        $validated = $request->validate([
            'ticket_code' => 'required|string',
        ]);

        try {
            $ticket = DB::transaction(function () use ($request, $validated) {
                $ticket = Ticket::with(['order', 'ticketTier.event'])
                    ->where('ticket_code', $validated['ticket_code'])
                    ->lockForUpdate()
                    ->firstOrFail();

                // Pastikan tiket tersebut milik event yang dikelola organizer ini
                if ($ticket->ticketTier->event->organizer_id !== $request->user()->id) {
                    throw new \Exception('Forbidden. Tiket ini bukan untuk event milik Anda.');
                }

                // Pastikan order sudah lunas
                if ($ticket->order->status !== 'paid') {
                    throw new \Exception('Tiket tidak valid. Status pesanan: ' . $ticket->order->status);
                }

                // Cegah tiket dipakai masuk dua kali
                if ($ticket->is_checked_in) {
                    throw new \Exception('Tiket SUDAH PERNAH dipakai check-in pada ' . $ticket->checked_in_at->toDateTimeString());
                }

                $ticket->update([
                    'is_checked_in' => true,
                    'checked_in_at' => now(),
                ]);

                return $ticket;
            });

            return response()->json([
                'message' => 'Check-in berhasil! Selamat datang, ' . $ticket->attendee_name,
                'data' => [
                    'ticket_code' => $ticket->ticket_code,
                    'attendee_name' => $ticket->attendee_name,
                    'tier' => $ticket->ticketTier->name,
                    'event' => $ticket->ticketTier->event->title,
                    'checked_in_at' => $ticket->checked_in_at,
                ],
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['message' => 'Kode tiket tidak ditemukan.'], 404);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }
}
