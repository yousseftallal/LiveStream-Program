# Phase 03 manual testing and bug-fix log

This log is maintained for device testing performed after the initial implementation.

## Device and environment

- Android SDK is installed and licensed. No Android emulator or physical Android device was connected during initial inspection; Chrome is connected.
- Flutter 3.47.7 stable, Dart 3.13.5.
- Use a reachable Laravel API URL, e.g. Android emulator `http://10.0.2.2:8000/api/v1`; use `--dart-define=API_BASE_URL=...` for another device or host.
- LiveKit client uses `--dart-define=LIVEKIT_URL=wss://...`; no LiveKit URL or media server credentials were configured during this run.

## Automated verification (2026-11-26)

- `flutter analyze --no-pub`: **No issues found**.
- `flutter test --no-pub`: **6 passed, 0 failed** (four API model tests, empty-state widget test, password-recovery email validation widget test).
- `flutter build apk --debug --no-pub`: **succeeded**. First full build: 165 seconds; final incremental rebuild after the last Dart edit: 14.1 seconds. Output: `mobile/build/app/outputs/flutter-apk/app-debug.apk` (255,499,100 bytes; SHA-256 `55528C6213380337606DAF5C69D94252672060EBF49CEA3C10794637C9FDEF8D`). Gradle emitted KGP migration and Java 8/deprecation warnings; final build exit code was 0.
- No emulator or physical device was connected. These results do not verify runtime permissions, real API calls, LiveKit audio/video, or visual layout on a device.

## Issues identified and fixed

| ID | Reported issue | Reproduction | Root cause | Fix | Regression check | Status |
|---|---|---|---|---|---|---|
| — | No manual device issues have been reported. | — | — | — | — | Awaiting user device testing |
| P03-01 | Password reset screen stopped after requesting an email code. | Static inspection of the two-step reset screen. | Flutter UI only called the reset-request route. | Added six-digit code, password/confirmation validation, and submission to the existing reset route. | Widget test verifies invalid email is rejected before API use; full mail/code exchange still requires configured mail and backend. | Implemented; end-to-end pending |
| P03-02 | Group room screen had no create/seat interaction and owner exit used participant leave. | Compared screen actions with existing group-room routes. | Client omitted create, seat, owner end, and publish-token refresh actions. | Added room create dialog, owner end, participant seat request and token refresh; guarded repeated leave calls. | Static analysis, automated suite, and Android build passed. Backend/device behavior pending. | Implemented; end-to-end pending |
| P03-03 | LiveKit server adapter had no Flutter media client. | Compared provider mode/token response with Flutter code. | UI only displayed mock/SDK-not-configured notices. | Added LiveKit session panel, token connection, remote video rendering, publish controls, and runtime camera/microphone permissions. | Static analysis and Android debug build passed. No credentials/device; real media remains unverified. | Implemented; external setup/device test pending |

## Acceptance checklist

- [ ] Sign in and restore a secure token after restarting the app.
- [ ] Invalid credentials and expired/revoked token return to sign-in with a useful message.
- [ ] Register, verify email, and reset password against a configured mail backend.
- [ ] Browse real live rooms; empty/error states do not show sample rooms.
- [ ] Mock streaming is clearly labeled and never presented as transmitting media.
- [ ] Likes, gifts, recharge, and withdrawals show only server-confirmed state.
- [ ] Video feed only displays processed and published media; private playback includes auth and byte ranges.
- [ ] Direct message send/read receipt works for conversation members only.
- [ ] RTL layout, Arabic text, safe areas, keyboard, and bottom navigation fit target devices.
- [ ] Logout revokes the backend token and clears local secure storage.
