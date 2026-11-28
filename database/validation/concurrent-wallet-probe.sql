-- Test-only probe for the locking/idempotency pattern. Apply only after
-- sample-test-data.sql on a database named *_test or *_dev.
DELIMITER //
CREATE PROCEDURE run_concurrent_wallet_probe(
  IN p_idempotency_key VARCHAR(128),
  IN p_amount BIGINT UNSIGNED
)
BEGIN
  DECLARE v_sender_wallet_id BIGINT UNSIGNED;
  DECLARE v_treasury_wallet_id BIGINT UNSIGNED;
  DECLARE v_actor_user_id BIGINT UNSIGNED;
  DECLARE v_sender_balance BIGINT UNSIGNED;
  DECLARE v_treasury_balance BIGINT UNSIGNED;
  DECLARE v_tx_id BIGINT UNSIGNED;

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  IF DATABASE() NOT REGEXP '(^|_)(test|dev)(_|$)' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'concurrency probe requires a test/dev database';
  END IF;
  IF p_amount = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'probe amount must be positive';
  END IF;

  SELECT id, user_id INTO v_sender_wallet_id, v_actor_user_id
  FROM wallets WHERE wallet_type = 'coins' AND user_id = (
    SELECT id FROM users WHERE username = 'schema_test_sender'
  );
  SELECT id INTO v_treasury_wallet_id
  FROM wallets WHERE account_code = 'schema_test_platform_treasury';

  START TRANSACTION;
  -- Every operation locks all affected wallet rows in ascending ID order.
  IF v_sender_wallet_id < v_treasury_wallet_id THEN
    SELECT available_balance INTO v_sender_balance FROM wallets WHERE id = v_sender_wallet_id FOR UPDATE;
    SELECT available_balance INTO v_treasury_balance FROM wallets WHERE id = v_treasury_wallet_id FOR UPDATE;
  ELSE
    SELECT available_balance INTO v_treasury_balance FROM wallets WHERE id = v_treasury_wallet_id FOR UPDATE;
    SELECT available_balance INTO v_sender_balance FROM wallets WHERE id = v_sender_wallet_id FOR UPDATE;
  END IF;

  -- Hold the sender lock long enough for the second test client to contend.
  DO SLEEP(0.75);

  IF v_sender_balance < p_amount THEN
    ROLLBACK;
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'insufficient test balance';
  END IF;

  INSERT INTO wallet_transactions (
    actor_user_id, idempotency_scope, idempotency_key, operation_type, unit_code, status, posted_at
  ) VALUES (
    v_actor_user_id, CONCAT('concurrency-probe:', v_actor_user_id), p_idempotency_key,
    'gift_send', 'COIN', 'pending', NULL
  );
  SET v_tx_id = LAST_INSERT_ID();
  SET v_sender_balance = v_sender_balance - p_amount;
  SET v_treasury_balance = v_treasury_balance + p_amount;

  UPDATE wallets SET available_balance = v_sender_balance, version = version + 1 WHERE id = v_sender_wallet_id;
  UPDATE wallets SET available_balance = v_treasury_balance, version = version + 1 WHERE id = v_treasury_wallet_id;

  INSERT INTO wallet_ledger_entries (
    wallet_transaction_id, wallet_id, unit_code, line_number,
    available_delta, held_delta, available_balance_after, held_balance_after, entry_type
  ) VALUES
    (v_tx_id, v_sender_wallet_id, 'COIN', 1, -CAST(p_amount AS SIGNED), 0, v_sender_balance, 0, 'probe_debit'),
    (v_tx_id, v_treasury_wallet_id, 'COIN', 2, CAST(p_amount AS SIGNED), 0, v_treasury_balance, 0, 'probe_credit');

  UPDATE wallet_transactions SET status = 'posted', posted_at = UTC_TIMESTAMP(6) WHERE id = v_tx_id;
  COMMIT;
END//
DELIMITER ;
