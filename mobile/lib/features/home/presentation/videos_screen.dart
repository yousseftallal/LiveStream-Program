import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:dio/dio.dart';
import 'package:video_player/video_player.dart';

import '../../../core/config/app_config.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_content.dart';
import '../../auth/data/auth_providers.dart';
import '../home_providers.dart';
import '../../videos/data/short_video.dart';

class VideosScreen extends ConsumerStatefulWidget {
  const VideosScreen({super.key});
  @override
  ConsumerState<VideosScreen> createState() => _VideosScreenState();
}

class _VideosScreenState extends ConsumerState<VideosScreen> {
  final _page = PageController();
  int _index = 0;

  @override
  void dispose() {
    _page.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final videos = ref.watch(videosProvider);
    return Scaffold(
      backgroundColor: Colors.black,
      body: SafeArea(
        child: videos.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (error, _) => Stack(
            children: [
              AsyncErrorView(
                error: error,
                onRetry: () => ref.invalidate(videosProvider),
              ),
              Align(
                alignment: Alignment.topRight,
                child: IconButton(
                  color: Colors.white,
                  onPressed: () => _upload(context),
                  icon: const Icon(Icons.add_circle_outline),
                ),
              ),
            ],
          ),
          data: (raw) {
            final items = raw.map(ShortVideo.fromJson).toList();
            if (items.isEmpty) {
              return Stack(
                children: [
                  const EmptyContent(
                    title: 'لا توجد فيديوهات منشورة',
                    subtitle:
                        'لن يظهر الفيديو إلا بعد معالجته ونشره من الخادم.',
                    icon: Icons.video_library_outlined,
                  ),
                  Align(
                    alignment: Alignment.topRight,
                    child: IconButton(
                      color: Colors.white,
                      onPressed: () => _upload(context),
                      icon: const Icon(Icons.add_circle_outline, size: 28),
                    ),
                  ),
                ],
              );
            }
            return Stack(
              children: [
                PageView.builder(
                  controller: _page,
                  scrollDirection: Axis.vertical,
                  itemCount: items.length,
                  onPageChanged: (index) => setState(() => _index = index),
                  itemBuilder: (context, index) => _VideoTile(
                    video: items[index],
                    active: index == _index,
                    onChanged: () => ref.invalidate(videosProvider),
                  ),
                ),
                Positioned(
                  top: 6,
                  left: 12,
                  child: IconButton(
                    color: Colors.white,
                    onPressed: () => context.pop(),
                    icon: const Icon(Icons.arrow_back_rounded),
                  ),
                ),
                Positioned(
                  top: 6,
                  right: 12,
                  child: IconButton(
                    color: Colors.white,
                    onPressed: () => _upload(context),
                    icon: const Icon(Icons.add_circle_outline, size: 28),
                  ),
                ),
              ],
            );
          },
        ),
      ),
    );
  }

  Future<void> _upload(BuildContext context) async {
    final picker = ImagePicker();
    final selected = await picker.pickVideo(
      source: ImageSource.gallery,
      maxDuration: const Duration(minutes: 5),
    );
    if (selected == null || !context.mounted) return;
    final description = TextEditingController();
    final submit = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (context) => Padding(
        padding: EdgeInsets.fromLTRB(
          20,
          20,
          20,
          MediaQuery.viewInsetsOf(context).bottom + 20,
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text('رفع فيديو', style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: 6),
            Text(
              selected.name,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(color: AppColors.muted),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: description,
              maxLength: 2000,
              maxLines: 3,
              decoration: const InputDecoration(labelText: 'الوصف'),
            ),
            const SizedBox(height: 12),
            FilledButton(
              onPressed: () => Navigator.pop(context, true),
              child: const Text('بدء الرفع'),
            ),
          ],
        ),
      ),
    );
    if (submit != true) {
      description.dispose();
      return;
    }
    if (!context.mounted) {
      description.dispose();
      return;
    }
    await Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => _VideoUploadProgress(
          file: selected,
          description: description.text.trim(),
        ),
      ),
    );
    description.dispose();
    ref.invalidate(videosProvider);
  }
}

class _VideoUploadProgress extends ConsumerStatefulWidget {
  const _VideoUploadProgress({required this.file, required this.description});
  final XFile file;
  final String description;
  @override
  ConsumerState<_VideoUploadProgress> createState() =>
      _VideoUploadProgressState();
}

class _VideoUploadProgressState extends ConsumerState<_VideoUploadProgress> {
  double _progress = 0;
  String? _status;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _upload());
  }

  Future<void> _upload() async {
    try {
      final MultipartFile videoFile = kIsWeb
          ? MultipartFile.fromBytes(
              await widget.file.readAsBytes(),
              filename: widget.file.name,
            )
          : await MultipartFile.fromFile(
              widget.file.path,
              filename: widget.file.name,
            );
      final form = FormData.fromMap({
        'video': videoFile,
        'description': widget.description,
        'visibility': 'public',
      });
      final data = await ref
          .read(apiClientProvider)
          .post(
            '/videos/upload',
            data: form,
            options: Options(
              sendTimeout: const Duration(minutes: 5),
              receiveTimeout: const Duration(minutes: 5),
            ),
            onSendProgress: (sent, total) {
              if (mounted && total > 0) {
                setState(() => _progress = sent / total);
              }
            },
          );
      if (mounted) {
        setState(
          () => _status = data is Map<String, dynamic>
              ? data['processing_status']?.toString() ??
                    data['status']?.toString()
              : 'غير معروف',
        );
      }
    } catch (error) {
      if (mounted) {
        final message = error.toString();
        final uploadMayHaveReachedServer =
            _progress >= 0.99 && message.contains('انتهت مهلة الاتصال');
        setState(
          () => _error = uploadMayHaveReachedServer
              ? 'اكتمل إرسال الملف لكن تأخر رد الخادم. قد يكون الفيديو اتسجل كمسودة؛ تأكد قبل إعادة رفعه.'
              : message,
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('رفع الفيديو')),
    body: Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(
              Icons.video_file_outlined,
              size: 56,
              color: AppColors.violet,
            ),
            const SizedBox(height: 18),
            if (_status == null && _error == null) ...[
              Text('جارٍ رفع ${widget.file.name}', textAlign: TextAlign.center),
              const SizedBox(height: 12),
              LinearProgressIndicator(value: _progress > 0 ? _progress : null),
              const SizedBox(height: 8),
              Text('${(_progress * 100).round()}%'),
            ],
            if (_status != null) ...[
              Text(
                'استجابة المعالجة: $_status',
                style: Theme.of(context).textTheme.titleMedium,
              ),
              const SizedBox(height: 8),
              const Text(
                'الفيديو محفوظ كمسودة. لن يظهر في الخلاصة حتى يؤكد الخادم معالجته ونشره.',
                textAlign: TextAlign.center,
                style: TextStyle(color: AppColors.muted),
              ),
            ],
            if (_error != null) ...[
              Text(
                _error!,
                textAlign: TextAlign.center,
                style: const TextStyle(color: Colors.red),
              ),
              const SizedBox(height: 14),
              FilledButton(
                onPressed: () {
                  setState(() {
                    _error = null;
                    _progress = 0;
                  });
                  _upload();
                },
                child: const Text('إعادة الرفع'),
              ),
            ],
            const SizedBox(height: 18),
            if (_status != null)
              FilledButton(
                onPressed: () => context.pop(),
                child: const Text('تم'),
              ),
          ],
        ),
      ),
    ),
  );
}

class _VideoTile extends ConsumerStatefulWidget {
  const _VideoTile({
    required this.video,
    required this.active,
    required this.onChanged,
  });
  final ShortVideo video;
  final bool active;
  final VoidCallback onChanged;
  @override
  ConsumerState<_VideoTile> createState() => _VideoTileState();
}

class _VideoTileState extends ConsumerState<_VideoTile> {
  VideoPlayerController? _controller;
  String? _error;
  bool _busy = false;
  bool _viewRecorded = false;

  @override
  void initState() {
    super.initState();
    if (widget.active) _initialize();
  }

  @override
  void didUpdateWidget(covariant _VideoTile oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.active != widget.active) {
      if (widget.active) {
        _initialize();
      } else {
        _controller?.pause();
        _controller?.dispose();
        _controller = null;
      }
    }
  }

  Future<void> _initialize() async {
    final url = widget.video.playbackUrl;
    if (url == null || url.isEmpty) {
      setState(() => _error = 'رابط تشغيل الفيديو غير متاح.');
      return;
    }
    try {
      final token = await ref.read(apiClientProvider).readToken();
      final controller = VideoPlayerController.networkUrl(
        _normalize(url),
        httpHeaders: {if (token != null) 'Authorization': 'Bearer $token'},
      );
      _controller = controller;
      await controller.initialize();
      if (!mounted) {
        await controller.dispose();
        return;
      }
      await controller.setLooping(true);
      await controller.play();
      setState(() {});
      if (!_viewRecorded) {
        _viewRecorded = true;
        unawaited(
          ref
              .read(apiClientProvider)
              .post('/videos/${widget.video.id}/views')
              .catchError((_) => null),
        );
      }
    } catch (_) {
      if (mounted) setState(() => _error = 'تعذر تشغيل هذا الفيديو من الخادم.');
    }
  }

  Uri _normalize(String raw) {
    final uri = Uri.parse(raw);
    if (!uri.hasScheme) {
      return Uri.parse(AppConfig.apiBaseUrl).resolve(raw);
    }
    if (uri.host == 'localhost' || uri.host == '127.0.0.1') {
      final base = Uri.parse(AppConfig.apiBaseUrl);
      return uri.replace(
        scheme: base.scheme,
        host: base.host,
        port: base.hasPort ? base.port : null,
      );
    }
    return uri;
  }

  @override
  void dispose() {
    _controller?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final controller = _controller;
    final activeController = controller;
    return Stack(
      fit: StackFit.expand,
      children: [
        ColoredBox(
          color: const Color(0xFF18151D),
          child:
              activeController != null && activeController.value.isInitialized
              ? GestureDetector(
                  onTap: () => activeController.value.isPlaying
                      ? activeController.pause()
                      : activeController.play(),
                  child: Center(
                    child: AspectRatio(
                      aspectRatio: activeController.value.aspectRatio,
                      child: VideoPlayer(activeController),
                    ),
                  ),
                )
              : Center(
                  child: _error == null
                      ? const CircularProgressIndicator(color: Colors.white)
                      : Text(
                          _error!,
                          style: const TextStyle(color: Colors.white),
                        ),
                ),
        ),
        Positioned(
          right: 14,
          bottom: 104,
          child: Column(
            children: [
              _VideoAction(
                icon: widget.video.liked
                    ? Icons.favorite
                    : Icons.favorite_border,
                label: '${widget.video.likeCount}',
                onTap: _like,
              ),
              _VideoAction(
                icon: Icons.chat_bubble_outline,
                label: '${widget.video.commentCount}',
                onTap: _comments,
              ),
              _VideoAction(
                icon: Icons.visibility_outlined,
                label: '${widget.video.viewCount}',
                onTap: null,
              ),
              _VideoAction(
                icon: Icons.share_outlined,
                label: 'مشاركة',
                onTap: _share,
              ),
              _VideoAction(
                icon: Icons.flag_outlined,
                label: 'إبلاغ',
                onTap: _report,
              ),
            ],
          ),
        ),
        Positioned(
          left: 20,
          right: 84,
          bottom: 30,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                '@${widget.video.username}',
                style: const TextStyle(
                  color: Colors.white,
                  fontWeight: FontWeight.w800,
                ),
              ),
              if ((widget.video.description ?? '').isNotEmpty)
                Text(
                  widget.video.description!,
                  maxLines: 3,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(color: Colors.white),
                ),
            ],
          ),
        ),
      ],
    );
  }

  Future<void> _like() async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      final api = ref.read(apiClientProvider);
      await (widget.video.liked
          ? api.delete('/videos/${widget.video.id}/likes')
          : api.post('/videos/${widget.video.id}/likes'));
      widget.onChanged();
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _share() async {
    try {
      await ref
          .read(apiClientProvider)
          .post('/videos/${widget.video.id}/shares');
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('تم تسجيل المشاركة لدى الخادم.')),
        );
      }
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  Future<void> _report() async {
    try {
      await ref
          .read(apiClientProvider)
          .post(
            '/videos/${widget.video.id}/reports',
            data: {'reason_code': 'other'},
          );
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('تم إرسال البلاغ للمراجعة.')),
        );
      }
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  Future<void> _comments() async {
    final api = ref.read(apiClientProvider);
    List<Map<String, dynamic>> comments = [];
    String? loadError;
    try {
      final page = await api.getPage(
        '/videos/${widget.video.id}/comments',
        query: {'per_page': 50},
      );
      comments = page.items.whereType<Map<String, dynamic>>().toList();
    } catch (error) {
      loadError = error.toString();
    }
    if (!mounted) return;
    final input = TextEditingController();
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (context) => Padding(
        padding: EdgeInsets.fromLTRB(
          18,
          18,
          18,
          MediaQuery.viewInsetsOf(context).bottom + 16,
        ),
        child: SizedBox(
          height: 390,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text('التعليقات', style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 10),
              Expanded(
                child: loadError != null
                    ? Text(loadError)
                    : comments.isEmpty
                    ? const EmptyContent(title: 'لا توجد تعليقات بعد')
                    : ListView(
                        children: comments
                            .map(
                              (comment) => ListTile(
                                title: Text(
                                  comment['username']?.toString() ?? 'مستخدم',
                                ),
                                subtitle: Text(
                                  comment['body']?.toString() ?? '',
                                ),
                              ),
                            )
                            .toList(),
                      ),
              ),
              Row(
                children: [
                  Expanded(
                    child: TextField(
                      controller: input,
                      maxLength: 2000,
                      decoration: const InputDecoration(
                        hintText: 'اكتب تعليقًا',
                        counterText: '',
                      ),
                    ),
                  ),
                  IconButton.filled(
                    onPressed: () async {
                      final body = input.text.trim();
                      if (body.isEmpty) return;
                      try {
                        await api.post(
                          '/videos/${widget.video.id}/comments',
                          data: {'body': body},
                        );
                        input.clear();
                        if (context.mounted) Navigator.pop(context);
                        widget.onChanged();
                      } catch (error) {
                        if (context.mounted) {
                          ScaffoldMessenger.of(context).showSnackBar(
                            SnackBar(content: Text(error.toString())),
                          );
                        }
                      }
                    },
                    icon: const Icon(Icons.send_rounded),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
    input.dispose();
  }
}

class _VideoAction extends StatelessWidget {
  const _VideoAction({
    required this.icon,
    required this.label,
    required this.onTap,
  });
  final IconData icon;
  final String label;
  final VoidCallback? onTap;
  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 16),
    child: Column(
      children: [
        IconButton(
          onPressed: onTap,
          color: Colors.white,
          iconSize: 29,
          icon: Icon(icon),
        ),
        Text(label, style: const TextStyle(color: Colors.white, fontSize: 12)),
      ],
    ),
  );
}
