# Payment integrations

The recharge API reads active coin packages from Phase 01 tables and creates an idempotent pending order with a snapshot of coin amount, bonus, price, and currency. The `PaymentGateway` interface separates provider behavior. The only current implementation is a development sandbox; it is opt-in in local/testing environments and does not collect or transfer money.

The sandbox webhook requires an HMAC signature and validates the event, order state, exact amount/currency, and provider transaction identifier. A successful sandbox event settles the order once, issues the configured coins through `WalletService`, and writes the payment/order/ledger state in a transaction. Duplicate deliveries are idempotent; a mismatched or unsigned event is rejected. These behaviors are covered by MySQL 8 integration tests.

No production payment adapter, official provider signature protocol, refund/dispute executor, or reconciliation job exists. Real payment initiation and settlement are **blocked by external provider credentials and integration work**. Do not set `PAYMENT_GATEWAY` to a real provider until its adapter and tests are implemented. Never accept card numbers or client-asserted payment success.

`PAYMENT_WEBHOOK_SECRET` is for the opt-in local sandbox only. Production credentials must be supplied through a secret manager after the selected provider's official integration and verification work is complete. See [testing report](testing-report.md) for the tested server/version and coverage.
