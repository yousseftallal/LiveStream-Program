"""Static integrity checks for the canonical MySQL schema.

Run from the project root: python database/validation/check_schema.py
This complements, but does not replace, applying the DDL to target MySQL.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "scripts"))
from generate_schema_docs import parse_table, table_blocks  # noqa: E402


ROOT = Path(__file__).resolve().parents[2]
SQL_PATH = ROOT / "database" / "schema" / "mysql.sql"

REQUIRED_TABLES = set(
    """users user_profiles user_settings user_devices user_sessions user_social_accounts verification_codes user_roles user_role_assignments
    user_blocks user_reports user_followers user_friends user_relationships user_visitors user_likes user_comments
    social_posts post_media post_likes post_comments post_shares live_rooms live_room_hosts live_room_participants
    live_room_viewers live_room_messages live_room_events live_room_categories live_room_settings live_room_moderators
    live_room_bans live_room_statistics gifts gift_categories gift_animations gift_transactions gift_batches gift_events
    wallets wallet_transactions wallet_ledger_entries coin_packages recharge_orders payment_transactions
    withdrawal_requests withdrawal_methods financial_adjustments host_profiles host_applications agencies agency_members
    agency_commissions host_earnings earnings_periods host_withdrawals pk_battles pk_participants pk_scores pk_events
    pk_rewards group_rooms group_room_participants group_room_seats group_room_roles group_room_messages group_room_events
    notifications notification_preferences conversations conversation_participants messages message_attachments
    message_read_receipts user_levels level_rewards user_experience user_badges user_achievements ranking_snapshots
    ranking_entries admin_users admin_roles admin_permissions admin_role_permissions admin_activity_logs system_settings
    application_settings moderation_actions banners announcements support_tickets support_messages""".split()
)


def columns_and_unique_keys(body: str) -> tuple[set[str], set[tuple[str, ...]]]:
    parsed = parse_table("_", body)
    columns = {name for name, _ in parsed["columns"]}
    unique_keys: set[tuple[str, ...]] = set()
    for key in parsed["keys"]:
        match = re.search(r"PRIMARY KEY\s*\(([^)]+)\)", key, re.I)
        if not match:
            match = re.search(r"UNIQUE(?: KEY)?\s+\w+\s*\(([^)]+)\)", key, re.I)
        if match:
            unique_keys.add(tuple(part.strip().strip('`') for part in match.group(1).split(',')))
    return columns, unique_keys


def main() -> int:
    sql = SQL_PATH.read_text(encoding="utf-8")
    blocks = table_blocks(sql)
    names = [name for name, _ in blocks]
    errors: list[str] = []
    if len(names) != len(set(names)):
        errors.append("Duplicate CREATE TABLE name found.")
    missing = sorted(REQUIRED_TABLES - set(names))
    if missing:
        errors.append("Required module tables missing: " + ", ".join(missing))

    parsed = {name: parse_table(name, body) for name, body in blocks}
    columns = {name: columns_and_unique_keys(body) for name, body in blocks}
    constraint_names: set[str] = set()
    fk_count = 0
    for name, body in blocks:
        if "ENGINE=InnoDB" not in sql[sql.find(f"CREATE TABLE {name} (") : sql.find(";", sql.find(f"CREATE TABLE {name} ("))].replace(" ", ""):
            errors.append(f"{name}: table must use InnoDB.")
        table = parsed[name]
        table_columns, _ = columns[name]
        if len(table_columns) != len(set(table_columns)):
            errors.append(f"{name}: duplicate column declaration.")
        for constraint, fk_columns, parent, ref_columns, _ in table["foreign"]:
            fk_count += 1
            if constraint in constraint_names:
                errors.append(f"Duplicate foreign-key constraint name: {constraint}.")
            constraint_names.add(constraint)
            if parent not in parsed:
                errors.append(f"{name}.{constraint}: referenced table {parent} does not exist.")
                continue
            parent_columns, parent_unique_keys = columns[parent]
            for column in fk_columns:
                if column not in table_columns:
                    errors.append(f"{name}.{constraint}: foreign-key column {column} does not exist.")
            for column in ref_columns:
                if column not in parent_columns:
                    errors.append(f"{name}.{constraint}: referenced column {parent}.{column} does not exist.")
            if len(fk_columns) != len(ref_columns):
                errors.append(f"{name}.{constraint}: foreign-key column count differs from referenced columns.")
            if tuple(ref_columns) not in parent_unique_keys:
                errors.append(f"{name}.{constraint}: {parent}{tuple(ref_columns)} is not a declared primary/unique key.")

    financial_checks = {
        "wallet idempotency unique": "UNIQUE KEY uq_wallet_tx_idempotency (idempotency_scope, idempotency_key)" in sql,
        "ledger immutable update trigger": "CREATE TRIGGER wallet_ledger_entries_no_update" in sql,
        "ledger immutable delete trigger": "CREATE TRIGGER wallet_ledger_entries_no_delete" in sql,
        "ledger transaction unit FK": "FOREIGN KEY (wallet_transaction_id, unit_code) REFERENCES wallet_transactions(id, unit_code)" in sql,
        "ledger wallet unit FK": "FOREIGN KEY (wallet_id, unit_code) REFERENCES wallets(id, unit_code)" in sql,
        "payment provider transaction unique": "UNIQUE KEY uq_payment_provider_tx (provider, provider_transaction_id)" in sql,
        "withdrawal amount positive check": "CONSTRAINT ck_withdrawal_amount CHECK" in sql,
    }
    for check, passed in financial_checks.items():
        if not passed:
            errors.append("Financial integrity schema check failed: " + check + ".")

    print(f"Tables: {len(names)}; foreign keys: {fk_count}; required tables: {len(REQUIRED_TABLES)}")
    if errors:
        for error in errors:
            print("FAIL: " + error)
        return 1
    print("PASS: every declared FK points to an existing column and primary/unique key.")
    print("PASS: required modules, InnoDB tables, idempotency and ledger safeguards are present.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
