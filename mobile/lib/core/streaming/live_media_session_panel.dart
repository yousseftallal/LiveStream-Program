import 'dart:async';

import 'package:flutter/material.dart' hide ConnectionState;
import 'package:livekit_client/livekit_client.dart';
import 'package:permission_handler/permission_handler.dart';

import '../config/app_config.dart';
import '../theme/app_theme.dart';

/// Connects with the short-lived token returned by the Laravel API.
/// Permanent LiveKit credentials are never accepted by this widget.
class LiveMediaSessionPanel extends StatefulWidget {
  const LiveMediaSessionPanel({
    super.key,
    required this.token,
    required this.canPublish,
    this.video = false,
  });

  final String? token;
  final bool canPublish;
  final bool video;

  @override
  State<LiveMediaSessionPanel> createState() => _LiveMediaSessionPanelState();
}

class _LiveMediaSessionPanelState extends State<LiveMediaSessionPanel> {
  Room? _room;
  bool _connecting = false;
  bool _microphoneOn = false;
  bool _cameraOn = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => unawaited(_connect()));
  }

  Future<void> _connect() async {
    final url = AppConfig.liveKitUrl.trim();
    final token = widget.token?.trim() ?? '';
    if (url.isEmpty) {
      setState(
        () => _error = 'اتصال LiveKit غير مهيأ. أضف LIVEKIT_URL عند البناء.',
      );
      return;
    }
    if (token.isEmpty) {
      setState(() => _error = 'لم يُرجع الخادم رمز LiveKit لهذه الجلسة.');
      return;
    }

    setState(() {
      _connecting = true;
      _error = null;
    });
    final room = Room();
    room.addListener(_onRoomChanged);
    try {
      await room.connect(
        url,
        token,
        connectOptions: const ConnectOptions(autoSubscribe: true),
      );
      if (!mounted) {
        room.removeListener(_onRoomChanged);
        await room.dispose();
        return;
      }
      setState(() => _room = room);
    } catch (error) {
      room.removeListener(_onRoomChanged);
      await room.dispose();
      if (mounted) {
        setState(() => _error = 'تعذر الاتصال بغرفة LiveKit: $error');
      }
    } finally {
      if (mounted) setState(() => _connecting = false);
    }
  }

  void _onRoomChanged() {
    if (mounted) setState(() {});
  }

  Future<void> _setMicrophone() async {
    final room = _room;
    if (room == null ||
        room.connectionState != ConnectionState.connected ||
        !widget.canPublish) {
      return;
    }
    final status = await Permission.microphone.request();
    if (!status.isGranted) {
      if (mounted) {
        setState(() => _error = 'اسمح باستخدام الميكروفون من إعدادات الجهاز.');
      }
      return;
    }
    try {
      final next = !_microphoneOn;
      await room.localParticipant?.setMicrophoneEnabled(next);
      if (mounted) setState(() => _microphoneOn = next);
    } catch (error) {
      if (mounted) {
        setState(() => _error = 'تعذر تغيير حالة الميكروفون: $error');
      }
    }
  }

  Future<void> _setCamera() async {
    final room = _room;
    if (room == null ||
        room.connectionState != ConnectionState.connected ||
        !widget.canPublish ||
        !widget.video) {
      return;
    }
    final status = await Permission.camera.request();
    if (!status.isGranted) {
      if (mounted) {
        setState(() => _error = 'اسمح باستخدام الكاميرا من إعدادات الجهاز.');
      }
      return;
    }
    try {
      final next = !_cameraOn;
      await room.localParticipant?.setCameraEnabled(next);
      if (mounted) setState(() => _cameraOn = next);
    } catch (error) {
      if (mounted) setState(() => _error = 'تعذر تغيير حالة الكاميرا: $error');
    }
  }

  @override
  void dispose() {
    final room = _room;
    if (room != null) {
      room.removeListener(_onRoomChanged);
      unawaited(room.disconnect().whenComplete(() => room.dispose()));
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final room = _room;
    final tracks = _videoTracks(room);
    final state = room?.connectionState;
    return Card(
      color: Colors.white.withValues(alpha: .96),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Icon(
                  state == ConnectionState.connected
                      ? Icons.wifi_tethering_rounded
                      : Icons.wifi_tethering_error_rounded,
                  color: state == ConnectionState.connected
                      ? Colors.green
                      : state == ConnectionState.reconnecting
                      ? AppColors.gold
                      : AppColors.muted,
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    room == null
                        ? (_connecting
                              ? 'جارٍ الاتصال بـ LiveKit…'
                              : 'جلسة الوسائط غير متصلة')
                        : '${_connectionLabel(state!)}${state == ConnectionState.connected ? ' · ${room.remoteParticipants.length} مشارك' : ''}',
                    style: Theme.of(context).textTheme.titleSmall,
                  ),
                ),
                if (_connecting)
                  const SizedBox.square(
                    dimension: 18,
                    child: CircularProgressIndicator(strokeWidth: 2),
                  ),
              ],
            ),
            if (tracks.isNotEmpty) ...[
              const SizedBox(height: 10),
              SizedBox(
                height: 190,
                child: GridView.builder(
                  itemCount: tracks.length,
                  gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: 2,
                    crossAxisSpacing: 8,
                    mainAxisSpacing: 8,
                    childAspectRatio: .82,
                  ),
                  itemBuilder: (context, index) {
                    final item = tracks[index];
                    return ClipRRect(
                      borderRadius: BorderRadius.circular(12),
                      child: Stack(
                        fit: StackFit.expand,
                        children: [
                          VideoTrackRenderer(item.track),
                          Align(
                            alignment: Alignment.bottomCenter,
                            child: Container(
                              width: double.infinity,
                              padding: const EdgeInsets.all(6),
                              color: Colors.black54,
                              child: Text(
                                item.name,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                  color: Colors.white,
                                  fontSize: 12,
                                ),
                              ),
                            ),
                          ),
                        ],
                      ),
                    );
                  },
                ),
              ),
            ],
            if (room != null && widget.canPublish) ...[
              const SizedBox(height: 8),
              Wrap(
                alignment: WrapAlignment.center,
                spacing: 10,
                children: [
                  IconButton.filledTonal(
                    tooltip: _microphoneOn
                        ? 'كتم الميكروفون'
                        : 'تشغيل الميكروفون',
                    onPressed: state == ConnectionState.connected
                        ? _setMicrophone
                        : null,
                    icon: Icon(
                      _microphoneOn ? Icons.mic_rounded : Icons.mic_off_rounded,
                    ),
                  ),
                  if (widget.video)
                    IconButton.filledTonal(
                      tooltip: _cameraOn ? 'إيقاف الكاميرا' : 'تشغيل الكاميرا',
                      onPressed: state == ConnectionState.connected
                          ? _setCamera
                          : null,
                      icon: Icon(
                        _cameraOn
                            ? Icons.videocam_rounded
                            : Icons.videocam_off_rounded,
                      ),
                    ),
                ],
              ),
            ],
            if (room != null && !widget.canPublish)
              const Padding(
                padding: EdgeInsets.only(top: 8),
                child: Text(
                  'دخلت للاستماع والمشاهدة. الإرسال غير مسموح في رمز الجلسة الحالي.',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: AppColors.muted),
                ),
              ),
            if (_error != null) ...[
              const SizedBox(height: 8),
              Text(
                _error!,
                style: const TextStyle(color: Colors.red),
                textAlign: TextAlign.center,
              ),
              if (!_connecting && room == null)
                TextButton.icon(
                  onPressed: _connect,
                  icon: const Icon(Icons.refresh_rounded),
                  label: const Text('إعادة الاتصال'),
                ),
            ],
          ],
        ),
      ),
    );
  }

  List<({String name, VideoTrack track})> _videoTracks(Room? room) {
    if (room == null) return const [];
    final result = <({String name, VideoTrack track})>[];
    for (final publication
        in room.localParticipant?.videoTrackPublications ?? const []) {
      final track = publication.track;
      if (track is VideoTrack) result.add((name: 'أنت', track: track));
    }
    for (final participant in room.remoteParticipants.values) {
      for (final publication in participant.videoTrackPublications) {
        final track = publication.track;
        if (publication.subscribed && track is VideoTrack) {
          result.add((name: participant.name, track: track as VideoTrack));
        }
      }
    }
    return result;
  }

  String _connectionLabel(ConnectionState state) => switch (state) {
    ConnectionState.connecting => 'جارٍ الاتصال بـ LiveKit…',
    ConnectionState.reconnecting => 'انقطع الاتصال · جارٍ إعادة المحاولة…',
    ConnectionState.connected => 'متصل',
    ConnectionState.disconnected => 'انقطع الاتصال',
  };
}
