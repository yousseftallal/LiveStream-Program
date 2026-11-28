# Social live-streaming platform

This repository contains the Phase 01 MySQL design, Phase 02 Laravel backend and independent Admin Dashboard, and the developing Phase 03 Flutter app under `mobile/`.

- Backend setup and limitations: [Phase 02 guide](docs/backend/README.md) and [completion report](docs/backend/phase-02-completion-report.md).
- Flutter installation and run instructions: [mobile/README.md](mobile/README.md) and [Phase 03 report](docs/flutter/phase-03-implementation-report.md).
- Canonical database DDL: [`database/schema/mysql.sql`](database/schema/mysql.sql).
- Database architecture, dictionary, ERD, migration plan, and validation: [`docs/database/README.md`](docs/database/README.md).
- Laravel API and admin docs: [`docs/backend/api-documentation.md`](docs/backend/api-documentation.md) and [`docs/backend/admin-dashboard.md`](docs/backend/admin-dashboard.md).

Phase 02 and Phase 03 are still in progress. For local development, start MySQL, run the Laravel API from `backend/`, then run Flutter from `mobile/`. Flutter Web uses the hostname from the browser URL and port `8000`; native development defaults to the current PC LAN address `192.168.1.6`. Override with `API_BASE_URL` for an Android emulator (`10.0.2.2`), a different LAN address, or an HTTPS API. Read the backend and Flutter reports before deploying; streaming, payments, push notifications, and some API features still need setup or implementation.
