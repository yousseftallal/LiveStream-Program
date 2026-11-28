# Phase 03 integration guide — development

Flutter development exists under `mobile/` and has a local Web build. Phase 02 still has unfinished backend behavior and real integrations without credentials, so this guide is a development contract and does not indicate production readiness.

## Current contract conventions

- Base prefix: `/api/v1`.
- Authenticated mobile requests use `Authorization: Bearer <Sanctum token>` and `Accept: application/json`.
- Success responses contain `success`, `message`, `data`, and `meta`; errors contain `success=false`, `message`, and `errors`.
- Paginated endpoints include `current_page`, `last_page`, `per_page`, and `total` in `meta`.
- Financial writes use an idempotency key where supported. The backend calculates all financial amounts.
- Active video categories are listed through `GET /api/v1/videos/categories`; `GET /api/v1/videos` accepts an active `category_id` filter, and upload may include an active `category_id`.
- Private video upload uses multipart/form-data. A queued processor must mark the asset processed before admin publication or user feed visibility.
- Media playback requires an authenticated visible video route; HTTP `Range` requests return `206` when satisfiable.
- Streaming tokens are short-lived and generated after server authorization. Permanent provider credentials must never enter the client.

The current route inventory is in [`api-documentation.md`](api-documentation.md), and the draft operation inventory is [`openapi.yaml`](openapi.yaml). OpenAPI route parity currently matches all 90 method/path pairs locally, but many endpoint response schemas remain generic.

## Routes currently available

Auth and account: registration, login/logout, password reset request/reset, email verification, device registration/revocation, current account/profile, profile update, visibility-filtered profile search/details, follow/unfollow, friend requests/list/accept/decline/cancel/removal, block/unblock, and user report. Blocking cancels an existing friend edge and prevents new requests until unblocked.

Feed and videos: text post creation, feed, post likes/comments/shares, poll voting, active video categories, category-filtered video feed, video upload/feed/details/private media/comments/likes/views/shares/reports/delete.

Live and rooms: live discovery/create/start/join/leave/end; group-room discovery/create/join/leave/token/seat moderation/end; PK invite/accept/start/end; gift send and wallet/transaction reads.

Financial: withdrawal methods/list/verification state/default/disable, withdrawal request/list, recharge package list/order creation/order status, and a signed sandbox webhook. A sandbox success settlement is disabled by default, local/testing only when explicitly enabled, and is not a real payment.

Other: notifications/inbox read state, host applications/status, rankings, agencies/membership, and direct conversations/text messages/read receipts. A conversation member marks incoming messages read through `POST /api/v1/conversations/{conversationId}/read` with `through_message_id`; idempotent receipts are returned as `read_by` for conversation participants.

## Required before mobile integration

1. Close the remaining Phase 02 checklist gaps and approve the completion report.
2. Run the final migration and full API/admin acceptance suite on the production MySQL minor version and expected SQL mode.
3. Decide the payment and payout providers; implement and test official signature, verification, settlement, refund/dispute and payout behavior with sandbox accounts.
4. Configure a video transcoder, thumbnail generation, storage lifecycle and moderation-preview policy.
5. Select and test a real streaming provider and client SDK, including reconnect and webhook lifecycle.
6. Database-backed Laravel cache, sessions and queue tables are migrated and tested locally. Configure FCM, Redis queues, Reverb and mail for deployment; test authenticated private channel access and delivery retries against those services.
7. Validate successful LiveKit participant removal and group-room microphone mute/unmute with configured providers; LiveKit remote unmute may require enabling `enable_remote_unmute`. Ordinary live-room viewer mute controls remain to be implemented. Decide mandatory MFA policy and email recovery, provider settings, PK/experience rules, and complete the role-by-action behavior matrix. Live/group room bans block future joins and attempt provider participant removal. Push attempts are tracked per device through provider acceptance, which does not prove display. Admins can change their own passwords, optionally enroll TOTP MFA, and use single-use recovery codes. Admin notifications target one active user, all active users, active hosts, or users in a selected country. Finance-authorized analytics export is available for the same 7/30/90 day windows as the dashboard reports.
8. Replace generic OpenAPI schemas with request/response examples, documented errors, permissions, pagination and upload semantics; review breaking-change policy with client developers.

## Local backend verification

Use PHP 8.3, configure a dedicated MySQL account and `.env`, apply migrations, and run `php artisan test`. MySQL-only financial/content tests are in `backend/tests/MySQL` and use `backend/phpunit.mysql.xml`; the runner fails closed unless it connects locally to `phase02_final_mysql` as `phase02_test_runner`. Supply that account's password through the local environment. Never point these tests at the app or production database.

For a desktop-browser development build, run `flutter build web --release` from `mobile/` and serve `mobile/build/web` on a local static HTTP server. Run the Laravel API separately and set `CORS_ALLOWED_ORIGINS` to the exact browser origin. The LAN address can change and must not be treated as a public deployment URL.

The tested MySQL target is official MySQL Community Server 8.0.46. SQLite and MySQL automated results, migration adoption/rollback evidence, and the precise tested versus credential-blocked integrations are recorded in [`testing-report.md`](testing-report.md). Real LiveKit, payment, payout, FCM, mail, Redis/Reverb and video-transcoder acceptance is still awaiting configuration.
