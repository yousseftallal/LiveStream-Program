# Laravel backend

The Laravel application is in `backend/`; the canonical MySQL schema stays in `database/schema/mysql.sql`. The current code provides versioned API routes, isolated admin authentication, selected social/live/wallet features, a Blade admin console, and development adapters. The project is **not yet a complete production backend or Phase 03-ready API**; see the [completion report](phase-02-completion-report.md) for module status and known gaps.

## Requirements

- PHP 8.3+ with `pdo_mysql`, `openssl`, `mbstring`, `fileinfo`, and JSON enabled.
- Composer 2.
- MySQL 8.0.16+ for the canonical database. Do not use SQLite for migrations.
- Redis for production sessions, cache, queued jobs, and Reverb scaling.
- Node/npm is not required for the current admin CSS; there is no Flutter app here.

## Local setup

From `backend/`:

```powershell
Copy-Item .env.example .env
composer install
php artisan key:generate
```

Create a dedicated MySQL database using `utf8mb4_unicode_ci`, set `DB_*` values in `.env`, and set `DB_TIMEZONE=+00:00`. For a fresh database, `php artisan migrate` imports the canonical Phase 01 DDL and applies additive migrations. For an existing Phase 01 database, back it up first and run the same command; the baseline migration validates and adopts it. It refuses partial schemas. Never run it against an unknown production database.

Load `database/seeders/essential-data.sql` once to provision the required role and permission catalog. It is SQL seed data, not a fake application user. Then create an admin interactively:

```powershell
php artisan app:create-admin-user "Operations Admin" admin@example.test --role=super_admin
```

The command prompts for a password and does not print it. Start the local app with `php artisan serve`; `/admin/login` is the independent dashboard sign-in.

## Workers and real-time services

Set Redis, mail, Reverb, FCM, streaming, and payment configuration in `.env`. Run queue workers with `php artisan queue:work`; start Reverb with `php artisan reverb:start`. A scheduler command is not currently required by the implemented features. In development, queue and broadcast connections can use synchronous/null drivers, but production should use monitored workers and Redis.

Streaming defaults to a clearly marked mock provider. LiveKit token issuance requires server-only API credentials. Payment defaults to a sandbox that cannot settle an order. FCM and email delivery require valid service/mail configuration. No external credential has been tested in this workspace.

## Useful commands

```powershell
php artisan route:list --except-vendor
php artisan test
vendor/bin/pint --dirty --format agent
```

The tests currently cover API error envelopes and admin guard isolation only. MySQL-backed wallet, webhook settlement, concurrency, and full admin authorization tests remain outstanding.
