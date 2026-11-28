# Live Social App

Flutter client for the existing Laravel API in `../backend`. Android is the primary target. The app uses Arabic RTL defaults, Riverpod, GoRouter, Dio, secure token storage, and LiveKit's Flutter SDK when configured.

## Requirements

- Flutter 3.47.7 or a compatible later stable release.
- Laravel API reachable from the target device.
- Android SDK for Android builds.

## Run on Android emulator

From this directory:

```powershell
flutter pub get
flutter run --dart-define=API_BASE_URL=http://192.168.1.6:8000/api/v1
```

The web app uses the hostname from the browser URL and connects to port `8000`. The native development default targets `192.168.1.6`, the developer PC's current LAN address. For an Android emulator, a different LAN, or a changed PC address, pass `--dart-define=API_BASE_URL=http://<PC-LAN-IP>:8000/api/v1` (`10.0.2.2` is only for an Android emulator). The phone and server must be on a reachable network, and Laravel must listen on `0.0.0.0:8000`.

LiveKit media requires both backend LiveKit server configuration and a reachable URL. The backend must return `provider_mode: livekit` with a short-lived token. Then run:

```powershell
flutter run `
  --dart-define=API_BASE_URL=https://api.example.test/api/v1 `
  --dart-define=LIVEKIT_URL=wss://livekit.example.test
```

Do not put LiveKit API keys/secrets or permanent credentials in Flutter defines. The app requests only camera/microphone permissions when the user enables those devices. A `mock` provider records room actions but does not transmit media.

## Verify locally

```powershell
flutter analyze --no-pub
flutter test --no-pub
flutter build apk --debug --no-pub
```

The debug APK is written to `build/app/outputs/flutter-apk/app-debug.apk`. A connected emulator or phone is needed for device acceptance. Payment, FCM, mail delivery, and actual media still require their server/provider configuration.

## API configuration

The client uses the existing Laravel `/api/v1` contract. `API_BASE_URL` overrides the web and native development defaults. No fake local accounts, wallet values, rooms, payment settlements, or published videos are used.

See `../docs/flutter/api-integration-audit.md`, `../docs/flutter/manual-testing-and-bug-fixes.md`, and `../docs/flutter/phase-03-implementation-report.md` for integration limitations, test evidence, and the acceptance checklist.
