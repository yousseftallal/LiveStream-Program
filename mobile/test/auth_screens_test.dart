import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:live_social_app/features/auth/data/auth_providers.dart';
import 'package:live_social_app/features/auth/data/app_user.dart';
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

  testWidgets('registration explains the full password requirements', (
    tester,
  ) async {
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          authControllerProvider.overrideWith(_TestAuthController.new),
        ],
        child: const MaterialApp(home: RegisterScreen()),
      ),
    );
    await tester.pump();

    final passwordLabel = find.text('كلمة المرور (10 أحرف، كبير وصغير ورقم)');
    final passwordField = find.ancestor(
      of: passwordLabel,
      matching: find.byType(TextFormField),
    );
    await tester.ensureVisible(passwordField);
    await tester.enterText(passwordField, 'longpassword123');
    await tester.ensureVisible(find.text('إنشاء الحساب'));
    await tester.tap(find.text('إنشاء الحساب'));
    await tester.pump();

    expect(
      find.text('أضف حرفًا كبيرًا وحرفًا صغيرًا ورقمًا إلى كلمة المرور'),
      findsOneWidget,
    );
  });
}

class _TestAuthController extends AuthController {
  @override
  Future<AppSession?> build() async => null;
}
