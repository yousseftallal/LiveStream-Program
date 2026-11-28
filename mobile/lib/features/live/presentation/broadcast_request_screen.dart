import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';

import '../../auth/data/auth_providers.dart';

final _broadcastRequirementsProvider =
    FutureProvider.autoDispose<Map<String, dynamic>>((ref) async {
      final data = await ref.watch(apiClientProvider).get('/hosts/status');
      if (data is! Map<String, dynamic> ||
          data['broadcast_requirements'] is! Map<String, dynamic>) {
        throw const FormatException('بيانات شروط البث غير مفهومة.');
      }
      return data['broadcast_requirements'] as Map<String, dynamic>;
    });

class BroadcastRequestScreen extends ConsumerStatefulWidget {
  const BroadcastRequestScreen({super.key});

  @override
  ConsumerState<BroadcastRequestScreen> createState() =>
      _BroadcastRequestScreenState();
}

class _BroadcastRequestScreenState
    extends ConsumerState<BroadcastRequestScreen> {
  bool _uploadingCover = false;

  @override
  Widget build(BuildContext context) {
    final requirements = ref.watch(_broadcastRequirementsProvider);

    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.transparent,
        centerTitle: true,
        toolbarHeight: 76,
        automaticallyImplyLeading: false,
        title: const Text(
          'طلب البث المباشر',
          style: TextStyle(fontSize: 24, fontWeight: FontWeight.w500),
        ),
        leading: IconButton(
          tooltip: 'رجوع',
          onPressed: () => context.pop(),
          icon: const Icon(Icons.arrow_forward_ios_rounded, size: 25),
        ),
        bottom: const PreferredSize(
          preferredSize: Size.fromHeight(1),
          child: Divider(height: 1, color: Color(0xFFECECEF)),
        ),
      ),
      body: Column(
        children: [
          Expanded(
            child: requirements.when(
              loading: () => const Center(
                child: CircularProgressIndicator(color: Color(0xFF6A6FE8)),
              ),
              error: (error, _) => _RequirementsError(
                error: error,
                onRetry: () => ref.invalidate(_broadcastRequirementsProvider),
              ),
              data: (data) => _requirementsList(context, data),
            ),
          ),
          requirements.whenOrNull(
                data: (data) => _startButton(context, data),
              ) ??
              const SizedBox(height: 112),
        ],
      ),
    );
  }

  Widget _requirementsList(BuildContext context, Map<String, dynamic> data) {
    final identity = _map(data['identity_verification']);
    final cover = _map(data['cover_image']);
    final wealth = _map(data['wealth_level']);
    final identityDone = identity['verified'] == true;
    final coverDone = cover['uploaded'] == true;
    final levelReady = wealth['configured'] == true;
    final wealthDone = wealth['reached'] == true;
    final currentLevel = _integer(wealth['current']);

    final identityMessage = switch (identity['status']?.toString()) {
      'approved' => 'تم اعتماد طلب المضيف بعد مراجعة الإدارة.',
      'submitted' || 'under_review' => 'طلب اعتماد المضيف قيد مراجعة الإدارة.',
      'rejected' => 'راجع ملاحظة الإدارة وقدّم طلب الاعتماد مرة أخرى.',
      'paused' || 'terminated' => 'راجع الإدارة لإعادة تفعيل اعتماد المضيف.',
      _ => 'أكمل طلب اعتماد المضيف والتحقق من الهوية أولًا.',
    };
    final coverMessage = coverDone
        ? 'تم رفع صورة الغلاف، ويمكنك تغييرها من هنا.'
        : 'ارفع صورة الغلاف التي ستظهر قبل بدء البث المباشر.';
    final wealthMessage = !levelReady
        ? 'المستويات غير مهيأة؛ يلزم إعداد المستوى 5 في لوحة الإدارة.'
        : 'مستواك الحالي $currentLevel؛ يلزم الوصول إلى المستوى 5 حسب مستويات الحساب المعرفة.';

    return ListView(
      padding: EdgeInsets.zero,
      children: [
        const Padding(
          padding: EdgeInsetsDirectional.fromSTEB(32, 45, 24, 22),
          child: Text(
            'شروط التطبيق للبث',
            textAlign: TextAlign.start,
            style: TextStyle(fontSize: 27, fontWeight: FontWeight.w700),
          ),
        ),
        _RequirementRow(
          title: 'التحقق من الوجه',
          description: identityMessage,
          complete: identityDone,
          onTap: identityDone ? null : () => context.push('/host'),
        ),
        _RequirementRow(
          title: 'صورة مباشرة',
          description: _uploadingCover ? 'جارٍ رفع صورة الغلاف…' : coverMessage,
          complete: coverDone,
          busy: _uploadingCover,
          onTap: _uploadingCover ? null : _uploadCover,
        ),
        _RequirementRow(
          title: 'مستوى الثروة ≥ المستوى 5',
          description: wealthMessage,
          complete: wealthDone,
          onTap: () => context.push('/rankings', extra: 'user_level'),
          last: true,
        ),
      ],
    );
  }

  Widget _startButton(BuildContext context, Map<String, dynamic> data) {
    final canStart = data['can_start_live'] == true;

    return Container(
      width: double.infinity,
      color: const Color(0xFFF7F7F8),
      padding: const EdgeInsets.fromLTRB(24, 26, 24, 22),
      child: SizedBox(
        height: 76,
        child: FilledButton(
          onPressed: canStart ? () => context.push('/host') : null,
          style: ButtonStyle(
            backgroundColor: WidgetStateProperty.resolveWith((states) {
              if (states.contains(WidgetState.disabled)) {
                return const Color(0xFFB6B8F1);
              }
              return const Color(0xFF777BE9);
            }),
            foregroundColor: const WidgetStatePropertyAll(Colors.white),
            shape: const WidgetStatePropertyAll(StadiumBorder()),
            textStyle: const WidgetStatePropertyAll(
              TextStyle(fontSize: 24, fontWeight: FontWeight.w600),
            ),
          ),
          child: const Text('مباشر الآن'),
        ),
      ),
    );
  }

  Future<void> _uploadCover() async {
    final image = await ImagePicker().pickImage(
      source: ImageSource.gallery,
      imageQuality: 88,
      maxWidth: 1600,
    );
    if (image == null || !mounted) return;

    setState(() => _uploadingCover = true);
    try {
      await ref
          .read(apiClientProvider)
          .post(
            '/me/live-cover',
            data: FormData.fromMap({
              'cover': await MultipartFile.fromFile(
                image.path,
                filename: image.name,
              ),
            }),
          );
      ref.invalidate(_broadcastRequirementsProvider);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('تم رفع صورة الغلاف بنجاح.')),
        );
      }
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    } finally {
      if (mounted) setState(() => _uploadingCover = false);
    }
  }

  Map<String, dynamic> _map(dynamic value) =>
      value is Map<String, dynamic> ? value : const <String, dynamic>{};

  int _integer(dynamic value) =>
      value is int ? value : int.tryParse('$value') ?? 0;
}

class _RequirementRow extends StatelessWidget {
  const _RequirementRow({
    required this.title,
    required this.description,
    required this.complete,
    required this.onTap,
    this.busy = false,
    this.last = false,
  });

  final String title;
  final String description;
  final bool complete;
  final bool busy;
  final VoidCallback? onTap;
  final bool last;

  @override
  Widget build(BuildContext context) => Column(
    children: [
      InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsetsDirectional.fromSTEB(28, 24, 30, 24),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              SizedBox(
                width: 54,
                child: Center(
                  child: busy
                      ? const SizedBox(
                          width: 28,
                          height: 28,
                          child: CircularProgressIndicator(strokeWidth: 2.5),
                        )
                      : Container(
                          width: 42,
                          height: 42,
                          decoration: BoxDecoration(
                            shape: BoxShape.circle,
                            border: Border.all(
                              color: complete
                                  ? const Color(0xFF48BFAF)
                                  : const Color(0xFF6667E8),
                              width: 2.5,
                            ),
                          ),
                          child: Icon(
                            complete
                                ? Icons.check_rounded
                                : Icons.arrow_forward_ios_rounded,
                            size: complete ? 23 : 21,
                            color: complete
                                ? const Color(0xFF48BFAF)
                                : const Color(0xFF6667E8),
                          ),
                        ),
                ),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    Text(
                      title,
                      textAlign: TextAlign.right,
                      style: const TextStyle(
                        fontSize: 23,
                        fontWeight: FontWeight.w500,
                        height: 1.35,
                      ),
                    ),
                    const SizedBox(height: 12),
                    Text(
                      description,
                      textAlign: TextAlign.right,
                      style: const TextStyle(
                        color: Color(0xFF9B9B9F),
                        fontSize: 18,
                        height: 1.55,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
      if (!last)
        const Divider(height: 1, thickness: 1, color: Color(0xFFF0F0F1)),
    ],
  );
}

class _RequirementsError extends StatelessWidget {
  const _RequirementsError({required this.error, required this.onRetry});

  final Object error;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(28),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(
            Icons.wifi_off_rounded,
            size: 42,
            color: Color(0xFF888894),
          ),
          const SizedBox(height: 14),
          const Text('تعذر تحميل شروط البث من الخادم.'),
          const SizedBox(height: 8),
          Text(
            error.toString(),
            textAlign: TextAlign.center,
            style: const TextStyle(color: Color(0xFF92929B)),
          ),
          const SizedBox(height: 18),
          OutlinedButton(
            onPressed: onRetry,
            child: const Text('إعادة المحاولة'),
          ),
        ],
      ),
    ),
  );
}
