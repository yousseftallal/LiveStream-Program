import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import 'core/theme/app_theme.dart';
import 'features/auth/data/auth_providers.dart';
import 'features/auth/presentation/auth_screens.dart';
import 'features/home/presentation/app_shell.dart';
import 'features/home/presentation/chat_screen.dart';
import 'features/home/presentation/explore_screen.dart';
import 'features/home/presentation/feed_screen.dart';
import 'features/home/presentation/live_room_screen.dart';
import 'features/home/presentation/messages_screen.dart';
import 'features/home/presentation/party_screen.dart';
import 'features/home/presentation/profile_screen.dart';
import 'features/home/presentation/remote_screens.dart';
import 'features/home/presentation/videos_screen.dart';
import 'features/live/presentation/broadcast_request_screen.dart';
import 'features/live/data/live_room.dart';

final appRouterProvider = Provider<GoRouter>((ref) {
  final router = GoRouter(
    initialLocation: '/',
    redirect: (context, state) {
      final auth = ref.read(authControllerProvider);
      final path = state.uri.path;
      final public =
          path == '/' ||
          path == '/login' ||
          path == '/register' ||
          path == '/forgot-password';
      // Keep public auth screens mounted while login or registration is in
      // flight so their progress and API errors stay visible. Protected routes
      // still return to the splash screen during session restoration.
      if (auth.isLoading && !public) return '/';
      if (auth.hasError && !public) return '/';
      final signedIn = auth.asData?.value != null;
      if (!signedIn && !public) return '/login';
      if (signedIn &&
          (path == '/login' ||
              path == '/register' ||
              path == '/forgot-password')) {
        return '/explore';
      }
      return null;
    },
    routes: [
      GoRoute(path: '/', builder: (context, state) => const SplashScreen()),
      GoRoute(path: '/login', builder: (context, state) => const LoginScreen()),
      GoRoute(
        path: '/register',
        builder: (context, state) => const RegisterScreen(),
      ),
      GoRoute(
        path: '/forgot-password',
        builder: (context, state) => const ForgotPasswordScreen(),
      ),
      StatefulShellRoute.indexedStack(
        builder: (context, state, navigationShell) =>
            AppShell(navigationShell: navigationShell),
        branches: [
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/explore',
                builder: (context, state) => const ExploreScreen(),
                routes: [
                  GoRoute(
                    path: 'live/:id',
                    builder: (context, state) =>
                        LiveRoomScreen(room: state.extra as LiveRoom?),
                  ),
                  GoRoute(
                    path: 'search',
                    builder: (context, state) => const SearchScreen(),
                  ),
                ],
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/messages',
                builder: (context, state) => const MessagesScreen(),
                routes: [
                  GoRoute(
                    path: ':conversationId',
                    builder: (context, state) => ChatScreen(
                      conversationId:
                          int.tryParse(
                            state.pathParameters['conversationId'] ?? '',
                          ) ??
                          0,
                      conversation: state.extra as Map<String, dynamic>?,
                    ),
                  ),
                ],
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/feed',
                builder: (context, state) => const FeedScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/party',
                builder: (context, state) => const PartyScreen(),
                routes: [
                  GoRoute(
                    path: 'room/:id',
                    builder: (context, state) => GroupRoomScreen(
                      room: state.extra as Map<String, dynamic>?,
                    ),
                  ),
                ],
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/profile',
                builder: (context, state) => const ProfileScreen(),
              ),
            ],
          ),
        ],
      ),
      GoRoute(
        path: '/videos',
        builder: (context, state) => const VideosScreen(),
      ),
      GoRoute(
        path: '/notifications',
        builder: (context, state) => const NotificationsScreen(),
      ),
      GoRoute(
        path: '/wallet',
        builder: (context, state) => const WalletScreen(),
      ),
      GoRoute(
        path: '/gifts',
        builder: (context, state) => GiftsScreen(
          receiverId: int.tryParse(
            state.uri.queryParameters['receiverId'] ?? '',
          ),
          roomId: int.tryParse(state.uri.queryParameters['roomId'] ?? ''),
        ),
      ),
      GoRoute(
        path: '/settings',
        builder: (context, state) => const SettingsScreen(),
      ),
      GoRoute(
        path: '/host',
        builder: (context, state) => const HostCenterScreen(),
      ),
      GoRoute(
        path: '/broadcast-request',
        builder: (context, state) => const BroadcastRequestScreen(),
      ),
      GoRoute(
        path: '/rankings',
        builder: (context, state) => RankingsScreen(
          initialType: state.extra is String
              ? state.extra! as String
              : 'host_gifts',
        ),
      ),
      GoRoute(
        path: '/user/:id',
        builder: (context, state) => UserProfileScreen(
          userId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
        ),
      ),
    ],
  );
  ref.listen(authControllerProvider, (previous, next) => router.refresh());
  ref.onDispose(router.dispose);
  return router;
});

class LiveSocialApp extends ConsumerWidget {
  const LiveSocialApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) => MaterialApp.router(
    title: 'ميدان',
    debugShowCheckedModeBanner: false,
    theme: buildAppTheme(),
    routerConfig: ref.watch(appRouterProvider),
    locale: const Locale('ar'),
    supportedLocales: const [Locale('ar'), Locale('en')],
    localizationsDelegates: const [
      GlobalMaterialLocalizations.delegate,
      GlobalWidgetsLocalizations.delegate,
      GlobalCupertinoLocalizations.delegate,
    ],
    builder: (context, child) => Directionality(
      textDirection: TextDirection.rtl,
      child: child ?? const SizedBox.shrink(),
    ),
  );
}
