<?php

namespace Tests\Feature;

use App\Jobs\ExpireOrderJob;
use App\Models\Event;
use App\Models\TicketTier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EventTicketingTest extends TestCase
{
    use RefreshDatabase;

    public function test_organizer_can_create_event_and_ticket_tiers(): void
    {
        /** @var User $organizer */
        $organizer = User::factory()->create(['role' => 'organizer']);

        $eventResponse = $this->actingAs($organizer)->postJson('/api/events', [
            'title' => 'Tech Summit 2027',
            'description' => 'Konferensi Developer',
            'venue' => 'ICE BSD',
            'event_date' => now()->addMonths(2)->toDateTimeString(),
            'status' => 'published',
        ]);

        $eventResponse->assertStatus(201);
        $eventId = $eventResponse->json('data.id');

        $tierResponse = $this->actingAs($organizer)->postJson("/api/events/{$eventId}/tiers", [
            'name' => 'VIP',
            'price' => 250000,
            'total_quota' => 10,
        ]);

        $tierResponse->assertStatus(201)
            ->assertJsonPath('data.available_quota', 10);
    }

    public function test_customer_cannot_exceed_available_quota_and_can_complete_order_and_checkin(): void
    {
        Queue::fake();

        /** @var User $organizer */
        $organizer = User::factory()->create(['role' => 'organizer']);
        /** @var User $customer */
        $customer = User::factory()->create(['role' => 'customer']);

        $event = Event::create([
            'organizer_id' => $organizer->id,
            'title' => 'Konser Indie',
            'slug' => 'konser-indie-123',
            'venue' => 'Tennis Indoor',
            'event_date' => now()->addMonth(),
            'status' => 'published',
        ]);

        $tier = TicketTier::create([
            'event_id' => $event->id,
            'name' => 'Festival',
            'price' => 150000,
            'total_quota' => 2,
            'available_quota' => 2,
        ]);

        // 1. Gagal jika pesan melebihi kuota (pesan 3 padahal kuota 2)
        $failOrder = $this->actingAs($customer)->postJson('/api/orders', [
            'ticket_tier_id' => $tier->id,
            'quantity' => 3,
            'attendees' => ['A', 'B', 'C'],
        ]);
        $failOrder->assertStatus(400);

        // 2. Berhasil pesan 2 tiket (kuota habis jadi 0)
        $successOrder = $this->actingAs($customer)->postJson('/api/orders', [
            'ticket_tier_id' => $tier->id,
            'quantity' => 2,
            'attendees' => ['Andi', 'Rina'],
        ]);
        $successOrder->assertStatus(201);
        $this->assertEquals(0, $tier->fresh()->available_quota);
        Queue::assertPushed(ExpireOrderJob::class);

        $orderCode = $successOrder->json('data.order_code');
        $ticketCode = $successOrder->json('data.tickets.0.ticket_code');

        // 3. Simulasi Pembayaran
        $payResponse = $this->actingAs($customer)->postJson("/api/orders/{$orderCode}/pay");
        $payResponse->assertStatus(200)
            ->assertJsonPath('data.status', 'paid');

        // 4. Check-in pertama berhasil
        $checkIn1 = $this->actingAs($organizer)->postJson('/api/tickets/check-in', [
            'ticket_code' => $ticketCode,
        ]);
        $checkIn1->assertStatus(200);

        // 5. Check-in kedua dengan tiket yang sama ditolak (anti-duplicate)
        $checkIn2 = $this->actingAs($organizer)->postJson('/api/tickets/check-in', [
            'ticket_code' => $ticketCode,
        ]);
        $checkIn2->assertStatus(400);
    }

    public function test_unpaid_order_releases_quota_when_expired(): void
    {
        Queue::fake();

        /** @var User $organizer */
        $organizer = User::factory()->create(['role' => 'organizer']);
        /** @var User $customer */
        $customer = User::factory()->create(['role' => 'customer']);

        $event = Event::create([
            'organizer_id' => $organizer->id,
            'title' => 'Workshop Golang',
            'slug' => 'workshop-golang-999',
            'venue' => 'Jakarta',
            'event_date' => now()->addMonth(),
            'status' => 'published',
        ]);

        $tier = TicketTier::create([
            'event_id' => $event->id,
            'name' => 'Regular',
            'price' => 100000,
            'total_quota' => 5,
            'available_quota' => 5,
        ]);

        $orderResponse = $this->actingAs($customer)->postJson('/api/orders', [
            'ticket_tier_id' => $tier->id,
            'quantity' => 2,
            'attendees' => ['User 1', 'User 2'],
        ]);

        $orderId = $orderResponse->json('data.id');
        $this->assertEquals(3, $tier->fresh()->available_quota);

        // Eksekusi job expire secara langsung untuk simulasi waktu habis
        (new ExpireOrderJob($orderId))->handle();

        // Kuota harus kembali utuh menjadi 5
        $this->assertEquals(5, $tier->fresh()->available_quota);
    }
}
