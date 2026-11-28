# Backend architecture

## Runtime boundaries

- `routes/api.php` exposes mobile endpoints only below `/api/v1`; Sanctum authenticates user requests.
- `routes/web.php` hosts the independent Blade operations console under `/admin`, using the `admin` guard and `admin_users` provider.
- `app/Http/Requests` validates payloads; `app/Http/Resources` formats user-facing records; `app/Support/ApiResponse` standardizes JSON envelopes.
- `app/Services` contains wallet, notification, payment, and streaming behavior. Controllers still coordinate some database operations directly; a repository layer has not been added because most table reads are simple and the current domain layer is incomplete.
- `app/Events`, `app/Jobs`, and `app/Notifications` contain the current realtime and queued notification work.
- Admin actions use `EnsureAdminPermission` and `AuditLogger`; Blade visibility is only navigation, never authorization.

## Database ownership

Phase 01 remains the source of truth. The Laravel baseline migration imports or adopts it, then additive migrations add Sanctum, polls, gift idempotency/commission fields, and short-video processing/views. These additions have been migrated on MySQL Community Server 8.0.46 while preserving the Phase 01 tables. Poll and video-view data are Phase 02 extensions. Do not use Laravel's default `users` schema or its sample seeder; those conflict with the Phase 01 `users` columns. The default seeder intentionally creates no sample accounts.

## Provider boundaries

`StreamingProvider` chooses a mock implementation for development or LiveKit when explicitly configured. `PaymentGateway` exposes an opt-in, signed development sandbox settlement path; no production gateway adapter is implemented. FCM uses HTTP v1 credentials from environment configuration. Provider adapters are not evidence of live service connectivity; no external credentials were available for acceptance testing.

## Request lifecycle

API validation and HTTP exceptions return JSON on `/api/*`. Successful API calls use `{success,message,data,meta}`. Admin requests use CSRF-protected forms, sessions, per-route permissions, and audit records. Financial changes use database transactions and append-only ledger rows. External notifications are dispatched after the transaction commits where implemented.

## Current boundary

Short-video API and private upload paths exist, but transcoding, thumbnail generation and playback acceptance remain incomplete. Admin user/role management, agency review, selected analytics and a payout-reference settlement workflow exist with the scope and gaps recorded in [Phase 02 completion](phase-02-completion-report.md). Production payout movement, user search, PK lifecycle and several requested analytics/settings surfaces remain incomplete.
