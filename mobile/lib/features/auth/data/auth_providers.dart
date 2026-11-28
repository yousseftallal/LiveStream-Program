import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_client.dart';
import '../../../core/network/api_exception.dart';
import 'app_user.dart';
import 'auth_repository.dart';

final apiClientProvider = Provider<ApiClient>((ref) {
  final api = ApiClient(const FlutterSecureStorage());
  ref.onDispose(api.dio.close);
  return api;
});

final authRepositoryProvider = Provider<AuthRepository>(
  (ref) => AuthRepository(ref.watch(apiClientProvider)),
);

final authControllerProvider =
    AsyncNotifierProvider<AuthController, AppSession?>(AuthController.new);

class AuthController extends AsyncNotifier<AppSession?> {
  @override
  Future<AppSession?> build() async {
    final repository = ref.read(authRepositoryProvider);
    repository.api.onUnauthorized = () => state = const AsyncData(null);
    final token = await repository.api.readToken();
    if (token == null || token.isEmpty) return null;
    try {
      return await repository.restore(token);
    } catch (error) {
      if (error is ApiException && error.statusCode == 401) {
        await repository.api.clearToken();
        return null;
      }
      rethrow;
    }
  }

  Future<void> login(String identifier, String password) async {
    state = const AsyncLoading();
    state = await AsyncValue.guard(
      () => ref
          .read(authRepositoryProvider)
          .login(identifier: identifier, password: password),
    );
  }

  Future<void> clearSavedSession() async {
    await ref.read(authRepositoryProvider).api.clearToken();
    state = const AsyncData(null);
  }

  Future<void> register({
    required String username,
    required String displayName,
    required String email,
    required String password,
    required String passwordConfirmation,
    required String birthDate,
    required String countryCode,
    required String gender,
  }) async {
    state = const AsyncLoading();
    state = await AsyncValue.guard(
      () => ref
          .read(authRepositoryProvider)
          .register(
            username: username,
            displayName: displayName,
            email: email,
            password: password,
            passwordConfirmation: passwordConfirmation,
            birthDate: birthDate,
            countryCode: countryCode,
            gender: gender,
          ),
    );
  }

  Future<void> logout() async {
    final previous = state.asData?.value;
    state = const AsyncLoading();
    try {
      await ref.read(authRepositoryProvider).logout();
    } finally {
      state = const AsyncData(null);
    }
    if (previous == null) state = const AsyncData(null);
  }

  Future<void> refreshProfile() async {
    final current = state.asData?.value;
    if (current == null) return;
    final user = await ref.read(authRepositoryProvider).currentUser();
    state = AsyncData(AppSession(user: user, token: current.token));
  }
}
