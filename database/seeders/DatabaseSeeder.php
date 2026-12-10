<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\TicketTier;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Buat Akun Demo Organizer (sesuai tombol Organizer di UI Simulator)
        $organizer = User::firstOrCreate(
            ['email' => 'demo.organizer@example.com'],
            [
                'name' => 'Demo Organizer',
                'password' => Hash::make('password123'),
                'role' => 'organizer',
            ]
        );

        // 2. Buat Akun Demo Customer (sesuai tombol Customer di UI Simulator)
        User::firstOrCreate(
            ['email' => 'demo.customer@example.com'],
            [
                'name' => 'Demo Customer',
                'password' => Hash::make('password123'),
                'role' => 'customer',
            ]
        );

        // 3. Buat Event Sampel Pertama
        $event1 = Event::firstOrCreate(
            ['slug' => 'indonesia-backend-summit-2027'],
            [
                'organizer_id' => $organizer->id,
                'title' => 'Indonesia Backend Summit 2027',
                'description' => 'Konferensi membahas arsitektur High-Concurrency, PostgreSQL Locking, dan Redis Distributed Queue.',
                'venue' => 'Jakarta Convention Center (JCC)',
                'event_date' => now()->addMonths(3)->setTime(9, 0),
                'status' => 'published',
            ]
        );

        TicketTier::firstOrCreate(
            ['event_id' => $event1->id, 'name' => 'VIP Pass'],
            ['price' => 750000, 'total_quota' => 25, 'available_quota' => 25]
        );

        TicketTier::firstOrCreate(
            ['event_id' => $event1->id, 'name' => 'Regular Festival'],
            ['price' => 300000, 'total_quota' => 100, 'available_quota' => 100]
        );

        // 4. Buat Event Sampel Kedua
        $event2 = Event::firstOrCreate(
            ['slug' => 'laravel-redis-workshop-2027'],
            [
                'organizer_id' => $organizer->id,
                'title' => 'Hands-on Laravel & Redis Workshop',
                'description' => 'Workshop intensif membangun sistem anti-overselling dan background worker.',
                'venue' => 'Balai Kartini, Jakarta',
                'event_date' => now()->addMonths(4)->setTime(13, 0),
                'status' => 'published',
            ]
        );

        TicketTier::firstOrCreate(
            ['event_id' => $event2->id, 'name' => 'Early Bird'],
            ['price' => 200000, 'total_quota' => 15, 'available_quota' => 15]
        );
    }
}
