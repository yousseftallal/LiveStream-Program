import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

class AppShell extends StatelessWidget {
  const AppShell({super.key, required this.navigationShell});

  final StatefulNavigationShell navigationShell;

  static const _destinations = <_NavDestination>[
    _NavDestination(branch: 0, icon: _NavGlyphKind.video, label: 'استكشف'),
    _NavDestination(branch: 3, icon: _NavGlyphKind.party, label: 'Party'),
    _NavDestination(branch: 2, icon: _NavGlyphKind.planet, label: 'الميدان'),
    _NavDestination(branch: 1, icon: _NavGlyphKind.messages, label: 'الرسائل'),
    _NavDestination(branch: 4, icon: _NavGlyphKind.bear, label: 'أنا'),
  ];

  @override
  Widget build(BuildContext context) {
    final selectedIndex = _destinations.indexWhere(
      (destination) => destination.branch == navigationShell.currentIndex,
    );

    return Scaffold(
      body: navigationShell,
      bottomNavigationBar: Container(
        color: Colors.white,
        child: SafeArea(
          top: false,
          child: SizedBox(
            height: 62,
            child: Row(
              children: [
                for (var index = 0; index < _destinations.length; index++)
                  Expanded(
                    child: _NavButton(
                      destination: _destinations[index],
                      selected: index == selectedIndex,
                      onTap: () => navigationShell.goBranch(
                        _destinations[index].branch,
                        initialLocation:
                            _destinations[index].branch ==
                            navigationShell.currentIndex,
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
}

class _NavDestination {
  const _NavDestination({
    required this.branch,
    required this.icon,
    required this.label,
  });

  final int branch;
  final _NavGlyphKind icon;
  final String label;
}

class _NavButton extends StatelessWidget {
  const _NavButton({
    required this.destination,
    required this.selected,
    required this.onTap,
  });

  final _NavDestination destination;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    selected: selected,
    label: destination.label,
    child: Tooltip(
      message: destination.label,
      child: InkResponse(
        onTap: onTap,
        radius: 28,
        child: Center(
          child: _NavGlyph(
            kind: destination.icon,
            color: selected ? const Color(0xFF111111) : const Color(0xFFD4D4DF),
          ),
        ),
      ),
    ),
  );
}

enum _NavGlyphKind { bear, messages, planet, party, video }

class _NavGlyph extends StatelessWidget {
  const _NavGlyph({required this.kind, required this.color});

  final _NavGlyphKind kind;
  final Color color;

  @override
  Widget build(BuildContext context) => CustomPaint(
    size: const Size(32, 32),
    painter: _NavGlyphPainter(kind, color),
  );
}

class _NavGlyphPainter extends CustomPainter {
  const _NavGlyphPainter(this.kind, this.color);

  final _NavGlyphKind kind;
  final Color color;

  @override
  void paint(Canvas canvas, Size size) {
    final fill = Paint()..color = color;
    final cutout = Paint()..color = Colors.white;
    final stroke = Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = 3.2
      ..strokeCap = StrokeCap.round
      ..strokeJoin = StrokeJoin.round;

    switch (kind) {
      case _NavGlyphKind.bear:
        canvas.drawCircle(const Offset(10, 8), 4.6, fill);
        canvas.drawCircle(const Offset(22, 8), 4.6, fill);
        final face = Path()
          ..moveTo(5.2, 15)
          ..cubicTo(5.2, 9.6, 9, 7.5, 16, 7.5)
          ..cubicTo(23, 7.5, 26.8, 9.6, 26.8, 15)
          ..lineTo(26.8, 22.2)
          ..cubicTo(26.8, 28.1, 22.5, 30.8, 16, 30.8)
          ..cubicTo(9.5, 30.8, 5.2, 28.1, 5.2, 22.2)
          ..close();
        canvas.drawPath(face, fill);
        canvas.drawCircle(const Offset(12, 18), 1.35, cutout);
        canvas.drawCircle(const Offset(20, 18), 1.35, cutout);
        canvas.drawOval(const Rect.fromLTWH(12.1, 21.2, 7.8, 4), cutout);
      case _NavGlyphKind.messages:
        final bubble = Path()
          ..moveTo(7, 4.5)
          ..quadraticBezierTo(3, 4.5, 3, 9)
          ..lineTo(3, 21)
          ..quadraticBezierTo(3, 25, 7, 25)
          ..lineTo(9, 25)
          ..lineTo(8, 30)
          ..lineTo(15, 25)
          ..lineTo(25, 25)
          ..quadraticBezierTo(29, 25, 29, 21)
          ..lineTo(29, 9)
          ..quadraticBezierTo(29, 4.5, 25, 4.5)
          ..close();
        canvas.drawPath(bubble, fill);
        canvas.drawCircle(const Offset(11, 13), 1.25, cutout);
        canvas.drawCircle(const Offset(21, 13), 1.25, cutout);
        final smile = Path()
          ..moveTo(10, 17)
          ..quadraticBezierTo(16, 23, 22, 17);
        canvas.drawPath(
          smile,
          Paint()
            ..color = Colors.white
            ..style = PaintingStyle.stroke
            ..strokeWidth = 1.8
            ..strokeCap = StrokeCap.round,
        );
      case _NavGlyphKind.planet:
        canvas.save();
        canvas.translate(16, 17);
        canvas.rotate(-.28);
        canvas.drawOval(
          Rect.fromCenter(center: Offset.zero, width: 30, height: 10),
          fill,
        );
        canvas.restore();
        canvas.drawCircle(const Offset(15, 15), 9.6, fill);
        canvas.drawCircle(const Offset(12, 12), 1.2, cutout);
      case _NavGlyphKind.party:
        final megaphone = Path()
          ..moveTo(5, 14)
          ..quadraticBezierTo(4, 12, 7, 10.7)
          ..lineTo(20, 6.5)
          ..quadraticBezierTo(23, 5.5, 23, 9)
          ..lineTo(23, 23)
          ..quadraticBezierTo(23, 26, 20, 25)
          ..lineTo(15, 23.4)
          ..lineTo(12.5, 29)
          ..quadraticBezierTo(11, 31, 9.5, 29.4)
          ..lineTo(7.5, 22)
          ..lineTo(6.5, 21.5)
          ..quadraticBezierTo(4, 20.5, 5, 18)
          ..close();
        canvas.drawPath(megaphone, fill);
        final sparkle = Path()
          ..moveTo(25, 3)
          ..lineTo(26.2, 7.1)
          ..lineTo(30, 8.5)
          ..lineTo(26.2, 9.8)
          ..lineTo(25, 14)
          ..lineTo(23.8, 9.8)
          ..lineTo(20, 8.5)
          ..lineTo(23.8, 7.1)
          ..close();
        canvas.drawPath(sparkle, fill);
        canvas.drawCircle(const Offset(27, 18), 1.5, fill);
      case _NavGlyphKind.video:
        canvas.drawRRect(
          RRect.fromRectAndRadius(
            const Rect.fromLTWH(3, 8, 26, 20),
            const Radius.circular(6),
          ),
          fill,
        );
        canvas.drawLine(const Offset(11, 6), const Offset(9, 2.5), stroke);
        canvas.drawLine(const Offset(21, 6), const Offset(23, 2.5), stroke);
        final play = Path()
          ..moveTo(14, 13)
          ..quadraticBezierTo(13, 12.5, 13, 14)
          ..lineTo(13, 22)
          ..quadraticBezierTo(13, 23.5, 14.5, 22.5)
          ..lineTo(21, 18.5)
          ..quadraticBezierTo(22.5, 17.5, 21, 16.5)
          ..close();
        canvas.drawPath(play, cutout);
    }
  }

  @override
  bool shouldRepaint(covariant _NavGlyphPainter oldDelegate) =>
      oldDelegate.kind != kind || oldDelegate.color != color;
}
