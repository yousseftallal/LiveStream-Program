# Phase 02 database integration report

## Phase 01 baseline

[`database/schema/mysql.sql`](../../database/schema/mysql.sql) remains authoritative. It defines 96 InnoDB tables and 168 foreign keys for accounts, social graph and posts, live rooms, wallets and ledger, recharge and withdrawals, gifts, hosts and agencies, PK, group rooms, messaging, notifications, rankings, moderation, and support. The schema uses `utf8mb4_unicode_ci`, UTC-oriented `TIMESTAMP(6)`, JSON metadata, composite ownership and currency constraints, enforced checks, and two append-only ledger triggers. The Phase 01 data dictionary and validation record remain the detailed references.

The supplied app screenshots map to existing posts, polls, room discovery, group rooms, conversations, notifications, wallet balances, profiles, and host applications. Phase 02 does not copy images or other proprietary assets. The feed poll capability is an additive extension because the Phase 01 DDL has no poll tables.

## Laravel connection and integration

The Laravel application is in [`backend/`](../../backend/). Configure its MySQL connection through `backend/.env`; use a dedicated application account, `utf8mb4`, and `DB_TIMEZONE=+00:00`. Do not use the database root account for the web process. The runtime config defaults to MySQL and rejects running the baseline migration under SQLite or PostgreSQL.

`2026_11_23_134235_create_phase_one_schema_baseline` reads the checked-in canonical SQL. On an empty database it executes that DDL, then records a baseline marker. On an existing installation it verifies all 96 tables, at least the expected 168 foreign keys, and both ledger triggers before recording that the schema was adopted. A partial schema fails closed. Rolling back an adopted baseline removes only Laravel's marker; it leaves the existing Phase 01 schema intact. A fresh baseline rollback drops its triggers and tables in reverse order.

Subsequent migrations add Sanctum personal access tokens, post polls, a unique gift-transaction-to-wallet-transaction relationship, an explicit gift agency commission split, short-video processing state plus unique view records, an additive short-video category catalog linked from `social_posts`, standard Laravel runtime tables (`cache`, `cache_locks`, `sessions`, `jobs`, `job_batches`, `failed_jobs`), per-device notification delivery attempts, live-room user bans, group-room user bans, and admin MFA recovery-code hashes. Runtime and feature tables are created only if absent; ownership markers mean rollback drops only tables these migrations created. They are versioned and reversible; no Phase 01 SQL file was edited. Migrations fail closed when the baseline is partial or when duplicate gift linkage would make a uniqueness constraint unsafe.

For an existing Phase 01 database, first back it up and use a database with a complete Phase 01 schema. Set `.env`, then run `php artisan migrate`. Do not run the raw SQL bootstrap on top of an existing installation. The essential catalog seed at `database/seeders/essential-data.sql` remains a separate one-time input; it provides the admin roles and permissions needed by the CLI admin-account command.

## Compatibility findings and verification

Laravel migrations were executed against an isolated official MySQL Community Server **8.0.46** instance. This is actual MySQL validation, separate from the historical MariaDB 10.4.32 Phase 01 check. The fresh path created the Phase 01 baseline plus Laravel additions; the adoption path imported the canonical Phase 01 SQL, validated the existing schema and recorded `adopted_existing_schema=1` without recreating its tables. Repeated `artisan migrate --force` runs reported `Nothing to migrate`. Full rollback of all twelve Laravel migrations left all 96 Phase 01 tables, the standard Laravel `migrations` repository table (97 total), all 168 Phase 01 foreign-key constraints, and a sentinel user row intact. Reapply restored the adoption marker and preserved the sentinel. Video-processing, category, runtime-state, notification-tracking, live-ban, group-ban, and admin MFA recovery-code migrations were exercised through rollback/reapply on isolated MySQL databases.

The final MySQL 8.0.46 catalog check found **119 tables total**, including the unchanged 96-table Phase 01 schema; **188 foreign-key constraints** (**201 foreign-key column rows**, as some constraints span multiple columns); **77 enforced CHECK constraints**; and both Phase 01 ledger immutability triggers. Category indexes/FK/checks and the four latest owned feature migrations were exercised after rollback and reapply. MySQL tests covered foreign-key/currency ownership, duplicate constraints, gift split checks, append-only ledger behavior, concurrent wallets, database queue/cache/session, per-device push states, live/group room ban enforcement, and MFA recovery-code constraints and consumption. `phpunit.mysql.xml` was run against the disposable `phase02_final_mysql` database, not the XAMPP MariaDB service.

Two compatibility problems were fixed during the real run: Laravel's Blueprint does not provide the used CHECK helper, so the poll CHECK is added with explicit MySQL DDL; PHP namespace-level `RuntimeException` imports in global migration files were invalid and removed. The baseline intentionally requires MySQL 8.0.16+ for enforced CHECK semantics. Composite foreign keys, `TIMESTAMP(6)`, JSON fields and trigger bodies all executed successfully on 8.0.46.

This evidence establishes migration and tested feature compatibility on MySQL 8.0.46. It does not prove all MySQL 8 minors, a production server's SQL modes/privileges, production-scale locking behavior, or deployment safety. Before rollout, repeat on the exact production minor release, backup first, and restrict application permissions so the runtime cannot update/delete ledger entries or alter schema.

## Financial and security invariants

- `wallets` balances are projections; `wallet_ledger_entries` is the immutable history. Preserve both ledger triggers and deny application credentials permission to update or delete ledger rows.
- Wallet changes must be transactional, locked in ascending wallet ID order, checked for funds under lock, and linked to a unique idempotency scope/key. Reversals are new compensating transactions.
- Preserve unique provider references, currency-unit foreign keys, withdrawal ownership constraints, gift split checks, and all Phase 01 relationship semantics.
- A payment is never credited because the mobile client claims success. The configured sandbox refuses successful settlement. A production gateway adapter and official signature verification are still required.
- Hash access tokens and one-time verification codes. Encrypt push and payout secrets. Keep admin sessions on the separate `admin_users` guard and enforce permissions in server middleware.
- Store media bytes outside MySQL; persist only URLs/object keys and metadata.
