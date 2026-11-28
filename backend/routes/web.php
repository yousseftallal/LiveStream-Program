<?php

use App\Http\Controllers\Admin\AccessControlController;
use App\Http\Controllers\Admin\AgencyController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\Admin\GiftController;
use App\Http\Controllers\Admin\GroupRoomController;
use App\Http\Controllers\Admin\HomeBannerController;
use App\Http\Controllers\Admin\HostApplicationController;
use App\Http\Controllers\Admin\LiveRoomController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\PkBattleController;
use App\Http\Controllers\Admin\RankingController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\ShortVideoController;
use App\Http\Controllers\Admin\StartupAdvertisementController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WithdrawalController;
use App\Http\Controllers\Admin\WithdrawalMethodController;
use App\Http\Controllers\PublicStorageController;
use App\Http\Middleware\SetAdminLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::get('storage/{path}', PublicStorageController::class)
    ->where('path', '.*')
    ->name('storage.public');

Route::prefix('admin')->name('admin.')->middleware(SetAdminLocale::class)->group(function (): void {
    Route::post('language', function (Request $request) {
        $validated = $request->validate([
            'locale' => ['required', 'in:ar,en'],
        ]);

        $request->session()->put('admin_locale', $validated['locale']);

        return redirect()->back();
    })->name('language');

    Route::middleware('guest:admin')->group(function (): void {
        Route::get('login', [AuthController::class, 'create'])->name('login');
        Route::post('login', [AuthController::class, 'store'])->middleware('throttle:admin-login')->name('login.store');
        Route::get('mfa', [AuthController::class, 'mfaChallenge'])->name('mfa.challenge');
        Route::post('mfa', [AuthController::class, 'completeMfa'])->middleware('throttle:admin-mfa')->name('mfa.complete');
    });

    Route::middleware('auth:admin')->group(function (): void {
        Route::post('logout', [AuthController::class, 'destroy'])->name('logout');
        Route::get('security', [SecurityController::class, 'index'])->name('security.index');
        Route::post('security/mfa/setup', [SecurityController::class, 'beginMfa'])->middleware('throttle:admin-password')->name('security.mfa.setup');
        Route::post('security/mfa/enable', [SecurityController::class, 'enableMfa'])->middleware('throttle:admin-password')->name('security.mfa.enable');
        Route::delete('security/mfa', [SecurityController::class, 'disableMfa'])->middleware('throttle:admin-password')->name('security.mfa.disable');
        Route::post('security/mfa/recovery-codes', [SecurityController::class, 'regenerateRecoveryCodes'])->middleware('throttle:admin-password')->name('security.mfa.recovery-codes');
        Route::get('password', [AuthController::class, 'editPassword'])->name('password.edit');
        Route::put('password', [AuthController::class, 'updatePassword'])->middleware('throttle:admin-password')->name('password.update');
        Route::get('/', [DashboardController::class, 'index'])->middleware('admin.permission:*')->name('dashboard');
        Route::get('users', [UserController::class, 'index'])->middleware('admin.permission:users.read')->name('users.index');
        Route::get('users/{userId}', [UserController::class, 'show'])->middleware('admin.permission:users.read')->name('users.show');
        Route::patch('users/{userId}/profile', [UserController::class, 'updateProfile'])->middleware('admin.permission:users.manage')->name('users.profile');
        Route::patch('users/{userId}/status', [UserController::class, 'updateStatus'])->middleware('admin.permission:users.manage')->name('users.status');
        Route::get('live-rooms', [LiveRoomController::class, 'index'])->middleware('admin.permission:users.read')->name('live-rooms.index');
        Route::get('live-rooms/{roomId}', [LiveRoomController::class, 'show'])->middleware('admin.permission:users.read')->name('live-rooms.show');
        Route::post('live-rooms/{roomId}/moderate', [LiveRoomController::class, 'moderate'])->middleware('admin.permission:moderation.actions.create')->name('live-rooms.moderate');
        Route::post('live-rooms/{roomId}/viewers/{userId}/moderate', [LiveRoomController::class, 'moderateViewer'])->middleware('admin.permission:moderation.actions.create')->name('live-rooms.viewers.moderate');
        Route::get('group-rooms', [GroupRoomController::class, 'index'])->middleware('admin.permission:users.read')->name('group-rooms.index');
        Route::get('group-rooms/{roomId}', [GroupRoomController::class, 'show'])->middleware('admin.permission:users.read')->name('group-rooms.show');
        Route::post('group-rooms/{roomId}/moderate', [GroupRoomController::class, 'moderate'])->middleware('admin.permission:moderation.actions.create')->name('group-rooms.moderate');
        Route::post('group-rooms/{roomId}/participants/{userId}/moderate', [GroupRoomController::class, 'moderateParticipant'])->middleware('admin.permission:moderation.actions.create')->name('group-rooms.participants.moderate');
        Route::get('pk-battles', [PkBattleController::class, 'index'])->middleware('admin.permission:users.read')->name('pk-battles.index');
        Route::get('pk-battles/{battleId}', [PkBattleController::class, 'show'])->middleware('admin.permission:users.read')->name('pk-battles.show');
        Route::post('pk-battles/{battleId}/cancel', [PkBattleController::class, 'cancel'])->middleware('admin.permission:moderation.actions.create')->name('pk-battles.cancel');
        Route::get('gifts', [GiftController::class, 'index'])->middleware('admin.permission:users.read')->name('gifts.index');
        Route::post('gifts', [GiftController::class, 'store'])->middleware('admin.permission:settings.manage')->name('gifts.store');
        Route::patch('gifts/{giftId}', [GiftController::class, 'update'])->middleware('admin.permission:settings.manage')->name('gifts.update');
        Route::get('startup-advertisements', [StartupAdvertisementController::class, 'index'])->middleware('admin.permission:settings.manage')->name('startup-advertisements.index');
        Route::post('startup-advertisements', [StartupAdvertisementController::class, 'store'])->middleware(['admin.permission:settings.manage', 'throttle:admin-write'])->name('startup-advertisements.store');
        Route::patch('startup-advertisements/{advertisementId}', [StartupAdvertisementController::class, 'update'])->middleware(['admin.permission:settings.manage', 'throttle:admin-write'])->name('startup-advertisements.update');
        Route::get('home-banners', [HomeBannerController::class, 'index'])->middleware('admin.permission:settings.manage')->name('home-banners.index');
        Route::post('home-banners', [HomeBannerController::class, 'store'])->middleware(['admin.permission:settings.manage', 'throttle:admin-write'])->name('home-banners.store');
        Route::patch('home-banners/{bannerId}', [HomeBannerController::class, 'update'])->whereNumber('bannerId')->middleware(['admin.permission:settings.manage', 'throttle:admin-write'])->name('home-banners.update');
        Route::post('gift-categories', [GiftController::class, 'storeCategory'])->middleware('admin.permission:settings.manage')->name('gift-categories.store');
        Route::patch('gift-categories/{categoryId}', [GiftController::class, 'updateCategory'])->middleware('admin.permission:settings.manage')->name('gift-categories.update');
        Route::post('gift-animations', [GiftController::class, 'storeAnimation'])->middleware('admin.permission:settings.manage')->name('gift-animations.store');
        Route::get('finance', [FinanceController::class, 'index'])->middleware('admin.permission:finance.read')->name('finance.index');
        Route::get('finance/payments/{paymentId}', [FinanceController::class, 'payment'])->middleware('admin.permission:finance.read')->name('finance.payments.show');
        Route::get('finance/transactions/{transactionId}', [FinanceController::class, 'transaction'])->middleware('admin.permission:finance.read')->name('finance.transactions.show');
        Route::get('analytics', [AnalyticsController::class, 'index'])->middleware('admin.permission:finance.read')->name('analytics.index');
        Route::get('analytics/export', [AnalyticsController::class, 'export'])->middleware('admin.permission:finance.read')->name('analytics.export');
        Route::post('finance/adjustments', [FinanceController::class, 'adjust'])->middleware('admin.permission:finance.adjustments.create')->name('finance.adjustments.store');
        Route::post('coin-packages', [FinanceController::class, 'storePackage'])->middleware('admin.permission:settings.manage')->name('coin-packages.store');
        Route::patch('coin-packages/{packageId}', [FinanceController::class, 'updatePackage'])->middleware('admin.permission:settings.manage')->name('coin-packages.update');
        Route::get('withdrawals', [WithdrawalController::class, 'index'])->middleware('admin.permission:finance.withdrawals.review')->name('withdrawals.index');
        Route::post('withdrawals/{withdrawalId}/review', [WithdrawalController::class, 'review'])->middleware('admin.permission:finance.withdrawals.review')->name('withdrawals.review');
        Route::post('withdrawals/{withdrawalId}/settle', [WithdrawalController::class, 'settle'])->middleware('admin.permission:finance.withdrawals.review')->name('withdrawals.settle');
        Route::get('withdrawal-methods', [WithdrawalMethodController::class, 'index'])->middleware('admin.permission:finance.withdrawals.review')->name('withdrawal-methods.index');
        Route::post('withdrawal-methods/{methodId}/review', [WithdrawalMethodController::class, 'review'])->middleware('admin.permission:finance.withdrawals.review')->name('withdrawal-methods.review');
        Route::get('hosts/applications', [HostApplicationController::class, 'index'])->middleware('admin.permission:users.read')->name('hosts.index');
        Route::get('hosts/applications/{applicationId}/identity-photo', [HostApplicationController::class, 'identityPhoto'])->whereNumber('applicationId')->middleware('admin.permission:users.manage')->name('hosts.identity-photo');
        Route::get('hosts/{userId}', [HostApplicationController::class, 'show'])->middleware('admin.permission:users.read')->name('hosts.show');
        Route::post('hosts/applications/{applicationId}/review', [HostApplicationController::class, 'review'])->middleware('admin.permission:users.manage')->name('hosts.review');
        Route::post('hosts/{userId}/status', [HostApplicationController::class, 'updateStatus'])->middleware('admin.permission:users.manage')->name('hosts.status');
        Route::get('reports', [ReportController::class, 'index'])->middleware('admin.permission:moderation.reports.review')->name('reports.index');
        Route::post('reports/{reportId}/review', [ReportController::class, 'review'])->middleware('admin.permission:moderation.reports.review')->name('reports.review');
        Route::get('videos', [ShortVideoController::class, 'index'])->middleware('admin.permission:moderation.reports.review')->name('videos.index');
        Route::get('videos/{postId}', [ShortVideoController::class, 'show'])->middleware('admin.permission:moderation.reports.review')->name('videos.show');
        Route::get('videos/{postId}/media/{mediaId}', [ShortVideoController::class, 'media'])->middleware('admin.permission:moderation.reports.review')->name('videos.media');
        Route::post('videos/{postId}/moderate', [ShortVideoController::class, 'moderate'])->middleware('admin.permission:moderation.actions.create')->name('videos.moderate');
        Route::post('videos/categories', [ShortVideoController::class, 'storeCategory'])->middleware('admin.permission:settings.manage')->name('videos.categories.store');
        Route::patch('videos/categories/{categoryId}', [ShortVideoController::class, 'updateCategory'])->middleware('admin.permission:settings.manage')->name('videos.categories.update');
        Route::get('agencies', [AgencyController::class, 'index'])->middleware('admin.permission:settings.manage')->name('agencies.index');
        Route::get('agencies/{agencyId}', [AgencyController::class, 'show'])->middleware('admin.permission:settings.manage')->name('agencies.show');
        Route::post('agencies/{agencyId}/review', [AgencyController::class, 'review'])->middleware('admin.permission:settings.manage')->name('agencies.review');
        Route::post('agency-members/{membershipId}/review', [AgencyController::class, 'reviewMember'])->middleware('admin.permission:settings.manage')->name('agencies.members.review');
        Route::get('access-control', [AccessControlController::class, 'index'])->middleware('admin.permission:*')->name('access-control.index');
        Route::post('access-control/roles', [AccessControlController::class, 'storeRole'])->middleware('admin.permission:*')->name('access-control.roles.store');
        Route::delete('access-control/roles/{roleId}', [AccessControlController::class, 'destroyRole'])->middleware('admin.permission:*')->name('access-control.roles.destroy');
        Route::patch('access-control/roles/{roleId}/permissions', [AccessControlController::class, 'updatePermissions'])->middleware('admin.permission:*')->name('access-control.roles.permissions');
        Route::post('access-control/admins', [AccessControlController::class, 'storeAdmin'])->middleware('admin.permission:*')->name('access-control.admins.store');
        Route::patch('access-control/admins/{adminId}/roles', [AccessControlController::class, 'updateAdminRoles'])->middleware('admin.permission:*')->name('access-control.admins.roles');
        Route::patch('access-control/admins/{adminId}/status', [AccessControlController::class, 'updateAdminStatus'])->middleware('admin.permission:*')->name('access-control.admins.status');
        Route::get('settings', [SettingsController::class, 'index'])->middleware('admin.permission:settings.manage')->name('settings.index');
        Route::put('settings/financial', [SettingsController::class, 'update'])->middleware('admin.permission:settings.manage')->name('settings.financial.update');
        Route::put('settings/features', [SettingsController::class, 'updateFeatures'])->middleware('admin.permission:settings.manage')->name('settings.features.update');
        Route::post('settings/login-background', [SettingsController::class, 'updateLoginBackground'])->middleware(['admin.permission:settings.manage', 'throttle:admin-write'])->name('settings.login-background.update');
        Route::get('notifications', [NotificationController::class, 'index'])->middleware('admin.permission:settings.manage')->name('notifications.index');
        Route::post('notifications', [NotificationController::class, 'send'])->middleware(['admin.permission:settings.manage', 'throttle:admin-write'])->name('notifications.send');
        Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('admin.permission:settings.manage')->name('audit-logs.index');
        Route::get('audit-logs/export', [AuditLogController::class, 'export'])->middleware('admin.permission:settings.manage')->name('audit-logs.export');
        Route::get('rankings', [RankingController::class, 'index'])->middleware('admin.permission:users.read')->name('rankings.index');
        Route::post('rankings/levels', [RankingController::class, 'storeLevel'])->middleware('admin.permission:settings.manage')->name('rankings.levels.store');
        Route::put('rankings/levels/{levelId}', [RankingController::class, 'updateLevel'])->middleware('admin.permission:settings.manage')->name('rankings.levels.update');
        Route::post('rankings/levels/{levelId}/rewards', [RankingController::class, 'storeReward'])->middleware('admin.permission:settings.manage')->name('rankings.rewards.store');
        Route::delete('rankings/levels/{levelId}/rewards/{rewardId}', [RankingController::class, 'destroyReward'])->middleware('admin.permission:settings.manage')->name('rankings.rewards.destroy');
    });
});
