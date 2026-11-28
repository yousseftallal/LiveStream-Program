import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:web/web.dart' as web;

class SessionStorage {
  SessionStorage()
    : _secureStorage = _isSecureContext ? const FlutterSecureStorage() : null;

  final FlutterSecureStorage? _secureStorage;

  static const _developmentStoragePrefix = 'midan.dev.';

  // FlutterSecureStorageWeb requires a secure browser context. Use origin-scoped
  // browser storage only for local/private-network HTTP development links.
  static bool get _isSecureContext {
    final uri = Uri.base;
    final host = uri.host.toLowerCase();
    return uri.scheme == 'https' ||
        host == 'localhost' ||
        host == '127.0.0.1' ||
        host == '::1';
  }

  Future<String?> read({required String key}) async {
    final secureStorage = _secureStorage;
    if (secureStorage != null) return secureStorage.read(key: key);
    return web.window.localStorage.getItem('$_developmentStoragePrefix$key');
  }

  Future<void> write({required String key, required String value}) async {
    final secureStorage = _secureStorage;
    if (secureStorage != null) {
      await secureStorage.write(key: key, value: value);
      return;
    }
    web.window.localStorage.setItem('$_developmentStoragePrefix$key', value);
  }

  Future<void> delete({required String key}) async {
    final secureStorage = _secureStorage;
    if (secureStorage != null) {
      await secureStorage.delete(key: key);
      return;
    }
    web.window.localStorage.removeItem('$_developmentStoragePrefix$key');
  }
}
