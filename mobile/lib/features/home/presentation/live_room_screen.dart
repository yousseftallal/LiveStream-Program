import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_client.dart';
import '../../../core/streaming/live_media_session_panel.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_content.dart';
import '../../auth/data/auth_providers.dart';
import '../../live/data/live_room.dart';

class LiveRoomScreen extends ConsumerStatefulWidget {
  const LiveRoomScreen({super.key, this.room});
  final LiveRoom? room;

  @override
  ConsumerState<LiveRoomScreen> createState() => _LiveRoomScreenState();
}

class _LiveRoomScreenState extends ConsumerState<LiveRoomScreen> {
  late final ApiClient _api;
  bool _joining = false;
  bool _joined = false;
  String? _providerMode;
  String? _sessionId;
  String? _streamToken;
  String? _error;
  bool _leaving = false;

  @override
  void initState() {
    super.initState();
    _api = ref.read(apiClientProvider);
  }

  Future<void> _join() async {
    setState(() {
      _joining = true;
      _error = null;
    });
    try {
      final data = await _api.post('/live/rooms/${widget.room?.id}/join');
      if (data is! Map<String, dynamic>) {
        throw const FormatException('استجابة الدخول غير مفهومة.');
      }
      if (!mounted) return;
      setState(() {
        _joined = true;
        _sessionId = data['session_id']?.toString();
        _providerMode = data['provider_mode']?.toString();
        _streamToken = data['stream_token']?.toString();
      });
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _joining = false);
    }
  }

  Future<void> _leave() async {
    if (!_joined || _leaving || _sessionId == null || widget.room == null) {
      return;
    }
    _leaving = true;
    try {
      await _api.post(
        '/live/rooms/${widget.room!.id}/leave',
        data: {'session_id': _sessionId},
      );
      _joined = false;
    } catch (_) {
      // Keep a failed leave visible in the next interaction instead of pretending it succeeded.
    } finally {
      _leaving = false;
    }
  }

  @override
  void dispose() {
    if (_joined) unawaited(_leave());
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final room = widget.room;
    if (room == null) {
      return Scaffold(
        appBar: AppBar(),
        body: const EmptyContent(
          title: 'تعذر فتح الغرفة',
          subtitle: 'افتح الغرفة من قائمة الاستكشاف لتحميل تفاصيلها.',
        ),
      );
    }
    return PopScope(
      onPopInvokedWithResult: (didPop, result) {
        if (didPop && _joined) unawaited(_leave());
      },
      child: Scaffold(
        backgroundColor: const Color(0xFF17151C),
        appBar: AppBar(
          backgroundColor: const Color(0xFF17151C),
          foregroundColor: Colors.white,
          title: Text(room.title),
          actions: [
            IconButton(
              onPressed: () async {
                await _leave();
                if (context.mounted) context.pop();
              },
              icon: const Icon(Icons.close),
            ),
          ],
        ),
        body: SafeArea(
          child: Stack(
            children: [
              if (room.coverUrl != null && room.coverUrl!.isNotEmpty)
                Positioned.fill(
                  child: Opacity(
                    opacity: .38,
                    child: Image.network(
                      room.coverUrl!,
                      fit: BoxFit.cover,
                      errorBuilder: (_, _, _) => const SizedBox.shrink(),
                    ),
                  ),
                ),
              Center(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.all(24),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      const Icon(
                        Icons.live_tv_rounded,
                        size: 58,
                        color: Colors.white70,
                      ),
                      const SizedBox(height: 18),
                      Text(
                        room.hostName ?? room.title,
                        style: Theme.of(context).textTheme.titleLarge
                            ?.copyWith(color: Colors.white),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        '${room.viewerCount} مشاهد',
                        style: const TextStyle(color: Colors.white70),
                      ),
                      const SizedBox(height: 20),
                      if (_providerMode == 'mock')
                        _Notice(
                          label:
                              'وضع تطوير Mock: لا يتم نقل صوت أو فيديو حقيقي.',
                        ),
                      if (_providerMode != null && _providerMode != 'mock')
                        _Notice(
                          label:
                              'الخادم أعاد وضع $_providerMode. حالة الاتصال ستظهر من SDK مباشرة.',
                        ),
                      if (_joined && _providerMode == 'livekit')
                        LiveMediaSessionPanel(
                          key: ValueKey(_streamToken),
                          token: _streamToken,
                          canPublish: false,
                          video: true,
                        ),
                      if (_error != null)
                        Padding(
                          padding: const EdgeInsets.only(top: 12),
                          child: Text(
                            _error!,
                            textAlign: TextAlign.center,
                            style: const TextStyle(color: Colors.redAccent),
                          ),
                        ),
                      const SizedBox(height: 22),
                      if (!_joined)
                        FilledButton(
                          onPressed: _joining ? null : _join,
                          child: _joining
                              ? const CircularProgressIndicator()
                              : const Text('طلب دخول الغرفة'),
                        )
                      else
                        OutlinedButton(
                          onPressed: () async {
                            await _leave();
                            if (context.mounted) context.pop();
                          },
                          child: const Text(
                            'مغادرة الغرفة',
                            style: TextStyle(color: Colors.white),
                          ),
                        ),
                      if (_joined && _providerMode == 'mock')
                        const Padding(
                          padding: EdgeInsets.only(top: 12),
                          child: Text(
                            'تم تسجيل جلسة الغرفة في الخادم فقط.',
                            style: TextStyle(color: Colors.white70),
                          ),
                        ),
                      if (_joined && room.hostId != null)
                        Padding(
                          padding: const EdgeInsets.only(top: 12),
                          child: OutlinedButton.icon(
                            onPressed: () => context.push(
                              '/gifts?receiverId=${room.hostId}&roomId=${room.id}',
                            ),
                            icon: const Icon(Icons.card_giftcard),
                            label: const Text('إرسال هدية'),
                          ),
                        ),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class GroupRoomScreen extends ConsumerStatefulWidget {
  const GroupRoomScreen({super.key, required this.room});
  final Map<String, dynamic>? room;

  @override
  ConsumerState<GroupRoomScreen> createState() => _GroupRoomScreenState();
}

class _GroupRoomScreenState extends ConsumerState<GroupRoomScreen> {
  late final ApiClient _api;
  bool _joining = false;
  bool _joined = false;
  bool _leaving = false;
  bool _seatRequesting = false;
  int _selectedSeat = 1;
  String? _mode;
  String? _streamToken;
  bool _canPublish = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _api = ref.read(apiClientProvider);
    _joined = widget.room?['is_owner'] == true;
    _mode = widget.room?['provider_mode']?.toString();
    _streamToken = widget.room?['stream_token']?.toString();
    _canPublish = _joined;
  }

  bool get _isOwner => widget.room?['is_owner'] == true;

  Future<void> _join() async {
    setState(() {
      _joining = true;
      _error = null;
    });
    try {
      final data = await _api.post('/group-rooms/${widget.room?['id']}/join');
      if (data is! Map<String, dynamic>) {
        throw const FormatException('استجابة الدخول غير مفهومة.');
      }
      if (mounted) {
        setState(() {
          _joined = true;
          _mode = data['provider_mode']?.toString();
          _streamToken = data['stream_token']?.toString();
          _canPublish = data['can_publish'] == true;
        });
      }
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _joining = false);
    }
  }

  Future<void> _leave() async {
    if (!_joined || _leaving) return;
    _leaving = true;
    try {
      if (_isOwner) {
        await _api.post('/group-rooms/${widget.room?['id']}/end');
      } else {
        await _api.post('/group-rooms/${widget.room?['id']}/leave');
      }
      _joined = false;
      if (mounted) setState(() => _error = null);
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      _leaving = false;
    }
  }

  Future<void> _takeSeat() async {
    if (!_joined || _isOwner || _seatRequesting) return;
    setState(() {
      _seatRequesting = true;
      _error = null;
    });
    try {
      await _api.post(
        '/group-rooms/${widget.room?['id']}/seats/$_selectedSeat',
      );
      final tokenResponse = await _api.post(
        '/group-rooms/${widget.room?['id']}/token',
      );
      if (tokenResponse is Map<String, dynamic> && mounted) {
        setState(() {
          _streamToken = tokenResponse['stream_token']?.toString();
          _canPublish = tokenResponse['can_publish'] == true;
        });
      }
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text(
              'تم طلب المقعد. سيظل الميكروفون مكتومًا حتى يسمح المضيف.',
            ),
          ),
        );
      }
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _seatRequesting = false);
    }
  }

  @override
  void dispose() {
    if (_joined) unawaited(_leave());
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final room = widget.room;
    if (room == null) {
      return Scaffold(
        appBar: AppBar(),
        body: const EmptyContent(title: 'بيانات الغرفة غير متاحة'),
      );
    }
    return PopScope(
      onPopInvokedWithResult: (didPop, result) {
        if (didPop && _joined) unawaited(_leave());
      },
      child: Scaffold(
        appBar: AppBar(
          title: Text(room['title']?.toString() ?? 'غرفة جماعية'),
          actions: [
            IconButton(
              onPressed: () async {
                await _leave();
                if (context.mounted && _error == null) context.pop();
              },
              icon: const Icon(Icons.close),
            ),
          ],
        ),
        body: SafeArea(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(
                  room['room_type']?.toString() == 'video'
                      ? Icons.video_call_rounded
                      : Icons.headphones_rounded,
                  size: 64,
                  color: AppColors.violet,
                ),
                const SizedBox(height: 16),
                Text(
                  room['display_name']?.toString() ??
                      room['username']?.toString() ??
                      room['title']?.toString() ??
                      'مضيف',
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                const SizedBox(height: 12),
                if (_mode == 'mock')
                  const _Notice(
                    label: 'الغرفة مسجلة في الخادم، لكن البث الصوتي والمرئي غير متاح في وضع Mock.',
                  ),
                if (_joined && _mode == 'livekit')
                  LiveMediaSessionPanel(
                    key: ValueKey(_streamToken),
                    token: _streamToken,
                    canPublish: _canPublish,
                    video: room['room_type']?.toString() == 'video',
                  ),
                if (_mode != null && _mode != 'mock' && _mode != 'livekit')
                  _Notice(label: 'وضع البث $_mode غير مدعوم داخل هذا التطبيق.'),
                if (_error != null)
                  Padding(
                    padding: const EdgeInsets.only(top: 12),
                    child: Text(
                      _error!,
                      textAlign: TextAlign.center,
                      style: const TextStyle(color: Colors.red),
                    ),
                  ),
                const SizedBox(height: 20),
                if (!_joined)
                  FilledButton(
                    onPressed: _joining ? null : _join,
                    child: _joining
                        ? const CircularProgressIndicator()
                        : const Text('دخول الغرفة'),
                  )
                else
                  OutlinedButton(
                    onPressed: () async {
                      await _leave();
                      if (context.mounted && _error == null) context.pop();
                    },
                    child: Text(_isOwner ? 'إنهاء الغرفة' : 'مغادرة الغرفة'),
                  ),
                if (_joined && !_isOwner) ...[
                  const SizedBox(height: 12),
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      DropdownButton<int>(
                        value: _selectedSeat,
                        onChanged: _seatRequesting
                            ? null
                            : (value) =>
                                  setState(() => _selectedSeat = value ?? 1),
                        items: List.generate(
                          (int.tryParse(
                                    room['max_participants']?.toString() ?? '',
                                  ) ??
                                  12)
                              .clamp(1, 20),
                          (index) => DropdownMenuItem(
                            value: index + 1,
                            child: Text('مقعد ${index + 1}'),
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      OutlinedButton.icon(
                        onPressed: _seatRequesting ? null : _takeSeat,
                        icon: const Icon(Icons.event_seat_rounded),
                        label: Text(
                          _seatRequesting ? 'جارٍ الطلب' : 'طلب مقعد',
                        ),
                      ),
                    ],
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _Notice extends StatelessWidget {
  const _Notice({required this.label});
  final String label;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(13),
    decoration: BoxDecoration(
      color: Colors.white.withValues(alpha: .13),
      borderRadius: BorderRadius.circular(14),
    ),
    child: Text(
      label,
      textAlign: TextAlign.center,
      style: const TextStyle(color: Colors.white, height: 1.5),
    ),
  );
}
