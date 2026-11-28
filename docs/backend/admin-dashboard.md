# Independent Admin Dashboard

The Laravel Blade operations console runs independently of Flutter under a separate `admin` session guard. It uses CSRF-protected forms, login and write throttles, server-side permission middleware, escaped Blade output, and audited sensitive changes. Dashboard pages read Phase 01 records; sample-only rows are not used.

## Available modules

| Page | Read and write scope |
|---|---|
| `/admin` | Real user/account, room, gift, withdrawal, active-host, agency, report and captured recharge revenue aggregates, including currency-separated totals and recent audited activity. |
| `/admin/users` | Search/filter, account detail, permitted profile editing, status moderation, wallet projections, related reports, device/session information and recent activity from Phase 01 tables. |
| `/admin/live-rooms` and `/admin/live-rooms/{id}` | Search/filter, room/host/audience statistics, speakers/participants, event history, audited end/suspend, and permission-checked viewer kick/ban/unban. Bans block new API joins and can expire; the configured provider must accept participant removal before local state changes. |
| `/admin/group-rooms` and `/admin/group-rooms/{id}` | Search/filter, room details, seat assignments, participant history, roles, event history, audited end/suspend, and permission-checked participant kick/ban/unban. Active bans block new API joins; media participant removal must be accepted by the configured provider before local state changes. |
| `/admin/pk-battles` and `/admin/pk-battles/{id}` | Search/filter, battle participants, server scores, rewards, events, and audited cancellation. |
| `/admin/gifts` | Create/update gifts, prices/status/category/animation references; manage categories and animation metadata. |
| `/admin/finance` | Wallet search and balances, searchable/filterable paginated ledger, immutable transaction details, payment search/status/date filters and details, recharge package create/update, and balanced audited treasury adjustments. |
| `/admin/analytics` and `/admin/analytics/export` | Database-backed registration, captured/payment state, gift split, host earnings, agency commissions, withdrawal and live statistics reports for 7/30/90 day windows; permission-checked, audited, formula-safe CSV export for the selected period. |
| `/admin/withdrawals` and `/admin/withdrawal-methods` | Review payout method, approve/reject withdrawals, release rejected holds through a compensating ledger line, and record an approved manual payout reference/settlement ledger row. |
| `/admin/hosts/applications` and `/admin/hosts/{userId}` | Search/filter applications and profiles; review applications; inspect host earnings, wallet and room history; pause/terminate with room closure and audit. |
| `/admin/agencies` and `/admin/agencies/{agencyId}` | Search/filter and review agencies/members; inspect members, commission history and agency wallet; decisions are audited. |
| `/admin/videos`, `/admin/videos/{postId}` and `/admin/reports` | Search/filter videos by status/category, inspect metadata and private preview, review reports, manage video categories, and moderate visibility. Publishing requires processed media. |
| `/admin/notifications` | Queue a notification to one active user, all active users, active hosts, or users in a selected country; list in-app records and per-device push attempts with queued, provider-accepted, failed and skipped statuses, retry counts and safe error codes. Status transitions and audience targeting are MySQL-tested; real FCM delivery and device display confirmation await credentials. |
| `/admin/rankings` | View existing snapshots and experience rows; maintain level thresholds and rewards. |
| `/admin/access-control`, `/admin/security`, and `/admin/password` | Create/delete unused custom roles, change permissions and assignments, create/disable/lock admin accounts, change the signed-in admin password, and optionally enable/disable TOTP MFA with current-password and code checks. MFA supplies one-time HMAC-stored recovery codes and audited code rotation. Protected super-admin provisioning remains CLI-only. Route tests cover permission middleware or explicit self-verification for every admin write route. |
| `/admin/settings` | Change agency commission, future withdrawal quote/currency, and audited gifts/live/recharge/video feature toggles; display read-only payment, streaming, sandbox and FCM configuration state. |
| `/admin/audit-logs` | Search/filter/paginate admin activity records; permission-checked CSV export records an audit event and protects spreadsheet formula cells. |

## Financial and moderation safeguards

- Wallet adjustments are two-line transfers between the target wallet and platform treasury. The service checks the treasury/user funds, locks rows, deduplicates by idempotency key and writes the adjustment plus audit within one transaction.
- Gift catalog/package changes do not rewrite old order/gift snapshots.
- Withdrawal rejection returns held coins through a new compensating ledger transaction. A paid record means an authorized operator recorded an external payout reference; this dashboard does not send bank funds.
- Report, user, room, PK, host, video, role, setting, gift, package, notification and financial actions are checked on the server and audited.
- Admin users cannot change their own status or roles from this screen. Super-admin cannot be created/granted from UI, and the last active super-admin cannot be disabled.
- Payout account details, push credentials, service-account files and provider secrets are not rendered in settings or account detail pages.

## Known gaps

Phase 02 is still incomplete. Provider/payment credentials and settings, mandatory MFA policy and email account recovery, audit retention, ordinary live-room viewer mute controls, and richer PK/experience workflows remain. Group-room participant kick/ban/unban/microphone mute/unmute are permission-checked and audited; LiveKit calls are tested with HTTP fakes, while real provider success and client updates still need credentials. Internal notification delivery-attempt tracking is implemented, but real FCM delivery needs credentials. The current short-video processor intentionally leaves uploads unavailable until a real media processor is configured. Module status and acceptance evidence are in [`phase-02-completion-report.md`](phase-02-completion-report.md).

Create the first super-admin with `php artisan app:create-admin-user "Operations Admin" admin@example.test --role=super_admin`; provide the password at the hidden prompt. Do not pass a production password in command arguments.
