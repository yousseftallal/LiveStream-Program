import 'dart:math';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_content.dart';
import '../../auth/data/auth_providers.dart';

final _messagesProvider = FutureProvider.autoDispose
    .family<List<Map<String, dynamic>>, int>((ref, conversationId) async {
      final page = await ref
          .watch(apiClientProvider)
          .getPage(
            '/conversations/$conversationId/messages',
            query: {'per_page': 50},
          );
      return page.items.whereType<Map<String, dynamic>>().toList();
    });

class ChatScreen extends ConsumerStatefulWidget {
  const ChatScreen({
    super.key,
    required this.conversationId,
    this.conversation,
  });
  final int conversationId;
  final Map<String, dynamic>? conversation;

  @override
  ConsumerState<ChatScreen> createState() => _ChatScreenState();
}

class _ChatScreenState extends ConsumerState<ChatScreen> {
  final _input = TextEditingController();
  final _scroll = ScrollController();
  bool _sending = false;
  bool _markedRead = false;

  @override
  void dispose() {
    _input.dispose();
    _scroll.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final messages = ref.watch(_messagesProvider(widget.conversationId));
    ref.listen(_messagesProvider(widget.conversationId), (previous, next) {
      final items = next.asData?.value;
      if (!_markedRead && items != null && items.isNotEmpty) {
        _markedRead = true;
        final latest = items.last['id'];
        WidgetsBinding.instance.addPostFrameCallback((_) async {
          try {
            await ref
                .read(apiClientProvider)
                .post(
                  '/conversations/${widget.conversationId}/read',
                  data: {'through_message_id': latest},
                );
          } catch (_) {
            _markedRead = false;
          }
        });
      }
    });
    final person = widget.conversation?['other_user'] is Map<String, dynamic>
        ? widget.conversation!['other_user'] as Map<String, dynamic>
        : const <String, dynamic>{};
    final title =
        person['display_name']?.toString() ??
        person['username']?.toString() ??
        'المحادثة';
    final me = ref.watch(authControllerProvider).asData?.value?.user.id;
    return Scaffold(
      appBar: AppBar(title: Text(title)),
      body: Column(
        children: [
          Expanded(
            child: messages.when(
              loading: () => const Center(child: CircularProgressIndicator()),
              error: (error, _) => AsyncErrorView(
                error: error,
                onRetry: () =>
                    ref.invalidate(_messagesProvider(widget.conversationId)),
              ),
              data: (items) => items.isEmpty
                  ? const EmptyContent(
                      title: 'ابدأ المحادثة',
                      subtitle: 'أرسل رسالة نصية إلى هذا الحساب.',
                      icon: Icons.forum_outlined,
                    )
                  : ListView.builder(
                      controller: _scroll,
                      reverse: true,
                      padding: const EdgeInsets.all(16),
                      itemCount: items.length,
                      itemBuilder: (context, index) {
                        final item = items[items.length - 1 - index];
                        final own = '${item['sender_user_id']}' == '$me';
                        return Align(
                          alignment: own
                              ? Alignment.centerLeft
                              : Alignment.centerRight,
                          child: Container(
                            constraints: BoxConstraints(
                              maxWidth: MediaQuery.sizeOf(context).width * .78,
                            ),
                            margin: const EdgeInsets.only(bottom: 9),
                            padding: const EdgeInsets.symmetric(
                              horizontal: 14,
                              vertical: 10,
                            ),
                            decoration: BoxDecoration(
                              color: own ? AppColors.violet : Colors.white,
                              borderRadius: BorderRadius.circular(18),
                            ),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.end,
                              children: [
                                Text(
                                  item['body']?.toString() ?? '',
                                  style: TextStyle(
                                    color: own ? Colors.white : AppColors.ink,
                                    height: 1.4,
                                  ),
                                ),
                                const SizedBox(height: 3),
                                Text(
                                  _time(item['sent_at']),
                                  style: TextStyle(
                                    color: own
                                        ? Colors.white70
                                        : AppColors.muted,
                                    fontSize: 10,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        );
                      },
                    ),
            ),
          ),
          SafeArea(
            top: false,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(12, 8, 12, 10),
              child: Row(
                children: [
                  IconButton(
                    onPressed: null,
                    icon: Icon(
                      Icons.add_circle_outline,
                      color: AppColors.muted,
                    ),
                  ),
                  Expanded(
                    child: TextField(
                      controller: _input,
                      maxLength: 5000,
                      minLines: 1,
                      maxLines: 4,
                      decoration: const InputDecoration(
                        hintText: 'اكتب رسالة…',
                        counterText: '',
                        contentPadding: EdgeInsets.symmetric(
                          horizontal: 16,
                          vertical: 10,
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  IconButton.filled(
                    onPressed: _sending ? null : _send,
                    icon: _sending
                        ? const SizedBox.square(
                            dimension: 18,
                            child: CircularProgressIndicator(strokeWidth: 2),
                          )
                        : const Icon(Icons.send_rounded),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _send() async {
    final body = _input.text.trim();
    if (body.isEmpty) return;
    setState(() => _sending = true);
    try {
      await ref
          .read(apiClientProvider)
          .post(
            '/conversations/${widget.conversationId}/messages',
            data: {'body': body, 'client_message_id': _uuidV4()},
          );
      _input.clear();
      ref.invalidate(_messagesProvider(widget.conversationId));
      _markedRead = false;
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  String _uuidV4() {
    final random = Random.secure();
    final bytes = List<int>.generate(16, (_) => random.nextInt(256));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    final hex = bytes
        .map((value) => value.toRadixString(16).padLeft(2, '0'))
        .join();
    return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-${hex.substring(12, 16)}-${hex.substring(16, 20)}-${hex.substring(20)}';
  }

  String _time(dynamic value) {
    final date = DateTime.tryParse(value?.toString() ?? '')?.toLocal();
    if (date == null) return '';
    return '${date.hour.toString().padLeft(2, '0')}:${date.minute.toString().padLeft(2, '0')}';
  }
}
