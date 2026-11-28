import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_content.dart';
import '../../auth/data/auth_providers.dart';
import '../home_providers.dart';

class ProfileScreen extends ConsumerWidget {
  const ProfileScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(authControllerProvider).asData?.value;
    final wallets = ref.watch(walletProvider);
    final user = session?.user;
    return SafeArea(
      child: RefreshIndicator(
        onRefresh: () async {
          await ref.read(authControllerProvider.notifier).refreshProfile();
          ref.invalidate(walletProvider);
        },
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 24),
          children: [
            Row(
              children: [
                IconButton(
                  onPressed: () => context.push('/settings'),
                  icon: const Icon(Icons.settings_outlined),
                ),
                const Spacer(),
                Text('أنا', style: Theme.of(context).textTheme.headlineSmall),
              ],
            ),
            const SizedBox(height: 10),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(18),
                child: Column(
                  children: [
                    Row(
                      children: [
                        NetworkAvatar(
                          url: user?.avatarUrl,
                          name: user?.label ?? '',
                          radius: 38,
                        ),
                        const SizedBox(width: 14),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                user?.label ?? 'حسابك',
                                style: Theme.of(context).textTheme.titleLarge,
                              ),
                              Text(
                                '@${user?.username ?? ''}',
                                style: const TextStyle(color: AppColors.muted),
                              ),
                              Text(
                                'ID ${user?.id ?? ''}',
                                style: const TextStyle(
                                  color: AppColors.muted,
                                  fontSize: 12,
                                ),
                              ),
                            ],
                          ),
                        ),
                        IconButton(
                          onPressed: () => _editProfile(context, ref),
                          icon: const Icon(
                            Icons.edit_outlined,
                            color: AppColors.violet,
                          ),
                        ),
                      ],
                    ),
                    if ((user?.bio ?? '').isNotEmpty)
                      Align(
                        alignment: Alignment.centerRight,
                        child: Padding(
                          padding: const EdgeInsets.only(top: 14),
                          child: Text(user!.bio!),
                        ),
                      ),
                    const Divider(height: 28),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceAround,
                      children: [
                        _Stat(value: '—', label: 'الأصدقاء'),
                        _Stat(value: '—', label: 'المتابعون'),
                        _Stat(value: '—', label: 'يتابع'),
                      ],
                    ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 14),
            wallets.when(
              loading: () => const Card(
                child: Padding(
                  padding: EdgeInsets.all(20),
                  child: LinearProgressIndicator(),
                ),
              ),
              error: (error, _) => Card(
                child: ListTile(
                  title: const Text('تعذر تحميل المحفظة'),
                  subtitle: Text(error.toString()),
                  trailing: IconButton(
                    onPressed: () => ref.invalidate(walletProvider),
                    icon: const Icon(Icons.refresh),
                  ),
                ),
              ),
              data: (items) => Card(
                child: InkWell(
                  onTap: () => context.push('/wallet'),
                  borderRadius: BorderRadius.circular(20),
                  child: Padding(
                    padding: const EdgeInsets.all(18),
                    child: Row(
                      children: [
                        const CircleAvatar(
                          backgroundColor: Color(0xFFFFF0C4),
                          child: Icon(
                            Icons.monetization_on_rounded,
                            color: AppColors.gold,
                          ),
                        ),
                        const SizedBox(width: 12),
                        const Expanded(
                          child: Text(
                            'المحفظة',
                            style: TextStyle(fontWeight: FontWeight.w700),
                          ),
                        ),
                        Text(
                          _balance(items, 'coins'),
                          style: Theme.of(context).textTheme.titleLarge,
                        ),
                        const SizedBox(width: 4),
                        const Icon(Icons.chevron_left, color: AppColors.muted),
                      ],
                    ),
                  ),
                ),
              ),
            ),
            const SizedBox(height: 14),
            Card(
              child: Column(
                children: [
                  _MenuRow(
                    icon: Icons.mic_none_rounded,
                    title: 'مركز البث المباشر',
                    onTap: () => context.push('/host'),
                  ),
                  const Divider(height: 1, indent: 54),
                  _MenuRow(
                    icon: Icons.leaderboard_outlined,
                    title: 'التصنيفات',
                    onTap: () => context.push('/rankings'),
                  ),
                  const Divider(height: 1, indent: 54),
                  _MenuRow(
                    icon: Icons.video_library_outlined,
                    title: 'الفيديوهات القصيرة',
                    onTap: () => context.push('/videos'),
                  ),
                  const Divider(height: 1, indent: 54),
                  _MenuRow(
                    icon: Icons.notifications_none_rounded,
                    title: 'الإشعارات',
                    onTap: () => context.push('/notifications'),
                  ),
                  const Divider(height: 1, indent: 54),
                  _MenuRow(
                    icon: Icons.card_giftcard_outlined,
                    title: 'الهدايا',
                    onTap: () => context.push('/gifts'),
                  ),
                  const Divider(height: 1, indent: 54),
                  _MenuRow(
                    icon: Icons.settings_outlined,
                    title: 'الإعدادات',
                    onTap: () => context.push('/settings'),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 18),
            OutlinedButton.icon(
              onPressed: () async {
                try {
                  await ref.read(authControllerProvider.notifier).logout();
                } catch (error) {
                  if (context.mounted) {
                    ScaffoldMessenger.of(
                      context,
                    ).showSnackBar(SnackBar(content: Text(error.toString())));
                  }
                }
              },
              icon: const Icon(Icons.logout_rounded),
              label: const Text('تسجيل الخروج'),
            ),
          ],
        ),
      ),
    );
  }

  String _balance(List<Map<String, dynamic>> items, String type) {
    for (final wallet in items) {
      if (wallet['wallet_type'] == type) {
        return wallet['available_balance']?.toString() ?? '0';
      }
    }
    return '0';
  }

  Future<void> _editProfile(BuildContext context, WidgetRef ref) async {
    final user = ref.read(authControllerProvider).asData?.value?.user;
    if (user == null) return;
    final name = TextEditingController(text: user.displayName ?? '');
    final bio = TextEditingController(text: user.bio ?? '');
    final countryCode = TextEditingController(text: user.countryCode ?? '');
    final region = TextEditingController(text: user.region ?? '');
    final city = TextEditingController(text: user.city ?? '');
    final result = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('تعديل الملف الشخصي'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                controller: name,
                maxLength: 80,
                decoration: const InputDecoration(labelText: 'الاسم الظاهر'),
              ),
              const SizedBox(height: 8),
              TextField(
                controller: bio,
                maxLength: 500,
                maxLines: 3,
                decoration: const InputDecoration(labelText: 'نبذة'),
              ),
              const SizedBox(height: 8),
              TextField(
                controller: countryCode,
                maxLength: 2,
                textCapitalization: TextCapitalization.characters,
                decoration: const InputDecoration(
                  labelText: 'رمز الدولة (مثال: EG)',
                ),
              ),
              const SizedBox(height: 8),
              TextField(
                controller: region,
                maxLength: 100,
                decoration: const InputDecoration(labelText: 'المحافظة'),
              ),
              const SizedBox(height: 8),
              TextField(
                controller: city,
                maxLength: 100,
                decoration: const InputDecoration(labelText: 'المدينة'),
              ),
              const SizedBox(height: 4),
              const Text(
                'يُستخدم موقعك لعرض البثوث القريبة منك.',
                style: TextStyle(color: AppColors.muted, fontSize: 12),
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
    );
    if (result == true) {
      try {
        await ref
            .read(apiClientProvider)
            .patch(
              '/me/profile',
              data: {
                'display_name': name.text.trim(),
                'bio': bio.text.trim(),
                'country_code': countryCode.text.trim().isEmpty
                    ? null
                    : countryCode.text.trim().toUpperCase(),
                'region': region.text.trim().isEmpty
                    ? null
                    : region.text.trim(),
                'city': city.text.trim().isEmpty ? null : city.text.trim(),
              },
            );
        await ref.read(authControllerProvider.notifier).refreshProfile();
        if (context.mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(content: Text('تم تحديث الملف من الخادم.')),
          );
        }
      } catch (error) {
        if (context.mounted) {
          ScaffoldMessenger.of(context)
              .showSnackBar(SnackBar(content: Text(error.toString())));
        }
      }
    }
    name.dispose();
    bio.dispose();
    countryCode.dispose();
    region.dispose();
    city.dispose();
  }
}

class _Stat extends StatelessWidget {
  const _Stat({required this.value, required this.label});
  final String value;
  final String label;
  @override
  Widget build(BuildContext context) => Column(
    children: [
      Text(
        value,
        style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 18),
      ),
      const SizedBox(height: 3),
      Text(label, style: const TextStyle(color: AppColors.muted, fontSize: 12)),
    ],
  );
}

class _MenuRow extends StatelessWidget {
  const _MenuRow({
    required this.icon,
    required this.title,
    required this.onTap,
  });
  final IconData icon;
  final String title;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) => ListTile(
    leading: Icon(icon, color: AppColors.violet),
    title: Text(title, style: const TextStyle(fontWeight: FontWeight.w600)),
    trailing: const Icon(Icons.chevron_left_rounded, color: AppColors.muted),
    onTap: onTap,
  );
}
