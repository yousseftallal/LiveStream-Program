import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:live_social_app/core/widgets/async_content.dart';

void main() {
  testWidgets('empty state renders the supplied message', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: EmptyContent(
            title: 'لا توجد غرف مباشرة الآن',
            subtitle: 'ستظهر الغرف هنا.',
          ),
        ),
      ),
    );

    expect(find.text('لا توجد غرف مباشرة الآن'), findsOneWidget);
    expect(find.text('ستظهر الغرف هنا.'), findsOneWidget);
  });
}
