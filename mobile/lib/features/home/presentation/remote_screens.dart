import 'dart:async';
import 'dart:io';
import 'dart:math';

import 'package:camera/camera.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:permission_handler/permission_handler.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/streaming/live_media_session_panel.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_content.dart';
import '../../auth/data/app_user.dart';
import '../../auth/data/auth_providers.dart';
import '../home_providers.dart';

class SearchScreen extends ConsumerStatefulWidget {
  const SearchScreen({super.key});
  @override
  ConsumerState<SearchScreen> createState() => _SearchScreenState();
}

class _SearchScreenState extends ConsumerState<SearchScreen> {
  final _query = TextEditingController();
  List<Map<String, dynamic>> _results = const [];
  bool _loading = false;
  bool _searched = false;
  Object? _error;

  @override
  void dispose() {
    _query.dispose();
    super.dispose();
  }

  Future<void> _search() async {
    final query = _query.text.trim();
    if (query.length < 2) {
      setState(() {
        _error = const ApiException('اكتب حرفين على الأقل للبحث.');
        _searched = true;
      });
      return;
    }
    setState(() {
      _loading = true;
      _error = null;
      _searched = true;
    });
    try {
      final page = await ref
          .read(apiClientProvider)
          .getPage('/users/search', query: {'q': query, 'per_page': 30});
      if (context.mounted) {
        setState(
          () =>
              _results = page.items.whereType<Map<String, dynamic>>().toList(),
        );
      }
    } catch (error) {
      if (mounted) setState(() => _error = error);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('البحث')),
    body: Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 12),
          child: TextField(
            controller: _query,
            textInputAction: TextInputAction.search,
            onSubmitted: (_) => _search(),
            decoration: InputDecoration(
              hintText: 'ابحث عن مستخدم',
              prefixIcon: const Icon(Icons.search),
              suffixIcon: IconButton(
                onPressed: _search,
                icon: const Icon(Icons.arrow_forward_rounded),
              ),
            ),
          ),
        ),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : _error != null
              ? AsyncErrorView(error: _error!, onRetry: _search)
              : !_searched
              ? const EmptyContent(
                  title: 'ابحث عن حساب',
                  subtitle:
                      'تظهر النتائج من حسابات المستخدمين المتاحة في الخادم.',
                  icon: Icons.person_search_outlined,
                )
              : _results.isEmpty
              ? const EmptyContent(
                  title: 'لا توجد نتائج',
                  icon: Icons.person_search_outlined,
                )
              : ListView.separated(
                  itemCount: _results.length,
                  separatorBuilder: (_, _) =>
                      const Divider(indent: 72, height: 1),
                  itemBuilder: (context, index) {
                    final item = _results[index];
                    final name =
                        item['display_name']?.toString() ??
                        item['username']?.toString() ??
                        '';
                    return ListTile(
                      leading: NetworkAvatar(
                        url: item['avatar_url']?.toString(),
                        name: name,
                      ),
                      title: Text(name),
                      subtitle: Text('@${item['username'] ?? ''}'),
                      onTap: () => context.push('/user/${item['id']}'),
                    );
                  },
                ),
        ),
      ],
    ),
  );
}

final _userDetailsProvider = FutureProvider.autoDispose
    .family<Map<String, dynamic>, int>((ref, userId) async {
      final data = await ref.watch(apiClientProvider).get('/users/$userId');
      if (data is! Map<String, dynamic>) {
        throw const FormatException('بيانات المستخدم غير مفهومة.');
      }
      return data;
    });

class UserProfileScreen extends ConsumerStatefulWidget {
  const UserProfileScreen({super.key, required this.userId});
  final int userId;
  @override
  ConsumerState<UserProfileScreen> createState() => _UserProfileScreenState();
}

class _UserProfileScreenState extends ConsumerState<UserProfileScreen> {
  bool? _following;
  bool _acting = false;

  @override
  Widget build(BuildContext context) {
    final profile = ref.watch(_userDetailsProvider(widget.userId));
    return Scaffold(
      appBar: AppBar(title: const Text('الملف الشخصي')),
      body: profile.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (error, _) => AsyncErrorView(
          error: error,
          onRetry: () => ref.invalidate(_userDetailsProvider(widget.userId)),
        ),
        data: (payload) {
          final raw = payload['user'];
          if (raw is! Map<String, dynamic>) {
            return const EmptyContent(title: 'بيانات المستخدم غير متاحة');
          }
          final user = AppUser.fromJson(raw);
          final stats = payload['stats'] is Map<String, dynamic>
              ? payload['stats'] as Map<String, dynamic>
              : const <String, dynamic>{};
          return ListView(
            padding: const EdgeInsets.all(20),
            children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(22),
                  child: Column(
                    children: [
                      NetworkAvatar(
                        url: user.avatarUrl,
                        name: user.label,
                        radius: 48,
                      ),
                      const SizedBox(height: 12),
                      Text(
                        user.label,
                        style: Theme.of(context).textTheme.titleLarge,
                      ),
                      Text(
                        '@${user.username} · ID ${user.id}',
                        style: const TextStyle(color: AppColors.muted),
                      ),
                      if ((user.bio ?? '').isNotEmpty)
                        Padding(
                          padding: const EdgeInsets.only(top: 10),
                          child: Text(user.bio!, textAlign: TextAlign.center),
                        ),
                      const SizedBox(height: 20),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceEvenly,
                        children: [
                          _ProfileStat(
                            label: 'المنشورات',
                            value: stats['posts'],
                          ),
                          _ProfileStat(
                            label: 'المتابعون',
                            value: stats['followers'],
                          ),
                          _ProfileStat(
                            label: 'يتابع',
                            value: stats['following'],
                          ),
                        ],
                      ),
                      const SizedBox(height: 18),
                      Row(
                        children: [
                          Expanded(
                            child: FilledButton(
                              onPressed: _acting
                                  ? null
                                  : () => _follow(context),
                              child: Text(
                                _following == true ? 'تتابعه' : 'متابعة',
                              ),
                            ),
                          ),
                          const SizedBox(width: 10),
                          IconButton.filledTonal(
                            onPressed: _acting ? null : () => _message(context),
                            icon: const Icon(Icons.chat_bubble_outline),
                          ),
                          PopupMenuButton<String>(
                            onSelected: (value) => value == 'block'
                                ? _block(context)
                                : _report(context),
                            itemBuilder: (_) => const [
                              PopupMenuItem(
                                value: 'report',
                                child: Text('الإبلاغ عن الحساب'),
                              ),
                              PopupMenuItem(
                                value: 'block',
                                child: Text('حظر الحساب'),
                              ),
                            ],
                          ),
                        ],
                      ),
                      const SizedBox(height: 8),
                      const Text(
                        'حالة المتابعة الحالية لا تُرجعها نقطة الملف الشخصي؛ زر المتابعة يستخدم العملية الفعلية في الخادم.',
                        textAlign: TextAlign.center,
                        style: TextStyle(color: AppColors.muted, fontSize: 11),
                      ),
                    ],
                  ),
                ),
              ),
            ],
          );
        },
      ),
    );
  }

  Future<void> _follow(BuildContext context) async {
    setState(() => _acting = true);
    try {
      final following = _following == true;
      if (following) {
        await ref
            .read(apiClientProvider)
            .delete('/users/${widget.userId}/follow');
        if (mounted) setState(() => _following = false);
      } else {
        await ref
            .read(apiClientProvider)
            .post('/users/${widget.userId}/follow');
        if (mounted) setState(() => _following = true);
      }
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              following
                  ? 'تم إلغاء المتابعة لدى الخادم.'
                  : 'تم تسجيل المتابعة لدى الخادم.',
            ),
          ),
        );
      }
    } catch (error) {
      if (context.mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    } finally {
      if (mounted) setState(() => _acting = false);
    }
  }

  Future<void> _message(BuildContext context) async {
    setState(() => _acting = true);
    try {
      final data = await ref
          .read(apiClientProvider)
          .post('/conversations/with/${widget.userId}');
      if (data is Map<String, dynamic> && context.mounted) {
        context.push('/messages/${data['conversation_id']}');
      }
    } catch (error) {
      if (context.mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    } finally {
      if (mounted) setState(() => _acting = false);
    }
  }

  Future<void> _block(BuildContext context) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('حظر الحساب؟'),
        content: const Text('سيطبق الخادم قواعد الحظر على التفاعل والمحتوى.'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('إلغاء'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('حظر'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      await ref.read(apiClientProvider).post('/users/${widget.userId}/block');
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('تم إرسال طلب الحظر إلى الخادم.')),
        );
        context.pop();
      }
    } catch (error) {
      if (context.mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  Future<void> _report(BuildContext context) async {
    final details = TextEditingController();
    final selected = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('الإبلاغ عن الحساب'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            DropdownButtonFormField<String>(
              initialValue: 'harassment',
              items: const [
                DropdownMenuItem(value: 'spam', child: Text('رسائل مزعجة')),
                DropdownMenuItem(
                  value: 'harassment',
                  child: Text('إساءة أو مضايقة'),
                ),
                DropdownMenuItem(
                  value: 'sexual_content',
                  child: Text('محتوى غير مناسب'),
                ),
                DropdownMenuItem(value: 'other', child: Text('سبب آخر')),
              ],
              onChanged: (value) => _reportReason = value ?? 'harassment',
            ),
            TextField(
              controller: details,
              maxLength: 2000,
              decoration: const InputDecoration(labelText: 'تفاصيل اختيارية'),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('إلغاء'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, _reportReason),
            child: const Text('إرسال'),
          ),
        ],
      ),
    );
    if (selected == null) {
      details.dispose();
      return;
    }
    try {
      await ref
          .read(apiClientProvider)
          .post(
            '/users/${widget.userId}/reports',
            data: {'reason_code': selected, 'details': details.text},
          );
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('تم إرسال البلاغ للمراجعة.')),
        );
      }
    } catch (error) {
      if (context.mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
    details.dispose();
  }

  String _reportReason = 'harassment';
}

class _ProfileStat extends StatelessWidget {
  const _ProfileStat({required this.label, required this.value});
  final String label;
  final dynamic value;
  @override
  Widget build(BuildContext context) => Column(
    children: [
      Text(
        '${value ?? 0}',
        style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 18),
      ),
      const SizedBox(height: 3),
      Text(label, style: const TextStyle(color: AppColors.muted, fontSize: 12)),
    ],
  );
}

String _coinBalance(List<Map<String, dynamic>> items) {
  for (final item in items) {
    if (item['wallet_type'] == 'coins') {
      return item['available_balance']?.toString() ?? '0';
    }
  }
  return '0';
}

class NotificationsScreen extends ConsumerWidget {
  const NotificationsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final notifications = ref.watch(notificationsProvider);
    return Scaffold(
      appBar: AppBar(
        title: const Text('الإشعارات'),
        actions: [
          TextButton(
            onPressed: () async {
              try {
                await ref
                    .read(apiClientProvider)
                    .post('/notifications/read-all');
                ref.invalidate(notificationsProvider);
              } catch (error) {
                if (context.mounted) {
                  ScaffoldMessenger.of(context)
                      .showSnackBar(SnackBar(content: Text(error.toString())));
                }
              }
            },
            child: const Text('قراءة الكل'),
          ),
        ],
      ),
      body: notifications.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (error, _) => AsyncErrorView(
          error: error,
          onRetry: () => ref.invalidate(notificationsProvider),
        ),
        data: (items) => items.isEmpty
            ? const EmptyContent(
                title: 'لا توجد إشعارات',
                icon: Icons.notifications_none_rounded,
              )
            : RefreshIndicator(
                onRefresh: () => ref.refresh(notificationsProvider.future),
                child: ListView.separated(
                  itemCount: items.length,
                  separatorBuilder: (_, _) =>
                      const Divider(height: 1, indent: 72),
                  itemBuilder: (context, index) {
                    final item = items[index];
                    final read = item['read_at'] != null;
                    return ListTile(
                      leading: CircleAvatar(
                        backgroundColor: read
                            ? AppColors.violetPale
                            : const Color(0xFFFFE7F0),
                        child: Icon(
                          read
                              ? Icons.notifications_none
                              : Icons.notifications_active_outlined,
                          color: read ? AppColors.violet : AppColors.pink,
                        ),
                      ),
                      title: Text(
                        item['title']?.toString() ??
                            item['notification_type']?.toString() ??
                            'إشعار',
                        style: TextStyle(
                          fontWeight: read ? FontWeight.w500 : FontWeight.w800,
                        ),
                      ),
                      subtitle: Text(
                        item['body']?.toString() ?? '',
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                      ),
                      onTap: () async {
                        if (read) return;
                        try {
                          await ref
                              .read(apiClientProvider)
                              .patch('/notifications/${item['id']}/read');
                          ref.invalidate(notificationsProvider);
                        } catch (error) {
                          if (context.mounted) {
                            ScaffoldMessenger.of(context).showSnackBar(
                              SnackBar(content: Text(error.toString())),
                            );
                          }
                        }
                      },
                    );
                  },
                ),
              ),
      ),
    );
  }
}

class WalletScreen extends ConsumerWidget {
  const WalletScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final wallet = ref.watch(walletProvider);
    final transactions = ref.watch(transactionsProvider);
    final packages = ref.watch(packagesProvider);
    return Scaffold(
      appBar: AppBar(
        title: const Text('المحفظة'),
        actions: [
          IconButton(
            onPressed: () {
              ref.invalidate(walletProvider);
              ref.invalidate(transactionsProvider);
            },
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () async {
          ref.invalidate(walletProvider);
          ref.invalidate(transactionsProvider);
          await ref.read(walletProvider.future);
        },
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            wallet.when(
              loading: () => const Card(
                child: Padding(
                  padding: EdgeInsets.all(20),
                  child: LinearProgressIndicator(),
                ),
              ),
              error: (error, _) => Card(
                child: ListTile(
                  title: const Text('تعذر تحميل الرصيد'),
                  subtitle: Text(error.toString()),
                ),
              ),
              data: (items) => Card(
                color: const Color(0xFFFFF4CB),
                child: Padding(
                  padding: const EdgeInsets.all(20),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'الأرصدة الحالية من الخادم',
                        style: TextStyle(color: AppColors.muted),
                      ),
                      const SizedBox(height: 12),
                      ...items.map(
                        (item) => Padding(
                          padding: const EdgeInsets.symmetric(vertical: 4),
                          child: Row(
                            children: [
                              Expanded(
                                child: Text(
                                  _walletLabel(item['wallet_type']?.toString()),
                                ),
                              ),
                              Text(
                                '${item['available_balance'] ?? 0} ${item['unit_code'] ?? ''}',
                                style: Theme.of(context).textTheme.titleLarge,
                              ),
                            ],
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
            const SizedBox(height: 18),
            Text('باقات الشحن', style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: 8),
            const Text(
              'إنشاء الطلب لا يعني تنفيذ دفعة. لا توجد بوابة دفع إنتاجية مهيأة في هذا المشروع.',
              style: TextStyle(color: AppColors.muted),
            ),
            const SizedBox(height: 10),
            packages.when(
              loading: () => const LinearProgressIndicator(),
              error: (error, _) => ListTile(
                title: const Text('تعذر تحميل الباقات'),
                subtitle: Text(error.toString()),
                trailing: IconButton(
                  onPressed: () => ref.invalidate(packagesProvider),
                  icon: const Icon(Icons.refresh),
                ),
              ),
              data: (items) => items.isEmpty
                  ? const Padding(
                      padding: EdgeInsets.all(12),
                      child: Text('لا توجد باقات متاحة من الخادم.'),
                    )
                  : Column(
                      children: items
                          .map(
                            (item) => Card(
                              child: ListTile(
                                leading: const CircleAvatar(
                                  backgroundColor: Color(0xFFFFF0C4),
                                  child: Icon(
                                    Icons.monetization_on,
                                    color: AppColors.gold,
                                  ),
                                ),
                                title: Text(
                                  item['display_name']?.toString() ??
                                      'باقة ${item['coin_amount'] ?? ''}',
                                ),
                                subtitle: Text(
                                  '${item['coin_amount'] ?? 0} + ${item['bonus_coin_amount'] ?? 0} عملة إضافية',
                                ),
                                trailing: Text(
                                  '${item['price_amount'] ?? ''} ${item['currency_code'] ?? ''}',
                                ),
                                onTap: () => _createOrder(context, ref, item),
                              ),
                            ),
                          )
                          .toList(),
                    ),
            ),
            transactions.when(
              loading: () => const Padding(
                padding: EdgeInsets.all(16),
                child: LinearProgressIndicator(),
              ),
              error: (error, _) => ListTile(
                title: const Text('تعذر تحميل سجل المعاملات'),
                subtitle: Text(error.toString()),
              ),
              data: (items) => Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const SizedBox(height: 20),
                  Text(
                    'آخر المعاملات',
                    style: Theme.of(context).textTheme.titleLarge,
                  ),
                  if (items.isEmpty)
                    const Padding(
                      padding: EdgeInsets.all(12),
                      child: Text('لا توجد معاملات مسجلة.'),
                    ),
                  ...items.map(
                    (item) => ListTile(
                      dense: true,
                      leading: Icon(
                        _delta(item['available_delta']) < 0
                            ? Icons.arrow_upward
                            : Icons.arrow_downward,
                        color: _delta(item['available_delta']) < 0
                            ? AppColors.pink
                            : Colors.green,
                      ),
                      title: Text(
                        item['operation_type']?.toString() ??
                            item['entry_type']?.toString() ??
                            'معاملة',
                      ),
                      subtitle: Text(item['created_at']?.toString() ?? ''),
                      trailing: Text('${item['available_delta'] ?? 0}'),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 22),
            const _WithdrawalSection(),
          ],
        ),
      ),
    );
  }

  static String _walletLabel(String? type) => switch (type) {
    'coins' => 'عملات',
    'host_earnings' => 'أرباح المضيف',
    _ => type ?? 'محفظة',
  };
  static int _delta(dynamic value) =>
      value is int ? value : int.tryParse('$value') ?? 0;

  Future<void> _createOrder(
    BuildContext context,
    WidgetRef ref,
    Map<String, dynamic> package,
  ) async {
    try {
      final data = await ref
          .read(apiClientProvider)
          .post(
            '/payments/orders',
            data: {
              'coin_package_id': package['id'],
              'idempotency_key': _requestKey(),
            },
          );
      if (!context.mounted || data is! Map<String, dynamic>) return;
      final orderId = data['order_id']?.toString() ?? '';
      await showDialog<void>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('طلب الشحن'),
          content: Text(
            'حالة الطلب: ${data['status'] ?? 'غير معروفة'}\nرقم الطلب: $orderId\n\nأكد الخادم أن الطلب أُنشئ فقط. لم تتم أي دفعة أو زيادة للرصيد.',
          ),
          actions: [
            TextButton(
              onPressed: () async {
                try {
                  final current = await ref
                      .read(apiClientProvider)
                      .get('/payments/orders/$orderId');
                  if (context.mounted) Navigator.pop(context);
                  if (context.mounted) {
                    ScaffoldMessenger.of(context).showSnackBar(
                      SnackBar(
                        content: Text(
                          'حالة الطلب من الخادم: ${current is Map<String, dynamic> ? current['status'] : 'غير معروفة'}',
                        ),
                      ),
                    );
                  }
                  if (current is Map<String, dynamic> &&
                      current['status'] == 'fulfilled') {
                    ref.invalidate(walletProvider);
                  }
                } catch (error) {
                  if (context.mounted) {
                    ScaffoldMessenger.of(
                      context,
                    ).showSnackBar(SnackBar(content: Text(error.toString())));
                  }
                }
              },
              child: const Text('تحديث الحالة'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(context),
              child: const Text('إغلاق'),
            ),
          ],
        ),
      );
    } catch (error) {
      if (context.mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }
}

class _WithdrawalSection extends ConsumerWidget {
  const _WithdrawalSection();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final methods = ref.watch(withdrawalMethodsProvider);
    final requests = ref.watch(withdrawalsProvider);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text('سحب الأرباح', style: Theme.of(context).textTheme.titleLarge),
        const SizedBox(height: 6),
        const Text(
          'تُحجز العملات عند إنشاء الطلب، ويظل الصرف المالي بانتظار مراجعة الإدارة ومزود الدفع.',
          style: TextStyle(color: AppColors.muted),
        ),
        const SizedBox(height: 10),
        methods.when(
          loading: () => const LinearProgressIndicator(),
          error: (error, _) => ListTile(
            title: const Text('تعذر تحميل طرق السحب'),
            subtitle: Text(error.toString()),
            trailing: IconButton(
              onPressed: () => ref.invalidate(withdrawalMethodsProvider),
              icon: const Icon(Icons.refresh),
            ),
          ),
          data: (items) {
            final verified = items
                .where((item) => item['status'] == 'verified')
                .toList();
            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ...items.map(
                  (item) => ListTile(
                    dense: true,
                    leading: const Icon(
                      Icons.account_balance_wallet_outlined,
                      color: AppColors.violet,
                    ),
                    title: Text(
                      '${item['provider'] ?? item['method_type'] ?? 'طريقة سحب'} · ${item['account_holder_name'] ?? ''}',
                    ),
                    subtitle: Text('الحالة: ${item['status'] ?? 'غير معروفة'}'),
                  ),
                ),
                Wrap(
                  spacing: 8,
                  children: [
                    OutlinedButton.icon(
                      onPressed: () => _addMethod(context, ref),
                      icon: const Icon(Icons.add),
                      label: const Text('إضافة طريقة'),
                    ),
                    FilledButton.icon(
                      onPressed: verified.isEmpty
                          ? null
                          : () => _requestWithdrawal(
                              context,
                              ref,
                              verified.first,
                            ),
                      icon: const Icon(Icons.south_west_rounded),
                      label: const Text('طلب سحب'),
                    ),
                  ],
                ),
              ],
            );
          },
        ),
        const SizedBox(height: 8),
        requests.when(
          loading: () => const LinearProgressIndicator(),
          error: (error, _) => Text(
            'تعذر تحميل طلبات السحب: $error',
            style: const TextStyle(color: AppColors.muted),
          ),
          data: (items) => items.isEmpty
              ? const Text('لا توجد طلبات سحب.')
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'الطلبات السابقة',
                      style: TextStyle(fontWeight: FontWeight.w700),
                    ),
                    ...items.map(
                      (item) => ListTile(
                        dense: true,
                        title: Text(
                          '${item['coin_amount'] ?? 0} عملة · ${item['fiat_amount'] ?? '—'} ${item['currency_code'] ?? ''}',
                        ),
                        subtitle: Text('الحالة: ${item['status'] ?? '—'}'),
                        trailing: Text(
                          item['public_request_id']?.toString() ?? '',
                        ),
                      ),
                    ),
                  ],
                ),
        ),
      ],
    );
  }

  Future<void> _requestWithdrawal(
    BuildContext context,
    WidgetRef ref,
    Map<String, dynamic> method,
  ) async {
    final amount = TextEditingController();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('طلب سحب'),
        content: TextField(
          controller: amount,
          keyboardType: TextInputType.number,
          decoration: const InputDecoration(labelText: 'المبلغ بالعملات'),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('إلغاء'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('إرسال الطلب'),
          ),
        ],
      ),
    );
    final coins = int.tryParse(amount.text) ?? 0;
    amount.dispose();
    if (confirmed != true || coins < 1) return;
    try {
      final data = await ref
          .read(apiClientProvider)
          .post(
            '/withdrawals',
            data: {
              'withdrawal_method_id': method['id'],
              'coin_amount': coins,
              'idempotency_key': _requestKey(),
            },
          );
      ref.invalidate(walletProvider);
      ref.invalidate(transactionsProvider);
      ref.invalidate(withdrawalsProvider);
      if (context.mounted) {
        final quote = data is Map<String, dynamic>
            ? '${data['fiat_amount']} ${data['currency_code']}'
            : 'قيمة محسوبة بالخادم';
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              'أُرسل الطلب إلى الخادم؛ المبلغ المعروض $quote وبانتظار المراجعة.',
            ),
          ),
        );
      }
    } catch (error) {
      if (context.mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  Future<void> _addMethod(BuildContext context, WidgetRef ref) async {
    final provider = TextEditingController();
    final holder = TextEditingController();
    final account = TextEditingController();
    var type = 'bank';
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: const Text('إضافة طريقة سحب'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                DropdownButtonFormField<String>(
                  initialValue: type,
                  items: const [
                    DropdownMenuItem(value: 'bank', child: Text('حساب بنكي')),
                    DropdownMenuItem(
                      value: 'mobile_money',
                      child: Text('محفظة هاتف'),
                    ),
                    DropdownMenuItem(
                      value: 'e_wallet',
                      child: Text('محفظة إلكترونية'),
                    ),
                    DropdownMenuItem(value: 'paypal', child: Text('PayPal')),
                  ],
                  onChanged: (value) =>
                      setDialogState(() => type = value ?? 'bank'),
                ),
                TextField(
                  controller: provider,
                  decoration: const InputDecoration(
                    labelText: 'اسم البنك أو المزود',
                  ),
                ),
                TextField(
                  controller: holder,
                  decoration: const InputDecoration(
                    labelText: 'اسم صاحب الحساب',
                  ),
                ),
                TextField(
                  controller: account,
                  decoration: const InputDecoration(
                    labelText: 'رقم أو بريد الحساب',
                  ),
                ),
                const Padding(
                  padding: EdgeInsets.only(top: 8),
                  child: Text(
                    'ستُرسل التفاصيل إلى Laravel عبر اتصال API ولن تُحفظ محليًا.',
                    style: TextStyle(color: AppColors.muted, fontSize: 12),
                  ),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: const Text('إلغاء'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(context, true),
              child: const Text('حفظ'),
            ),
          ],
        ),
      ),
    );
    if (confirmed == true &&
        provider.text.trim().isNotEmpty &&
        holder.text.trim().isNotEmpty &&
        account.text.trim().isNotEmpty) {
      try {
        await ref
            .read(apiClientProvider)
            .post(
              '/withdrawal-methods',
              data: {
                'method_type': type,
                'provider': provider.text.trim(),
                'account_holder_name': holder.text.trim(),
                'account_details': {'account': account.text.trim()},
                'is_default': true,
              },
            );
        ref.invalidate(withdrawalMethodsProvider);
        if (context.mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(
              content: Text('أُرسلت الطريقة إلى الخادم وهي بانتظار التحقق.'),
            ),
          );
        }
      } catch (error) {
        if (context.mounted) {
          ScaffoldMessenger.of(context)
              .showSnackBar(SnackBar(content: Text(error.toString())));
        }
      }
    }
    provider.dispose();
    holder.dispose();
    account.dispose();
  }
}

class GiftsScreen extends ConsumerWidget {
  const GiftsScreen({super.key, this.receiverId, this.roomId});
  final int? receiverId;
  final int? roomId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final gifts = ref.watch(giftsProvider);
    final wallet = ref.watch(walletProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('الهدايا')),
      body: Column(
        children: [
          wallet.when(
            data: (items) => Padding(
              padding: const EdgeInsets.fromLTRB(18, 4, 18, 10),
              child: Align(
                alignment: Alignment.centerRight,
                child: Text(
                  'رصيد العملات: ${_coinBalance(items)}',
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
              ),
            ),
            loading: () => const LinearProgressIndicator(),
            error: (_, _) => const SizedBox.shrink(),
          ),
          if (receiverId == null)
            const Padding(
              padding: EdgeInsets.symmetric(horizontal: 18, vertical: 8),
              child: Text(
                'استعراض الكتالوج فقط. لإرسال هدية افتح غرفة مباشرة واختر المضيف.',
                style: TextStyle(color: AppColors.muted),
              ),
            ),
          Expanded(
            child: gifts.when(
              loading: () => const Center(child: CircularProgressIndicator()),
              error: (error, _) => AsyncErrorView(
                error: error,
                onRetry: () => ref.invalidate(giftsProvider),
              ),
              data: (items) => items.isEmpty
                  ? const EmptyContent(
                      title: 'لا توجد هدايا متاحة',
                      icon: Icons.card_giftcard_outlined,
                    )
                  : GridView.builder(
                      padding: const EdgeInsets.all(16),
                      gridDelegate:
                          const SliverGridDelegateWithFixedCrossAxisCount(
                            crossAxisCount: 2,
                            crossAxisSpacing: 12,
                            mainAxisSpacing: 12,
                            childAspectRatio: .9,
                          ),
                      itemCount: items.length,
                      itemBuilder: (context, index) => _GiftCard(
                        item: items[index],
                        canSend: receiverId != null,
                        onSend: () => _send(context, ref, items[index]),
                      ),
                    ),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _send(
    BuildContext context,
    WidgetRef ref,
    Map<String, dynamic> gift,
  ) async {
    final price = gift['price_coins']?.toString() ?? '?';
    final quantity = TextEditingController(text: '1');
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text('إرسال ${gift['name'] ?? 'هدية'}'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text('السعر المعروض من الخادم: $price عملة للواحدة.'),
            TextField(
              controller: quantity,
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(labelText: 'الكمية (1–100)'),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('إلغاء'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('تأكيد الإرسال'),
          ),
        ],
      ),
    );
    final count = int.tryParse(quantity.text) ?? 0;
    quantity.dispose();
    if (confirmed != true) return;
    if (count < 1 || count > 100) {
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('الكمية يجب أن تكون بين 1 و100.')),
        );
      }
      return;
    }
    try {
      final data = await ref
          .read(apiClientProvider)
          .post(
            '/gifts/send',
            data: {
              'gift_id': gift['id'],
              'receiver_user_id': receiverId,
              if (roomId != null) 'room_id': roomId,
              'quantity': count,
              'idempotency_key': _requestKey(),
            },
          );
      ref.invalidate(walletProvider);
      ref.invalidate(transactionsProvider);
      if (context.mounted) {
        final spent = data is Map<String, dynamic>
            ? data['total_coin_cost'] ?? '—'
            : '—';
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              'أكد الخادم إرسال الهدية. إجمالي الخصم: $spent عملة.',
            ),
          ),
        );
      }
    } catch (error) {
      if (context.mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }
}

class _GiftCard extends StatelessWidget {
  const _GiftCard({
    required this.item,
    required this.canSend,
    required this.onSend,
  });
  final Map<String, dynamic> item;
  final bool canSend;
  final VoidCallback onSend;
  @override
  Widget build(BuildContext context) {
    final url = item['icon_url']?.toString();
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          children: [
            Expanded(
              child: url == null || url.isEmpty
                  ? const Icon(
                      Icons.card_giftcard_rounded,
                      size: 52,
                      color: AppColors.pink,
                    )
                  : Image.network(
                      url,
                      errorBuilder: (_, _, _) => const Icon(
                        Icons.card_giftcard_rounded,
                        size: 52,
                        color: AppColors.pink,
                      ),
                    ),
            ),
            Text(
              item['name']?.toString() ?? item['code']?.toString() ?? 'هدية',
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(fontWeight: FontWeight.w700),
            ),
            Text(
              '${item['price_coins'] ?? '—'} عملة',
              style: const TextStyle(color: AppColors.muted, fontSize: 12),
            ),
            if (canSend)
              TextButton(onPressed: onSend, child: const Text('إرسال')),
          ],
        ),
      ),
    );
  }
}

class SettingsScreen extends ConsumerWidget {
  const SettingsScreen({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) => Scaffold(
    appBar: AppBar(title: const Text('الإعدادات')),
    body: ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          child: Column(
            children: [
              const ListTile(
                leading: Icon(Icons.language),
                title: Text('اللغة'),
                subtitle: Text('العربية — تفضيل محلي للواجهة'),
              ),
              const Divider(height: 1),
              const ListTile(
                leading: Icon(Icons.notifications_outlined),
                title: Text('الإشعارات'),
                subtitle: Text('إعداد التفضيلات غير متاح في API الحالي'),
              ),
              const Divider(height: 1),
              const ListTile(
                leading: Icon(Icons.privacy_tip_outlined),
                title: Text('الخصوصية'),
                subtitle: Text('خيارات الخصوصية غير متاحة في API الحالي'),
              ),
              const Divider(height: 1),
              ListTile(
                leading: const Icon(Icons.notifications_active_outlined),
                title: const Text('مركز الإشعارات'),
                trailing: const Icon(Icons.chevron_left),
                onTap: () => context.push('/notifications'),
              ),
            ],
          ),
        ),
        const SizedBox(height: 14),
        Card(
          child: ListTile(
            leading: const Icon(Icons.logout_rounded, color: AppColors.pink),
            title: const Text('تسجيل الخروج'),
            onTap: () async {
              await ref.read(authControllerProvider.notifier).logout();
            },
          ),
        ),
      ],
    ),
  );
}

String _requestKey() {
  final random = Random.secure();
  return List.generate(32, (_) => random.nextInt(16).toRadixString(16)).join();
}

final _hostStatusProvider = FutureProvider.autoDispose<Map<String, dynamic>>((
  ref,
) async {
  final data = await ref.watch(apiClientProvider).get('/hosts/status');
  if (data is! Map<String, dynamic>) {
    throw const FormatException('استجابة حالة المضيف غير مفهومة.');
  }
  return data;
});

class HostCenterScreen extends ConsumerStatefulWidget {
  const HostCenterScreen({super.key});
  @override
  ConsumerState<HostCenterScreen> createState() => _HostCenterScreenState();
}

class _HostCenterScreenState extends ConsumerState<HostCenterScreen> {
  final _roomTitle = TextEditingController();
  final _opponentRoom = TextEditingController();
  int? _roomId;
  bool _roomStarted = false;
  String? _streamToken;
  int? _battleId;
  String? _streamMode;
  String? _battleStatus;
  Map<String, dynamic>? _battleResult;
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _roomTitle.dispose();
    _opponentRoom.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final status = ref.watch(_hostStatusProvider);
    return Scaffold(
      appBar: AppBar(
        centerTitle: true,
        title: Text(
          status.when(
            data: (data) {
              final host = data['host_profile'] is Map<String, dynamic>
                  ? data['host_profile'] as Map<String, dynamic>
                  : null;
              return host?['host_status'] == 'active'
                  ? 'مركز البث المباشر'
                  : 'المصادقة';
            },
            loading: () => 'جاري التحميل',
            error: (_, _) => 'مركز البث المباشر',
          ),
        ),
      ),
      body: status.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (error, _) => AsyncErrorView(
          error: error,
          onRetry: () => ref.invalidate(_hostStatusProvider),
        ),
        data: (data) {
          final host = data['host_profile'] is Map<String, dynamic>
              ? data['host_profile'] as Map<String, dynamic>
              : null;
          final application = data['application'] is Map<String, dynamic>
              ? data['application'] as Map<String, dynamic>
              : null;
          if (host?['host_status'] != 'active') {
            return _HostApplicationPanel(
              application: application,
              onSubmit: (payload, selfie) => _apply(context, payload, selfie),
              busy: _busy,
              error: _error,
            );
          }
          final requirements =
              data['broadcast_requirements'] is Map<String, dynamic>
              ? data['broadcast_requirements'] as Map<String, dynamic>
              : const <String, dynamic>{};
          if (requirements['can_start_live'] != true) {
            return ListView(
              padding: const EdgeInsets.all(20),
              children: [
                Card(
                  color: const Color(0xFFECEAFF),
                  child: Padding(
                    padding: const EdgeInsets.all(18),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(
                          'أكمل شروط البث المباشر',
                          style: Theme.of(context).textTheme.titleLarge,
                        ),
                        const SizedBox(height: 8),
                        const Text(
                          'تحقق من الهوية، وارفع صورة الغلاف، واستوفِ مستوى الحساب المطلوب قبل إنشاء غرفة البث.',
                          style: TextStyle(
                            color: AppColors.muted,
                            height: 1.45,
                          ),
                        ),
                        const SizedBox(height: 14),
                        FilledButton(
                          onPressed: () => context.push('/broadcast-request'),
                          child: const Text('عرض شروط البث'),
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            );
          }
          return ListView(
            padding: const EdgeInsets.all(20),
            children: [
              Card(
                color: const Color(0xFFECEAFF),
                child: Padding(
                  padding: const EdgeInsets.all(18),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('حالة المضيف: ${host?['host_status']}'),
                      const SizedBox(height: 6),
                      const Text(
                        'أنشئ الغرفة وشغّلها عبر API. تشغيل وضع Mock يسجل الغرفة في الخادم فقط ولا يرسل صوتًا أو فيديو.',
                        style: TextStyle(color: AppColors.muted, height: 1.45),
                      ),
                      const SizedBox(height: 14),
                      TextField(
                        controller: _roomTitle,
                        maxLength: 120,
                        decoration: const InputDecoration(
                          labelText: 'عنوان الغرفة',
                        ),
                      ),
                      if (_roomId == null)
                        FilledButton(
                          onPressed: _busy ? null : () => _startRoom(context),
                          child: _busy
                              ? const CircularProgressIndicator()
                              : const Text('إنشاء وبدء الغرفة'),
                        )
                      else if (!_roomStarted)
                        OutlinedButton(
                          onPressed: _busy
                              ? null
                              : () => _startExistingRoom(context),
                          child: const Text('إعادة محاولة بدء الغرفة'),
                        )
                      else ...[
                        Text(
                          'رقم الغرفة: $_roomId · وضع الموفر: ${_streamMode ?? 'غير معروف'}',
                        ),
                        const SizedBox(height: 8),
                        OutlinedButton(
                          onPressed: _busy ? null : () => _endRoom(context),
                          child: const Text('إنهاء الغرفة'),
                        ),
                        if (_streamMode == 'livekit')
                          LiveMediaSessionPanel(
                            key: ValueKey(_streamToken),
                            token: _streamToken,
                            canPublish: true,
                            video: true,
                          ),
                      ],
                      if (_error != null)
                        Padding(
                          padding: const EdgeInsets.only(top: 10),
                          child: Text(
                            _error!,
                            style: const TextStyle(color: Colors.red),
                          ),
                        ),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 16),
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(18),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Text(
                        'مواجهة PK',
                        style: Theme.of(context).textTheme.titleLarge,
                      ),
                      const SizedBox(height: 6),
                      const Text(
                        'إرسال الدعوة متاح عبر API. الخادم لا يوفّر قائمة الدعوات الواردة أو الرفض أو أحداث النقاط اللحظية.',
                        style: TextStyle(color: AppColors.muted),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: _opponentRoom,
                        keyboardType: TextInputType.number,
                        decoration: const InputDecoration(
                          labelText: 'رقم غرفة المضيف الآخر المباشرة',
                        ),
                      ),
                      const SizedBox(height: 8),
                      FilledButton.tonal(
                        onPressed: _busy || _roomId == null
                            ? null
                            : () => _invitePk(context),
                        child: const Text('إرسال دعوة'),
                      ),
                      if (_battleId != null) ...[
                        Text('دعوة PK رقم $_battleId · ${_battleStatus ?? ''}'),
                        if (_battleStatus == 'pending')
                          OutlinedButton(
                            onPressed: _busy ? null : () => _startPk(context),
                            child: const Text(
                              'طلب بدء النزال بعد موافقة الطرف الآخر',
                            ),
                          ),
                        if (_battleStatus == 'active')
                          OutlinedButton(
                            onPressed: _busy ? null : () => _endPk(context),
                            child: const Text(
                              'إنهاء النزال واستلام نتيجة الخادم',
                            ),
                          ),
                      ],
                      if (_battleResult != null)
                        Text(
                          'النتيجة المعتمدة: الفائز ${_battleResult!['winner_user_id'] ?? 'تعادل'} · ${_battleResult!['scores']}',
                        ),
                    ],
                  ),
                ),
              ),
            ],
          );
        },
      ),
    );
  }

  Future<void> _startRoom(BuildContext context) async {
    final title = _roomTitle.text.trim();
    if (title.isEmpty) {
      setState(() => _error = 'أدخل عنوان الغرفة.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final created = await ref
          .read(apiClientProvider)
          .post('/live/rooms', data: {'title': title, 'visibility': 'public'});
      if (created is! Map<String, dynamic>) {
        throw const FormatException('استجابة إنشاء الغرفة غير مفهومة.');
      }
      final id = created['id'];
      if (id == null) {
        throw const FormatException('لم يُرجع الخادم رقم الغرفة.');
      }
      final parsedId = int.tryParse('$id');
      if (parsedId == null) {
        throw const FormatException('رقم الغرفة الذي أعاده الخادم غير صالح.');
      }
      if (mounted) setState(() => _roomId = parsedId);
      final started = await ref
          .read(apiClientProvider)
          .post('/live/rooms/$id/start');
      if (started is! Map<String, dynamic>) {
        throw const FormatException('استجابة بدء البث غير مفهومة.');
      }
      if (!mounted) return;
      setState(() {
        _roomStarted = true;
        _streamMode = started['provider_mode']?.toString();
        _streamToken = started['stream_token']?.toString();
      });
      ref.invalidate(liveRoomsProvider(null));
      ref.invalidate(liveDiscoveryProvider);
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              _streamMode == 'mock'
                  ? 'أنشأ الخادم الغرفة، لكن وضع Mock لا يرسل وسائط.'
                  : 'بدأ الخادم الغرفة. حالة الوسائط ستظهر داخل بطاقة LiveKit.',
            ),
          ),
        );
      }
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _startExistingRoom(BuildContext context) async {
    final id = _roomId;
    if (id == null) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final started = await ref
          .read(apiClientProvider)
          .post('/live/rooms/$id/start');
      if (started is! Map<String, dynamic>) {
        throw const FormatException('استجابة بدء البث غير مفهومة.');
      }
      if (mounted) {
        setState(() {
          _roomStarted = true;
          _streamMode = started['provider_mode']?.toString();
          _streamToken = started['stream_token']?.toString();
        });
      }
      ref.invalidate(liveRoomsProvider(null));
      ref.invalidate(liveDiscoveryProvider);
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _endRoom(BuildContext context) async {
    final id = _roomId;
    if (id == null) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref.read(apiClientProvider).post('/live/rooms/$id/end');
      if (mounted) {
        setState(() {
          _roomId = null;
          _roomStarted = false;
          _streamMode = null;
          _streamToken = null;
        });
      }
      ref.invalidate(liveRoomsProvider(null));
      ref.invalidate(liveDiscoveryProvider);
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _invitePk(BuildContext context) async {
    final opponent = int.tryParse(_opponentRoom.text.trim());
    if (_roomId == null || opponent == null) {
      setState(() => _error = 'أدخل رقم غرفة صحيحًا.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final data = await ref
          .read(apiClientProvider)
          .post(
            '/pk/invitations',
            data: {'room_id': _roomId, 'opponent_room_id': opponent},
          );
      if (data is Map<String, dynamic> && mounted) {
        setState(() {
          _battleId = int.tryParse('${data['battle_id']}');
          _battleStatus = data['status']?.toString();
        });
      }
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _startPk(BuildContext context) async {
    final id = _battleId;
    if (id == null) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final data = await ref
          .read(apiClientProvider)
          .post('/pk/battles/$id/start');
      if (mounted && data is Map<String, dynamic>) {
        setState(() => _battleStatus = data['status']?.toString());
      }
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _endPk(BuildContext context) async {
    final id = _battleId;
    if (id == null) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final data = await ref
          .read(apiClientProvider)
          .post('/pk/battles/$id/end');
      if (mounted && data is Map<String, dynamic>) {
        setState(() {
          _battleStatus = data['status']?.toString();
          _battleResult = data;
        });
      }
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _apply(
    BuildContext context,
    Map<String, dynamic> payload,
    XFile selfie,
  ) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref
          .read(apiClientProvider)
          .post(
            '/hosts/applications',
            data: FormData.fromMap({
              ...payload,
              'face_consent': '1',
              'selfie': await MultipartFile.fromFile(
                selfie.path,
                filename: selfie.name,
              ),
            }),
            options: Options(
              sendTimeout: const Duration(seconds: 60),
              receiveTimeout: const Duration(seconds: 30),
            ),
          );
      ref.invalidate(_hostStatusProvider);
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }
}

class _HostApplicationPanel extends StatefulWidget {
  const _HostApplicationPanel({
    required this.application,
    required this.onSubmit,
    required this.busy,
    this.error,
  });
  final Map<String, dynamic>? application;
  final Future<void> Function(Map<String, dynamic>, XFile selfie) onSubmit;
  final bool busy;
  final String? error;
  @override
  State<_HostApplicationPanel> createState() => _HostApplicationPanelState();
}

class _HostApplicationPanelState extends State<_HostApplicationPanel> {
  final _formKey = GlobalKey<FormState>();
  final _legalName = TextEditingController();
  final _country = TextEditingController();
  XFile? _selfie;
  int _experience = 0;
  bool _consent = false;
  int _step = 0;
  @override
  void dispose() {
    _legalName.dispose();
    _country.dispose();
    super.dispose();
  }

  bool get _isPending =>
      widget.application?['status'] == 'submitted' ||
      widget.application?['status'] == 'under_review';

  Future<void> _openCamera() async {
    try {
      final selfie = await Navigator.of(context).push<XFile>(
        MaterialPageRoute<XFile>(builder: (_) => const _FaceCameraScreen()),
      );
      if (selfie != null && mounted) {
        setState(() {
          _selfie = selfie;
          _step = 1;
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() {
          _step = 0;
        });
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('تعذر فتح الكاميرا. حاول مرة أخرى.')),
        );
      }
    }
  }

  Future<void> _retakeSelfie() async {
    setState(() => _selfie = null);
    await _openCamera();
  }

  Future<void> _submit() async {
    final selfie = _selfie;
    if (selfie == null || !_formKey.currentState!.validate()) return;
    await widget.onSubmit({
      'legal_name': _legalName.text.trim(),
      'country_code': _country.text.trim().toUpperCase(),
      'experience_level': _experience.toString(),
    }, selfie);
  }

  @override
  Widget build(BuildContext context) {
    if (_isPending) return _pendingApplication();

    return AnimatedSwitcher(
      duration: const Duration(milliseconds: 220),
      child: _step == 0 ? _instructions() : _applicationDetails(),
    );
  }

  Widget _pendingApplication() => Center(
    child: Padding(
      padding: const EdgeInsets.all(28),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(
            Icons.hourglass_top_rounded,
            size: 54,
            color: Color(0xFF6667E8),
          ),
          const SizedBox(height: 18),
          const Text(
            'طلبك قيد المراجعة',
            style: TextStyle(fontSize: 24, fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: 10),
          Text(
            widget.application?['review_note']?.toString() ?? 'وصلت صورة التحقق وبياناتك للإدارة. سنعرض لك النتيجة هنا بعد المراجعة.',
            textAlign: TextAlign.center,
            style: const TextStyle(color: AppColors.muted, height: 1.6),
          ),
        ],
      ),
    ),
  );

  Widget _instructions() => ListView(
    key: const ValueKey('face-instructions'),
    padding: const EdgeInsets.fromLTRB(24, 18, 24, 28),
    children: [
      if (widget.application?['status'] == 'rejected')
        Container(
          margin: const EdgeInsets.only(bottom: 18),
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: const Color(0xFFFFF1F2),
            borderRadius: BorderRadius.circular(14),
          ),
          child: Text(
            'لم تتم الموافقة على طلبك السابق. ${widget.application?['review_note'] ?? 'يمكنك إعادة تقديم الطلب.'}',
            textAlign: TextAlign.right,
            style: const TextStyle(color: Color(0xFFB4435B), height: 1.5),
          ),
        ),
      const SizedBox(height: 36),
      const Text(
        'سيبدأ التحقق من الشخص الحقيقي قريبًا',
        textAlign: TextAlign.center,
        style: TextStyle(
          fontSize: 25,
          fontWeight: FontWeight.w700,
          height: 1.35,
        ),
      ),
      const SizedBox(height: 16),
      const Text(
        'تأكد أنك صاحب الحساب. ستراجع الإدارة الصورة والبيانات يدويًا.',
        textAlign: TextAlign.center,
        style: TextStyle(fontSize: 17, color: Color(0xFF888A92), height: 1.5),
      ),
      const SizedBox(height: 44),
      Center(
        child: Container(
          width: 238,
          height: 238,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            color: const Color(0xFFEAF1FF),
            border: Border.all(color: const Color(0xFFD9E7FF), width: 8),
          ),
          child: const Icon(
            Icons.face_retouching_natural_rounded,
            size: 138,
            color: Color(0xFF8FAEEA),
          ),
        ),
      ),
      const SizedBox(height: 44),
      const Row(
        children: [
          Expanded(
            child: _FaceTip(
              icon: Icons.no_photography_outlined,
              label: 'تجنب الغطاء',
            ),
          ),
          Expanded(
            child: _FaceTip(
              icon: Icons.wb_sunny_outlined,
              label: 'إضاءة كافية',
            ),
          ),
          Expanded(
            child: _FaceTip(
              icon: Icons.visibility_outlined,
              label: 'أظهر وجهك كاملًا',
            ),
          ),
        ],
      ),
      const SizedBox(height: 26),
      Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: const Color(0xFFF6F7FB),
          borderRadius: BorderRadius.circular(14),
        ),
        child: const Text(
          'تُرسل الصورة وبيانات الطلب إلى إدارة المنصة للمراجعة اليدوية فقط. لا يوجد تعرّف آلي على الوجه، وتُحذف الصورة بعد اتخاذ القرار.',
          textAlign: TextAlign.right,
          style: TextStyle(
            fontSize: 13,
            color: Color(0xFF777985),
            height: 1.55,
          ),
        ),
      ),
      CheckboxListTile.adaptive(
        contentPadding: EdgeInsets.zero,
        controlAffinity: ListTileControlAffinity.leading,
        value: _consent,
        onChanged: (value) => setState(() => _consent = value ?? false),
        title: const Text(
          'أوافق على إرسال صورتي وبياناتي للإدارة لمراجعة طلب المضيف.',
        ),
        activeColor: const Color(0xFF5B58EA),
        dense: true,
      ),
      if (widget.error != null) ...[
        const SizedBox(height: 6),
        Text(
          widget.error!,
          textAlign: TextAlign.center,
          style: const TextStyle(color: Colors.red),
        ),
      ],
      const SizedBox(height: 8),
      SizedBox(
        height: 64,
        child: FilledButton(
          onPressed: _consent && !widget.busy ? _openCamera : null,
          style: FilledButton.styleFrom(
            backgroundColor: const Color(0xFF5957ED),
            shape: const StadiumBorder(),
          ),
          child: const Text(
            'ابدأ في الشهادة',
            style: TextStyle(fontSize: 21, fontWeight: FontWeight.w700),
          ),
        ),
      ),
    ],
  );

  Widget _applicationDetails() => Form(
    key: _formKey,
    child: ListView(
      key: const ValueKey('face-application-details'),
      padding: const EdgeInsets.fromLTRB(22, 18, 22, 28),
      children: [
        if (_selfie != null)
          Center(
            child: SizedBox(
              width: 210,
              height: 242,
              child: ClipPath(
                clipper: const _FaceHexagonClipper(),
                child: Image.file(File(_selfie!.path), fit: BoxFit.cover),
              ),
            ),
          ),
        const SizedBox(height: 12),
        Center(
          child: TextButton.icon(
            onPressed: widget.busy ? null : _retakeSelfie,
            icon: const Icon(Icons.refresh_rounded),
            label: const Text('إعادة التصوير'),
          ),
        ),
        const SizedBox(height: 14),
        const Text(
          'بيانات طلب اعتماد المضيف',
          textAlign: TextAlign.right,
          style: TextStyle(fontSize: 22, fontWeight: FontWeight.w700),
        ),
        const SizedBox(height: 16),
        TextFormField(
          controller: _legalName,
          textInputAction: TextInputAction.next,
          decoration: const InputDecoration(labelText: 'الاسم القانوني'),
          validator: (value) => value == null || value.trim().isEmpty
              ? 'اكتب الاسم القانوني.'
              : null,
        ),
        const SizedBox(height: 12),
        TextFormField(
          controller: _country,
          maxLength: 2,
          textCapitalization: TextCapitalization.characters,
          textInputAction: TextInputAction.done,
          decoration: const InputDecoration(
            labelText: 'رمز الدولة (حرفان، مثل EG)',
          ),
          validator: (value) =>
              value == null || !RegExp(r'^[A-Za-z]{2}$').hasMatch(value.trim())
              ? 'اكتب رمز الدولة بحرفين.'
              : null,
        ),
        const SizedBox(height: 8),
        DropdownButtonFormField<int>(
          initialValue: _experience,
          decoration: const InputDecoration(labelText: 'مستوى الخبرة'),
          items: List.generate(
            6,
            (index) => DropdownMenuItem(value: index, child: Text('$index')),
          ),
          onChanged: widget.busy
              ? null
              : (value) => setState(() => _experience = value ?? 0),
        ),
        if (widget.error != null) ...[
          const SizedBox(height: 12),
          Text(
            widget.error!,
            textAlign: TextAlign.center,
            style: const TextStyle(color: Colors.red),
          ),
        ],
        const SizedBox(height: 18),
        SizedBox(
          height: 60,
          child: FilledButton(
            onPressed: widget.busy ? null : _submit,
            style: FilledButton.styleFrom(
              backgroundColor: const Color(0xFF5957ED),
              shape: const StadiumBorder(),
            ),
            child: widget.busy
                ? const SizedBox(
                    width: 24,
                    height: 24,
                    child: CircularProgressIndicator(
                      strokeWidth: 2.5,
                      color: Colors.white,
                    ),
                  )
                : const Text(
                    'إرسال الطلب للمراجعة',
                    style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700),
                  ),
          ),
        ),
      ],
    ),
  );
}

class _FaceTip extends StatelessWidget {
  const _FaceTip({required this.icon, required this.label});

  final IconData icon;
  final String label;

  @override
  Widget build(BuildContext context) => Column(
    children: [
      Icon(icon, size: 34, color: const Color(0xFF8792AF)),
      const SizedBox(height: 10),
      Text(
        label,
        textAlign: TextAlign.center,
        style: const TextStyle(fontSize: 13, height: 1.35),
      ),
    ],
  );
}

class _FaceCameraScreen extends StatefulWidget {
  const _FaceCameraScreen();

  @override
  State<_FaceCameraScreen> createState() => _FaceCameraScreenState();
}

class _FaceCameraScreenState extends State<_FaceCameraScreen>
    with WidgetsBindingObserver {
  CameraController? _controller;
  bool _initializing = false;
  bool _capturing = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _initializeCamera();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    final controller = _controller;
    _controller = null;
    if (controller != null) unawaited(controller.dispose());
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.inactive ||
        state == AppLifecycleState.paused) {
      final controller = _controller;
      _controller = null;
      if (controller != null) unawaited(controller.dispose());
      return;
    }
    if (state == AppLifecycleState.resumed &&
        _controller == null &&
        !_initializing &&
        _error == null) {
      unawaited(_initializeCamera());
    }
  }

  Future<void> _initializeCamera() async {
    if (_initializing || _controller != null) return;
    setState(() {
      _initializing = true;
      _error = null;
    });
    try {
      final permission = await Permission.camera.request();
      if (!permission.isGranted) {
        setState(() {
          _error = 'اسمح للتطبيق باستخدام الكاميرا لإكمال التحقق.';
          _initializing = false;
        });
        return;
      }

      final cameras = await availableCameras();
      if (cameras.isEmpty) {
        throw CameraException('no_camera', 'No camera found');
      }
      var frontCamera = cameras.first;
      for (final camera in cameras) {
        if (camera.lensDirection == CameraLensDirection.front) {
          frontCamera = camera;
          break;
        }
      }
      final controller = CameraController(
        frontCamera,
        ResolutionPreset.high,
        enableAudio: false,
      );
      await controller.initialize();
      if (!mounted) {
        await controller.dispose();
        return;
      }
      setState(() {
        _controller = controller;
        _initializing = false;
      });
    } catch (_) {
      if (mounted) {
        setState(() {
          _error = 'تعذر تشغيل الكاميرا. تحقق من الإذن ثم حاول مرة أخرى.';
          _initializing = false;
        });
      }
    }
  }

  Future<void> _capture() async {
    final controller = _controller;
    if (controller == null || _capturing) return;
    setState(() => _capturing = true);
    try {
      final photo = await controller.takePicture();
      if (mounted) Navigator.of(context).pop(photo);
    } catch (_) {
      if (mounted) {
        setState(() {
          _capturing = false;
          _error = 'لم نتمكن من التقاط الصورة. أعد المحاولة.';
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: Colors.white,
    body: SafeArea(
      child: Column(
        children: [
          Align(
            alignment: AlignmentDirectional.centerEnd,
            child: IconButton(
              tooltip: 'إغلاق الكاميرا',
              onPressed: () => Navigator.of(context).maybePop(),
              icon: const Icon(
                Icons.close_rounded,
                size: 32,
                color: Color(0xFF45464B),
              ),
            ),
          ),
          Expanded(
            child: Center(
              child: _initializing
                  ? const CircularProgressIndicator(color: Color(0xFF5D63E8))
                  : _error != null
                  ? Padding(
                      padding: const EdgeInsets.all(28),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const Icon(
                            Icons.no_photography_outlined,
                            size: 54,
                            color: Color(0xFF8C91A2),
                          ),
                          const SizedBox(height: 16),
                          Text(
                            _error!,
                            textAlign: TextAlign.center,
                            style: const TextStyle(height: 1.5),
                          ),
                          const SizedBox(height: 14),
                          FilledButton(
                            onPressed: _initializeCamera,
                            child: const Text('إعادة المحاولة'),
                          ),
                          TextButton(
                            onPressed: openAppSettings,
                            child: const Text('إعدادات إذن الكاميرا'),
                          ),
                        ],
                      ),
                    )
                  : _cameraFrame(),
            ),
          ),
          if (_error == null && !_initializing) ...[
            const Text(
              'ضع وجهك داخل الإطار',
              style: TextStyle(fontSize: 21, fontWeight: FontWeight.w500),
            ),
            const SizedBox(height: 8),
            const Text(
              'انظر إلى الكاميرا وثبّت الهاتف للحظة',
              style: TextStyle(color: Color(0xFF81838B)),
            ),
            const SizedBox(height: 22),
            GestureDetector(
              onTap: _capturing ? null : _capture,
              child: Container(
                width: 74,
                height: 74,
                margin: const EdgeInsets.only(bottom: 24),
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: const Color(0xFF5B58EA),
                  border: Border.all(color: const Color(0xFFE7E7FB), width: 7),
                ),
                child: _capturing
                    ? const Padding(
                        padding: EdgeInsets.all(18),
                        child: CircularProgressIndicator(
                          strokeWidth: 2.5,
                          color: Colors.white,
                        ),
                      )
                    : const Icon(
                        Icons.camera_alt_rounded,
                        color: Colors.white,
                        size: 29,
                      ),
              ),
            ),
          ],
        ],
      ),
    ),
  );

  Widget _cameraFrame() {
    final controller = _controller!;
    final previewSize = controller.value.previewSize;
    return LayoutBuilder(
      builder: (context, constraints) {
        final width = min(constraints.maxWidth - 44, 380.0).toDouble();
        final height = min(constraints.maxHeight - 20, width * 1.12).toDouble();
        return SizedBox(
          width: width,
          height: height,
          child: ClipPath(
            clipper: const _FaceHexagonClipper(),
            child: Stack(
              fit: StackFit.expand,
              children: [
                if (previewSize == null)
                  CameraPreview(controller)
                else
                  FittedBox(
                    fit: BoxFit.cover,
                    child: SizedBox(
                      width: previewSize.height,
                      height: previewSize.width,
                      child: CameraPreview(controller),
                    ),
                  ),
                const IgnorePointer(
                  child: CustomPaint(painter: _FaceGuidePainter()),
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}

class _FaceHexagonClipper extends CustomClipper<Path> {
  const _FaceHexagonClipper();

  @override
  Path getClip(Size size) => _hexagonPath(size);

  @override
  bool shouldReclip(covariant CustomClipper<Path> oldClipper) => false;
}

class _FaceGuidePainter extends CustomPainter {
  const _FaceGuidePainter();

  @override
  void paint(Canvas canvas, Size size) {
    final border = Paint()
      ..color = Colors.white
      ..style = PaintingStyle.stroke
      ..strokeWidth = 3;
    canvas.drawPath(_hexagonPath(size), border);

    final faceGuide = Paint()
      ..color = Colors.white.withValues(alpha: 0.94)
      ..style = PaintingStyle.stroke
      ..strokeWidth = 2.5;
    canvas.drawOval(
      Rect.fromCenter(
        center: Offset(size.width / 2, size.height * 0.48),
        width: size.width * 0.5,
        height: size.height * 0.62,
      ),
      faceGuide,
    );

    final centerLine = Paint()
      ..color = Colors.white.withValues(alpha: 0.8)
      ..strokeWidth = 2;
    final centerX = size.width / 2;
    final startY = size.height * 0.43;
    final endY = size.height * 0.58;
    for (var y = startY; y < endY; y += 10) {
      canvas.drawLine(
        Offset(centerX, y),
        Offset(centerX, min(y + 5, endY)),
        centerLine,
      );
    }
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

Path _hexagonPath(Size size) => Path()
  ..moveTo(size.width * 0.5, size.height * 0.025)
  ..lineTo(size.width * 0.97, size.height * 0.23)
  ..lineTo(size.width * 0.97, size.height * 0.75)
  ..lineTo(size.width * 0.5, size.height * 0.975)
  ..lineTo(size.width * 0.03, size.height * 0.75)
  ..lineTo(size.width * 0.03, size.height * 0.23)
  ..close();

class RankingsScreen extends ConsumerStatefulWidget {
  const RankingsScreen({super.key, this.initialType = 'host_gifts'});

  final String initialType;

  @override
  ConsumerState<RankingsScreen> createState() => _RankingsScreenState();
}

class _RankingsScreenState extends ConsumerState<RankingsScreen> {
  late String _type;
  Future<Map<String, dynamic>>? _request;

  @override
  void initState() {
    super.initState();
    _type = widget.initialType;
    _load();
  }

  void _load() {
    _request = _fetch();
  }

  Future<Map<String, dynamic>> _fetch() async {
    final data = await ref
        .read(apiClientProvider)
        .get('/rankings', query: {'type': _type, 'region': 'global'});
    if (data is! Map<String, dynamic>) {
      throw const FormatException('بيانات التصنيف غير مفهومة.');
    }
    return data;
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('التصنيفات')),
    body: Column(
      children: [
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 12),
          child: Row(
            children: [
              _tab('host_gifts', 'المضيفون'),
              _tab('weekly_gifts', 'أسبوعي'),
              _tab('monthly_gifts', 'شهري'),
              _tab('user_level', 'المستوى'),
              _tab('pk_wins', 'PK'),
            ],
          ),
        ),
        Expanded(
          child: FutureBuilder<Map<String, dynamic>>(
            key: ValueKey(_type),
            future: _request,
            builder: (context, snapshot) {
              if (snapshot.connectionState == ConnectionState.waiting) {
                return const Center(child: CircularProgressIndicator());
              }
              if (snapshot.hasError) {
                return AsyncErrorView(
                  error: snapshot.error!,
                  onRetry: () => setState(_load),
                );
              }
              final entries = snapshot.data?['entries'];
              if (entries is! List || entries.isEmpty) {
                return const EmptyContent(
                  title: 'لا يوجد تصنيف منشور حاليًا',
                  subtitle: 'الخادم لم يُرجع لقطة تصنيف نشطة لهذا النوع.',
                  icon: Icons.leaderboard_outlined,
                );
              }
              return ListView.separated(
                itemCount: entries.length,
                separatorBuilder: (_, _) => const Divider(height: 1),
                itemBuilder: (context, index) {
                  final item = entries[index] is Map<String, dynamic>
                      ? entries[index] as Map<String, dynamic>
                      : const <String, dynamic>{};
                  final name =
                      item['display_name']?.toString() ??
                      item['username']?.toString() ??
                      '';
                  return ListTile(
                    leading: CircleAvatar(
                      backgroundColor: index < 3
                          ? const Color(0xFFFFF0C4)
                          : AppColors.violetPale,
                      child: Text('${item['rank_position'] ?? index + 1}'),
                    ),
                    title: Text(name),
                    subtitle: Text('ID ${item['user_id'] ?? ''}'),
                    trailing: Text('${item['score'] ?? 0}'),
                  );
                },
              );
            },
          ),
        ),
      ],
    ),
  );
  Widget _tab(String type, String label) => Padding(
    padding: const EdgeInsets.only(left: 6, top: 10, bottom: 10),
    child: ChoiceChip(
      label: Text(label),
      selected: _type == type,
      onSelected: (_) => setState(() {
        _type = type;
        _load();
      }),
      showCheckmark: false,
    ),
  );
}
