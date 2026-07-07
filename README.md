# URL Shortener

A URL shortener built with **Laravel 12** and **Inertia + Vue 3**. Features short links with custom slugs, expiry, click limits and password protection; QR codes; per-link and global analytics (clicks, referrers, geolocation); a Sanctum-authenticated REST API; and configurable rate limiting.

## Requirements

- PHP **8.4**
- Composer 2
- Node **22** + npm
- MySQL 8 (SQLite is used for the test suite)

## Setup

```bash
composer install
npm install

cp .env.example .env
php artisan key:generate

# configure your DB in .env (DB_CONNECTION=mysql, DB_DATABASE, ...), then:
php artisan migrate
```

## Running locally

The app needs **three** processes running at the same time:

```bash
# 1. HTTP server
php artisan serve

# 2. Front-end assets (Vite dev server; or `npm run build` for a one-off build)
npm run dev

# 3. Queue worker  ← REQUIRED for click tracking & analytics (see below)
php artisan queue:work
```

Then open http://localhost:8000.

### ⚠️ The queue worker is required for analytics

Click tracking runs on Laravel's queue (`QUEUE_CONNECTION=database`). When a short link is visited, the redirect happens immediately and the visit is dispatched as a queued job (`RecordClickJob`, followed by `GeolocateClickJob`) so the redirect stays fast.

**If no queue worker is running, those jobs never execute.** The symptom is confusing:

- the link's **`click_count` still increments** (it's bumped inline), so the click *appears on the dashboard*, but
- the underlying **click row is never written**, so the visit **never shows up in Analytics** and geolocation/referrer data is missing.

So you **must** keep a worker running:

```bash
php artisan queue:work
```

After changing code, restart the worker (`Ctrl+C` then rerun) so it picks up the new code. To process the existing backlog once and exit (useful in scripts), use `php artisan queue:work --stop-when-empty`.

In **production**, run the worker as a supervised, always-on process (e.g. Supervisor, systemd, or Laravel Horizon) so click tracking never silently stops.

## Timezone

`config/app.php` runs the app in **UTC**, and the `mysql` connection is pinned to UTC (`'timezone' => '+00:00'` in `config/database.php`) so the database session clock matches the app clock. This keeps click timestamps aligned with the analytics date ranges — without it, recent clicks can be written an hour off and fall outside the "Today/7d/30d" windows.

## Geolocation (optional)

Analytics can resolve visitor country/city from IP. On localhost, private/reserved IPs (e.g. `127.0.0.1`) return no location by design. For real data, configure the geolocation provider (MaxMind database or the ip-api fallback) via the relevant `.env` values and, for MaxMind, run `php artisan geoip:update` with a valid license key.

## Testing

```bash
php artisan test        # or: ./vendor/bin/phpunit
```

Tests run against SQLite and are hermetic (no external services required).

## Building for production

```bash
npm run build
php artisan config:cache
php artisan route:cache
```
