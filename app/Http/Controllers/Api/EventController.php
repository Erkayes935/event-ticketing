<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class EventController extends Controller
{
    // Public / Customer: List semua event published (dengan Redis Cache)
        // Public / Customer: List semua event published (dengan Redis Cache)
    public function index()
    {
        $events = Cache::remember('events:published', 600, function () {
            return Event::with('ticketTiers')
                ->where('status', 'published')
                ->orderBy('event_date', 'asc')
                ->get()
                ->toArray(); // <-- Tambahkan ->toArray() di sini
        });

        return response()->json([
            'source' => 'cache_or_db',
            'data' => $events,
        ]);
    }

    // Public / Customer: Detail 1 event berdasarkan slug (dengan Redis Cache)
    public function show(string $slug)
    {
        $event = Cache::remember("event:{$slug}", 600, function () use ($slug) {
            return Event::with(['organizer:id,name', 'ticketTiers'])
                ->where('slug', $slug)
                ->where('status', 'published')
                ->firstOrFail()
                ->toArray(); // <-- Tambahkan ->toArray() di sini
        });

        return response()->json([
            'data' => $event,
        ]);
    }


    // Organizer: Membuat event baru
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'venue' => 'required|string|max:255',
            'event_date' => 'required|date|after:now',
            'status' => 'nullable|in:draft,published,cancelled',
        ]);

        $event = Event::create([
            'organizer_id' => $request->user()->id,
            'title' => $validated['title'],
            'slug' => Str::slug($validated['title']) . '-' . Str::lower(Str::random(5)),
            'description' => $validated['description'] ?? null,
            'venue' => $validated['venue'],
            'event_date' => $validated['event_date'],
            'status' => $validated['status'] ?? 'published',
        ]);

        Cache::forget('events:published');

        return response()->json([
            'message' => 'Event berhasil dibuat',
            'data' => $event,
        ], 201);
    }

    // Organizer: Update event milik sendiri
    public function update(Request $request, Event $event)
    {
        if ($event->organizer_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden. Bukan event milik Anda.'], 403);
        }

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'venue' => 'sometimes|string|max:255',
            'event_date' => 'sometimes|date|after:now',
            'status' => 'sometimes|in:draft,published,cancelled',
        ]);

        $event->update($validated);

        Cache::forget('events:published');
        Cache::forget("event:{$event->slug}");

        return response()->json([
            'message' => 'Event berhasil diperbarui',
            'data' => $event,
        ]);
    }
}
