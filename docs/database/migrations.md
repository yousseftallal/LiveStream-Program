# Laravel migration implementation plan

Use migrations as the authoritative deployment path. `database/schema/mysql.sql` is the complete MySQL bootstrap reference, not a substitute for versioned migrations in Laravel. Set the application's database connection to MySQL 8.0.16+, `utf8mb4`, `utf8mb4_unicode_ci`, and UTC. Use unsigned `bigInteger` IDs/FKs, `timestamps(6)` where supported by the Laravel version, and `softDeletesTz()` only for entities that have `deleted_at` in the reference DDL.

## Migration order

Split migrations by dependency group. Use explicit foreign-key names from the SQL reference so down migrations can drop constraints deterministically. Reverse each group in exact reverse order.

1. **Identity and admin foundation:** `users`, `user_profiles`, `user_settings`, `user_devices`, `user_sessions`, `user_social_accounts`, `verification_codes`, `user_roles`, `user_role_assignments`, `admin_users`, `admin_roles`, `admin_permissions`, `admin_user_roles`, `admin_role_permissions`.
2. **Social and content:** follows, friendships, typed relationships, visitors, blocks, posts, media, likes, comments, shares, reports.
3. **Live rooms:** categories, room table, hosts, participants, viewers, messages, events, settings, moderators, bans, statistics.
4. **Wallet ledger core:** wallets, wallet transaction headers, ledger entries, then append-only triggers. Add composite unique keys `(id, unit_code)` before the two composite ledger foreign keys.
5. **Commerce catalogs and payment:** coin packages, recharge orders, payment transactions, withdrawal methods, withdrawal requests, financial adjustments.
6. **Gifts:** categories, animations, gifts, gift batches and per-recipient gift transactions/events.
7. **Hosts and agencies:** agencies, host profiles, applications, agency membership, earning periods, host earnings, agency commissions, host withdrawals.
8. **PK and group rooms:** PK tables, then audio/video group room tables.
9. **Notifications, messaging and ranking:** notification preferences/inbox, conversations, participants, messages, attachments/receipts, levels, level rewards, experience, badge catalog/awards, achievement definitions/progress, ranking snapshots/entries.
10. **Dashboard and support:** activity logs, settings, moderation actions, banners, announcements, support tickets/messages.

The FK dependencies in the canonical SQL determine the final ordering within each group. In particular, create `admin_users` before tables that refer to reviewers/actors; create `wallet_transactions` and `wallets` before `wallet_ledger_entries`; and create `withdrawal_requests` before `host_withdrawals`.

## Laravel implementation notes

- Use `$table->engine = 'InnoDB';` and `charset`/`collation` in connection configuration. Avoid relying on Laravel defaults that differ between local and production MySQL.
- Define database check constraints with named raw SQL in migration `up()`/`down()` when the installed Laravel schema builder cannot express the exact MySQL check. Verify generated DDL on the exact framework version.
- Use `json()` for evolving payloads/settings, but keep indexed predicates and financial amounts in scalar columns. Use `binary(32)` for keyed token hashes/HMACs, and `varbinary(16)` for IPv4/IPv6 addresses.
- Use `decimal(12,2)`/`decimal(14,2)` for fiat amounts and integer coin amounts. Never use float/double for currency.
- Declare provider transaction IDs and all idempotency fields unique at the database layer. Duplicate-key errors are expected race outcomes and should resolve by fetching the existing operation.
- Create both ledger immutability triggers as explicit migrations. Trigger names are global within the schema; use stable names and drop them in `down()`. Grant the application DB user `SELECT`/`INSERT` but not `UPDATE`/`DELETE` on `wallet_ledger_entries` in production.
- Implement the wallet posting service with `DB::transaction(..., attempts: 3)`, sorted `lockForUpdate()` wallet reads, request-hash comparison and an insert-only ledger writer. Do not put the financial logic in Eloquent model events.
- Keep migrations additive after the initial baseline. For large production tables, use an online schema change strategy and backfill in bounded chunks; do not lock a live messages/ledger table for a long rewrite.
- Seed only catalog/config rows in the normal seeder. Keep synthetic users, wallets, room sessions and ledger examples in a separately named local/test fixture; never invoke that fixture from production deployment.

## Suggested migration files

```text
database/migrations/
  2026_01_01_000001_create_identity_and_admin_tables.php
  2026_01_01_000002_create_social_and_content_tables.php
  2026_01_01_000003_create_live_room_tables.php
  2026_01_01_000004_create_wallet_ledger_tables.php
  2026_01_01_000005_add_wallet_ledger_immutability_triggers.php
  2026_01_01_000006_create_recharge_and_withdrawal_tables.php
  2026_01_01_000007_create_gift_tables.php
  2026_01_01_000008_create_host_and_agency_tables.php
  2026_01_01_000009_create_pk_and_group_room_tables.php
  2026_01_01_000010_create_messaging_and_gamification_tables.php
  2026_01_01_000011_create_dashboard_and_support_tables.php
```

This repository currently has no Laravel `artisan`, Composer manifest, or migration classes, so the plan names the migrations without pretending they have been applied. The SQL reference includes all 90+ tables and can be used to implement the migration bodies.
