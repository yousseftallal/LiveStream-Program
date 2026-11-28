import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_content.dart';
import '../../auth/data/auth_providers.dart';
import '../home_providers.dart';
import '../../feed/data/feed_post.dart';

class FeedScreen extends ConsumerWidget {
  const FeedScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final feed = ref.watch(feedProvider);
    return SafeArea(
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 18, 10),
            child: Row(
              children: [
                IconButton(
                  onPressed: () => _compose(context, ref),
                  icon: const Icon(Icons.camera_alt_outlined, size: 27),
                ),
                IconButton(
                  onPressed: () {},
                  icon: const Icon(Icons.search_rounded, size: 27),
                ),
                const Spacer(),
                Text(
                  'الميدان',
                  style: Theme.of(context).textTheme.headlineSmall,
                ),
                const SizedBox(width: 16),
                Text(
                  'المتابعين',
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(
                    color: AppColors.muted,
                    fontWeight: FontWeight.w500,
                  ),
                ),
              ],
            ),
          ),
          Expanded(
            child: feed.when(
              loading: () => const Center(child: CircularProgressIndicator()),
              error: (error, _) => AsyncErrorView(
                error: error,
                onRetry: () => ref.invalidate(feedProvider),
              ),
              data: (posts) => posts.isEmpty
                  ? RefreshIndicator(
                      onRefresh: () => ref.refresh(feedProvider.future),
                      child: ListView(
                        children: [
                          const SizedBox(height: 170),
                          const EmptyContent(
                            title: 'لا توجد منشورات بعد',
                            subtitle:
                                'ستظهر هنا منشورات الحسابات التي تتابعها.',
                          ),
                          const SizedBox(height: 16),
                          Center(
                            child: FilledButton.icon(
                              onPressed: () => _compose(context, ref),
                              icon: const Icon(Icons.add),
                              label: const Text('اكتب أول منشور'),
                            ),
                          ),
                        ],
                      ),
                    )
                  : RefreshIndicator(
                      onRefresh: () => ref.refresh(feedProvider.future),
                      child: ListView.separated(
                        padding: const EdgeInsets.fromLTRB(16, 4, 16, 20),
                        itemCount: posts.length + 1,
                        separatorBuilder: (_, _) => const SizedBox(height: 12),
                        itemBuilder: (context, index) => index == 0
                            ? _ComposerPrompt(
                                onTap: () => _compose(context, ref),
                              )
                            : _PostCard(
                                post: posts[index - 1],
                                onChanged: () => ref.invalidate(feedProvider),
                              ),
                      ),
                    ),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _compose(BuildContext context, WidgetRef ref) async {
    final text = await showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (context) => const _PostComposerSheet(),
    );
    if (text == null || text.isEmpty) return;
    try {
      await ref
          .read(apiClientProvider)
          .post('/posts', data: {'content_text': text, 'visibility': 'public'});
      ref.invalidate(feedProvider);
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('تم نشر المنشور من خلال الخادم.')),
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

class _PostComposerSheet extends StatefulWidget {
  const _PostComposerSheet();

  @override
  State<_PostComposerSheet> createState() => _PostComposerSheetState();
}

class _PostComposerSheetState extends State<_PostComposerSheet> {
  final _controller = TextEditingController();

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Padding(
    padding: EdgeInsets.fromLTRB(
      20,
      18,
      20,
      MediaQuery.viewInsetsOf(context).bottom + 24,
    ),
    child: Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text('منشور جديد', style: Theme.of(context).textTheme.titleLarge),
        const SizedBox(height: 14),
        TextField(
          controller: _controller,
          autofocus: true,
          maxLines: 5,
          maxLength: 2000,
          decoration: const InputDecoration(
            hintText: 'ماذا تريد أن تشارك؟',
            alignLabelWithHint: true,
          ),
        ),
        const SizedBox(height: 10),
        FilledButton(
          onPressed: () => Navigator.pop(context, _controller.text.trim()),
          child: const Text('نشر'),
        ),
      ],
    ),
  );
}

class _ComposerPrompt extends ConsumerWidget {
  const _ComposerPrompt({required this.onTap});
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).asData?.value?.user;
    return Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(20),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(20),
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Row(
            children: [
              NetworkAvatar(
                url: user?.avatarUrl,
                name: user?.label ?? '',
                radius: 21,
              ),
              const SizedBox(width: 11),
              const Expanded(
                child: Text(
                  'شارك لحظتك مع المتابعين…',
                  style: TextStyle(color: AppColors.muted),
                ),
              ),
              const Icon(Icons.add_circle_outline, color: AppColors.violet),
            ],
          ),
        ),
      ),
    );
  }
}

class _PostCard extends ConsumerWidget {
  const _PostCard({required this.post, required this.onChanged});
  final FeedPost post;
  final VoidCallback onChanged;

  @override
  Widget build(BuildContext context, WidgetRef ref) => Card(
    child: Padding(
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              InkWell(
                onTap: () => context.push('/user/${post.user.id}'),
                child: NetworkAvatar(
                  url: post.user.avatarUrl,
                  name: post.user.label,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      post.user.label,
                      style: const TextStyle(fontWeight: FontWeight.w700),
                    ),
                    Text(
                      _time(post.publishedAt),
                      style: const TextStyle(
                        color: AppColors.muted,
                        fontSize: 12,
                      ),
                    ),
                  ],
                ),
              ),
              IconButton(
                onPressed: () {},
                icon: const Icon(Icons.more_horiz, color: AppColors.muted),
              ),
            ],
          ),
          if ((post.text ?? '').isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 12, bottom: 4),
              child: Text(post.text!, style: const TextStyle(height: 1.6)),
            ),
          if (post.media.isNotEmpty)
            ...post.media.map(
              (url) => Padding(
                padding: const EdgeInsets.only(top: 10),
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(16),
                  child: Image.network(
                    url,
                    fit: BoxFit.cover,
                    errorBuilder: (_, _, _) => const SizedBox(
                      height: 180,
                      child: Center(child: Icon(Icons.broken_image_outlined)),
                    ),
                  ),
                ),
              ),
            ),
          const Divider(height: 24),
          Row(
            children: [
              TextButton.icon(
                onPressed: () async {
                  try {
                    await ref
                        .read(apiClientProvider)
                        .post('/posts/${post.id}/like');
                    onChanged();
                  } catch (error) {
                    if (context.mounted) {
                      ScaffoldMessenger.of(
                        context,
                      ).showSnackBar(SnackBar(content: Text(error.toString())));
                    }
                  }
                },
                icon: Icon(
                  post.likedByMe ? Icons.favorite : Icons.favorite_border,
                  color: post.likedByMe ? AppColors.pink : AppColors.muted,
                ),
                label: Text('${post.likesCount}'),
              ),
              TextButton.icon(
                onPressed: () => _comment(context, ref),
                icon: const Icon(Icons.chat_bubble_outline),
                label: Text('${post.commentsCount}'),
              ),
              const Spacer(),
              IconButton(
                onPressed: () async {
                  try {
                    await ref
                        .read(apiClientProvider)
                        .post('/posts/${post.id}/share');
                    if (context.mounted) {
                      ScaffoldMessenger.of(context).showSnackBar(
                        const SnackBar(content: Text('تم تسجيل المشاركة.')),
                      );
                    }
                  } catch (error) {
                    if (context.mounted) {
                      ScaffoldMessenger.of(
                        context,
                      ).showSnackBar(SnackBar(content: Text(error.toString())));
                    }
                  }
                },
                icon: const Icon(Icons.share_outlined, color: AppColors.muted),
              ),
            ],
          ),
        ],
      ),
    ),
  );

  Future<void> _comment(BuildContext context, WidgetRef ref) async {
    final controller = TextEditingController();
    final body = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('اكتب تعليقًا'),
        content: TextField(
          controller: controller,
          maxLines: 3,
          maxLength: 2000,
          decoration: const InputDecoration(hintText: 'تعليقك'),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('إلغاء'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, controller.text.trim()),
            child: const Text('إرسال'),
          ),
        ],
      ),
    );
    controller.dispose();
    if (body == null || body.isEmpty) return;
    try {
      await ref
          .read(apiClientProvider)
          .post('/posts/${post.id}/comments', data: {'body': body});
      onChanged();
      if (context.mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(const SnackBar(content: Text('تم إرسال التعليق.')));
      }
    } catch (error) {
      if (context.mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  String _time(DateTime? date) {
    if (date == null) return '';
    final difference = DateTime.now().difference(date.toLocal());
    if (difference.inMinutes < 1) return 'الآن';
    if (difference.inHours < 1) return 'منذ ${difference.inMinutes} د';
    if (difference.inDays < 1) return 'منذ ${difference.inHours} س';
    return 'منذ ${difference.inDays} ي';
  }
}
