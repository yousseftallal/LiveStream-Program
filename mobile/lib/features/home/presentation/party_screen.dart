import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../auth/data/auth_providers.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_content.dart';
import '../home_providers.dart';

class PartyScreen extends ConsumerWidget {
  const PartyScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final rooms = ref.watch(groupRoomsProvider);
    return SafeArea(
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(18, 8, 18, 12),
            child: Row(
              children: [
                IconButton(
                  onPressed: () => context.push('/explore/search'),
                  icon: const Icon(Icons.search_rounded, size: 27),
                ),
                IconButton.filledTonal(
                  tooltip: 'إنشاء غرفة جماعية',
                  onPressed: () => _createGroupRoom(context, ref),
                  icon: const Icon(Icons.add_rounded),
                ),
                const Spacer(),
                Text('Party', style: Theme.of(context).textTheme.headlineSmall),
                const SizedBox(width: 14),
                Text(
                  'ممتع',
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(
                    color: AppColors.muted,
                    fontWeight: FontWeight.w500,
                  ),
                ),
              ],
            ),
          ),
          Expanded(
            child: rooms.when(
              loading: () => const Center(child: CircularProgressIndicator()),
              error: (error, _) => AsyncErrorView(
                error: error,
                onRetry: () => ref.invalidate(groupRoomsProvider),
              ),
              data: (items) => items.isEmpty
                  ? RefreshIndicator(
                      onRefresh: () => ref.refresh(groupRoomsProvider.future),
                      child: ListView(
                        children: const [
                          SizedBox(height: 150),
                          EmptyContent(
                            title: 'لا توجد غرف جماعية الآن',
                            subtitle: 'ستظهر الغرف العامة النشطة هنا.',
                            icon: Icons.headphones_outlined,
                          ),
                        ],
                      ),
                    )
                  : RefreshIndicator(
                      onRefresh: () => ref.refresh(groupRoomsProvider.future),
                      child: ListView.separated(
                        padding: const EdgeInsets.fromLTRB(16, 4, 16, 22),
                        itemCount: items.length,
                        separatorBuilder: (_, _) => const SizedBox(height: 12),
                        itemBuilder: (context, index) =>
                            _PartyRoomCard(room: items[index]),
                      ),
                    ),
            ),
          ),
        ],
      ),
    );
  }
}

Future<void> _createGroupRoom(BuildContext context, WidgetRef ref) async {
  var roomTitle = '';
  var roomType = 'audio';
  var maxParticipants = 12;
  final values = await showDialog<({String title, String type, int limit})>(
    context: context,
    builder: (dialogContext) => StatefulBuilder(
      builder: (context, setDialogState) => AlertDialog(
        title: const Text('إنشاء غرفة جماعية'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              maxLength: 120,
              decoration: const InputDecoration(labelText: 'اسم الغرفة'),
              onChanged: (value) => roomTitle = value,
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              initialValue: roomType,
              decoration: const InputDecoration(labelText: 'نوع الغرفة'),
              items: const [
                DropdownMenuItem(value: 'audio', child: Text('صوتية')),
                DropdownMenuItem(value: 'video', child: Text('صوت وصورة')),
              ],
              onChanged: (value) =>
                  setDialogState(() => roomType = value ?? 'audio'),
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<int>(
              initialValue: maxParticipants,
              decoration: const InputDecoration(labelText: 'عدد المقاعد'),
              items: [2, 4, 8, 12, 16, 20]
                  .map(
                    (value) =>
                        DropdownMenuItem(value: value, child: Text('$value')),
                  )
                  .toList(),
              onChanged: (value) =>
                  setDialogState(() => maxParticipants = value ?? 12),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext),
            child: const Text('إلغاء'),
          ),
          FilledButton(
            onPressed: () {
              final value = roomTitle.trim();
              if (value.isEmpty) return;
              Navigator.pop(dialogContext, (
                title: value,
                type: roomType,
                limit: maxParticipants,
              ));
            },
            child: const Text('إنشاء'),
          ),
        ],
      ),
    ),
  );
  if (values == null || !context.mounted) return;

  try {
    final result = await ref
        .read(apiClientProvider)
        .post(
          '/group-rooms',
          data: {
            'title': values.title,
            'room_type': values.type,
            'max_participants': values.limit,
            'is_public': true,
          },
        );
    if (result is! Map<String, dynamic> ||
        result['room'] is! Map<String, dynamic>) {
      throw const FormatException('استجابة إنشاء الغرفة غير مفهومة.');
    }
    final room =
        Map<String, dynamic>.from(result['room'] as Map<String, dynamic>)
          ..['is_owner'] = true
          ..['provider_mode'] = result['provider_mode']
          ..['stream_token'] = result['stream_token'];
    ref.invalidate(groupRoomsProvider);
    if (context.mounted) {
      await context.push('/party/room/${room['id']}', extra: room);
    }
  } catch (error) {
    if (context.mounted) {
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text('تعذر إنشاء الغرفة: $error')));
    }
  }
}

class _PartyRoomCard extends StatelessWidget {
  const _PartyRoomCard({required this.room});
  final Map<String, dynamic> room;

  @override
  Widget build(BuildContext context) {
    final name =
        room['display_name']?.toString() ??
        room['username']?.toString() ??
        'مضيف';
    final title = room['title']?.toString() ?? 'غرفة صوتية';
    final video = room['room_type']?.toString() == 'video';
    return Card(
      child: InkWell(
        borderRadius: BorderRadius.circular(20),
        onTap: () => context.push('/party/room/${room['id']}', extra: room),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            children: [
              Container(
                width: 94,
                height: 96,
                decoration: BoxDecoration(
                  color: video
                      ? const Color(0xFFE9DDFB)
                      : const Color(0xFFFFEDD9),
                  borderRadius: BorderRadius.circular(16),
                ),
                child: Icon(
                  video ? Icons.video_call_rounded : Icons.headphones_rounded,
                  size: 38,
                  color: video ? AppColors.violet : AppColors.gold,
                ),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: Theme.of(context).textTheme.titleMedium,
                    ),
                    const SizedBox(height: 5),
                    Text(name, style: const TextStyle(color: AppColors.muted)),
                    const SizedBox(height: 10),
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 10,
                        vertical: 5,
                      ),
                      decoration: BoxDecoration(
                        color: const Color(0xFFFFF5E5),
                        borderRadius: BorderRadius.circular(20),
                      ),
                      child: const Text(
                        'الدردشة',
                        style: TextStyle(
                          color: AppColors.gold,
                          fontSize: 12,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const Icon(Icons.chevron_left_rounded, color: AppColors.muted),
            ],
          ),
        ),
      ),
    );
  }
}
