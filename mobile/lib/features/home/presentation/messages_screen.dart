import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_content.dart';
import '../home_providers.dart';

class MessagesScreen extends ConsumerWidget {
  const MessagesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final conversations = ref.watch(conversationsProvider);
    return SafeArea(
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 8, 20, 16),
            child: Row(
              children: [
                IconButton(
                  onPressed: () => context.push('/explore/search'),
                  icon: const Icon(Icons.search, size: 27),
                ),
                const Spacer(),
                Text('رسالة', style: Theme.of(context).textTheme.headlineSmall),
                const SizedBox(width: 18),
                IconButton(
                  onPressed: () => context.push('/notifications'),
                  icon: const Icon(Icons.add_rounded, size: 28),
                ),
              ],
            ),
          ),
          Expanded(
            child: conversations.when(
              loading: () => const Center(child: CircularProgressIndicator()),
              error: (error, _) => AsyncErrorView(
                error: error,
                onRetry: () => ref.invalidate(conversationsProvider),
              ),
              data: (items) => items.isEmpty
                  ? RefreshIndicator(
                      onRefresh: () =>
                          ref.refresh(conversationsProvider.future),
                      child: ListView(
                        children: const [
                          SizedBox(height: 150),
                          EmptyContent(
                            title: 'لا توجد محادثات بعد',
                            subtitle: 'ابحث عن حساب لبدء محادثة مباشرة.',
                            icon: Icons.chat_bubble_outline,
                          ),
                        ],
                      ),
                    )
                  : RefreshIndicator(
                      onRefresh: () =>
                          ref.refresh(conversationsProvider.future),
                      child: ListView.separated(
                        padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
                        itemCount: items.length,
                        separatorBuilder: (_, _) =>
                            const Divider(indent: 72, height: 1),
                        itemBuilder: (context, index) =>
                            _ConversationTile(item: items[index]),
                      ),
                    ),
            ),
          ),
        ],
      ),
    );
  }
}

class _ConversationTile extends StatelessWidget {
  const _ConversationTile({required this.item});
  final Map<String, dynamic> item;

  @override
  Widget build(BuildContext context) {
    final person = item['other_user'] is Map<String, dynamic>
        ? item['other_user'] as Map<String, dynamic>
        : const <String, dynamic>{};
    final message = item['last_message'] is Map<String, dynamic>
        ? item['last_message'] as Map<String, dynamic>
        : const <String, dynamic>{};
    final name =
        person['display_name']?.toString() ??
        person['username']?.toString() ??
        'مستخدم';
    return ListTile(
      contentPadding: const EdgeInsets.symmetric(vertical: 7, horizontal: 4),
      leading: _Avatar(url: person['avatar_url']?.toString(), name: name),
      title: Text(
        name,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: const TextStyle(fontWeight: FontWeight.w700),
      ),
      subtitle: Text(
        message['body']?.toString() ?? 'ابدأ المحادثة',
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: const TextStyle(color: AppColors.muted),
      ),
      trailing: const Icon(Icons.chevron_left_rounded, color: AppColors.muted),
      onTap: () => context.push('/messages/${item['id']}', extra: item),
    );
  }
}

class _Avatar extends StatelessWidget {
  const _Avatar({required this.url, required this.name});
  final String? url;
  final String name;

  @override
  Widget build(BuildContext context) => CircleAvatar(
    radius: 26,
    backgroundColor: AppColors.violetPale,
    backgroundImage: url == null || url!.isEmpty ? null : NetworkImage(url!),
    onBackgroundImageError: url == null || url!.isEmpty ? null : (_, _) {},
    child: url == null || url!.isEmpty
        ? Text(
            name.isEmpty ? '؟' : name[0],
            style: const TextStyle(color: AppColors.violet),
          )
        : null,
  );
}
