<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Ticketing API — Interactive Simulator</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>
</head>
<body class="bg-slate-900 text-slate-100 min-h-screen font-sans" x-data="ticketingApp()" x-init="initApp()">

    <!-- Top Navbar -->
    <nav class="bg-slate-800 border-b border-slate-700 sticky top-0 z-30">
        <div class="max-w-6xl mx-auto px-4 py-3 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-lg font-bold text-indigo-400">🎟️ EventTicketing <span class="text-xs bg-indigo-500/20 text-indigo-300 px-2 py-0.5 rounded-full ml-1">Laravel + Redis + PostgreSQL</span></h1>
                <p class="text-xs text-slate-400">Interactive API Simulator (Anti-Overselling, Cache-Aside & Auto-Expire Queue)</p>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-xs text-slate-400 hidden sm:inline">Mode Aktif:</span>
                <button @click="quickAuth('customer')"
                    :class="role === 'customer' ? 'bg-emerald-600 text-white ring-2 ring-emerald-400' : 'bg-slate-700 text-slate-300 hover:bg-slate-600'"
                    class="px-3 py-1.5 rounded-lg text-xs font-semibold transition">
                    👤 Customer
                </button>
                <button @click="quickAuth('organizer')"
                    :class="role === 'organizer' ? 'bg-indigo-600 text-white ring-2 ring-indigo-400' : 'bg-slate-700 text-slate-300 hover:bg-slate-600'"
                    class="px-3 py-1.5 rounded-lg text-xs font-semibold transition">
                    🛠️ Organizer
                </button>
            </div>
        </div>
    </nav>

    <!-- Toast Notification -->
    <div x-show="toast.show" x-transition
        :class="toast.type === 'error' ? 'bg-rose-600 border-rose-400' : 'bg-emerald-600 border-emerald-400'"
        class="fixed bottom-5 right-5 z-50 max-w-md px-4 py-3 rounded-xl border shadow-2xl text-sm font-medium flex items-center gap-3">
        <span x-text="toast.message"></span>
        <button @click="toast.show = false" class="text-white/80 hover:text-white font-bold">✕</button>
    </div>

    <main class="max-w-6xl mx-auto px-4 py-6">
        <!-- Status Bar -->
        <div class="bg-slate-800/70 border border-slate-700 rounded-xl p-3 mb-6 flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-400 animate-pulse"></span>
                <span>Login sebagai: <strong class="text-white" x-text="user ? `${user.name} (${user.role})` : 'Memuat...'"></strong></span>
            </div>
            <div class="text-slate-400">
                API Response Time Terakhir: <strong class="text-indigo-300" x-text="lastLatency + ' ms'"></strong>
            </div>
        </div>

        <!-- VIEW CUSTOMER -->
        <div x-show="role === 'customer'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-bold text-white">🔥 Katalog Event (Redis Cached)</h2>
                    <button @click="fetchEvents()" class="text-xs bg-slate-700 hover:bg-slate-600 px-3 py-1.5 rounded-lg">🔄 Refresh Kuota</button>
                </div>

                <template x-if="events.length === 0">
                    <div class="bg-slate-800 border border-slate-700 rounded-xl p-8 text-center text-sm text-slate-400">
                        Belum ada event yang dipublikasikan. Pindah ke mode <strong>Organizer</strong> untuk membuat event!
                    </div>
                </template>

                <template x-for="event in events" :key="event.id">
                    <div class="bg-slate-800 border border-slate-700 rounded-xl p-5 space-y-4">
                        <div class="flex justify-between items-start gap-4">
                            <div>
                                <h3 class="text-lg font-bold text-white" x-text="event.title"></h3>
                                <p class="text-xs text-slate-400 mt-0.5">📍 <span x-text="event.venue"></span> • 📅 <span x-text="formatDate(event.event_date)"></span></p>
                                <p class="text-sm text-slate-300 mt-2" x-text="event.description"></p>
                            </div>
                            <span class="text-xs bg-emerald-500/20 text-emerald-300 px-2.5 py-1 rounded-full font-medium" x-text="event.status"></span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-slate-700">
                            <template x-for="tier in event.ticket_tiers" :key="tier.id">
                                <div class="bg-slate-900/80 border border-slate-700 rounded-lg p-3.5 flex flex-col justify-between">
                                    <div>
                                        <div class="flex justify-between items-center">
                                            <span class="font-bold text-indigo-300 text-sm" x-text="tier.name"></span>
                                            <span class="text-xs px-2 py-0.5 rounded bg-slate-800"
                                                :class="tier.available_quota > 0 ? 'text-emerald-400' : 'text-rose-400'">
                                                Sisa: <strong x-text="tier.available_quota"></strong>/<span x-text="tier.total_quota"></span>
                                            </span>
                                        </div>
                                        <p class="text-base font-bold text-white mt-1" x-text="formatRupiah(tier.price)"></p>
                                    </div>
                                    <button @click="openBookingModal(event, tier)"
                                        :disabled="tier.available_quota <= 0"
                                        class="mt-3 w-full py-1.5 rounded-lg text-xs font-semibold transition disabled:opacity-40 disabled:cursor-not-allowed bg-indigo-600 hover:bg-indigo-500 text-white">
                                        <span x-text="tier.available_quota > 0 ? 'Pesan Tiket' : 'Kuota Habis'"></span>
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
            <!-- Kolom Kanan: Pesanan Saya -->
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-bold text-white">🧾 Pesanan & E-Ticket Saya</h2>
                    <button @click="fetchMyOrders()" class="text-xs bg-slate-700 hover:bg-slate-600 px-2.5 py-1 rounded-lg">🔄</button>
                </div>

                <template x-if="orders.length === 0">
                    <div class="bg-slate-800 border border-slate-700 rounded-xl p-6 text-center text-xs text-slate-400">
                        Belum ada pesanan tiket.
                    </div>
                </template>

                <template x-for="order in orders" :key="order.id">
                    <div class="bg-slate-800 border border-slate-700 rounded-xl p-4 space-y-3">
                        <div class="flex justify-between items-center">
                            <span class="text-xs font-mono font-bold text-indigo-300" x-text="order.order_code"></span>
                            <span class="text-xs px-2 py-0.5 rounded-full font-semibold uppercase"
                                :class="{
                                    'bg-amber-500/20 text-amber-300': order.status === 'pending',
                                    'bg-emerald-500/20 text-emerald-300': order.status === 'paid',
                                    'bg-rose-500/20 text-rose-300': order.status === 'expired'
                                }"
                                x-text="order.status"></span>
                        </div>
                        <div class="text-xs text-slate-300">
                            Total: <strong class="text-white" x-text="formatRupiah(order.total_amount)"></strong>
                        </div>
                        <template x-if="order.status === 'pending'">
                            <div class="bg-amber-500/10 border border-amber-500/30 rounded-lg p-2.5 space-y-2">
                                <p class="text-[11px] text-amber-200">⏳ Batas bayar: <span x-text="formatDate(order.expires_at)"></span></p>
                                <button @click="payOrder(order.order_code)"
                                    class="w-full py-1.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg text-xs font-bold transition">
                                    💳 Bayar Sekarang (Simulasi)
                                </button>
                            </div>
                        </template>
                        <div class="space-y-1.5 pt-2 border-t border-slate-700">
                            <p class="text-[11px] text-slate-400 font-semibold">Daftar Tiket:</p>
                            <template x-for="tix in order.tickets" :key="tix.id">
                                <div class="bg-slate-900 px-2.5 py-2 rounded-lg flex items-center justify-between text-xs">
                                    <div>
                                        <p class="font-semibold text-white" x-text="tix.attendee_name"></p>
                                        <p class="font-mono text-[11px] text-indigo-400" x-text="tix.ticket_code"></p>
                                        <span x-show="tix.is_checked_in" class="text-[10px] text-emerald-400">✔ Checked-in</span>
                                    </div>
                                    <button @click="copyCode(tix.ticket_code)" class="text-[11px] bg-slate-700 hover:bg-slate-600 px-2 py-1 rounded">Copy</button>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
        </div>
<!-- VIEW ORGANIZER -->
        <div x-show="role === 'organizer'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Form Buat Event -->
            <div class="bg-slate-800 border border-slate-700 rounded-xl p-5 space-y-4">
                <h2 class="text-base font-bold text-white">➕ Buat Event Baru</h2>
                <div class="space-y-3 text-xs">
                    <div>
                        <label class="block text-slate-400 mb-1">Judul Event</label>
                        <input type="text" x-model="newEvent.title" placeholder="Contoh: Laravel Meetup 2027"
                            class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-2 text-white">
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1">Lokasi (Venue)</label>
                        <input type="text" x-model="newEvent.venue" placeholder="Contoh: Balai Kartini Jakarta"
                            class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-2 text-white">
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1">Tanggal & Waktu</label>
                        <input type="datetime-local" x-model="newEvent.event_date"
                            class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-2 text-white">
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1">Deskripsi</label>
                        <textarea x-model="newEvent.description" rows="2" placeholder="Deskripsi singkat event..."
                            class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-2 text-white"></textarea>
                    </div>
                    <button @click="createEvent()" class="w-full py-2 bg-indigo-600 hover:bg-indigo-500 rounded-lg font-bold text-white transition">
                        Simpan & Publish Event
                    </button>
                </div>
            </div>

            <!-- Form Tambah Ticket Tier -->
            <div class="bg-slate-800 border border-slate-700 rounded-xl p-5 space-y-4">
                <h2 class="text-base font-bold text-white">🎫 Tambah Kategori Tiket</h2>
                <div class="space-y-3 text-xs">
                    <div>
                        <label class="block text-slate-400 mb-1">Pilih Event</label>
                        <select x-model="newTier.event_id" class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-2 text-white">
                            <option value="">-- Pilih Event --</option>
                            <template x-for="ev in events" :key="ev.id">
                                <option :value="ev.id" x-text="ev.title"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1">Nama Kategori (VIP / Festival)</label>
                        <input type="text" x-model="newTier.name" placeholder="Contoh: Early Bird"
                            class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-2 text-white">
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1">Harga (Rp)</label>
                        <input type="number" x-model="newTier.price" placeholder="250000"
                            class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-2 text-white">
                    </div>
                    <div>
                        <label class="block text-slate-400 mb-1">Total Kuota Kursi</label>
                        <input type="number" x-model="newTier.total_quota" placeholder="50"
                            class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-2 text-white">
                    </div>
                    <button @click="createTier()" class="w-full py-2 bg-indigo-600 hover:bg-indigo-500 rounded-lg font-bold text-white transition">
                        Tambah Kategori Tiket
                    </button>
                </div>
            </div>

            <!-- Gate Check-in Scanner -->
            <div class="bg-slate-800 border border-slate-700 rounded-xl p-5 space-y-4">
                <h2 class="text-base font-bold text-white">📷 Gate Check-in Scanner</h2>
                <p class="text-xs text-slate-400">Masukkan kode tiket (<code>TIX-...</code>) yang sudah dibayar untuk validasi masuk acara.</p>
                <div class="space-y-3 text-xs">
                    <div>
                        <label class="block text-slate-400 mb-1">Kode Tiket</label>
                        <input type="text" x-model="checkInCode" placeholder="TIX-XXXXXXXXXX"
                            class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-2 font-mono text-white uppercase">
                    </div>
                    <button @click="verifyCheckIn()" class="w-full py-2 bg-emerald-600 hover:bg-emerald-500 rounded-lg font-bold text-white transition">
                        ✅ Verifikasi & Check-In
                    </button>
                </div>

                <template x-if="checkInResult">
                    <div :class="checkInResult.success ? 'bg-emerald-500/10 border-emerald-500/40 text-emerald-200' : 'bg-rose-500/10 border-rose-500/40 text-rose-200'"
                        class="border rounded-lg p-3 text-xs space-y-1">
                        <p class="font-bold" x-text="checkInResult.message"></p>
                        <template x-if="checkInResult.data">
                            <div class="text-[11px] opacity-90">
                                <p>Peserta: <strong x-text="checkInResult.data.attendee_name"></strong></p>
                                <p>Kategori: <strong x-text="checkInResult.data.tier"></strong></p>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </div>
    </main>

    <!-- MODAL BOOKING -->
    <div x-show="bookingModal.open" class="fixed inset-0 z-40 bg-black/70 flex items-center justify-center p-4">
        <div class="bg-slate-800 border border-slate-700 rounded-2xl max-w-md w-full p-5 space-y-4">
            <div class="flex justify-between items-center border-b border-slate-700 pb-3">
                <h3 class="font-bold text-white">Pesan Tiket: <span class="text-indigo-400" x-text="bookingModal.tier?.name"></span></h3>
                <button @click="bookingModal.open = false" class="text-slate-400 hover:text-white">✕</button>
            </div>
            <div class="space-y-3 text-xs">
                <div>
                    <label class="block text-slate-400 mb-1">Jumlah Tiket (Max 5)</label>
                    <input type="number" min="1" max="5" x-model.number="bookingModal.quantity" @change="syncAttendees()"
                        class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-2 text-white">
                </div>
                <div class="space-y-2">
                    <label class="block text-slate-400">Nama Peserta per Tiket:</label>
                    <template x-for="(att, idx) in bookingModal.attendees" :key="idx">
                        <input type="text" x-model="bookingModal.attendees[idx]" :placeholder="`Nama Peserta #${idx + 1}`"
                            class="w-full bg-slate-900 border border-slate-700 rounded-lg px-3 py-2 text-white">
                    </template>
                </div>
                <div class="bg-slate-900 p-3 rounded-lg flex justify-between items-center">
                    <span class="text-slate-400">Total Pembayaran:</span>
                    <strong class="text-sm text-emerald-400" x-text="formatRupiah((bookingModal.tier?.price || 0) * bookingModal.quantity)"></strong>
                </div>
                <button @click="submitOrder()" class="w-full py-2.5 bg-indigo-600 hover:bg-indigo-500 rounded-lg font-bold text-white transition">
                    🔒 Kunci Kuota & Buat Pesanan
                </button>
            </div>
        </div>
    </div>
        <script>
        function ticketingApp() {
            return {
                role: 'customer',
                token: '',
                user: null,
                events: [],
                orders: [],
                lastLatency: 0,
                toast: { show: false, message: '', type: 'success' },
                bookingModal: { open: false, event: null, tier: null, quantity: 1, attendees: [''] },
                newEvent: { title: '', venue: '', event_date: '', description: '' },
                newTier: { event_id: '', name: '', price: '', total_quota: '' },
                checkInCode: '',
                checkInResult: null,

                async initApp() {
                    await this.quickAuth('customer');
                    await this.fetchEvents();
                },

                notify(message, type = 'success') {
                    this.toast = { show: true, message, type };
                    setTimeout(() => this.toast.show = false, 4000);
                },

                async apiCall(url, method = 'GET', body = null) {
                    const start = performance.now();
                    const headers = { 'Accept': 'application/json', 'Content-Type': 'application/json' };
                    if (this.token) headers['Authorization'] = `Bearer ${this.token}`;

                    const res = await fetch(url, {
                        method,
                        headers,
                        body: body ? JSON.stringify(body) : null
                    });
                    this.lastLatency = Math.round(performance.now() - start);
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Terjadi kesalahan API');
                    return data;
                },

                async quickAuth(targetRole) {
                    this.role = targetRole;
                    const email = targetRole === 'organizer' ? 'demo.organizer@example.com' : 'demo.customer@example.com';
                    const name = targetRole === 'organizer' ? 'Demo Organizer' : 'Demo Customer';

                    try {
                        const res = await this.apiCall('/api/login', 'POST', { email, password: 'password123' });
                        this.token = res.access_token;
                        this.user = res.user;
                    } catch {
                        const res = await this.apiCall('/api/register', 'POST', {
                            name, email, password: 'password123', password_confirmation: 'password123', role: targetRole
                        });
                        this.token = res.access_token;
                        this.user = res.user;
                    }

                    if (targetRole === 'customer') await this.fetchMyOrders();
                },

                async fetchEvents() {
                    try {
                        const res = await this.apiCall('/api/events');
                        this.events = res.data;
                    } catch (e) {
                        this.notify(e.message, 'error');
                    }
                },

                async fetchMyOrders() {
                    try {
                        const res = await this.apiCall('/api/orders');
                        this.orders = res.data;
                    } catch (e) {
                        this.notify(e.message, 'error');
                    }
                },

                openBookingModal(event, tier) {
                    this.bookingModal = {
                        open: true, event, tier, quantity: 1,
                        attendees: [this.user?.name || 'Peserta 1']
                    };
                },

                syncAttendees() {
                    const qty = Math.max(1, Math.min(5, this.bookingModal.quantity));
                    this.bookingModal.quantity = qty;
                    while (this.bookingModal.attendees.length < qty) this.bookingModal.attendees.push('');
                    while (this.bookingModal.attendees.length > qty) this.bookingModal.attendees.pop();
                },

                async submitOrder() {
                    try {
                        const res = await this.apiCall('/api/orders', 'POST', {
                            ticket_tier_id: this.bookingModal.tier.id,
                            quantity: this.bookingModal.quantity,
                            attendees: this.bookingModal.attendees
                        });
                        this.bookingModal.open = false;
                        this.notify(res.message);
                        await this.fetchEvents();
                        await this.fetchMyOrders();
                    } catch (e) {
                        this.notify(e.message, 'error');
                    }
                },

                async payOrder(orderCode) {
                    try {
                        const res = await this.apiCall(`/api/orders/${orderCode}/pay`, 'POST');
                        this.notify(res.message);
                        await this.fetchMyOrders();
                    } catch (e) {
                        this.notify(e.message, 'error');
                    }
                },

                async createEvent() {
                    try {
                        const formattedDate = this.newEvent.event_date.replace('T', ' ') + ':00';
                        const res = await this.apiCall('/api/events', 'POST', {
                            ...this.newEvent,
                            event_date: formattedDate,
                            status: 'published'
                        });
                        this.notify(res.message);
                        this.newEvent = { title: '', venue: '', event_date: '', description: '' };
                        await this.fetchEvents();
                    } catch (e) {
                        this.notify(e.message, 'error');
                    }
                },

                async createTier() {
                    try {
                        const res = await this.apiCall(`/api/events/${this.newTier.event_id}/tiers`, 'POST', this.newTier);
                        this.notify(res.message);
                        this.newTier = { event_id: '', name: '', price: '', total_quota: '' };
                        await this.fetchEvents();
                    } catch (e) {
                        this.notify(e.message, 'error');
                    }
                },

                async verifyCheckIn() {
                    this.checkInResult = null;
                    try {
                        const res = await this.apiCall('/api/tickets/check-in', 'POST', { ticket_code: this.checkInCode.trim() });
                        this.checkInResult = { success: true, message: res.message, data: res.data };
                        this.notify(res.message);
                    } catch (e) {
                        this.checkInResult = { success: false, message: e.message };
                        this.notify(e.message, 'error');
                    }
                },

                copyCode(code) {
                    navigator.clipboard.writeText(code);
                    this.notify(`Kode ${code} disalin! Pindah ke mode Organizer untuk tes Check-in.`);
                },

                formatRupiah(num) {
                    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(num);
                },

                formatDate(str) {
                    if (!str) return '-';
                    return new Date(str).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });
                }
            }
        }
    </script>
</body>
</html>
