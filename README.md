# 🎟️ Event Ticketing & Seat Reservation API

A high-concurrency RESTful API and interactive simulator for event ticketing and seat reservations, built with **Laravel**, **PostgreSQL**, **Redis (Cache & Queue)**, and **Laravel Sanctum**.

Designed to handle real-world backend challenges including **race conditions (anti-overselling)**, **cache-aside catalog optimization**, **automated background order expiration**, and **idempotent gate check-in validation**.

---

## 🚀 Key Backend Highlights

* **Concurrency Control & Anti-Overselling:** Uses PostgreSQL pessimistic row-level locking (`DB::transaction` + `lockForUpdate()`) during ticket checkout to guarantee zero overbooking under simultaneous requests.
* **Cache-Aside Pattern with Redis:** Caches published event catalogs and ticket tier availability (`Cache::remember`) with automatic cache invalidation (`Cache::forget`) upon quota changes or event updates.
* **Delayed Background Jobs (Redis Queue Worker):**
  * `ExpireOrderJob`: Automatically cancels unpaid `pending` orders after 10 minutes and safely releases reserved ticket quotas back to the pool.
  * `SendETicketJob`: Dispatches E-Ticket generation and notification asynchronously upon payment confirmation to keep API response latency low.
* **Role-Based Access Control (RBAC):** Token-based authentication via Laravel Sanctum separating `organizer` (event management & gate scanner) and `customer` (ticket reservation & payment) privileges.
* **Idempotent Gate Check-In:** Prevents duplicate ticket entry at the venue using transactional row locking and check-in timestamp verification.
* **Interactive Web Simulator:** Built-in single-page simulator (Blade + Tailwind CSS + Alpine.js) for live end-to-end demonstration without external frontend dependencies.

---

## 🛠️ Tech Stack

* **Backend Framework:** PHP 8.x, Laravel
* **Database:** PostgreSQL
* **In-Memory Store & Queue Broker:** Redis (Memurai / Predis)
* **Authentication:** Laravel Sanctum
* **Automated Testing:** PHPUnit Feature Tests
* **Demo UI:** Blade, Tailwind CSS, Alpine.js

---

## 📡 API Endpoints Overview

### Authentication

| Method | Endpoint | Access | Description |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/register` | Public | Register a new `customer` or `organizer` account |
| `POST` | `/api/login` | Public | Authenticate user and issue Sanctum Bearer token |
| `POST` | `/api/logout` | Auth | Revoke current access token |

### Events & Ticket Tiers

| Method | Endpoint | Access | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/events` | Public | List published events (Redis cached) |
| `GET` | `/api/events/{slug}` | Public | View single event details & ticket tiers (Redis cached) |
| `POST` | `/api/events` | Organizer | Create and publish a new event |
| `PUT` | `/api/events/{event}` | Organizer | Update event details |
| `POST` | `/api/events/{event}/tiers` | Organizer | Add ticket tiers and quotas to an event |

### Orders, Payment & Gate Check-In

| Method | Endpoint | Access | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/orders` | Customer | Retrieve authenticated customer's order history & tickets |
| `POST` | `/api/orders` | Customer | Reserve tickets with row-level lock & 10-min auto-expire job |
| `POST` | `/api/orders/{orderCode}/pay` | Customer | Confirm payment & dispatch async E-Ticket job |
| `POST` | `/api/tickets/check-in` | Organizer | Validate ticket code & mark attendee as checked-in |

---

## ⚙️ Local Installation & Setup

1. **Clone the repository & install dependencies**
   ```bash
   git clone https://github.com/Erkayes935/event-ticketing
   cd event-ticketing-api
   composer install
   ```

2. **Configure environment variables**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Update `.env` with your PostgreSQL and Redis credentials:
   ```env
   DB_CONNECTION=pgsql
   DB_HOST=127.0.0.1
   DB_PORT=5432
   DB_DATABASE=event_ticketing_db
   DB_USERNAME=postgres
   DB_PASSWORD=your_password

   CACHE_STORE=redis
   QUEUE_CONNECTION=redis
   REDIS_CLIENT=predis
   ```

3. **Run database migrations & seeders**
   ```bash
   php artisan migrate --seed
   ```
   *(This automatically populates sample events, ticket tiers, and demo accounts: `demo.organizer@example.com` and `demo.customer@example.com` with password `password123`).*

4. **Start the API server & Queue Worker**
   ```bash
   # Terminal 1: API & Simulator Server
   php artisan serve

   # Terminal 2: Background Queue Worker
   php artisan queue:work redis --tries=3
   ```

5. **Run Automated Feature Tests**
   ```bash
   php artisan test --filter=EventTicketingTest
   ```
---

## 🖥️ Interactive Demo Simulator

Once the server and queue worker are running, open **`http://127.0.0.1:8000`** in your browser to test the full end-to-end flow directly:

1. **Customer Mode:** Browse Redis-cached events, reserve tickets (triggers PostgreSQL row-level lock & 10-minute auto-expire background job), simulate payment, and copy generated ticket codes (`TIX-...`).
2. **Organizer Mode:** Switch roles with one click to create new events, add ticket tiers, and validate ticket codes at the **Gate Check-in Scanner** (includes duplicate check-in protection).
