import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/async_content.dart';
import '../../live/data/live_room.dart';
import '../home_providers.dart';

class ExploreScreen extends ConsumerStatefulWidget {
  const ExploreScreen({super.key});

  @override
  ConsumerState<ExploreScreen> createState() => _ExploreScreenState();
}

class _ExploreScreenState extends ConsumerState<ExploreScreen> {
  String _filter = 'explore';
  String? _countryCode;

  static const _filters = <(String, String)>[
    ('following', 'المتابعين'),
    ('explore', 'استكشف'),
    ('for_you', 'من أجلك'),
    ('new', 'جديد'),
    ('nearby', 'قريب'),
  ];

  static const _countries = <(String, String?, String)>[
    ('رائج', null, '🔥'),
    ('الفلبين', 'PH', '🇵🇭'),
    ('نيبال', 'NP', '🇳🇵'),
    ('الهند', 'IN', '🇮🇳'),
    ('مصر', 'EG', '🇪🇬'),
  ];

  LiveDiscoveryQuery get _query => (filter: _filter, countryCode: _countryCode);

  @override
  Widget build(BuildContext context) {
    final query = _query;
    final rooms = ref.watch(liveDiscoveryProvider(query));

    return SafeArea(
      child: Stack(
        children: [
          const Positioned(
            top: 0,
            left: 0,
            right: 0,
            height: 220,
            child: DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topLeft,
                  end: Alignment.bottomRight,
                  colors: [
                    Color(0xFFDDE6FF),
                    Color(0xFFF6EAF2),
                    Color(0xFFF8F7FB),
                  ],
                ),
              ),
            ),
          ),
          RefreshIndicator(
            onRefresh: () => ref.refresh(liveDiscoveryProvider(query).future),
            child: CustomScrollView(
              physics: const AlwaysScrollableScrollPhysics(),
              slivers: [
                SliverToBoxAdapter(child: _buildTopBar()),
                SliverToBoxAdapter(child: _buildCountryFilters()),
                SliverToBoxAdapter(child: _buildFeatureLinks()),
                ...rooms.when(
                  loading: () => const [
                    SliverFillRemaining(
                      hasScrollBody: false,
                      child: Center(child: CircularProgressIndicator()),
                    ),
                  ],
                  error: (error, _) => [
                    SliverFillRemaining(
                      hasScrollBody: false,
                      child: AsyncErrorView(
                        error: error,
                        onRetry: () =>
                            ref.invalidate(liveDiscoveryProvider(query)),
                      ),
                    ),
                  ],
                  data: _buildRoomSlivers,
                ),
              ],
            ),
          ),
          Positioned(
            left: 16,
            bottom: 14,
            child: _LiveButton(onTap: () => context.push('/broadcast-request')),
          ),
        ],
      ),
    );
  }

  Widget _buildTopBar() => Padding(
    padding: const EdgeInsets.fromLTRB(10, 2, 12, 6),
    child: Row(
      children: [
        Expanded(
          child: SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              children: [
                for (final filter in _filters)
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 5),
                    child: InkWell(
                      borderRadius: BorderRadius.circular(10),
                      onTap: () => setState(() => _filter = filter.$1),
                      child: Padding(
                        padding: const EdgeInsets.symmetric(vertical: 8),
                        child: Text(
                          filter.$2,
                          style: TextStyle(
                            color: _filter == filter.$1
                                ? AppColors.ink
                                : const Color(0xFF96939F),
                            fontSize: _filter == filter.$1 ? 17 : 14,
                            fontWeight: _filter == filter.$1
                                ? FontWeight.w800
                                : FontWeight.w500,
                          ),
                        ),
                      ),
                    ),
                  ),
              ],
            ),
          ),
        ),
        IconButton(
          tooltip: 'بحث',
          visualDensity: VisualDensity.compact,
          onPressed: () => context.push('/explore/search'),
          icon: const Icon(Icons.search_rounded, size: 28),
        ),
        IconButton(
          tooltip: 'التصنيفات',
          visualDensity: VisualDensity.compact,
          onPressed: () => context.push('/rankings'),
          icon: const Icon(
            Icons.emoji_events_rounded,
            color: Color(0xFFFFB52E),
            size: 28,
          ),
        ),
      ],
    ),
  );

  Widget _buildCountryFilters() => SizedBox(
    height: 48,
    child: Row(
      children: [
        Expanded(
          child: ListView.separated(
            reverse: false,
            padding: const EdgeInsetsDirectional.only(start: 12, end: 4),
            scrollDirection: Axis.horizontal,
            itemCount: _countries.length,
            separatorBuilder: (_, _) => const SizedBox(width: 8),
            itemBuilder: (context, index) {
              final country = _countries[index];
              final selected = _countryCode == country.$2;
              return InkWell(
                borderRadius: BorderRadius.circular(24),
                onTap: () => setState(() => _countryCode = country.$2),
                child: AnimatedContainer(
                  duration: const Duration(milliseconds: 160),
                  padding: const EdgeInsets.symmetric(horizontal: 14),
                  decoration: BoxDecoration(
                    color: selected
                        ? AppColors.violet
                        : const Color(0xFFEDECF1),
                    borderRadius: BorderRadius.circular(24),
                  ),
                  child: Row(
                    children: [
                      Text(
                        country.$1,
                        style: TextStyle(
                          color: selected ? Colors.white : AppColors.muted,
                          fontSize: 14,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                      const SizedBox(width: 8),
                      Text(country.$3, style: const TextStyle(fontSize: 20)),
                    ],
                  ),
                ),
              );
            },
          ),
        ),
        IconButton(
          tooltip: 'عرض كل المناطق',
          visualDensity: VisualDensity.compact,
          onPressed: () => setState(() => _countryCode = null),
          icon: const Icon(Icons.keyboard_arrow_down_rounded, size: 29),
        ),
      ],
    ),
  );

  Widget _buildFeatureLinks() => Padding(
    padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
    child: Row(
      children: [
        Expanded(
          child: _FeatureCard(
            title: 'أشرف',
            icon: Icons.workspace_premium_rounded,
            colors: const [Color(0xFFFFC85B), Color(0xFFF79B34)],
            onTap: () => context.push('/rankings'),
          ),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: _FeatureCard(
            title: 'مركز النشاط',
            icon: Icons.auto_awesome_rounded,
            colors: const [Color(0xFF38B5F3), Color(0xFF378BEF)],
            onTap: () => context.push('/notifications'),
          ),
        ),
      ],
    ),
  );

  List<Widget> _buildRoomSlivers(List<LiveRoom> rooms) {
    if (rooms.isEmpty) {
      return [
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
            child: _PromotionBanner(),
          ),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 120),
            child: EmptyContent(
              title: _emptyTitle,
              subtitle: _emptySubtitle,
              icon: Icons.live_tv_outlined,
            ),
          ),
        ),
      ];
    }

    final firstCount = rooms.length < 4 ? rooms.length : 4;
    return [
      _roomGrid(rooms.take(firstCount).toList()),
      SliverToBoxAdapter(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 12),
          child: _PromotionBanner(),
        ),
      ),
      if (rooms.length > firstCount) _roomGrid(rooms.skip(firstCount).toList()),
      const SliverToBoxAdapter(child: SizedBox(height: 96)),
    ];
  }

  SliverPadding _roomGrid(List<LiveRoom> rooms) => SliverPadding(
    padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
    sliver: SliverGrid(
      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
        crossAxisCount: 2,
        crossAxisSpacing: 10,
        mainAxisSpacing: 10,
        childAspectRatio: 1.02,
      ),
      delegate: SliverChildBuilderDelegate(
        (context, index) => _RoomCard(room: rooms[index]),
        childCount: rooms.length,
      ),
    ),
  );

  String get _emptyTitle => switch (_filter) {
    'following' => 'لا توجد بثوث من الحسابات التي تتابعها',
    'for_you' => 'لا توجد بثوث مناسبة لك الآن',
    'new' => 'لا توجد بثوث جديدة خلال آخر 24 ساعة',
    'nearby' => 'لا توجد بثوث قريبة منك',
    _ => 'لا توجد غرف مباشرة الآن',
  };

  String get _emptySubtitle => _filter == 'nearby'
      ? 'أضف الدولة والمدينة من تعديل الملف الشخصي لعرض بثوث منطقتك.'
      : 'ستظهر البثوث هنا عندما يبدأ المضيفون البث.';
}

class _FeatureCard extends StatelessWidget {
  const _FeatureCard({
    required this.title,
    required this.icon,
    required this.colors,
    required this.onTap,
  });

  final String title;
  final IconData icon;
  final List<Color> colors;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Material(
    color: Colors.transparent,
    borderRadius: BorderRadius.circular(18),
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(18),
      child: Ink(
        height: 58,
        decoration: BoxDecoration(
          gradient: LinearGradient(colors: colors),
          borderRadius: BorderRadius.circular(18),
        ),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12),
          child: Row(
            children: [
              Icon(icon, color: Colors.white, size: 30),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  title,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  textAlign: TextAlign.center,
                  style: const TextStyle(
                    color: Colors.white,
                    fontSize: 17,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    ),
  );
}

class _PromotionBanner extends ConsumerStatefulWidget {
  const _PromotionBanner();

  @override
  ConsumerState<_PromotionBanner> createState() => _PromotionBannerState();
}

class _PromotionBannerState extends ConsumerState<_PromotionBanner> {
  final PageController _pageController = PageController();
  Timer? _rotationTimer;
  int _bannerCount = 0;
  int _currentIndex = 0;

  @override
  void initState() {
    super.initState();
    _rotationTimer = Timer.periodic(const Duration(seconds: 3), (_) {
      if (_bannerCount < 2 || !_pageController.hasClients) return;
      final currentPage = _pageController.page?.round() ?? _currentIndex;
      _pageController.animateToPage(
        (currentPage + 1) % _bannerCount,
        duration: const Duration(milliseconds: 450),
        curve: Curves.easeInOutCubic,
      );
    });
  }

  @override
  void dispose() {
    _rotationTimer?.cancel();
    _pageController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final banners = ref.watch(homeBannersProvider).asData?.value ?? const [];
    _bannerCount = banners.length;
    if (banners.isEmpty) {
      return ClipRRect(
        borderRadius: BorderRadius.circular(16),
        child: AspectRatio(
          aspectRatio: 3.58,
          child: Image.asset(
            'assets/discovery_banner.png',
            fit: BoxFit.cover,
            alignment: Alignment.center,
            semanticLabel: 'إعلان حفلة الهدايا المحظوظة',
          ),
        ),
      );
    }

    if (_currentIndex >= banners.length) _currentIndex = 0;

    return ClipRRect(
      borderRadius: BorderRadius.circular(16),
      child: AspectRatio(
        aspectRatio: 3.58,
        child: Stack(
          fit: StackFit.expand,
          children: [
            Directionality(
              textDirection: TextDirection.ltr,
              child: PageView.builder(
                controller: _pageController,
                itemCount: banners.length,
                onPageChanged: (index) {
                  if (mounted) setState(() => _currentIndex = index);
                },
                itemBuilder: (context, index) {
                  final banner = banners[index];
                  final imageUrl = banner['image_url']?.toString() ?? '';
                  final title = banner['title']?.toString() ?? 'إعلان';

                  return Semantics(
                    image: true,
                    label: title,
                    child: Image.network(
                      imageUrl,
                      fit: BoxFit.cover,
                      errorBuilder: (context, error, stackTrace) =>
                          const ColoredBox(
                            color: Color(0xFFECEAF3),
                            child: Center(
                              child: Icon(
                                Icons.image_not_supported_outlined,
                                color: Color(0xFF88839A),
                                size: 28,
                              ),
                            ),
                          ),
                    ),
                  );
                },
              ),
            ),
            if (banners.length > 1)
              Positioned(
                left: 0,
                right: 0,
                bottom: 7,
                child: IgnorePointer(
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      for (var index = 0; index < banners.length; index++)
                        AnimatedContainer(
                          duration: const Duration(milliseconds: 180),
                          margin: const EdgeInsets.symmetric(horizontal: 2),
                          width: index == _currentIndex ? 13 : 5,
                          height: 4,
                          decoration: BoxDecoration(
                            color: Colors.white.withValues(
                              alpha: index == _currentIndex ? 1 : .65,
                            ),
                            borderRadius: BorderRadius.circular(4),
                          ),
                        ),
                    ],
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _RoomCard extends StatelessWidget {
  const _RoomCard({required this.room});

  final LiveRoom room;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label:
        'غرفة مباشرة ${room.title}، المضيف ${room.hostName ?? 'غير معروف'}، ${room.viewerCount} مشاهد',
    child: InkWell(
      onTap: () => context.push('/explore/live/${room.id}', extra: room),
      borderRadius: BorderRadius.circular(16),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(16),
        child: Stack(
          fit: StackFit.expand,
          children: [
            if (room.coverUrl != null && room.coverUrl!.isNotEmpty)
              Image.network(
                room.coverUrl!,
                fit: BoxFit.cover,
                errorBuilder: (_, _, _) => const _RoomArtwork(),
              )
            else
              const _RoomArtwork(),
            const DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: [Colors.black26, Colors.transparent, Colors.black87],
                  stops: [0, .48, 1],
                ),
              ),
            ),
            Positioned(
              top: 8,
              right: 8,
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(
                  color: Colors.black38,
                  borderRadius: BorderRadius.circular(16),
                ),
                child: const Text(
                  'الدردشة',
                  style: TextStyle(color: Colors.white, fontSize: 10),
                ),
              ),
            ),
            Positioned(
              left: 8,
              bottom: 8,
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(
                  color: Colors.black38,
                  borderRadius: BorderRadius.circular(16),
                ),
                child: Row(
                  children: [
                    const Icon(Icons.visibility, color: Colors.white, size: 13),
                    const SizedBox(width: 4),
                    Text(
                      _formatCount(room.viewerCount),
                      style: const TextStyle(
                        color: Colors.white,
                        fontWeight: FontWeight.w700,
                        fontSize: 11,
                      ),
                    ),
                  ],
                ),
              ),
            ),
            Positioned(
              right: 9,
              bottom: 9,
              child: Text(
                '${room.hostCountryCode == 'EG' ? '🇪🇬 ' : ''}${room.hostName ?? room.title}',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                textDirection: TextDirection.rtl,
                style: const TextStyle(
                  color: Colors.white,
                  fontWeight: FontWeight.w800,
                  fontSize: 13,
                  shadows: [Shadow(color: Colors.black45, blurRadius: 6)],
                ),
              ),
            ),
          ],
        ),
      ),
    ),
  );

  String _formatCount(int count) {
    if (count >= 1000000) return '${(count / 1000000).toStringAsFixed(1)}م';
    if (count >= 1000) return '${(count / 1000).toStringAsFixed(1)}ألف';
    return '$count';
  }
}

class _RoomArtwork extends StatelessWidget {
  const _RoomArtwork();

  @override
  Widget build(BuildContext context) => const DecoratedBox(
    decoration: BoxDecoration(
      gradient: LinearGradient(
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
        colors: [Color(0xFFE6DDFB), Color(0xFFBDB4F0), Color(0xFF8177CC)],
      ),
    ),
    child: Center(
      child: Icon(Icons.sensors_rounded, size: 54, color: Colors.white70),
    ),
  );
}

class _LiveButton extends StatefulWidget {
  const _LiveButton({required this.onTap});

  final VoidCallback onTap;

  @override
  State<_LiveButton> createState() => _LiveButtonState();
}

class _LiveButtonState extends State<_LiveButton> {
  static const _labelPhases = <String?>[null, 'LIVE', null, 'PARTY'];

  Timer? _cycleTimer;
  bool _hovered = false;
  int _phase = 0;

  @override
  void initState() {
    super.initState();
    _cycleTimer = Timer.periodic(const Duration(seconds: 3), (_) {
      if (mounted) setState(() => _phase = (_phase + 1) % _labelPhases.length);
    });
  }

  @override
  void dispose() {
    _cycleTimer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final reduceMotion =
        MediaQuery.maybeOf(context)?.disableAnimations ?? false;
    final label = _hovered ? 'LIVE' : _labelPhases[_phase];
    final expanded = label != null;
    final animationDuration = reduceMotion
        ? Duration.zero
        : const Duration(milliseconds: 240);

    return Semantics(
      button: true,
      label: 'بدء بث مباشر',
      child: MouseRegion(
        cursor: SystemMouseCursors.click,
        onEnter: (_) => setState(() => _hovered = true),
        onExit: (_) => setState(() => _hovered = false),
        child: Material(
          color: Colors.transparent,
          borderRadius: BorderRadius.circular(30),
          elevation: 7,
          shadowColor: const Color(0x66E84490),
          child: InkWell(
            onTap: widget.onTap,
            borderRadius: BorderRadius.circular(30),
            child: TweenAnimationBuilder<double>(
              tween: Tween(begin: 54, end: expanded ? 126 : 54),
              duration: animationDuration,
              curve: Curves.easeOutCubic,
              builder: (context, width, child) => Ink(
                height: 52,
                width: width,
                padding: const EdgeInsets.symmetric(horizontal: 14),
                decoration: BoxDecoration(
                  gradient: const LinearGradient(
                    colors: [Color(0xFFFF559D), Color(0xFFE33D8D)],
                  ),
                  borderRadius: BorderRadius.circular(30),
                ),
                child: child,
              ),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  ClipRect(
                    child: AnimatedContainer(
                      duration: animationDuration,
                      curve: Curves.easeOutCubic,
                      width: expanded ? (label == 'PARTY' ? 52 : 42) : 0,
                      child: AnimatedOpacity(
                        duration: animationDuration,
                        opacity: expanded ? 1 : 0,
                        child: Text(
                          label ?? '',
                          maxLines: 1,
                          style: TextStyle(
                            color: Colors.white,
                            fontSize: 14,
                            fontWeight: FontWeight.w900,
                            letterSpacing: .5,
                          ),
                        ),
                      ),
                    ),
                  ),
                  AnimatedContainer(
                    duration: animationDuration,
                    width: expanded ? 6 : 0,
                  ),
                  const Icon(
                    Icons.videocam_rounded,
                    color: Colors.white,
                    size: 25,
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
