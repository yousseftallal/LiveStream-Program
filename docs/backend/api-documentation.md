# API v1 reference

Base prefix: `/api/v1`. Send `Accept: application/json`; authenticated calls use `Authorization: Bearer <token>`. Success responses use `{ "success": true, "message": "...", "data": ..., "meta": {} }`. Errors use `{ "success": false, "message": "...", "errors": {} }`. Paginated results include `current_page`, `last_page`, `per_page`, and `total` in `meta`.

The machine-readable inventory is [`openapi.yaml`](openapi.yaml). The OpenAPI file is a **draft inventory**, not a frozen client contract: most operations still need endpoint-specific request and response schemas and integration tests.

## Public routes

| Method | Path | Purpose / inputs |
|---|---|---|
| POST | `/auth/register` | `username`, `display_name`, `email`, `password`, `password_confirmation`; creates account and bearer token. |
| POST | `/auth/login` | `identifier`, `password`, optional `device_name`; returns bearer token. |
| POST | `/auth/password/reset/request` | `email`; generic response to avoid account enumeration. |
| POST | `/auth/password/reset` | `email`, `code`, `password`, `password_confirmation`. |
| GET | `/gifts` | Active gift catalog. |
| GET | `/payments/packages` | Active recharge packages within their availability windows. |
| POST | `/payments/webhook` | Signed sandbox callback with `X-Sandbox-Signature`, `order_id`, and `event`. Successful settlement is disabled by default and only available in local/testing with `PAYMENT_SANDBOX_SETTLEMENT_ENABLED=true`; it creates simulated COIN issuance and does not process money. |
| GET | `/live/rooms` | Public live room discovery; optional `category_id`, `country_code`, `per_page`. |

## Authenticated routes

### Account and social

| Method | Path | Purpose / inputs |
|---|---|---|
| POST | `/auth/logout` | Revoke the current Sanctum token. |
| GET | `/me` | Current account/profile. |
| POST | `/auth/email/verification-code` | Send a verification code to the account email. |
| POST | `/auth/email/verify` | Verify with six-digit `code`. |
| POST | `/devices` | Register a device push token; token is encrypted at rest. |
| DELETE | `/devices/{deviceUuid}` | Revoke an owned device registration. |
| GET | `/users/search?q=...` | Search active public profiles and follower-only profiles followed by the current user; hides private and blocked accounts. |
| GET | `/users/{user}` | Public profile and social counts. |
| PATCH | `/me/profile` | Update permitted profile fields. |
| POST / DELETE | `/users/{userId}/follow` | Follow / unfollow. |
| POST / DELETE | `/users/{userId}/block` | Block / unblock. |
| POST | `/users/{userId}/reports` | Submit a report with reason and optional details. |
| GET | `/friends` | List accepted friends visible to the current user. |
| GET | `/friend-requests?direction=incoming\|outgoing` | List pending friend requests in either direction. |
| POST | `/friend-requests/to/{userId}` | Send a request; retrying the same pending request is idempotent. |
| POST | `/friend-requests/{friendshipId}/accept` | Accept a request as the recipient. |
| POST | `/friend-requests/{friendshipId}/decline` | Decline a request as the recipient. |
| DELETE | `/friend-requests/{friendshipId}` | Cancel a pending request as its sender. |
| DELETE | `/friends/{userId}` | Remove an accepted friend. |

### Feed and polls

| Method | Path | Purpose / inputs |
|---|---|---|
| GET | `/feed` | Paginated visible posts. |
| POST | `/posts` | Create text post and optional poll. Media upload is not implemented. |
| POST | `/posts/{postId}/like` | Like a post. |
| POST | `/posts/{postId}/comments` | Add a comment. |
| POST | `/posts/{postId}/share` | Record a share. |
| POST | `/polls/{pollId}/votes` | Vote for option IDs; poll rules are enforced server-side. |

### Short videos

All video routes require Sanctum authentication. The feed and details return only published, processed videos visible under the post's public/follower/private rule and current block relationships.
Feed/detail items include `category: null` or an `{id, name}` object; the category listing exposes only active categories. An inactive or unknown category filter/upload assignment returns validation errors.

| Method | Path | Purpose / inputs |
|---|---|---|
| GET | `/videos/categories` | Lists active category IDs, slugs and names in sort order. |
| GET | `/videos` | Paginated visible feed; optional active `category_id`, `per_page` (1–30) and `page`. |
| POST | `/videos/upload` | Multipart `video` (MP4/MOV/WEBM, configured size limit), optional `description`, `visibility`, and active `category_id`. Stores privately, creates a draft, and dispatches processing. A development processor leaves it unavailable and cannot be published. |
| GET | `/videos/{postId}` | Visible video details and engagement counts. |
| GET | `/videos/{postId}/media/{mediaId}` | Authenticated processed asset stream; supports HTTP byte ranges. Private/no-store headers are set. |
| GET | `/videos/{postId}/comments` | Paginated visible comments. |
| POST | `/videos/{postId}/comments` | Add `body` (max 2000 characters). |
| POST / DELETE | `/videos/{postId}/likes` | Like idempotently / remove the caller's like. |
| POST | `/videos/{postId}/views` | Count one view per user and video. |
| POST | `/videos/{postId}/shares` | Record an internal share. |
| POST | `/videos/{postId}/reports` | `reason_code` plus optional `details`; repeated open reports return the existing report. |
| DELETE | `/videos/{postId}` | Creator removes their own video and the private stored asset. |

### Live rooms, gifts, wallet, and payments

| Method | Path | Purpose / inputs |
|---|---|---|
| POST | `/live/rooms` | Approved host creates a scheduled room. |
| POST | `/live/rooms/{room}/start` | Host starts the provider room and receives a short-lived publish token. |
| POST | `/live/rooms/{room}/join` | Join an active room and receive a viewer token/session ID. |
| POST | `/live/rooms/{room}/leave` | Leave with `session_id`. |
| POST | `/live/rooms/{room}/end` | Host ends the room. |
| POST | `/gifts/send` | `gift_id`, `receiver_user_id`, `quantity`, `idempotency_key`, optional `room_id`. Server selects price and split. |
| GET | `/wallet` | Current user's wallet balances. |
| GET | `/wallet/transactions` | Paginated ledger/transaction history. |
| GET / POST | `/withdrawal-methods` | List owned payout methods (sensitive fields never returned) / submit encrypted details for admin verification. |
| PATCH | `/withdrawal-methods/{methodId}/default` | Select an owned non-rejected method as default. |
| DELETE | `/withdrawal-methods/{methodId}` | Disable and hide an owned payout method. |
| GET | `/withdrawals` | Paginated current user's withdrawal requests. |
| POST | `/withdrawals` | Place an idempotent hold from the approved host-earnings wallet; requires a verified payout method and configured fiat quote. |
| POST | `/payments/orders` | Create a pending order from `coin_package_id` and `idempotency_key`. No payment is processed. |
| GET | `/payments/orders/{publicOrderId}` | Read own order status. |

### Notifications, hosts, rankings, PK, rooms, agencies, and chat

| Method | Path | Purpose / inputs |
|---|---|---|
| GET | `/notifications` | Paginated current user's notifications. |
| PATCH | `/notifications/{notificationId}/read` | Mark one owned notification read. |
| POST | `/notifications/read-all` | Mark current user's notifications read. |
| POST / GET | `/hosts/applications`, `/hosts/status` | Submit host application / read host status. Approval is admin-only. |
| GET | `/rankings` | Read available ranking snapshot. |
| POST | `/pk/invitations` | Create PK invitation. |
| POST | `/pk/battles/{battleId}/accept` | Accept an invitation. |
| POST | `/pk/battles/{battleId}/start` | Start an accepted battle. |
| POST | `/pk/battles/{battleId}/end` | End a battle and calculate winner from server score. |
| GET / POST | `/group-rooms` | Discover public group rooms / create a room. |
| POST | `/group-rooms/{roomId}/join` | Join as a muted participant. |
| POST | `/group-rooms/{roomId}/leave` | Leave; room owner must end instead. |
| POST | `/group-rooms/{roomId}/token` | Refresh a token; publishing requires host or enabled seat. |
| POST | `/group-rooms/{roomId}/seats/{seatNumber}` | Request a seat. |
| PATCH | `/group-rooms/{roomId}/seats/{userId}` | Owner enables/disables media permissions. |
| POST | `/group-rooms/{roomId}/end` | Owner ends the room. |
| GET / POST | `/agencies` | List active agencies and own pending application / submit an agency application. |
| POST | `/agencies/join` | Request agency membership. |
| GET | `/conversations` | Current user's conversations. |
| POST | `/conversations/with/{userId}` | Open or create a direct conversation. |
| GET | `/conversations/{conversationId}/messages` | Paginated conversation messages. |
| POST | `/conversations/{conversationId}/messages` | Send text with `client_message_id` UUID for idempotency. |
| POST | `/conversations/{conversationId}/read` | Mark incoming messages read through `through_message_id`; message listing returns participant read receipts. |

## Common errors

`401` missing/invalid user token; `403` forbidden by ownership, state, or policy; `404` resource not found or not visible; `409` conflicting lifecycle/idempotency state; `422` validation or business-rule failure; `429` throttled; `503` required provider/wallet configuration unavailable. Some endpoints still need error examples and endpoint-specific schemas in OpenAPI.

## Missing API modules

Short-video routes now exist, but production transcoding/thumbnail work is not configured. Production payment and payout providers, social search, richer PK/experience rules, and production real-time/push delivery remain open. Friend request lifecycle routes use the existing Phase 01 `user_friends` table. Admin role/permission management is provided by the separate Blade console, not this mobile API. The OpenAPI operation inventory includes the current routes, but many response schemas and lifecycle tests remain incomplete; do not treat it as a frozen Phase 03 contract.
