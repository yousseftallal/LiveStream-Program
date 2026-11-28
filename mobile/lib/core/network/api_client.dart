import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../config/app_config.dart';
import 'api_exception.dart';

class ApiClient {
  ApiClient(this.storage)
    : dio = Dio(
        BaseOptions(
          baseUrl: AppConfig.apiBaseUrl,
          connectTimeout: const Duration(seconds: 15),
          receiveTimeout: const Duration(seconds: 25),
          sendTimeout: const Duration(seconds: 25),
          headers: const {'Accept': 'application/json'},
        ),
      ) {
    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          final token = await storage.read(key: _tokenKey);
          if (token != null && token.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          handler.next(options);
        },
        onError: (error, handler) async {
          if (error.response?.statusCode == 401) {
            await storage.delete(key: _tokenKey);
            onUnauthorized?.call();
          }
          handler.next(error);
        },
      ),
    );
  }

  static const _tokenKey = 'sanctum_access_token';
  final Dio dio;
  final FlutterSecureStorage storage;
  void Function()? onUnauthorized;

  Future<void> saveToken(String token) =>
      storage.write(key: _tokenKey, value: token);
  Future<String?> readToken() => storage.read(key: _tokenKey);
  Future<void> clearToken() => storage.delete(key: _tokenKey);

  Future<dynamic> get(
    String path, {
    Map<String, dynamic>? query,
    Options? options,
  }) async {
    try {
      final response = await dio.get<dynamic>(
        path,
        queryParameters: query,
        options: options,
      );
      return _unwrap(response.data);
    } on DioException catch (error) {
      throw _toApiException(error);
    }
  }

  Future<ApiPage<dynamic>> getPage(
    String path, {
    Map<String, dynamic>? query,
  }) async {
    try {
      final response = await dio.get<dynamic>(path, queryParameters: query);
      final body = response.data;
      if (body is! Map<String, dynamic> ||
          body['success'] != true ||
          body['data'] is! List) {
        throw const ApiException('استجابة القائمة من الخادم غير مفهومة.');
      }
      return ApiPage(
        items: (body['data'] as List).toList(),
        meta: body['meta'] is Map<String, dynamic>
            ? body['meta'] as Map<String, dynamic>
            : const {},
      );
    } on DioException catch (error) {
      throw _toApiException(error);
    }
  }

  Future<dynamic> post(
    String path, {
    Object? data,
    Options? options,
    ProgressCallback? onSendProgress,
  }) async {
    try {
      final response = await dio.post<dynamic>(
        path,
        data: data,
        options: options,
        onSendProgress: onSendProgress,
      );
      return _unwrap(response.data);
    } on DioException catch (error) {
      throw _toApiException(error);
    }
  }

  Future<dynamic> patch(String path, {Object? data}) async {
    try {
      final response = await dio.patch<dynamic>(path, data: data);
      return _unwrap(response.data);
    } on DioException catch (error) {
      throw _toApiException(error);
    }
  }

  Future<dynamic> delete(String path) async {
    try {
      final response = await dio.delete<dynamic>(path);
      return _unwrap(response.data);
    } on DioException catch (error) {
      throw _toApiException(error);
    }
  }

  dynamic _unwrap(dynamic body) {
    if (body is! Map<String, dynamic>) {
      throw const ApiException('استجابة الخادم غير مفهومة.');
    }
    if (body['success'] != true) {
      throw ApiException(body['message']?.toString() ?? 'تعذر إكمال الطلب.');
    }
    return body['data'];
  }

  ApiException _toApiException(DioException error) {
    final body = error.response?.data;
    final map = body is Map<String, dynamic> ? body : const <String, dynamic>{};
    final status = error.response?.statusCode;
    final message =
        map['message']?.toString() ??
        (status == 413
            ? 'حجم الفيديو أكبر من الحد المسموح به (100 ميجابايت).'
            : null) ??
        switch (error.type) {
          DioExceptionType.connectionTimeout ||
          DioExceptionType.receiveTimeout ||
          DioExceptionType.sendTimeout =>
            'انتهت مهلة الاتصال. تحقق من الشبكة وحاول مجددًا.',
          DioExceptionType.connectionError =>
            'تعذر الاتصال بالخادم. تحقق من عنوان API واتصال الشبكة.',
          DioExceptionType.badResponse when status != null =>
            'الخادم رفض الطلب (HTTP $status).',
          _ => 'حدث خطأ أثناء الاتصال بالخادم.',
        };
    final errors = map['errors'] is Map<String, dynamic>
        ? map['errors'] as Map<String, dynamic>
        : const <String, dynamic>{};
    return ApiException(message, statusCode: status, errors: errors);
  }
}

class ApiPage<T> {
  const ApiPage({required this.items, required this.meta});

  final List<T> items;
  final Map<String, dynamic> meta;
}
