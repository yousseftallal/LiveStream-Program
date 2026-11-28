import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:live_social_app/features/auth/presentation/auth_screens.dart';

void main() {
  testWidgets('password recovery validates email before calling the API', (
    tester,
  ) async {
    await tester.pumpWidget(
      const ProviderScope(child: MaterialApp(home: ForgotPasswordScreen())),
    );

    await tester.tap(find.text('إرسال الرمز'));
    await tester.pump();

    expect(find.text('أدخل بريدًا إلكترونيًا صحيحًا'), findsOneWidget);
    expect(find.text('رمز التحقق من البريد'), findsNothing);
  });
}
