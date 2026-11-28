import '../../../core/network/api_client.dart';
import 'app_user.dart';

class AuthRepository {
  const AuthRepository(this.api);

  final ApiClient api;

  Future<AppSession> login({
    required String identifier,
    required String password,
  }) async {
    final data = _object(
      await api.post(
        '/auth/login',
        data: {
          'identifier': identifier.trim(),
          'password': password,
          'device_name': 'Flutter Android',
        },
      ),
    );
    return _storeSession(data);
  }

  Future<AppSession> register({
    required String username,
    required String displayName,
    required String email,
    required String password,
    required String passwordConfirmation,
    required String birthDate,
    required String countryCode,
    required String gender,
  }) async {
    final data = _object(
      await api.post(
        '/auth/register',
        data: {
          'username': username.trim(),
          'display_name': displayName.trim(),
          'email': email.trim(),
          'password': password,
          'password_confirmation': passwordConfirmation,
          'birth_date': birthDate,
          'country_code': countryCode,
          'gender': gender,
          'device_name': 'Flutter Android',
        },
      ),
    );
    return _storeSession(data);
  }

  Future<AppUser> currentUser() async =>
      AppUser.fromJson(_object(await api.get('/me')));

  Future<void> logout() async {
    try {
      await api.post('/auth/logout');
    } finally {
      await api.clearToken();
    }
  }

  Future<AppSession> restore(String token) async {
    final user = await currentUser();
    return AppSession(user: user, token: token);
  }

  Future<AppSession> _storeSession(Map<String, dynamic> data) async {
    final token = data['access_token']?.toString();
    final userJson = data['user'];
    if (token == null || token.isEmpty || userJson is! Map<String, dynamic>) {
      throw const FormatException(
        'استجابة تسجيل الدخول لا تحتوي على جلسة صالحة.',
      );
    }
    await api.saveToken(token);
    return AppSession(user: AppUser.fromJson(userJson), token: token);
  }

  Map<String, dynamic> _object(dynamic value) {
    if (value is Map<String, dynamic>) return value;
    throw const FormatException('استجابة الخادم غير متوافقة مع عقد API.');
  }
}
