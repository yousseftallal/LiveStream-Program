-- Synthetic integration fixture. Run only against an empty schema whose name
-- contains "test" or "dev". Users are suspended and their password_hash is
-- deliberately not a valid login credential.
DELIMITER //
CREATE PROCEDURE assert_sample_schema()
BEGIN
  IF DATABASE() NOT REGEXP '(^|_)(test|dev)(_|$)' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'sample-test-data.sql requires a database name containing test or dev';
  END IF;
END//
CALL assert_sample_schema()//
DROP PROCEDURE assert_sample_schema//
DELIMITER ;

START TRANSACTION;

INSERT INTO users (username, password_hash, account_status) VALUES
  ('schema_test_sender', '!fixture-disabled-no-login!', 'suspended'),
  ('schema_test_host', '!fixture-disabled-no-login!', 'suspended');
SET @sample_sender_id = (SELECT id FROM users WHERE username = 'schema_test_sender');
SET @sample_host_id = (SELECT id FROM users WHERE username = 'schema_test_host');
SET @sample_member_role_id = (SELECT id FROM user_roles WHERE slug = 'member');

INSERT INTO user_role_assignments (user_id, user_role_id)
VALUES (@sample_sender_id, @sample_member_role_id), (@sample_host_id, @sample_member_role_id);

INSERT INTO user_profiles (user_id, display_name, bio)
VALUES
  (@sample_sender_id, 'Test Sender', 'Synthetic fixture account'),
  (@sample_host_id, 'Test Host', 'Synthetic fixture account');

INSERT INTO live_room_categories (name, slug, sort_order, is_active)
VALUES ('Test category', 'schema-test', 0, FALSE);
SET @sample_category_id = LAST_INSERT_ID();

INSERT INTO live_rooms (host_user_id, category_id, title, status, provider, provider_channel_id, started_at, ended_at)
VALUES (@sample_host_id, @sample_category_id, 'Schema test room', 'ended', 'livekit', 'schema-test-room-001', UTC_TIMESTAMP(6), UTC_TIMESTAMP(6));
SET @sample_room_id = LAST_INSERT_ID();

INSERT INTO live_room_hosts (room_id, user_id, host_role)
VALUES (@sample_room_id, @sample_host_id, 'owner');

INSERT INTO live_room_settings (room_id, settings)
VALUES (@sample_room_id, JSON_OBJECT());

INSERT INTO host_profiles (user_id, host_status, revenue_share_bps, approved_at, started_at)
VALUES (@sample_host_id, 'active', 7000, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6));

INSERT INTO gift_categories (name, slug, sort_order, is_active)
VALUES ('Test gifts', 'schema-test', 0, FALSE);
SET @sample_gift_category_id = LAST_INSERT_ID();

INSERT INTO gifts (category_id, code, name, icon_url, price_coins, is_active)
VALUES (@sample_gift_category_id, 'schema-test-gift', 'Test gift', 'https://example.invalid/test-gift.svg', 100, FALSE);
SET @sample_gift_id = LAST_INSERT_ID();

INSERT INTO wallets (user_id, wallet_type, unit_code, available_balance)
VALUES (@sample_sender_id, 'coins', 'COIN', 1000);
SET @sample_sender_wallet_id = LAST_INSERT_ID();

INSERT INTO wallets (user_id, wallet_type, unit_code, available_balance)
VALUES (@sample_host_id, 'host_earnings', 'COIN', 0);
SET @sample_host_wallet_id = LAST_INSERT_ID();

INSERT INTO wallets (account_code, wallet_type, unit_code, available_balance)
VALUES ('schema_test_platform_treasury', 'platform_treasury', 'COIN', 0);
SET @sample_treasury_wallet_id = LAST_INSERT_ID();

INSERT INTO wallet_transactions (
  actor_user_id, idempotency_scope, idempotency_key, operation_type, unit_code,
  status, reference_type, metadata, posted_at
) VALUES (
  @sample_sender_id, CONCAT('sample-user:', @sample_sender_id), 'sample-gift-001',
  'gift_send', 'COIN', 'posted', 'gift_transaction', JSON_OBJECT('fixture', TRUE), UTC_TIMESTAMP(6)
);
SET @sample_wallet_tx_id = LAST_INSERT_ID();

INSERT INTO gift_transactions (
  gift_id, sender_user_id, receiver_user_id, room_id, wallet_transaction_id,
  quantity, unit_price_coins, total_price_coins, host_earning_coins, platform_revenue_coins
) VALUES (
  @sample_gift_id, @sample_sender_id, @sample_host_id, @sample_room_id, @sample_wallet_tx_id,
  1, 100, 100, 70, 30
);
SET @sample_gift_tx_id = LAST_INSERT_ID();

UPDATE wallet_transactions
SET reference_id = @sample_gift_tx_id
WHERE id = @sample_wallet_tx_id;

INSERT INTO wallet_ledger_entries (
  wallet_transaction_id, wallet_id, unit_code, line_number,
  available_delta, held_delta, available_balance_after, held_balance_after, entry_type
) VALUES
  (@sample_wallet_tx_id, @sample_sender_wallet_id, 'COIN', 1, -100, 0, 900, 0, 'gift_spend'),
  (@sample_wallet_tx_id, @sample_host_wallet_id, 'COIN', 2, 70, 0, 70, 0, 'gift_earning'),
  (@sample_wallet_tx_id, @sample_treasury_wallet_id, 'COIN', 3, 30, 0, 30, 0, 'platform_revenue');

UPDATE wallets SET available_balance = 900, version = version + 1 WHERE id = @sample_sender_wallet_id;
UPDATE wallets SET available_balance = 70, version = version + 1 WHERE id = @sample_host_wallet_id;
UPDATE wallets SET available_balance = 30, version = version + 1 WHERE id = @sample_treasury_wallet_id;

INSERT INTO host_earnings (
  host_user_id, wallet_transaction_id, source_type, source_id,
  gross_coins, host_coins, platform_coins, earned_at
) VALUES (
  @sample_host_id, @sample_wallet_tx_id, 'gift_transaction', @sample_gift_tx_id,
  100, 70, 30, UTC_TIMESTAMP(6)
);

INSERT INTO gift_events (gift_transaction_id, room_id, recipient_user_id, event_payload)
VALUES (
  @sample_gift_tx_id, @sample_room_id, @sample_host_id,
  JSON_OBJECT('fixture', TRUE, 'quantity', 1)
);

COMMIT;
