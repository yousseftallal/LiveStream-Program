# Authentication and user security

## Users

Mobile routes use Laravel Sanctum bearer tokens and the `users` provider. Registration writes the Phase 01 user/profile rows and a zero-balance coin wallet; login checks the custom `password_hash` field and refuses inactive accounts. Logout revokes the current token. Password reset and email verification use random six-digit codes stored as SHA-256 hashes with expiry and attempt limits. Password reset revokes existing personal access tokens and app sessions.

Email delivery depends on the configured Laravel mailer. Phone verification is not integrated: the schema has verification channels, but no SMS provider adapter is configured. Avatar upload, OAuth, mobile MFA, and session/device administration beyond encrypted push-token registration are not complete.

## Administrators

The admin console uses the separate `admin` guard, `admin_users` provider, web sessions, CSRF middleware, login throttling, and permission middleware. A Sanctum token does not authenticate an admin route. Assign roles and permissions using the Phase 01 essential SQL seed, then provision an admin with `php artisan app:create-admin-user ...`; the password is entered through a hidden prompt.

Administrators can enable optional TOTP MFA. The encrypted authenticator secret and HMAC-hashed one-time recovery codes are stored separately; recovery codes are revealed once, can be rotated after password plus TOTP verification, and are atomically consumed on sign-in. MFA enrollment, login, recovery-code use, rotation and disable actions are audited. A mandatory MFA policy and email-based account recovery are not implemented.

## Account status and privacy

User moderation changes status through an audited admin operation. Profile visibility and account preferences are stored in Phase 01, but privacy enforcement is not yet comprehensive across every endpoint. Do not treat this implementation as a completed privacy review.

## Operational requirements

Use HTTPS, rotate `APP_KEY` only with a planned encrypted-data migration, set secure session cookie options for production, configure mail delivery, and keep database/API credentials out of source control. Verify code delivery, throttling, session revocation, and the admin login flow against the production deployment before launch.
