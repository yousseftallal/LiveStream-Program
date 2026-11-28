# Phase 03 Flutter API integration audit

**Inspection date:** 2026-11-25
**Backend:** Laravel under `backend/`, API prefix `/api/v1`
**Contract source:** actual `backend/routes/api.php`, controllers, request validators, resources, tests, and backend integration documents.

This document records current backend behavior. It does not add endpoints or treat development adapters as production integrations.

## Transport and response conventions

- Authenticated endpoints use Laravel Sanctum bearer tokens in `Authorization: Bearer <token>`.
- Send `Accept: application/json` for JSON validation errors.
- Successful JSON responses use `{success, message, data, meta}`. Paginated responses return an array in `data` and `current_page`, `last_page`, `per_page`, and `total` in `meta`.
- Errors use `{success: false, message, errors}` with `401`, `403`, `404`, `409`, `422`, `429`, or `503` as appropriate.
- There is no token refresh endpoint. A `401` clears the saved token and returns the user to sign-in. The app must not retry financial writes after a `401` automatically.
- Backend `.env` has `APP_URL=http://localhost:8000`. Android emulator access to the host requires `http://10.0.2.2:8000/api/v1`; Chrome uses `http://127.0.0.1:8000/api/v1`. A physical phone needs a reachable LAN/HTTPS base URL supplied with `--dart-define=API_BASE_URL=...`.

## Authentication

| Operation | Route | Request / response | Notes |
|---|---|---|---|
| Register | `POST /auth/register` | `username`, `display_name`, `email`, `password`, `password_confirmation`, optional `device_name`; returns `data.user`, `data.access_token`, `data.token_type`. | Password requires at least 10 characters with letters, mixed case, and numbers. |
| Sign in | `POST /auth/login` | `identifier`, `password`, optional `device_name`; same token fields as registration. | Identifier accepts email, username, or phone. Inactive accounts are denied. |
| Current user | `GET /me` | Returns `data` user resource. | Used to validate a restored session. |
| Sign out | `POST /auth/logout` | Revokes current token. | Clear secure storage even if the request fails. |
| Reset request | `POST /auth/password/reset/request` | `email`. | Delivery requires backend mail configuration. |
| Reset password | `POST /auth/password/reset` | `email`, six-digit `code`, `password`, `password_confirmation`. | Invalidates existing tokens and app sessions. |
| Verify email | `POST /auth/email/verification-code`, `POST /auth/email/verify` | Second request sends six-digit `code`. | Requires configured mail delivery; no SMS adapter exists. |

## Screen-to-API integration matrix

| Flutter screen / feature | Existing endpoint(s) | Integration state and limitation |
|---|---|---|
| Sign in / registration | `POST /auth/login`, `POST /auth/register`, `GET /me`, `POST /auth/logout` | Available. Store only the bearer token in secure storage. No refresh endpoint. |
| Password recovery / email verification | `POST /auth/password/reset/request`, `POST /auth/password/reset`, verification routes | Backend routes exist; mail delivery is not configured/verified locally. |
| Explore live rooms | `GET /live/rooms?category_id=&country_code=&per_page=` | Available and paginated. API returns real room and host data. No banner/promotions endpoint. |
| Host live room | `POST /live/rooms`, `POST /live/rooms/{room}/start`, `POST /live/rooms/{room}/end` | Available for approved hosts. Start returns `stream_token` and `provider_mode`. Current backend binding defaults to `mock`, which does not transmit audio/video. |
| Join / leave live room | `POST /live/rooms/{room}/join`, `POST /live/rooms/{room}/leave` | Available. Join returns `session_id`, `stream_token`, and `provider_mode`; leave requires the returned `session_id`. |
| Live chat / room updates | Private `live-room.{roomId}` channel; gift broadcast event | Channel authorization exists for host/active participant, but local `BROADCAST_CONNECTION=log`. Comments, viewer-count, PK-score, and group-participant events are not fully wired. There is no live-chat HTTP API. |
| Feed | `GET /feed`, `POST /posts`, `POST /posts/{postId}/like`, `POST /posts/{postId}/comments`, `POST /posts/{postId}/share`, `POST /polls/{pollId}/votes` | Text posts and polls only. General feed media upload is absent; feed comments do not have a list endpoint. |
| Short videos | `GET /videos`, `GET /videos/categories`, `POST /videos/upload`, detail/media/comments/likes/views/shares/reports/delete routes | Existing APIs support private upload and interaction. The development processor leaves new uploads unavailable; do not show them as published. Media requires authenticated range requests. |
| Direct messages | `GET /conversations`, `POST /conversations/with/{userId}`, messages GET/POST, `POST /conversations/{conversationId}/read` | Text messages and read receipts are available. Attachments and real-time message events are absent. |
| Profile / social | `GET /me`, `GET /users/{user}`, `GET /users/search?q=`, `PATCH /me/profile`, follow, block, report, friends and friend-request routes | Core profile and social graph are available. No avatar upload, follower/following list, achievement, or badge APIs. |
| Gift catalog / send | `GET /gifts`, `POST /gifts/send` | Available. Backend determines price, wallet debit, earnings split, and idempotency. Client must render confirmed balance only. |
| Wallet / transactions | `GET /wallet`, `GET /wallet/transactions` | Available for the authenticated user. |
| Recharge | `GET /payments/packages`, `POST /payments/orders`, `GET /payments/orders/{publicOrderId}` | Orders can be created and polled. There is no production gateway initiation; sandbox settlement is disabled unless explicitly enabled in a local/test backend. |
| Withdrawal | Withdrawal-method list/create/default/remove and withdrawal list/create routes | Available subject to host approval, verified payout method, and configured fiat quote. No provider payout execution exists. |
| PK | Invite, accept, start, end routes | No reject, incoming invite list, history/details endpoint, or wired score broadcast. Scores are server-side. |
| Group rooms | Discovery/create/join/leave/token/seat permission/end routes | No participant/chat listing endpoint. Provider defaults to mock. Admin moderation is not exposed to a mobile user. |
| Notifications | `GET /notifications`, read/read-all, `POST /devices`, `DELETE /devices/{deviceUuid}` | In-app inbox API exists. Real FCM delivery needs Firebase project/service-account configuration not present here. |
| Search | `GET /users/search?q=...`; live rooms accept country/category filters; videos accept category filter | User search and live/video filters exist. Dedicated live-room text search and category catalog endpoints are absent. |
| Settings | `PATCH /me/profile`; device registration/revocation | Profile editing and device management exist. Notification/language/privacy preference read/write APIs and account deletion are absent. |

## WebSockets

- `routes/channels.php` authorizes `App.Models.User.{id}` for that user and `live-room.{roomId}` for an active room host or participant.
- Gift events broadcast to `live-room.{roomId}` after a posted gift.
- No client event schema covers live comments, viewer-count changes, PK scoring, group-room participants, or direct messages.
- This workspace uses `BROADCAST_CONNECTION=log`; a running Reverb server, authenticated Echo session, Redis configuration, and connected client were not verified.

## Streaming provider

- Backend `config/streaming.php` defaults `STREAMING_MODE` to `mock`.
- `MockStreamingProvider` issues a token-shaped value for development but carries no media. The UI must label this mode and must not imply a live stream is connected.
- LiveKit adapter exists. It needs server-side URL/API key/API secret; none are configured for this app. The Flutter client may receive only the short-lived room token from the API, never permanent credentials.
- Flutter now contains a LiveKit client session panel using `livekit_client`, a short-lived backend token, runtime camera/microphone permissions, track rendering, and microphone/camera controls for publish-authorized sessions. Supply `--dart-define=LIVEKIT_URL=wss://...` to the Android build. No real connection was possible here because `LIVEKIT_URL` and server credentials are absent; this code path is not yet end-to-end tested.
- Agora adapter is not implemented. Do not instantiate Agora SDK or claim Agora support.

## Upload requirements

- Short video upload is multipart with `video` (MP4/MOV/WEBM within configured limit), optional `description`, `visibility`, and `category_id`.
- Upload creates a private draft and queues processing. Current development processor marks the asset unavailable; publishing/playback should remain blocked unless the backend returns a processed, visible asset.
- Media playback uses the authenticated `GET /videos/{postId}/media/{mediaId}` URL and supports HTTP byte ranges. Pass the bearer token to the video controller; do not make private media public or cache it across accounts.
- Avatar, feed-photo, and message-attachment upload routes are not implemented.

## External configuration and incompatibilities

| Integration | Local state | Consequence |
|---|---|---|
| Android host API | Laravel advertises `localhost:8000` | Emulator uses `10.0.2.2`; physical phone needs a LAN address or HTTPS. |
| Payment | Sandbox provider only; successful settlement is opt-in and local/testing only | Do not offer real recharge. Show a clear unavailable state until a production gateway is configured. |
| Streaming | Mock is the default; LiveKit credentials absent | Browse real room records, but disable/label start/join media controls as unavailable in mock mode. |
| Firebase Cloud Messaging | No Firebase service credentials/app configuration; FCM client initialization/token registration is not implemented | In-app notifications remain usable; push delivery/background handling is not active. |
| Reverb/WebSockets | `.env` uses `log` broadcast connection | Use HTTP data and show realtime as unavailable; no fake realtime events. |
| Email | Requires configured Laravel mailer | Password-reset and verification codes cannot be promised without mail delivery. |
| Video processing | Development worker intentionally produces unavailable media | New uploads remain drafts/unplayable until a processor is deployed. |

## Flutter implementation state

- Login, registration, session restore, logout, and the two-step password-reset UI call the actual Laravel routes. Secure token storage is used. Email delivery and the full auth flow still need a configured Laravel mailer and real device testing.
- A group-room create flow was added. Owners enter the room using the token returned at creation and end it through the owner-only endpoint. Participants join, leave, request a seat, and refresh the server-authorized publish token. The app does not enable a participant microphone unless the returned token grants publishing.
- Live and group room screens now pass server-issued tokens to the LiveKit SDK when `provider_mode` is `livekit`; `mock` remains explicitly non-media. The SDK path has only been statically analyzed and Android-built; it has not been exercised against a configured LiveKit server/device.
- Home, feed, text chat, profiles/social actions, gifts, wallet requests/history, videos, notifications, host tools, PK initiation/results, and rankings are wired to existing API routes. A working HTTP integration environment and test accounts were not available for end-to-end verification.
- The client does not fabricate data for absent backend routes. These requirements remain blocked/partial: live comments and real-time room updates, participant list/invite/host moderation UI for group rooms, incoming/reject/history/realtime PK, follower/following lists, avatar/feed/message media upload, video processing/publication, push notifications, persistent privacy/notification settings, account deletion, and payment completion.
- Feed, live room, group room, and video lists currently load a bounded first page; infinite-scroll pagination has not been completed.
- App config supports `API_BASE_URL` and `LIVEKIT_URL`. There is no Firebase project configuration or payment/email sandbox credential in the workspace.

See `docs/flutter/phase-03-implementation-report.md` for the requirement-by-requirement status and actual verification results.

## Required backend follow-up before full client acceptance

No missing endpoint is being silently replaced in Flutter. Backend follow-up needed for the complete Phase 03 brief includes live chat and room event APIs/broadcasts, group-room participant/chat reads, PK rejection/history and event delivery, feed-media/avatar/message-attachment upload, feed-comment reads, follower/following lists, notification/privacy settings, account deletion, and processed video publication. Real provider success also needs LiveKit/FCM/payment/media-processing credentials and services.
