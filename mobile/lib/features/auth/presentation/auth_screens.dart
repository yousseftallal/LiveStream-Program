import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../data/auth_providers.dart';
import '../../home/home_providers.dart';

class SplashScreen extends ConsumerStatefulWidget {
  const SplashScreen({super.key});

  @override
  ConsumerState<SplashScreen> createState() => _SplashScreenState();
}

class _SplashScreenState extends ConsumerState<SplashScreen> {
  Timer? _minimumSplashTimer;
  bool _minimumSplashElapsed = false;
  bool _imageSettled = false;
  bool _navigationScheduled = false;
  String? _settledImageKey;

  @override
  void initState() {
    super.initState();
    _minimumSplashTimer = Timer(const Duration(milliseconds: 1600), () {
      if (!mounted) return;
      setState(() => _minimumSplashElapsed = true);
    });
  }

  @override
  void dispose() {
    _minimumSplashTimer?.cancel();
    super.dispose();
  }

  void _settleImage(String key) {
    if (_settledImageKey == key) return;
    _settledImageKey = key;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      setState(() => _imageSettled = true);
    });
  }

  void _navigateWhenReady(
    AsyncValue<dynamic> session,
    AsyncValue<Map<String, dynamic>?> advertisement,
  ) {
    if (_navigationScheduled ||
        !_minimumSplashElapsed ||
        !_imageSettled ||
        session.isLoading ||
        session.hasError ||
        advertisement.isLoading) {
      return;
    }

    final userSession = session.asData?.value;
    _navigationScheduled = true;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      context.go(userSession == null ? '/login' : '/explore');
    });
  }

  @override
  Widget build(BuildContext context) {
    final session = ref.watch(authControllerProvider);
    final advertisement = ref.watch(startupAdvertisementProvider);
    final imageUrl = advertisement.asData?.value?['image_url']?.toString();
    final hasImage = imageUrl != null && imageUrl.isNotEmpty;

    if (!hasImage && !advertisement.isLoading) {
      _settleImage('fallback');
    } else if (hasImage && _settledImageKey != imageUrl) {
      _imageSettled = false;
    }
    _navigateWhenReady(session, advertisement);

    return Scaffold(
      backgroundColor: AppColors.ink,
      body: Stack(
        fit: StackFit.expand,
        children: [
          const _StartupBackdrop(),
          if (hasImage)
            Image.network(
              imageUrl,
              fit: BoxFit.cover,
              frameBuilder: (context, child, frame, wasSynchronouslyLoaded) {
                if (frame != null || wasSynchronouslyLoaded) {
                  _settleImage(imageUrl);
                  return child;
                }
                return const _StartupBackdrop();
              },
              errorBuilder: (context, error, stackTrace) {
                _settleImage('failed:$imageUrl');
                return const _StartupBackdrop();
              },
            ),
          const Positioned.fill(
            child: DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: [Colors.transparent, Color(0xCC17151C)],
                  stops: [0.48, 1],
                ),
              ),
            ),
          ),
          SafeArea(
            child: Align(
              alignment: Alignment.bottomCenter,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(28, 24, 28, 36),
                child: session.hasError
                    ? Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const Icon(
                            Icons.wifi_off_rounded,
                            size: 28,
                            color: Colors.white,
                          ),
                          const SizedBox(height: 10),
                          const Text(
                            'تعذر استعادة جلسة الدخول من الخادم. افحص الاتصال أو سجّل الدخول من جديد.',
                            textAlign: TextAlign.center,
                            style: TextStyle(color: Colors.white),
                          ),
                          const SizedBox(height: 12),
                          FilledButton(
                            onPressed: () =>
                                ref.invalidate(authControllerProvider),
                            child: const Text('إعادة المحاولة'),
                          ),
                          const SizedBox(height: 6),
                          TextButton.icon(
                            onPressed: () async {
                              await ref
                                  .read(authControllerProvider.notifier)
                                  .clearSavedSession();
                              if (!context.mounted) return;
                              context.go('/login');
                            },
                            style: TextButton.styleFrom(
                              foregroundColor: Colors.white,
                            ),
                            icon: const Icon(Icons.login_rounded),
                            label: const Text('تسجيل الدخول من جديد'),
                          ),
                        ],
                      )
                    : Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const SizedBox.square(
                            dimension: 22,
                            child: CircularProgressIndicator(
                              strokeWidth: 2.5,
                              color: Colors.white,
                            ),
                          ),
                          const SizedBox(width: 12),
                          Text(
                            hasImage ? 'جارٍ تجهيز التطبيق' : 'ميدان',
                            style: const TextStyle(
                              color: Colors.white,
                              fontSize: 16,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ],
                      ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _StartupBackdrop extends StatelessWidget {
  const _StartupBackdrop();

  @override
  Widget build(BuildContext context) {
    return const DecoratedBox(
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [Color(0xFF6258E8), Color(0xFFB65AE5), Color(0xFFEF4F91)],
        ),
      ),
      child: Center(
        child: Icon(Icons.live_tv_rounded, size: 76, color: Colors.white70),
      ),
    );
  }
}

class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _form = GlobalKey<FormState>();
  final _identifier = TextEditingController();
  final _password = TextEditingController();
  bool _showPassword = false;
  String _identifierMode = 'username';

  @override
  void dispose() {
    _identifier.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    await ref
        .read(authControllerProvider.notifier)
        .login(_identifier.text, _password.text);
  }

  @override
  Widget build(BuildContext context) {
    final auth = ref.watch(authControllerProvider);
    final appearance = ref.watch(startupAdvertisementProvider).asData?.value;
    final backgroundUrl = appearance?['login_background_url']?.toString();

    return Scaffold(
      backgroundColor: AppColors.ink,
      body: Stack(
        fit: StackFit.expand,
        children: [
          _AuthBackdrop(imageUrl: backgroundUrl),
          SafeArea(
            child: LayoutBuilder(
              builder: (context, constraints) => SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(24, 16, 24, 20),
                child: ConstrainedBox(
                  constraints: BoxConstraints(
                    minHeight: (constraints.maxHeight - 36)
                        .clamp(0, 10000)
                        .toDouble(),
                  ),
                  child: Center(
                    child: ConstrainedBox(
                      constraints: const BoxConstraints(maxWidth: 460),
                      child: IntrinsicHeight(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                const SizedBox(width: 8),
                                TextButton(
                                  onPressed: () =>
                                      context.push('/forgot-password'),
                                  style: TextButton.styleFrom(
                                    foregroundColor: Colors.white,
                                  ),
                                  child: const Text('تحتاج مساعدة؟'),
                                ),
                              ],
                            ),
                            const SizedBox(height: 8),
                            const _BrandMark(),
                            const SizedBox(height: 10),
                            const Text(
                              'ميدان',
                              textAlign: TextAlign.center,
                              style: TextStyle(
                                color: Colors.white,
                                fontSize: 32,
                                fontWeight: FontWeight.w900,
                              ),
                            ),
                            const SizedBox(height: 4),
                            const Text(
                              'كل بث يقرّب المسافات',
                              textAlign: TextAlign.center,
                              style: TextStyle(
                                color: Colors.white70,
                                fontSize: 14,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                            const Spacer(),
                            Text(
                              'أهلًا بعودتك',
                              style: Theme.of(context).textTheme.headlineSmall
                                  ?.copyWith(color: Colors.white),
                              textAlign: TextAlign.right,
                            ),
                            const SizedBox(height: 5),
                            const Text(
                              'سجّل الدخول وابدأ التواصل مع مجتمع ميدان',
                              textAlign: TextAlign.right,
                              style: TextStyle(
                                color: Colors.white70,
                                fontSize: 13,
                              ),
                            ),
                            const SizedBox(height: 14),
                            _LoginMethodSelector(
                              selected: _identifierMode,
                              onSelected: (mode) =>
                                  setState(() => _identifierMode = mode),
                            ),
                            const SizedBox(height: 12),
                            Form(
                              key: _form,
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.stretch,
                                children: [
                                  TextFormField(
                                    controller: _identifier,
                                    keyboardType: switch (_identifierMode) {
                                      'email' => TextInputType.emailAddress,
                                      'phone' => TextInputType.phone,
                                      _ => TextInputType.text,
                                    },
                                    textInputAction: TextInputAction.next,
                                    autofillHints: const [
                                      AutofillHints.username,
                                      AutofillHints.email,
                                      AutofillHints.telephoneNumber,
                                    ],
                                    decoration: InputDecoration(
                                      labelText: switch (_identifierMode) {
                                        'email' => 'البريد الإلكتروني',
                                        'phone' => 'رقم الهاتف',
                                        _ =>
                                          'اسم المستخدم أو البريد الإلكتروني',
                                      },
                                      prefixIcon: Icon(
                                        switch (_identifierMode) {
                                          'email' => Icons.mail_outline_rounded,
                                          'phone' => Icons.phone_iphone_rounded,
                                          _ => Icons.person_outline_rounded,
                                        },
                                      ),
                                      fillColor: Colors.white,
                                    ),
                                    validator: (value) =>
                                        (value == null || value.trim().isEmpty)
                                        ? 'أدخل بيانات تسجيل الدخول'
                                        : null,
                                  ),
                                  const SizedBox(height: 10),
                                  TextFormField(
                                    controller: _password,
                                    obscureText: !_showPassword,
                                    textInputAction: TextInputAction.done,
                                    onFieldSubmitted: (_) => _submit(),
                                    autofillHints: const [
                                      AutofillHints.password,
                                    ],
                                    decoration: InputDecoration(
                                      labelText: 'كلمة المرور',
                                      prefixIcon: const Icon(
                                        Icons.lock_outline_rounded,
                                      ),
                                      suffixIcon: IconButton(
                                        onPressed: () => setState(
                                          () => _showPassword = !_showPassword,
                                        ),
                                        icon: Icon(
                                          _showPassword
                                              ? Icons.visibility_off
                                              : Icons.visibility,
                                        ),
                                      ),
                                      fillColor: Colors.white,
                                    ),
                                    validator: (value) =>
                                        (value == null || value.isEmpty)
                                        ? 'أدخل كلمة المرور'
                                        : null,
                                  ),
                                ],
                              ),
                            ),
                            Align(
                              alignment: Alignment.centerLeft,
                              child: TextButton(
                                onPressed: () =>
                                    context.push('/forgot-password'),
                                style: TextButton.styleFrom(
                                  foregroundColor: Colors.white,
                                ),
                                child: const Text('نسيت كلمة المرور؟'),
                              ),
                            ),
                            if (auth.hasError)
                              _InlineError(message: auth.error.toString()),
                            const SizedBox(height: 5),
                            FilledButton(
                              onPressed: auth.isLoading ? null : _submit,
                              style: FilledButton.styleFrom(
                                backgroundColor: Colors.white,
                                foregroundColor: AppColors.violet,
                                minimumSize: const Size.fromHeight(58),
                                shape: const StadiumBorder(),
                              ),
                              child: auth.isLoading
                                  ? const SizedBox.square(
                                      dimension: 22,
                                      child: CircularProgressIndicator(
                                        strokeWidth: 2,
                                      ),
                                    )
                                  : const Text(
                                      'تسجيل الدخول',
                                      style: TextStyle(fontSize: 17),
                                    ),
                            ),
                            const SizedBox(height: 10),
                            TextButton(
                              onPressed: () => context.push('/register'),
                              style: TextButton.styleFrom(
                                foregroundColor: Colors.white,
                              ),
                              child: const Text('إنشاء حساب جديد'),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _AuthBackdrop extends StatelessWidget {
  const _AuthBackdrop({this.imageUrl});

  final String? imageUrl;

  @override
  Widget build(BuildContext context) {
    final backgroundUrl = imageUrl;
    return Stack(
      fit: StackFit.expand,
      children: [
        const DecoratedBox(
          decoration: BoxDecoration(
            gradient: LinearGradient(
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
              colors: [Color(0xFF273A62), Color(0xFF5C55E8), Color(0xFF7C387E)],
            ),
          ),
        ),
        if (backgroundUrl != null && backgroundUrl.trim().isNotEmpty)
          Image.network(
            backgroundUrl,
            fit: BoxFit.cover,
            errorBuilder: (context, error, stackTrace) =>
                const SizedBox.expand(),
          ),
        const DecoratedBox(
          decoration: BoxDecoration(
            gradient: LinearGradient(
              begin: Alignment.topCenter,
              end: Alignment.bottomCenter,
              colors: [Color(0x660B1830), Color(0x4D15142B), Color(0xE6191627)],
              stops: [0, 0.42, 1],
            ),
          ),
        ),
      ],
    );
  }
}

class _LoginMethodSelector extends StatelessWidget {
  const _LoginMethodSelector({
    required this.selected,
    required this.onSelected,
  });

  final String selected;
  final ValueChanged<String> onSelected;

  @override
  Widget build(BuildContext context) => Row(
    children: [
      Expanded(
        child: _LoginMethodButton(
          label: 'اسم المستخدم',
          icon: Icons.person_outline_rounded,
          selected: selected == 'username',
          onPressed: () => onSelected('username'),
        ),
      ),
      const SizedBox(width: 9),
      Expanded(
        child: _LoginMethodButton(
          label: 'البريد',
          icon: Icons.mail_outline_rounded,
          selected: selected == 'email',
          onPressed: () => onSelected('email'),
        ),
      ),
      const SizedBox(width: 9),
      Expanded(
        child: _LoginMethodButton(
          label: 'الهاتف',
          icon: Icons.phone_iphone_rounded,
          selected: selected == 'phone',
          onPressed: () => onSelected('phone'),
        ),
      ),
    ],
  );
}

class _LoginMethodButton extends StatelessWidget {
  const _LoginMethodButton({
    required this.label,
    required this.icon,
    required this.selected,
    required this.onPressed,
  });

  final String label;
  final IconData icon;
  final bool selected;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    selected: selected,
    label: label,
    child: InkWell(
      onTap: onPressed,
      borderRadius: BorderRadius.circular(18),
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 10, horizontal: 4),
        decoration: BoxDecoration(
          color: selected ? Colors.white : Colors.white.withValues(alpha: .82),
          borderRadius: BorderRadius.circular(18),
          border: selected
              ? Border.all(color: AppColors.violet, width: 2)
              : null,
        ),
        child: Column(
          children: [
            Icon(
              icon,
              color: selected ? AppColors.violet : AppColors.ink,
              size: 22,
            ),
            const SizedBox(height: 3),
            Text(
              label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                color: AppColors.ink,
                fontSize: 11,
                fontWeight: selected ? FontWeight.w800 : FontWeight.w600,
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

class RegisterScreen extends ConsumerStatefulWidget {
  const RegisterScreen({super.key});

  @override
  ConsumerState<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends ConsumerState<RegisterScreen> {
  final _form = GlobalKey<FormState>();
  final _username = TextEditingController();
  final _displayName = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  DateTime? _birthDate;
  String _countryCode = 'EG';
  String? _gender;
  static const _countries = <String, String>{
    'EG': 'مصر 🇪🇬',
    'SA': 'السعودية 🇸🇦',
    'AE': 'الإمارات 🇦🇪',
    'IQ': 'العراق 🇮🇶',
    'JO': 'الأردن 🇯🇴',
    'MA': 'المغرب 🇲🇦',
    'KW': 'الكويت 🇰🇼',
  };

  String _registrationErrorMessage(Object error) {
    if (error is! ApiException || error.errors.isEmpty) {
      return error.toString();
    }

    const fieldLabels = <String, String>{
      'username': 'اسم المستخدم',
      'display_name': 'اللقب',
      'email': 'البريد الإلكتروني',
      'password': 'كلمة المرور',
      'birth_date': 'تاريخ الميلاد',
      'country_code': 'الدولة',
      'gender': 'النوع',
    };
    final messages = <String>[];
    for (final entry in error.errors.entries) {
      final raw = entry.value is List
          ? (entry.value as List).map((value) => value.toString()).join(' ')
          : entry.value.toString();
      final normalized = raw.toLowerCase();
      final message = switch (entry.key) {
        'username' when normalized.contains('taken') =>
          'اسم المستخدم مستخدم بالفعل، اختر اسمًا آخر.',
        'username' =>
          'استخدم 3 إلى 32 حرفًا أو رقمًا أو _ أو - في اسم المستخدم.',
        'email' when normalized.contains('taken') =>
          'البريد الإلكتروني مستخدم بالفعل.',
        'email' => 'أدخل بريدًا إلكترونيًا صحيحًا وغير مستخدم.',
        'password' when normalized.contains('confirmed') =>
          'تأكيد كلمة المرور غير مطابق.',
        'password' => 'استخدم 10 أحرف على الأقل، مع حرف كبير وحرف صغير ورقم.',
        'display_name' => 'اللقب مطلوب ويجب ألا يتجاوز 80 حرفًا.',
        'birth_date' => 'اختر تاريخ ميلاد صحيحًا وليس في المستقبل.',
        'country_code' => 'اختر دولة صحيحة.',
        'gender' => 'اختر النوع.',
        _ => '$raw (${fieldLabels[entry.key] ?? entry.key})',
      };
      messages.add(message);
    }

    return 'راجع البيانات التالية:\n• ${messages.join('\n• ')}';
  }

  @override
  void dispose() {
    _username.dispose();
    _displayName.dispose();
    _email.dispose();
    _password.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    await ref
        .read(authControllerProvider.notifier)
        .register(
          username: _username.text,
          displayName: _displayName.text,
          email: _email.text,
          password: _password.text,
          passwordConfirmation: _confirm.text,
          birthDate: _formatBirthDate(_birthDate!),
          countryCode: _countryCode,
          gender: _gender!,
        );
  }

  @override
  Widget build(BuildContext context) {
    final auth = ref.watch(authControllerProvider);
    return Scaffold(
      backgroundColor: Colors.white,
      body: SafeArea(
        top: false,
        child: SingleChildScrollView(
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 520),
              child: Column(
                children: [
                  _RegistrationHero(onBack: () => context.pop()),
                  Transform.translate(
                    offset: const Offset(0, -30),
                    child: Container(
                      width: double.infinity,
                      padding: const EdgeInsets.fromLTRB(24, 22, 24, 30),
                      decoration: const BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.vertical(
                          top: Radius.circular(30),
                        ),
                      ),
                      child: Form(
                        key: _form,
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Text(
                              'بيانات حسابك',
                              style: Theme.of(context).textTheme.headlineSmall,
                              textAlign: TextAlign.right,
                            ),
                            const SizedBox(height: 4),
                            const Text(
                              'املأ بياناتك لتبدأ رحلتك في ميدان',
                              textAlign: TextAlign.right,
                              style: TextStyle(color: AppColors.muted),
                            ),
                            const SizedBox(height: 18),
                            _field(
                              _displayName,
                              'اللقب',
                              Icons.badge_outlined,
                              min: 1,
                            ),
                            const SizedBox(height: 11),
                            _field(
                              _username,
                              'اسم المستخدم',
                              Icons.alternate_email_rounded,
                              min: 3,
                            ),
                            const SizedBox(height: 11),
                            _birthDateField(context),
                            const SizedBox(height: 11),
                            DropdownButtonFormField<String>(
                              initialValue: _countryCode,
                              decoration: const InputDecoration(
                                labelText: 'الدولة',
                                prefixIcon: Icon(Icons.public_rounded),
                              ),
                              items: _countries.entries
                                  .map(
                                    (country) => DropdownMenuItem(
                                      value: country.key,
                                      child: Text(country.value),
                                    ),
                                  )
                                  .toList(),
                              onChanged: (countryCode) {
                                if (countryCode != null) {
                                  setState(() => _countryCode = countryCode);
                                }
                              },
                            ),
                            const SizedBox(height: 11),
                            _genderField(),
                            const SizedBox(height: 11),
                            _field(
                              _email,
                              'البريد الإلكتروني',
                              Icons.mail_outline_rounded,
                              keyboard: TextInputType.emailAddress,
                            ),
                            const SizedBox(height: 11),
                            _field(
                              _password,
                              'كلمة المرور (10 أحرف، كبير وصغير ورقم)',
                              Icons.lock_outline_rounded,
                              secret: true,
                              min: 10,
                              passwordPolicy: true,
                            ),
                            const SizedBox(height: 11),
                            _field(
                              _confirm,
                              'تأكيد كلمة المرور',
                              Icons.lock_reset_rounded,
                              secret: true,
                              matches: _password,
                            ),
                            if (auth.hasError) ...[
                              const SizedBox(height: 12),
                              _InlineError(
                                message: _registrationErrorMessage(auth.error!),
                              ),
                            ],
                            const SizedBox(height: 18),
                            FilledButton(
                              onPressed: auth.isLoading ? null : _submit,
                              style: FilledButton.styleFrom(
                                minimumSize: const Size.fromHeight(56),
                                shape: const StadiumBorder(),
                              ),
                              child: auth.isLoading
                                  ? const SizedBox.square(
                                      dimension: 22,
                                      child: CircularProgressIndicator(
                                        strokeWidth: 2,
                                      ),
                                    )
                                  : const Text('إنشاء الحساب'),
                            ),
                            const SizedBox(height: 10),
                            TextButton(
                              onPressed: () => context.pop(),
                              child: const Text('لديك حساب؟ سجّل الدخول'),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _birthDateField(BuildContext context) => FormField<DateTime>(
    validator: (_) => _birthDate == null ? 'اختر تاريخ الميلاد' : null,
    builder: (field) {
      final date = _birthDate;
      return InkWell(
        borderRadius: BorderRadius.circular(18),
        onTap: () async {
          final now = DateTime.now();
          final selected = await showDatePicker(
            context: context,
            initialDate: date ?? DateTime(now.year - 18, now.month, now.day),
            firstDate: DateTime(1900),
            lastDate: now,
            helpText: 'اختر تاريخ الميلاد',
            cancelText: 'إلغاء',
            confirmText: 'اختيار',
          );
          if (selected != null) {
            setState(() => _birthDate = selected);
            field.didChange(selected);
          }
        },
        child: InputDecorator(
          decoration: InputDecoration(
            labelText: 'تاريخ الميلاد',
            prefixIcon: const Icon(Icons.calendar_month_outlined),
            errorText: field.errorText,
          ),
          child: Align(
            alignment: Alignment.centerRight,
            child: Text(
              date == null ? 'اختر تاريخ ميلادك' : _formatBirthDate(date),
              style: TextStyle(
                color: date == null ? AppColors.muted : AppColors.ink,
              ),
            ),
          ),
        ),
      );
    },
  );

  Widget _genderField() => FormField<String>(
    validator: (_) => _gender == null ? 'اختر النوع' : null,
    builder: (field) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          'النوع',
          textAlign: TextAlign.right,
          style: Theme.of(context).textTheme.bodyMedium,
        ),
        const SizedBox(height: 7),
        Row(
          children: [
            Expanded(
              child: _GenderChoice(
                label: 'ذكر',
                icon: Icons.face_rounded,
                selected: _gender == 'male',
                onPressed: () {
                  setState(() => _gender = 'male');
                  field.didChange('male');
                },
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: _GenderChoice(
                label: 'أنثى',
                icon: Icons.face_3_rounded,
                selected: _gender == 'female',
                onPressed: () {
                  setState(() => _gender = 'female');
                  field.didChange('female');
                },
              ),
            ),
          ],
        ),
        if (field.errorText != null)
          Padding(
            padding: const EdgeInsets.only(top: 5, right: 12),
            child: Text(
              field.errorText!,
              style: TextStyle(
                color: Theme.of(context).colorScheme.error,
                fontSize: 12,
              ),
            ),
          ),
      ],
    ),
  );

  String _formatBirthDate(DateTime date) {
    final year = date.year.toString().padLeft(4, '0');
    final month = date.month.toString().padLeft(2, '0');
    final day = date.day.toString().padLeft(2, '0');

    return '$year-$month-$day';
  }

  Widget _field(
    TextEditingController controller,
    String label,
    IconData icon, {
    bool secret = false,
    int min = 1,
    TextInputType? keyboard,
    TextEditingController? matches,
    bool passwordPolicy = false,
  }) => TextFormField(
    controller: controller,
    obscureText: secret,
    keyboardType: keyboard,
    decoration: InputDecoration(labelText: label, prefixIcon: Icon(icon)),
    validator: (value) {
      final text = value ?? '';
      if (passwordPolicy) {
        if (text.length < min) return 'كلمة المرور يجب ألا تقل عن 10 أحرف';
        if (!RegExp(r'[a-z]').hasMatch(text) ||
            !RegExp(r'[A-Z]').hasMatch(text) ||
            !RegExp(r'[0-9]').hasMatch(text)) {
          return 'أضف حرفًا كبيرًا وحرفًا صغيرًا ورقمًا إلى كلمة المرور';
        }
      } else if (text.trim().length < min) {
        return 'أدخل $label';
      }
      if (matches != null && text != matches.text) {
        return 'كلمتا المرور غير متطابقتين';
      }
      if (keyboard == TextInputType.emailAddress && !text.contains('@')) {
        return 'أدخل بريدًا إلكترونيًا صحيحًا';
      }
      return null;
    },
  );
}

class _RegistrationHero extends StatelessWidget {
  const _RegistrationHero({required this.onBack});

  final VoidCallback onBack;

  @override
  Widget build(BuildContext context) => ClipPath(
    clipper: const _RegistrationHeaderClipper(),
    child: Container(
      height: 310,
      decoration: const BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [Color(0xFF4D50D9), Color(0xFF6758EC), Color(0xFF744FE2)],
        ),
      ),
      child: SafeArea(
        child: Stack(
          children: [
            Positioned(
              top: 20,
              left: 20,
              child: IconButton(
                onPressed: onBack,
                tooltip: 'رجوع',
                icon: const Icon(Icons.arrow_forward, color: Colors.white),
              ),
            ),
            const Positioned(
              top: 52,
              right: 28,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Text(
                    'ميدان',
                    style: TextStyle(
                      color: Colors.white,
                      fontSize: 31,
                      fontWeight: FontWeight.w900,
                    ),
                  ),
                  Text(
                    'انضم إلى مجتمع البث المباشر',
                    style: TextStyle(
                      color: Colors.white70,
                      fontSize: 13,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
              ),
            ),
            Positioned(
              bottom: 68,
              left: 0,
              right: 0,
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  _HeroAvatar(
                    background: const Color(0xFF32C9D5),
                    icon: Icons.graphic_eq_rounded,
                    size: 86,
                    rotation: -.12,
                  ),
                  const SizedBox(width: 28),
                  _HeroAvatar(
                    background: const Color(0xFFFFC55B),
                    icon: Icons.mic_rounded,
                    size: 106,
                    rotation: .08,
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

class _HeroAvatar extends StatelessWidget {
  const _HeroAvatar({
    required this.background,
    required this.icon,
    required this.size,
    required this.rotation,
  });

  final Color background;
  final IconData icon;
  final double size;
  final double rotation;

  @override
  Widget build(BuildContext context) => Transform.rotate(
    angle: rotation,
    child: Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: background,
        shape: BoxShape.circle,
        border: Border.all(color: Colors.white.withValues(alpha: .8), width: 3),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: .15),
            blurRadius: 20,
            offset: const Offset(0, 9),
          ),
        ],
      ),
      child: Icon(icon, color: Colors.white, size: size * .53),
    ),
  );
}

class _RegistrationHeaderClipper extends CustomClipper<Path> {
  const _RegistrationHeaderClipper();

  @override
  Path getClip(Size size) => Path()
    ..lineTo(0, size.height - 48)
    ..cubicTo(
      size.width * .28,
      size.height - 4,
      size.width * .56,
      size.height - 16,
      size.width,
      size.height - 76,
    )
    ..lineTo(size.width, 0)
    ..close();

  @override
  bool shouldReclip(covariant _RegistrationHeaderClipper oldClipper) => false;
}

class _GenderChoice extends StatelessWidget {
  const _GenderChoice({
    required this.label,
    required this.icon,
    required this.selected,
    required this.onPressed,
  });

  final String label;
  final IconData icon;
  final bool selected;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    selected: selected,
    label: label,
    child: InkWell(
      onTap: onPressed,
      borderRadius: BorderRadius.circular(24),
      child: Container(
        height: 62,
        decoration: BoxDecoration(
          color: selected ? const Color(0xFFEAF9FF) : AppColors.canvas,
          borderRadius: BorderRadius.circular(24),
          border: Border.all(
            color: selected ? const Color(0xFF32B7E7) : Colors.transparent,
            width: 1.5,
          ),
        ),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Icon(
              icon,
              color: selected ? const Color(0xFF1689C8) : AppColors.muted,
            ),
            const SizedBox(width: 8),
            Text(
              label,
              style: TextStyle(
                color: selected ? const Color(0xFF1689C8) : AppColors.ink,
                fontWeight: FontWeight.w800,
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

class ForgotPasswordScreen extends ConsumerStatefulWidget {
  const ForgotPasswordScreen({super.key});

  @override
  ConsumerState<ForgotPasswordScreen> createState() =>
      _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends ConsumerState<ForgotPasswordScreen> {
  final _email = TextEditingController();
  final _code = TextEditingController();
  final _password = TextEditingController();
  final _confirmation = TextEditingController();
  bool _sending = false;
  bool _requested = false;
  bool _done = false;
  String? _message;
  String? _error;

  @override
  void dispose() {
    _email.dispose();
    _code.dispose();
    _password.dispose();
    _confirmation.dispose();
    super.dispose();
  }

  Future<void> _requestCode() async {
    if (!_email.text.contains('@')) {
      setState(() => _error = 'أدخل بريدًا إلكترونيًا صحيحًا');
      return;
    }
    setState(() {
      _sending = true;
      _error = null;
      _message = null;
    });
    try {
      await ref
          .read(apiClientProvider)
          .post(
            '/auth/password/reset/request',
            data: {'email': _email.text.trim()},
          );
      setState(
        () => _message =
            'إذا كان الحساب متاحًا، ستصل تعليمات إعادة التعيين عبر البريد.',
      );
      setState(() => _requested = true);
    } catch (error) {
      setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _resetPassword() async {
    final password = _password.text;
    if (_code.text.trim().length != 6 ||
        int.tryParse(_code.text.trim()) == null) {
      setState(() => _error = 'أدخل الرمز المكوّن من 6 أرقام.');
      return;
    }
    if (password.length < 10 ||
        !RegExp(r'[a-z]').hasMatch(password) ||
        !RegExp(r'[A-Z]').hasMatch(password) ||
        !RegExp(r'[0-9]').hasMatch(password)) {
      setState(
        () => _error = 'كلمة المرور تحتاج 10 أحرف على الأقل، وحرفًا كبيرًا وصغيرًا ورقمًا.',
      );
      return;
    }
    if (password != _confirmation.text) {
      setState(() => _error = 'تأكيد كلمة المرور غير مطابق.');
      return;
    }
    setState(() {
      _sending = true;
      _error = null;
      _message = null;
    });
    try {
      await ref
          .read(apiClientProvider)
          .post(
            '/auth/password/reset',
            data: {
              'email': _email.text.trim(),
              'code': _code.text.trim(),
              'password': password,
              'password_confirmation': _confirmation.text,
            },
          );
      setState(() {
        _done = true;
        _message = 'تم تغيير كلمة المرور. سجّل الدخول بكلمة المرور الجديدة.';
      });
    } catch (error) {
      setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('استعادة كلمة المرور')),
    body: Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Text(
            'أدخل بريدك المسجل وسنطلب من الخادم إرسال تعليمات الاستعادة.',
          ),
          const SizedBox(height: 18),
          TextField(
            controller: _email,
            enabled: !_requested,
            keyboardType: TextInputType.emailAddress,
            decoration: const InputDecoration(
              labelText: 'البريد الإلكتروني',
              prefixIcon: Icon(Icons.mail_outline),
            ),
          ),
          if (_requested && !_done) ...[
            const SizedBox(height: 14),
            TextField(
              controller: _code,
              keyboardType: TextInputType.number,
              maxLength: 6,
              decoration: const InputDecoration(
                labelText: 'رمز التحقق من البريد',
                prefixIcon: Icon(Icons.pin_outlined),
              ),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _password,
              obscureText: true,
              decoration: const InputDecoration(
                labelText: 'كلمة المرور الجديدة',
                prefixIcon: Icon(Icons.lock_outline),
              ),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _confirmation,
              obscureText: true,
              decoration: const InputDecoration(
                labelText: 'تأكيد كلمة المرور',
                prefixIcon: Icon(Icons.lock_reset_rounded),
              ),
            ),
          ],
          if (_message != null)
            Padding(
              padding: const EdgeInsets.only(top: 14),
              child: Text(
                _message!,
                style: const TextStyle(color: Colors.green),
              ),
            ),
          if (_error != null)
            Padding(
              padding: const EdgeInsets.only(top: 14),
              child: _InlineError(message: _error!),
            ),
          const SizedBox(height: 16),
          if (_done)
            FilledButton(
              onPressed: () => context.go('/login'),
              child: const Text('العودة لتسجيل الدخول'),
            )
          else
            FilledButton(
              onPressed: _sending
                  ? null
                  : _requested
                  ? _resetPassword
                  : _requestCode,
              child: _sending
                  ? const CircularProgressIndicator()
                  : Text(_requested ? 'تغيير كلمة المرور' : 'إرسال الرمز'),
            ),
        ],
      ),
    ),
  );
}

class _BrandMark extends StatelessWidget {
  const _BrandMark();

  @override
  Widget build(BuildContext context) => Center(
    child: Container(
      width: 78,
      height: 78,
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          colors: [AppColors.violet, AppColors.pink],
        ),
        borderRadius: BorderRadius.circular(26),
      ),
      child: const Icon(
        Icons.graphic_eq_rounded,
        color: Colors.white,
        size: 42,
      ),
    ),
  );
}

class _InlineError extends StatelessWidget {
  const _InlineError({required this.message});
  final String message;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(12),
    decoration: BoxDecoration(
      color: const Color(0xFFFFEDF2),
      borderRadius: BorderRadius.circular(14),
    ),
    child: Text(message, style: const TextStyle(color: Color(0xFFAC254F))),
  );
}
