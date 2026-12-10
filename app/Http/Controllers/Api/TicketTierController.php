<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class TicketTierController extends Controller
{
    public function store(Request $request, Event $event)
    {
        if ($event->organizer_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden. Bukan event milik Anda.'], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'price' => 'required|numeric|min:0',
            'total_quota' => 'required|integer|min:1',
        ]);

        $tier = $event->ticketTiers()->create([
            'name' => $validated['name'],
            'price' => $validated['price'],
            'total_quota' => $validated['total_quota'],
            'available_quota' => $validated['total_quota'],
        ]);

        Cache::forget('events:published');
        Cache::forget("event:{$event->slug}");

        return response()->json([
            'message' => 'Kategori tiket berhasil ditambahkan',
            'data' => $tier,
        ], 201);
    }
}
