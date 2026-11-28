import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../auth/data/auth_providers.dart';
import '../feed/data/feed_post.dart';
import '../live/data/live_room.dart';

final startupAdvertisementProvider =
    FutureProvider.autoDispose<Map<String, dynamic>?>((ref) async {
      final data = await ref
          .watch(apiClientProvider)
          .get(
            '/startup-advertisement',
            query: const {'locale_code': 'ar'},
            options: Options(
              connectTimeout: const Duration(seconds: 4),
              receiveTimeout: const Duration(seconds: 4),
            ),
          );
      if (data == null) return null;
      if (data is Map<String, dynamic>) return data;
      throw const FormatException('بيانات إعلان شاشة البداية غير مفهومة.');
    });

final homeBannersProvider =
    FutureProvider.autoDispose<List<Map<String, dynamic>>>((ref) async {
      final data = await ref
          .watch(apiClientProvider)
          .get(
            '/home-banners',
            query: const {'locale_code': 'ar'},
            options: Options(
              connectTimeout: const Duration(seconds: 4),
              receiveTimeout: const Duration(seconds: 4),
            ),
          );
      if (data is! List) {
        throw const FormatException(
          'بيانات إعلانات الصفحة الرئيسية غير مفهومة.',
        );
      }
      return data.whereType<Map<String, dynamic>>().toList();
    });

final liveRoomsProvider = FutureProvider.autoDispose
    .family<List<LiveRoom>, String?>((ref, countryCode) async {
      final page = await ref
          .watch(apiClientProvider)
          .getPage(
            '/live/rooms',
            query: {'per_page': 20, 'country_code': ?countryCode},
          );
      return page.items
          .whereType<Map<String, dynamic>>()
          .map(LiveRoom.fromJson)
          .toList();
    });

typedef LiveDiscoveryQuery = ({String filter, String? countryCode});

final liveDiscoveryProvider = FutureProvider.autoDispose
    .family<List<LiveRoom>, LiveDiscoveryQuery>((ref, query) async {
      final parameters = <String, dynamic>{
        'filter': query.filter,
        'per_page': 30,
      };
      if (query.countryCode != null) {
        parameters['country_code'] = query.countryCode;
      }
      final page = await ref
          .watch(apiClientProvider)
          .getPage('/live/discovery', query: parameters);
      return page.items
          .whereType<Map<String, dynamic>>()
          .map(LiveRoom.fromJson)
          .toList();
    });

final feedProvider = FutureProvider.autoDispose<List<FeedPost>>((ref) async {
  final page = await ref
      .watch(apiClientProvider)
      .getPage('/feed', query: {'per_page': 15});
  return page.items
      .whereType<Map<String, dynamic>>()
      .map(FeedPost.fromJson)
      .toList();
});

final conversationsProvider =
    FutureProvider.autoDispose<List<Map<String, dynamic>>>((ref) async {
      final page = await ref
          .watch(apiClientProvider)
          .getPage('/conversations', query: {'per_page': 30});
      return page.items.whereType<Map<String, dynamic>>().toList();
    });

final notificationsProvider =
    FutureProvider.autoDispose<List<Map<String, dynamic>>>((ref) async {
      final page = await ref
          .watch(apiClientProvider)
          .getPage('/notifications', query: {'per_page': 30});
      return page.items.whereType<Map<String, dynamic>>().toList();
    });

final videosProvider = FutureProvider.autoDispose<List<Map<String, dynamic>>>((
  ref,
) async {
  final page = await ref
      .watch(apiClientProvider)
      .getPage('/videos', query: {'per_page': 15});
  return page.items.whereType<Map<String, dynamic>>().toList();
});

final giftsProvider = FutureProvider.autoDispose<List<Map<String, dynamic>>>((
  ref,
) async {
  final data = await ref.watch(apiClientProvider).get('/gifts');
  if (data is! List) return const [];
  return data.whereType<Map<String, dynamic>>().toList();
});

final groupRoomsProvider =
    FutureProvider.autoDispose<List<Map<String, dynamic>>>((ref) async {
      final page = await ref
          .watch(apiClientProvider)
          .getPage('/group-rooms', query: {'per_page': 20});
      return page.items.whereType<Map<String, dynamic>>().toList();
    });

final walletProvider = FutureProvider.autoDispose<List<Map<String, dynamic>>>((
  ref,
) async {
  final data = await ref.watch(apiClientProvider).get('/wallet');
  if (data is! List) return const [];
  return data.whereType<Map<String, dynamic>>().toList();
});

final transactionsProvider =
    FutureProvider.autoDispose<List<Map<String, dynamic>>>((ref) async {
      final page = await ref
          .watch(apiClientProvider)
          .getPage('/wallet/transactions', query: {'per_page': 30});
      return page.items.whereType<Map<String, dynamic>>().toList();
    });

final packagesProvider = FutureProvider.autoDispose<List<Map<String, dynamic>>>(
  (ref) async {
    final data = await ref.watch(apiClientProvider).get('/payments/packages');
    if (data is! List) return const [];
    return data.whereType<Map<String, dynamic>>().toList();
  },
);

final withdrawalMethodsProvider =
    FutureProvider.autoDispose<List<Map<String, dynamic>>>((ref) async {
      final data = await ref
          .watch(apiClientProvider)
          .get('/withdrawal-methods');
      if (data is! List) return const [];
      return data.whereType<Map<String, dynamic>>().toList();
    });

final withdrawalsProvider =
    FutureProvider.autoDispose<List<Map<String, dynamic>>>((ref) async {
      final page = await ref
          .watch(apiClientProvider)
          .getPage('/withdrawals', query: {'per_page': 30});
      return page.items.whereType<Map<String, dynamic>>().toList();
    });
