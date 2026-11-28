# Schema validation

## Automated structure checks

From the project root:

```powershell
python database/validation/check_schema.py
python database/scripts/generate_schema_docs.py
```

`check_schema.py` verifies required table presence, duplicate table/FK names, InnoDB declarations, FK source and target columns, referenced primary/unique keys, and critical ledger/idempotency constraints. The documentation generator then rebuilds the data dictionary and complete Mermaid ERD from the canonical DDL.

## Apply and seed an isolated database

Use an empty disposable database with `test` or `dev` in its name. The schema file does not create or select a database, so the connection target is explicit:

```sql
CREATE DATABASE live_social_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

```powershell
Get-Content -Raw database/schema/mysql.sql | mysql --database=live_social_test
Get-Content -Raw database/seeders/essential-data.sql | mysql --database=live_social_test
Get-Content -Raw database/seeders/sample-test-data.sql | mysql --database=live_social_test
Get-Content -Raw database/validation/concurrent-wallet-probe.sql | mysql --database=live_social_test
```

The sample fixture checks the selected schema name and refuses to run unless it contains `test` or `dev`. It creates suspended synthetic accounts with unusable password values and a balanced sample gift transfer.

## Results from this workspace

- Static validation passed: **96 tables**, **168 foreign keys**, and all **93 required module/support tables** were found. Every FK targets a declared column and a primary/unique key.
- Applied the DDL to an isolated, temporary XAMPP MariaDB **10.4.32** instance: the server created all 96 tables and 168 foreign keys. The essential seeder created 3 app roles, 4 admin roles, 9 permissions, and 17 role-permission grants.
- Loaded the sample fixture successfully: 2 suspended fixture users, 1 ended room, and 1 gift transfer. The sample sender/host/platform balances reconciled to 900/70/30 coins, and the total ledger delta was zero.
- Ran two simultaneous wallet debit clients, each attempting to spend 600 coins from the sender's 900-coin balance. One committed; the other waited for the wallet lock and was rejected for insufficient funds. Final sender balance was 300; exactly 1 transaction and 2 ledger lines posted, with zero net ledger delta.
- Tried changing a posted ledger row; the update trigger rejected it and the row remained unchanged. Tried inserting an unsupported wallet type; the table check constraint rejected it.

The local XAMPP binary is MariaDB 10.4.32, not MySQL 8.0. These checks validate DDL parsing, FK resolution, seed relationships, triggers, check constraints and the locking pattern on the available server. Run the same apply/seed/concurrency sequence against the deployment's exact MySQL 8.0 minor version before release. No Laravel runtime or application wallet service exists in this workspace, so the concurrent probe validates the documented InnoDB locking pattern directly and does not claim to exercise a Laravel implementation.

## Additional MySQL deployment checks

After migrations on the target MySQL version:

1. Compare `information_schema.tables` and `information_schema.key_column_usage` counts with the data dictionary.
2. Verify every table uses InnoDB and `utf8mb4_unicode_ci`, and all application/worker sessions use UTC.
3. Confirm the two `wallet_ledger_entries` triggers exist and production grants deny `UPDATE`/`DELETE` on ledger rows.
4. Run duplicate idempotency-key and duplicate provider-transaction callback cases; both should resolve to the original operation without a second credit.
5. Run simultaneous spend/reserve tests through the Laravel wallet service, including competing idempotency keys, the same key/request, same key/different request, deadlock retry and insufficient funds.
6. Reconcile each wallet projection to its ledger, and confirm each posted transaction has zero net available/held movement within its `unit_code`.
7. Use `EXPLAIN ANALYZE` on feed, room discovery, chat cursor, notification inbox, finance-history and ranking queries with representative data volume.
