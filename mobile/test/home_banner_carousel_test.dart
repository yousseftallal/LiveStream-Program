import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:live_social_app/features/home/home_providers.dart';
import 'package:live_social_app/features/home/presentation/explore_screen.dart';
import 'package:live_social_app/features/live/data/live_room.dart';

void main() {
  testWidgets('home banner advances left every three seconds', (tester) async {
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          homeBannersProvider.overrideWith(
            (ref) async => [
              {
                'id': 1,
                'title': 'First banner',
                'image_url': 'https://example.test/first.jpg',
              },
              {
                'id': 2,
                'title': 'Second banner',
                'image_url': 'https://example.test/second.jpg',
              },
            ],
          ),
          liveDiscoveryProvider.overrideWith(
            (ref, query) async => <LiveRoom>[],
          ),
        ],
        child: const MaterialApp(home: Scaffold(body: ExploreScreen())),
      ),
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 100));

    final carousel = find.byType(PageView);
    expect(carousel, findsOneWidget);
    final scrollable = find.descendant(
      of: carousel,
      matching: find.byType(Scrollable),
    );
    expect(tester.state<ScrollableState>(scrollable).position.pixels, 0);

    await tester.pump(const Duration(seconds: 3));
    await tester.pump(const Duration(milliseconds: 500));
    expect(
      tester.state<ScrollableState>(scrollable).position.pixels,
      greaterThan(0),
    );
  });

  testWidgets('floating Live button cycles through icon, LIVE, and PARTY', (
    tester,
  ) async {
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          homeBannersProvider.overrideWith(
            (ref) async => <Map<String, dynamic>>[],
          ),
          liveDiscoveryProvider.overrideWith(
            (ref, query) async => <LiveRoom>[],
          ),
        ],
        child: const MaterialApp(home: Scaffold(body: ExploreScreen())),
      ),
    );
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 100));

    expect(find.byIcon(Icons.videocam_rounded), findsOneWidget);
    expect(find.text('LIVE'), findsNothing);
    expect(find.text('PARTY'), findsNothing);

    await tester.pump(const Duration(seconds: 3));
    await tester.pump(const Duration(milliseconds: 250));
    expect(find.text('LIVE'), findsOneWidget);

    await tester.pump(const Duration(seconds: 3));
    await tester.pump(const Duration(milliseconds: 250));
    expect(find.text('LIVE'), findsNothing);
    expect(find.text('PARTY'), findsNothing);

    await tester.pump(const Duration(seconds: 3));
    await tester.pump(const Duration(milliseconds: 250));
    expect(find.text('PARTY'), findsOneWidget);
  });
}
