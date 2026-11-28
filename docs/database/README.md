# Database architecture

This directory documents the MySQL persistence layer for the social live-streaming application. The canonical DDL is [`database/schema/mysql.sql`](../../database/schema/mysql.sql); run it against a newly created target database (for example `live_social`). It includes the column definitions, primary/foreign keys, unique constraints, indexes, check constraints, and append-only ledger triggers.

The schema is designed for MySQL 8.0.16 or later, InnoDB, `utf8mb4_unicode_ci`, and UTC timestamps. It is a bootstrap reference for an empty database. A Laravel application should install the equivalent ordered migrations described in [migrations.md](migrations.md), then use Laravel's migration history for all subsequent changes.

## Evidence and scope

The reference is [Poppo Live on Google Play](https://play.google.com/store/apps/details?id=com.baitu.qingshu). Its current listing describes live broadcasts, short videos and Square, virtual gifts, PK, multi-user voice/video rooms, and report/block/moderation tools. It does not expose the app's internal schema. The project did not include owner-supplied screenshots or recordings, so this database design follows the explicit module requirements and the features named in the public listing; it does not infer screen-specific behavior.

This phase is limited to database architecture. Payment-provider rules, legal retention schedules, revenue rates, supported countries, and the exact identity fields required by the owner remain configuration/policy decisions. The schema stores those values or their snapshots, but does not select production values.

## Table catalog and purpose

### Users, authentication, and administration

| Table | Purpose |
|---|---|
| `users` | Account identity, login hash, account state, verification and activity timestamps. |
| `user_profiles` | Public profile, avatar, cover, biography, location and visibility. |
| `user_settings` | Per-user locale, privacy, notification and playback preferences. |
| `user_devices` | Registered client devices and encrypted push-token data. |
| `user_sessions` | Hashed session tokens, expiry, revocation and optional device association. |
| `user_social_accounts` | Unique external identity-provider links. |
| `verification_codes` | Hashed, expiring email/SMS/voice verification challenges. |
| `user_roles` | App-level role catalog, separate from dashboard access. |
| `user_role_assignments` | User role grants, revocation state and optional expiry. |
| `user_blocks` | Directional user blocks. |
| `user_reports` | User-to-user reports and optional context references. |
| `admin_users` | Dashboard operator identity, state and MFA secret ciphertext. |
| `admin_roles` | Named dashboard roles. |
| `admin_permissions` | Individual dashboard permissions. |
| `admin_user_roles` | Admin-to-role grants and grantor audit. |
| `admin_role_permissions` | Role-to-permission grants. |

### Social graph and posts

| Table | Purpose |
|---|---|
| `user_followers` | Directional follow edges, unique per follower/followed pair. |
| `user_friends` | Symmetric friend request and acceptance state; user IDs are stored in sorted order. |
| `user_relationships` | Other typed directional relationships such as mute/restrict/favorite. |
| `user_visitors` | Latest profile visit and visit count per visitor/profile pair. |
| `social_posts` | Post and short-video content metadata, visibility and publication state. |
| `post_media` | Ordered object-storage assets and media metadata; bytes remain outside MySQL. |
| `user_likes` | Likes on supported polymorphic targets (profile or post). |
| `user_comments` | Comments placed on a user profile. |
| `post_likes` | Post likes with a relational post/user key. |
| `post_comments` | Post comments and optional parent comment. |
| `post_shares` | Share events and target type. |

### Live streaming

| Table | Purpose |
|---|---|
| `live_room_categories` | Curated live discovery categories. |
| `live_rooms` | Stream session, host, provider channel, state and viewer-count projection. |
| `live_room_hosts` | Room owners/co-hosts. |
| `live_room_participants` | Speaker/guest participation intervals. |
| `live_room_viewers` | Durable viewer-session intervals; Redis should serve active presence. |
| `live_room_messages` | Ordered, paginated live chat messages. |
| `live_room_events` | Append-style room event payloads. |
| `live_room_settings` | One-to-one room moderation and interaction settings. |
| `live_room_moderators` | Room-specific moderator assignments. |
| `live_room_bans` | Room-specific bans and expiry. |
| `live_room_statistics` | Time-bucket aggregates for room analytics. |

### Wallet, payments, gifts, and host/agency earnings

| Table | Purpose |
|---|---|
| `wallets` | Per-user or named system accounts, with available/held balance projections. |
| `wallet_transactions` | Idempotent financial operation headers and status. |
| `wallet_ledger_entries` | Append-only signed available/held movements and after-balances. |
| `coin_packages` | Configurable virtual-coin offers and store product IDs. |
| `recharge_orders` | User purchase intent and immutable amount/price snapshot. |
| `payment_transactions` | Provider payment attempts and verified callback references. |
| `withdrawal_methods` | Encrypted payout details and verification state. |
| `withdrawal_requests` | Host payout request, conversion snapshot, review and reservation transaction. |
| `financial_adjustments` | Audited admin credit/debit operations. |
| `gift_categories` | Gift catalog categories. |
| `gift_animations` | Versioned animation asset metadata. |
| `gifts` | Gift price and catalog metadata. |
| `gift_batches` | A multi-recipient send envelope and aggregate cost. |
| `gift_transactions` | Per-recipient gift purchase snapshot tied to its wallet transaction. |
| `gift_events` | Room delivery/animation event data. |
| `agencies` | Agency identity, owner and approval state. |
| `host_profiles` | Host approval state, revenue-share basis points and agency assignment. |
| `host_applications` | Host onboarding and review history. |
| `agency_members` | Agency host/manager membership and state. |
| `earnings_periods` | Open/closed accounting periods. |
| `host_earnings` | Immutable source-linked earning split and settlement transaction. |
| `agency_commissions` | Agency commission basis-point and credited-amount record. |
| `host_withdrawals` | Host-specific view of a general withdrawal request and settlement. |

### PK battles and group rooms

| Table | Purpose |
|---|---|
| `pk_battles` | Battle timing, room, state and winner. |
| `pk_participants` | Battle sides and participants. |
| `pk_scores` | Current participant score projection. |
| `pk_events` | Append-style score and battle event history. |
| `pk_rewards` | Idempotently granted battle rewards. |
| `group_rooms` | Audio/video room and provider channel. |
| `group_room_participants` | Join/leave and microphone/camera state. |
| `group_room_seats` | Seat occupancy and media permissions. |
| `group_room_roles` | Room owner, moderator, speaker and listener grants. |
| `group_room_messages` | Paginated group-room messages. |
| `group_room_events` | Room lifecycle and seat event history. |

### Notifications, messaging, ranking, safety, and support

| Table | Purpose |
|---|---|
| `notification_preferences` | Delivery choices and quiet-hour preferences. |
| `notifications` | In-app notification inbox. |
| `conversations` | Direct or group conversation metadata. |
| `conversation_participants` | Conversation membership and mute state. |
| `messages` | Ordered direct/group messages. |
| `message_attachments` | Object-storage attachment metadata. |
| `message_read_receipts` | Per-user message read time. |
| `user_levels` | Level thresholds. |
| `level_rewards` | Rewards configured for each level. |
| `user_experience` | Idempotent experience-award history. |
| `badges` | Badge catalog. |
| `user_badges` | Awarded badges and expiry. |
| `achievement_definitions` | Achievement criteria and reward configuration. |
| `user_achievements` | User progress, completion and claim state. |
| `ranking_snapshots` | Versioned ranking board period and region. |
| `ranking_entries` | Stable ranked rows for a generated snapshot. |
| `admin_activity_logs` | Dashboard action audit log. |
| `system_settings` | Global operational settings; secrets belong in a secret manager. |
| `application_settings` | Locale-aware client-visible or private configuration. |
| `moderation_actions` | Admin moderation action against a typed subject. |
| `banners` | Scheduled promotional placements. |
| `announcements` | Scheduled audience-targeted notices. |
| `support_tickets` | User support case and assignment state. |
| `support_messages` | User/admin ticket conversation and internal notes. |

## Relationship and storage notes

- User IDs and primary keys are `BIGINT UNSIGNED`. Public order, request, ticket, session and client-message IDs are separate opaque identifiers; never expose sequential database keys as authorization tokens.
- User accounts, posts, support tickets, host/agency records and finance records should be retained and state-transitioned. Their foreign keys generally restrict physical deletion. Join records that have no audit value can cascade with their parent.
- `user_likes`, `user_reports`, `moderation_actions`, `admin_activity_logs`, `notifications` payloads and earning `source_type/source_id` fields include polymorphic references. MySQL cannot enforce a foreign key whose target table varies. Validate the allowed target type in Laravel and retain a source record/tombstone where auditability matters. The explicit `post_likes` and `post_comments` tables have normal foreign keys.
- `live_room_viewers` is a durable analytical/session record, not the source of truth for live presence. Maintain active viewer sets and counters in Redis/Reverb; flush interval/session events asynchronously. Do not write every heartbeat to MySQL.
- Live and group chat, direct messages, and room events use `(room/conversation_id, increasing id)` indexes for cursor pagination. Store media in object storage and only persist keys and metadata here. Do not store audio/video stream bytes in MySQL.
- The media provider is stored per room (`agora` or `livekit`) with an opaque channel ID. Provider credentials and token-signing secrets are not stored in these tables.
- `DATETIME` semantics are represented with `TIMESTAMP(6)` and the bootstrap sets the MySQL session timezone to UTC. The Laravel connection and workers must also run in UTC; convert only at the API/UI boundary.
- JSON is limited to evolving settings/provider payloads and event details. Fields used for joins, uniqueness, moderation queues, or financial calculations are typed columns instead.

## Financial integrity decisions

`wallets.available_balance` and `held_balance` are projections for fast reads. The source of truth is the append-only `wallet_ledger_entries` history. The ledger has triggers rejecting row updates and deletes; production DB grants should also deny those operations. Each ledger line uses one `unit_code`, points to a transaction in the same unit, records signed available/held deltas, and stores the resulting balance.

For every posted wallet transaction, Laravel must write a balanced set of ledger entries (sum of available and held deltas is zero independently for the transaction's unit), update wallet projections, and mark the transaction posted in one InnoDB transaction. External money movements use named system wallets (for example a payments-clearing or payout-clearing account) so the virtual-coin side remains balanced. A compensating transaction reverses a mistake; never edit or delete a posted ledger line.

For a gift, calculate `quantity × unit_price_coins` from the gift price snapshot, compute host/platform shares with integer basis points and a documented rounding rule, lock the sender, recipient and platform wallet rows in ascending `wallet_id`, check available funds, write the gift snapshot and all ledger lines, update projections and commit. Multi-recipient sends have one `gift_batches` envelope and one wallet transaction per recipient; the API request's idempotency key is expanded deterministically per recipient. Enforce `host_earning_coins + platform_revenue_coins = total_price_coins` in the gift record.

For a withdrawal, reserve coins by moving available to held in a transaction before marking the request accepted for review. Approval and payout settlement are separate idempotent operations. Rejection/cancellation releases the hold. Store the exchange rate, fees, fiat amount, method snapshot and provider settlement reference on the request/host-withdrawal record so later policy changes do not rewrite history.

### Required Laravel transaction pattern

1. Validate the authenticated actor, operation bounds and request hash.
2. Create or retrieve `(idempotency_scope, idempotency_key)`; a repeated key with a different request hash is a conflict.
3. Begin an InnoDB transaction and lock all affected wallet rows with `SELECT ... FOR UPDATE` in ascending ID order. Lock the operation/reference row where applicable.
4. Recheck operation state and balances under the lock. Reject negative/overflow balances.
5. Insert all ledger lines, update wallet projections/version, write domain snapshots, then mark the wallet transaction `posted`.
6. Commit before emitting events. Publish through an outbox/job or retryable post-commit path; never emit a gift/payment success event before commit.
7. On deadlock, retry the entire transaction with bounded jitter. Unique idempotency and provider transaction constraints make retries safe.

Do not update coin balances directly from controllers, webhook handlers, seeders or admin forms. All balance changes route through a single wallet service. Reconcile projections against ledger sums on a schedule and alert on any mismatch or unbalanced posted transaction.

## Indexing and scale plan

- The DDL includes compound indexes for primary feeds, lookup queues, status/time filters, participant activity, reverse follower lookup, room/message cursor pagination, wallet history, and ranking pages. Confirm actual production query plans with representative `EXPLAIN ANALYZE` before adding further indexes.
- Keep high-volume message/event tables append-oriented and query by parent plus monotonic ID. Use cursor pagination; avoid unbounded `OFFSET` and per-row count queries.
- Start with InnoDB and indexed chronological access. When measured volume justifies partitioning, plan it for event/message tables with MySQL's FK/unique-key partitioning limitations in mind; maintain parent/user foreign-key integrity in a nonpartitioned identity layer or archive pipeline.
- Cache active room/viewer presence, counters, rate limits and fan-out in Redis. MySQL stores durable transitions and periodic aggregates.
- Build ranking snapshots asynchronously from source aggregates; the app reads `ranking_entries` rather than recomputing global rankings for each request.
- Use read replicas for read-heavy discovery/analytics only after defining acceptable replication lag. Financial writes and balance reads that decide spending must use the primary.
- Archive old message/event/viewer rows under a retention policy, with backup verification and legal/privacy review before purge. Never archive away wallet ledger history required for reconciliation.

## Backup and recovery

- Set recovery point and recovery time objectives with the product owner. Use encrypted full backups on a defined cadence plus continuous binary-log retention for point-in-time recovery. Keep a separately protected offsite/immutable copy and restrict who can restore or decrypt it.
- Prefer physical InnoDB-aware backups for large instances; logical SQL dumps are useful for small environments, schema review and selective exports. Do not treat a replica as a backup because deletes, corruption and bad writes can replicate.
- Include the schema, triggers, grants, migration history, and encryption-key recovery procedures in the recovery runbook. Keep application secrets in a separate secret manager and never put them in the SQL dump.
- Regularly restore backups into an isolated instance, replay binary logs to a selected time, and verify row counts, foreign keys, object-storage references, and the wallet ledger/projection reconciliation before calling the restore valid.
- After failover or restore, fence the old primary before accepting writes. Verify payment-provider idempotency state and queued webhook/outbox work so replay cannot credit or pay twice.
- Keep ledger retention aligned with financial and privacy obligations. A soft-deleted user does not imply that legally required transaction history can be erased; apply a documented pseudonymization/retention policy instead of editing ledger rows.

## Security, validation, and observability

- Store only password hashes generated by Laravel's password hasher. Store session/verification tokens as keyed hashes; never persist bearer tokens or plaintext one-time codes.
- Encrypt payout account details and MFA secrets with an application KMS key. `details_fingerprint` is a keyed HMAC used for duplicate detection, not a plain hash of sensitive banking data.
- Keep database, payment and streaming secrets in environment/secret-manager storage. `system_settings.is_secret` is descriptive only and does not make plaintext safe.
- Use server-side validation and Laravel policies for all state changes; use dedicated finance/admin permissions and require reason plus audit row for adjustments.
- Emit structured logs with request/correlation IDs, wallet transaction IDs, provider references and actor IDs, while excluding credentials, tokens, full payment payloads and payout details. Monitor deadlocks, failed callbacks, unbalanced ledgers, webhook retries, queue lag, DB pool pressure, and backup age.
- Document every API in OpenAPI and add automated migration, authorization, idempotency, financial, provider-webhook, and concurrency tests as backend services are implemented.

## Validation status and known application invariants

The DDL declares all requested entities and foreign keys. Some rules span multiple rows/tables and must be enforced transactionally in application services: sorted `user_friends` IDs, actor membership in a conversation/room, maximum active seat count, wallet-ledger balance equality, ledger-to-projection reconciliation, and callback/reward state transitions. Foreign-key and unique-key conflicts should be converted into typed domain errors, not ignored.

MySQL check constraints are enforced on MySQL 8.0.16+. The project workspace did not contain an installed Laravel app or database configuration when this design was prepared; use the validation checklist in [validation.md](validation.md) against the target MySQL instance before deployment.
