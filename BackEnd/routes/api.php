<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\MachineController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\QrController;
use App\Http\Controllers\RewardController;
use App\Http\Controllers\CashOutController;
use App\Http\Controllers\Admin\CashOutAdminController;
use App\Http\Controllers\Admin\LocationAdminController;

/*
|--------------------------------------------------------------------------
| API Routes - Reverse Vending Machine
|--------------------------------------------------------------------------
*/

// Public routes
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/send-otp', [AuthController::class, 'sendOtp']);
    Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);
    // Just hands back this server's real absolute URL for /auth/google/start
    // (see AuthController::googleRedirect docblock) — sets no cookie itself,
    // so no special middleware needed here.
    Route::get('/google/redirect', [AuthController::class, 'googleRedirect']);
    Route::post('/google/exchange', [AuthController::class, 'googleExchange']);
    Route::post('/refresh', [AuthController::class, 'refresh']);
});

// QR public endpoint (for RVM machine display)
Route::get('/qr/generate/{machineCode}', [QrController::class, 'generate']);
Route::get('/qr/status/{token}', [QrController::class, 'status'])->middleware('throttle:qr-status');

// Reward photo (stored in the database, see RewardItemImage)
Route::get('/reward-items/{id}/image', [RewardController::class, 'image'])->whereNumber('id');

// Voucher check page — the QR on a redeemed reward links here
Route::get('/vouchers/{code}', [RewardController::class, 'showVoucher']);

// Machine public info
// Landing page numbers (no personal data, cached 5 min).
Route::get('/carbon/sources', [\App\Http\Controllers\CarbonSourcesController::class, 'show']);
Route::get('/stats/public', [\App\Http\Controllers\PublicStatsController::class, 'show']);
Route::get('/machines', [MachineController::class, 'index']);
Route::get('/machines/{id}', [MachineController::class, 'show'])->whereNumber('id');
Route::get('/kiosk/machines/{code}', [MachineController::class, 'kiosk']);

Route::middleware('platform')->prefix('platform')->group(function () {
    Route::get('/locations', [\App\Http\Controllers\PlatformController::class, 'locations']);
    Route::get('/stats', [\App\Http\Controllers\PlatformController::class, 'stats']);
});

// Kiosk heartbeat: always needs a valid X-Machine-Key; records last seen + fault state.
Route::post('/hardware/heartbeat', [MachineController::class, 'heartbeat'])->middleware('machine.auth:required');

// Every /hardware/* route below goes through machine.auth: a valid
// X-Machine-Key identifies the machine (and counts as a heartbeat). Calls
// without one are only refused once MACHINE_AUTH_ENFORCE=true (config/rvm.php),
// so kiosks keep working until each has been given its key.
Route::middleware('machine.auth')->group(function () {

// Hardware-only actions (camera capture, AI classify, servo sort) — no login
// required, used by the kiosk's "Continue as Guest" flow so the physical
// machine still works for guests. No points/session records are created here;
// /hardware/classify does write one detection_logs row per classification, for
// exhibition accuracy review.
Route::post('/hardware/capture', [TransactionController::class, 'hardwareCapture']);
Route::post('/hardware/classify', [TransactionController::class, 'hardwareClassify']);
Route::post('/hardware/sort', [TransactionController::class, 'hardwareSort']);

// 2-bin compactor (DSME machine). /hardware/state reports profile "2bin",
// "legacy" (the 4-bin service is running) or "unavailable" (no answer), so
// the kiosk knows which flow to use.
Route::get('/hardware/state', [TransactionController::class, 'hardwareState']);
Route::post('/hardware/deposit', [TransactionController::class, 'hardwareDeposit'])->middleware('ops.pause');
Route::post('/hardware/flush', [TransactionController::class, 'hardwareFlush']);
Route::get('/hardware/flap-check', [TransactionController::class, 'hardwareFlapCheck']);

// Guest recycling_sessions/transactions rows, tied to the shared
// App\Models\User::guest() placeholder account so guest activity shows up in
// the admin dashboard's existing Transaction-based stats/charts alongside
// real logged-in sessions, without those queries needing to change.
Route::post('/hardware/session/start', [TransactionController::class, 'guestSessionStart'])->middleware('ops.pause');
Route::post('/hardware/session/complete', [TransactionController::class, 'guestSessionComplete'])->middleware('ops.pause');
Route::post('/hardware/session/end', [TransactionController::class, 'guestSessionEnd']);

}); // end machine.auth

// Protected routes (require auth or valid kiosk token)
Route::middleware(['kiosk.auth', 'idle.timeout', 'auth:sanctum', 'account.active', 'password.fresh'])->group(function () {

    // Auth
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/logout-all', [AuthController::class, 'logoutAll']);
    Route::get('/auth/me', [AuthController::class, 'me']);

    // QR scan (user scans RVM QR code)
    Route::post('/qr/scan', [QrController::class, 'scan']);

    // User profile
    Route::get('/user/profile', [UserController::class, 'profile']);
    Route::put('/user/profile', [UserController::class, 'updateProfile']);
    Route::put('/user/password', [UserController::class, 'updatePassword']);
    Route::delete('/user/account', [UserController::class, 'deleteAccount']);
    Route::get('/user/points-history', [UserController::class, 'pointsHistory']);
    Route::get('/user/point-notices', [\App\Http\Controllers\PointNoticeController::class, 'index']);
    Route::post('/user/point-notices/seen', [\App\Http\Controllers\PointNoticeController::class, 'seen']);
    Route::get('/user/activity', [\App\Http\Controllers\ActivityController::class, 'index']);
    Route::get('/user/account-summary', [UserController::class, 'accountSummary']);
    Route::get('/user/sessions', [UserController::class, 'sessions']);
    Route::get('/user/active-session', [UserController::class, 'activeSession']);
    Route::get('/user/reward-items', [RewardController::class, 'index']);
    Route::post('/user/reward-items/{id}/redeem', [RewardController::class, 'redeem'])->middleware('ops.pause');
    // Named /user/reward-redemptions, not /user/redemptions: that path is already
    // used by UserSettingsView.vue's unrelated (currently dead) points→cash
    // redemption feature, which expects a plain array response.
    Route::get('/user/reward-redemptions', [RewardController::class, 'history']);
    Route::get('/user/reward-rate', [RewardController::class, 'rate']);
    Route::post('/user/redeem', [CashOutController::class, 'store'])->middleware('ops.pause');
    Route::get('/user/redemptions', [CashOutController::class, 'history']);
    Route::get('/user/support-contact', [UserController::class, 'supportContact']);
    Route::get('/user/cash-out/config', [CashOutController::class, 'config']);
    Route::post('/user/payout-accounts', [CashOutController::class, 'saveAccount']);
    Route::get('/user/payout-accounts', [CashOutController::class, 'accounts']);
    Route::delete('/user/payout-accounts/{id}', [CashOutController::class, 'deleteAccount'])->whereNumber('id');

    // Recycling Sessions
    Route::post('/sessions/start', [SessionController::class, 'start'])->middleware('ops.pause');
    Route::get('/sessions/{sessionCode}/status', [SessionController::class, 'status']);
    Route::get('/sessions/{sessionCode}', [SessionController::class, 'show']);
    Route::post('/sessions/{sessionCode}/end', [SessionController::class, 'end']);
    Route::get('/sessions/{sessionCode}/summary', [SessionController::class, 'summary']);

    // Transactions (item processing steps)
    Route::post('/transactions/check-bin', [TransactionController::class, 'checkBin']);
    Route::post('/transactions/open-lid', [TransactionController::class, 'openLid']);
    Route::post('/transactions/insert-item', [TransactionController::class, 'insertItem']);
    Route::post('/transactions/process-conveyor', [TransactionController::class, 'processConveyor']);
    Route::post('/transactions/capture-image', [TransactionController::class, 'captureImage'])->middleware('ops.pause');
    Route::post('/transactions/classify', [TransactionController::class, 'classify'])->middleware('ops.pause');
    Route::post('/transactions/weigh', [TransactionController::class, 'weigh'])->middleware('ops.pause');
    Route::post('/transactions/complete', [TransactionController::class, 'complete'])->middleware('ops.pause');
    Route::post('/transactions/reject', [TransactionController::class, 'reject'])->middleware('ops.pause');

    // Admin only routes
    Route::middleware('admin')->prefix('admin')->group(function () {
        Route::get('/bin-simulation', [\App\Http\Controllers\Admin\BinSimulationController::class, 'show']);
        Route::put('/bin-simulation', [\App\Http\Controllers\Admin\BinSimulationController::class, 'update']);
        Route::get('/landing-showcase', [\App\Http\Controllers\Admin\LandingShowcaseController::class, 'show']);
        Route::put('/landing-showcase', [\App\Http\Controllers\Admin\LandingShowcaseController::class, 'update']);
        Route::get('/locations', [LocationAdminController::class, 'index']);
        Route::post('/locations', [LocationAdminController::class, 'store']);
        Route::put('/locations/{id}', [LocationAdminController::class, 'update'])->whereNumber('id');
        Route::delete('/locations/{id}', [LocationAdminController::class, 'destroy'])->whereNumber('id');
        Route::post('/locations/{id}/merge', [LocationAdminController::class, 'merge'])->whereNumber('id');
        Route::middleware('platform')->prefix('platform')->group(function () {
            Route::get('/settings', [AdminController::class, 'platformSettings']);
            Route::put('/settings', [AdminController::class, 'updatePlatformSettings']);
            Route::get('/overview', [\App\Http\Controllers\Admin\PlatformAdminController::class, 'overview']);
            Route::get('/machines', [\App\Http\Controllers\Admin\PlatformAdminController::class, 'machines']);
            Route::get('/machines/{id}', [\App\Http\Controllers\Admin\PlatformAdminController::class, 'machine'])->whereNumber('id');
            Route::get('/activity', [\App\Http\Controllers\Admin\PlatformAdminController::class, 'activity']);
        });

        Route::put('/machines/order', [AdminController::class, 'updateMachineOrder']);
        Route::get('/dashboard', [AdminController::class, 'dashboard']);
        // Excel exports of the admin tables (same filters as the list endpoints).
        // Registered before /users/{id} so 'export' is never read as an id.
        Route::get('/users/export', [AdminController::class, 'exportUsers']);
        Route::get('/sessions/export', [AdminController::class, 'exportSessions']);
        Route::get('/transactions/export', [AdminController::class, 'exportTransactions']);
        Route::get('/logs/export', [AdminController::class, 'exportLogs']);
        Route::get('/redemptions/export', [AdminController::class, 'exportRedemptions']);
        Route::get('/users', [AdminController::class, 'users']);
        Route::post('/users', [AdminController::class, 'createUser'])->middleware('ops.pause');
        Route::post('/demo/reset-points', [AdminController::class, 'resetDemoPoints'])->middleware('ops.pause');
        Route::post('/users/{id}/points/adjust', [AdminController::class, 'adjustPoints'])->whereNumber('id')->middleware('ops.pause');
        Route::get('/users/{id}', [AdminController::class, 'showUser']);
        Route::put('/users/{id}', [AdminController::class, 'updateUser'])->middleware('ops.pause:account-edit');
        Route::delete('/users/{id}', [AdminController::class, 'deleteUser']);
        Route::get('/machines', [AdminController::class, 'machines']);
        Route::post('/machines', [AdminController::class, 'createMachine']);
        Route::put('/machines/{id}', [AdminController::class, 'updateMachine']);
        Route::delete('/machines/{id}', [AdminController::class, 'deleteMachine']);
        Route::put('/machines/{id}/bin-levels', [AdminController::class, 'updateBinLevels']);
        Route::get('/bin-alerts', [\App\Http\Controllers\Admin\BinAlertAdminController::class, 'index']);
        Route::post('/bin-alerts/{id}/ack', [\App\Http\Controllers\Admin\BinAlertAdminController::class, 'acknowledge'])->whereNumber('id');
        Route::post('/machines/{id}/bins/reset', [\App\Http\Controllers\Admin\BinAlertAdminController::class, 'reset'])->whereNumber('id');
        Route::post('/machines/{id}/maintenance', [AdminController::class, 'maintainMachine']);
        Route::get('/machines/{id}/maintenance-records', [AdminController::class, 'maintenanceRecords'])->whereNumber('id');
        Route::post('/machines/{id}/maintenance-records', [AdminController::class, 'createMaintenanceRecord'])->whereNumber('id');
        Route::patch('/maintenance-records/{recordId}/close', [AdminController::class, 'closeMaintenanceRecord'])->whereNumber('recordId');
        Route::get('/sessions', [AdminController::class, 'allSessions']);
        Route::get('/session-items', [AdminController::class, 'sessionItems']);
        Route::get('/transactions', [AdminController::class, 'allTransactions']);
        Route::get('/stats', [AdminController::class, 'stats']);
        Route::post('/maps/resolve', [AdminController::class, 'resolveMapsLink'])->middleware('throttle:30,1');
        Route::get('/logs', [AdminController::class, 'logs']);
        Route::get('/reward-config', [AdminController::class, 'getRewardConfig']);
        Route::put('/reward-config', [AdminController::class, 'updateRewardConfig']);
        Route::get('/cash-redeem-settings', [AdminController::class, 'getCashRedeemSettings']);
        Route::put('/cash-redeem-settings', [AdminController::class, 'updateCashRedeemSettings']);
        Route::get('/cash-out-settings', [AdminController::class, 'getCashOutSettings']);
        Route::put('/cash-out-settings', [AdminController::class, 'updateCashOutSettings']);
        Route::get('/cash-outs', [CashOutAdminController::class, 'index']);
        Route::get('/cash-outs/{id}', [CashOutAdminController::class, 'show'])->whereNumber('id');
        Route::post('/cash-outs/{id}/claim', [CashOutAdminController::class, 'claim'])->whereNumber('id');
        Route::post('/cash-outs/{id}/release', [CashOutAdminController::class, 'release'])->whereNumber('id');
        Route::post('/cash-outs/{id}/needs-check', [CashOutAdminController::class, 'needsCheck'])->whereNumber('id');
        Route::post('/cash-outs/{id}/resolve', [CashOutAdminController::class, 'resolve'])->whereNumber('id');
        Route::post('/cash-outs/{id}/paid', [CashOutAdminController::class, 'paid'])->whereNumber('id');
        Route::post('/cash-outs/{id}/reject', [CashOutAdminController::class, 'reject'])->whereNumber('id');
        Route::post('/cash-outs/{id}/resend-notification', [CashOutAdminController::class, 'resendNotification'])->whereNumber('id');
        Route::get('/compactor-settings', [AdminController::class, 'getCompactorSettings']);
        Route::put('/compactor-settings', [AdminController::class, 'updateCompactorSettings']);
        Route::get('/carbon-factors', [AdminController::class, 'getCarbonFactors']);
        Route::put('/carbon-factors', [AdminController::class, 'updateCarbonFactors']);
        Route::get('/reward-items', [AdminController::class, 'rewardItems']);
        Route::get('/reward-categories', [\App\Http\Controllers\Admin\RewardCategoryAdminController::class, 'index']);
        Route::post('/reward-categories', [\App\Http\Controllers\Admin\RewardCategoryAdminController::class, 'store']);
        Route::put('/reward-categories/{id}', [\App\Http\Controllers\Admin\RewardCategoryAdminController::class, 'update'])->whereNumber('id');
        Route::delete('/reward-categories/{id}', [\App\Http\Controllers\Admin\RewardCategoryAdminController::class, 'destroy'])->whereNumber('id');
        Route::post('/reward-categories/{id}/reassign', [\App\Http\Controllers\Admin\RewardCategoryAdminController::class, 'reassign'])->whereNumber('id');
        Route::post('/reward-items', [AdminController::class, 'createRewardItem']);
        Route::put('/reward-items/{id}', [AdminController::class, 'updateRewardItem']);
        Route::delete('/reward-items/{id}', [AdminController::class, 'deleteRewardItem']);
        Route::get('/redemptions', [AdminController::class, 'redemptions']);
        Route::post('/vouchers/{code}/use', [AdminController::class, 'useVoucher'])->middleware('ops.pause');
        Route::post('/request-bin-collection', [AdminController::class, 'requestBinCollection']);
        Route::get('/export-excel', [AdminController::class, 'exportExcel']);
        Route::post('/export-excel/email', [AdminController::class, 'emailExcelReport']);
        Route::get('/chart-data', [AdminController::class, 'chartData']);
        // Own throttle (see RouteServiceProvider) — the Detection Review tab
        // fires one image request per gallery row, which the generic 60/min
        // 'api' limit would 429 halfway through a single page. Unlike the
        // qr-status route this *loosens* the cap, so the api middleware group's
        // throttle:api has to come off too or it would still bind at 60.
        Route::middleware('throttle:detection-review')->withoutMiddleware('throttle:api')->group(function () {
            Route::get('/detection-logs', [AdminController::class, 'detectionLogs']);
            Route::patch('/detection-logs/{id}', [AdminController::class, 'reviewDetectionLog']);
            Route::get('/detection-logs/{id}/image', [AdminController::class, 'detectionLogImage']);
            Route::get('/detection-logs/export', [AdminController::class, 'exportDetectionLogs']);
        });
    });
});
