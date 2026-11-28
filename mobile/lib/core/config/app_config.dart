import 'package:flutter/foundation.dart';

class AppConfig {
  const AppConfig._();

  static const _apiBaseUrlOverride = String.fromEnvironment('API_BASE_URL');

  static String get apiBaseUrl {
    if (_apiBaseUrlOverride.isNotEmpty) {
      return _apiBaseUrlOverride;
    }

    if (kIsWeb) {
      final host = Uri.base.host.isEmpty ? '127.0.0.1' : Uri.base.host;
      return 'http://$host:8000/api/v1';
    }

    // Development default for a real phone on the current Wi-Fi network.
    // Override API_BASE_URL when the computer's LAN address changes.
    return 'http://192.168.1.6:8000/api/v1';
  }

  static const liveKitUrl = String.fromEnvironment('LIVEKIT_URL');
}
