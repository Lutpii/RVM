# Graph Report - RVM  (2026-11-29)

## Corpus Check
- 519 files · ~341,403 words
- Verdict: corpus is large enough that graph structure adds value.

## Summary
- 3832 nodes · 8777 edges · 244 communities (130 shown, 58 thin omitted)
- Extraction: 96% EXTRACTED · 4% INFERRED · 0% AMBIGUOUS · INFERRED: 320 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `7b932ee4`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- AdminView.vue
- BinCollectionRequested
- Composer Configuration
- RvmSessionView.vue
- ai_service/app.py
- Illuminate\Database\Migrations\Migration
- UserSettingsView.vue
- TestCase
- Illuminate\Http\JsonResponse
- RewardItem
- RewardController
- GpioDriver
- ScanView.vue
- FormalReportService
- ♻️ Reverse Vending Machine (RVM) — Full Stack Web System
- RegisterView.vue
- AdminCachingTest
- .config
- Illuminate\Database\Eloquent\Model
- AdminPaginationTest
- fetchTabData
- CashOutForm.vue
- DetectionLog
- GoogleMapsLinkService
- machineAlerts.test.js
- LoginView.vue
- ActivityView.vue
- Illuminate\Http\Request
- router/index.js
- RewardsView.vue
- UserPlatformImpactTest.php
- t
- SessionSummaryView.vue
- transactionDisplay.js
- Backend Build Config
- DemoDataGenerator
- api.js
- App & Broadcast Providers
- dependencies
- KioskQrView.vue
- Transaction
- CashOutSettingsTest
- DemoKioskSessionView.vue
- vue
- DemoDataGeneratorTest
- detectionDateRange.js
- ai_service_4bin/app.py
- Event Service Provider
- ActiveSessionSheet.vue
- Closure
- Console Kernel Scheduling
- @phosphor-icons/vue
- useIdleLogout.js
- Exception Handler
- Logging Configuration
- Test Application Bootstrap
- BackEnd/README.md
- Trusted Hosts Middleware
- Auth Service Provider
- Database Seeder
- E-wallet cash-out with real money (manual payout now, Billplz later): design
- ImageCropper.vue
- HTTP Kernel
- Cookie Encryption Middleware
- Maintenance Mode Middleware
- Trim Strings Middleware
- AdminLog
- Signed URL Middleware
- CSRF Verification Middleware
- Database Connection Helper
- MachineTest
- correctDisabledReason
- Machine
- SessionFloat.vue
- CashOutCreateTest
- Review Focus
- swipe.js
- MaintenanceHistoryModal.vue
- toDatetimeLocalValue
- FrontEnd/package.json
- MachineApiTest
- DestinationPicker.vue
- AppSelect.vue
- AdminCompactorSettingsTest
- Discussion: e-wallet cash-out
- PayoutDestination
- CashOutAdminTest
- PlaceholderDriver
- payout.js
- vue-i18n
- MachineHeartbeatTest
- RvmMachine
- .mail
- LanguagePill.vue
- Illuminate\Database\Eloquent\Builder
- tapGesture.test.js
- CashRedeemTest
- vitest
- AccountSuspensionTest
- DemoFlagTest
- PlatformSimulation
- UserAvatar.vue
- AdminTransactionFiltersTest
- OneMachineRuleTest
- CountUp.vue
- User
- test_yolo.py
- PlatformMachineDashboard.vue
- HardwareCompactorProxyTest
- dataScope.test.js
- adminTabState.js
- DashboardView.vue
- api.php
- compactorFlow.js
- CashOutAdminController
- depositAndWait
- Handler
- rvm-kiosk-launch.sh
- extractQrToken
- Carbon\Carbon
- AdminPlatformTest
- locales/index.js
- autoStartFlow
- vercel.json
- CompactorSettingsService
- CarbonService
- AiService
- Illuminate\Support\Facades\Schema
- _UsbCameraWrapper
- CashOutHistoryList.vue
- AdminPlatformSettingsTest
- AdminKioskMaintenanceTest
- AuthController.php
- PointsHistory
- MapsLinkField.vue
- UserController
- ai_service_4bin/README.md
- start.sh
- devDependencies
- Controller
- RewardConfigService
- RVM Web Application: Test Plan Results (T01–T09) and Issue Register
- awardPoints
- Illuminate\Database\Schema\Blueprint
- Location
- CashOutNotifier
- AdminTableExportTest
- VoucherView.vue
- LanguageSwitch.vue
- countMachinesInScope
- RecordingDriver
- CarbonSourcesNote.vue
- LocationCard.vue
- rewardCategory.test.js
- normalize_material
- CashOutSettings
- machineCodes.js
- Claude ↔ Codex shared folder
- ActiveSessionTest
- 2026_11_15_000001_add_display_no_to_users_table.php
- RecyclingSession
- startLimitEnd
- PlatformSettingsCard.vue
- VoucherModal.vue
- CashOutStatus.vue
- ManageDestinations.vue
- normalizeMachine
- platformNavGroups
- intl
- RewardRedemption
- IdleOverlay.vue
- kioskDemo.js
- RewardVoucherTest
- PrivacyView.vue
- scripts
- LandingView.vue
- CashOutController
- DetectionLogTest.php
- EnforceIdleTimeoutTest.php
- heartbeat.js
- CashOutMigrationTest
- CashOutPaidMail
- AGENTS.md
- CashOutRejectedMail
- ExpireStaleSessionsTest
- qrToken.js
- TrustProxies.php
- tabLoading.js

## God Nodes (most connected - your core abstractions)
1. `User` - 279 edges
2. `RvmMachine` - 209 edges
3. `TestCase` - 171 edges
4. `RewardRedemption` - 113 edges
5. `RecyclingSession` - 112 edges
6. `t` - 106 edges
7. `Transaction` - 84 edges
8. `vitest` - 76 edges
9. `AdminController` - 75 edges
10. `vue` - 63 edges

## Surprising Connections (you probably didn't know these)
- `label()` --calls--> `t`  [INFERRED]
  FrontEnd/src/components/ActiveSessionSheet.vue → FrontEnd/src/views/MaintenanceView.vue
- `materialLabel()` --calls--> `t`  [INFERRED]
  FrontEnd/src/components/SessionDetailModal.vue → FrontEnd/src/views/MaintenanceView.vue
- `across` --calls--> `t`  [INFERRED]
  FrontEnd/src/components/admin/platform/PlatformMachineDashboard.vue → FrontEnd/src/views/MaintenanceView.vue
- `barOptions` --calls--> `t`  [INFERRED]
  FrontEnd/src/components/admin/platform/PlatformMachineDashboard.vue → FrontEnd/src/views/MaintenanceView.vue
- `sideTitle` --calls--> `t`  [INFERRED]
  FrontEnd/src/components/admin/platform/PlatformMachineDashboard.vue → FrontEnd/src/views/MaintenanceView.vue

## Import Cycles
- None detected.

## Communities (244 total, 58 thin omitted)

### Community 0 - "AdminView.vue"
Cohesion: 0.01
Nodes (171): activeDetectionDateFilter, activeMachines, activeTab, adminMachines, adminRedemptions, applyingRewardCrop, auditAction, auditActions (+163 more)

### Community 1 - "BinCollectionRequested"
Cohesion: 0.12
Nodes (17): BinCollectionRequested, Content, Envelope, FormalReportGenerated, Content, Envelope, OtpMail, Content (+9 more)

### Community 2 - "Composer Configuration"
Cohesion: 0.04
Nodes (47): pestphp/pest-plugin, php-http/discovery, autoload, autoload-dev, psr-4, psr-4, config, allow-plugins (+39 more)

### Community 3 - "RvmSessionView.vue"
Cohesion: 0.05
Nodes (40): RvmSessionView(), aiConfidence, aiDetected, annotatedImageDataUrl, auth, cameraCountdown, cameraMode, cameraStreamUrl (+32 more)

### Community 4 - "ai_service/app.py"
Cohesion: 0.22
Nodes (11): capture(), classify(), _generate_mjpeg(), health(), _PiCameraWrapper, route, Wraps Picamera2 so capture_array() always returns true RGB. Picamera2's…, Frees the USB webcam handle (no-op for the Pi's dedicated CSI camera) so a… (+3 more)

### Community 6 - "UserSettingsView.vue"
Cohesion: 0.04
Nodes (42): UserSettingsView(), auth, cancelEditPassword(), carbonText, changePassword(), confirmDelete, conversionRate, deleteAccount() (+34 more)

### Community 7 - "TestCase"
Cohesion: 0.04
Nodes (27): AdminCashRedeemSettingsTest, AdminRedemptionsListTest, AdminRewardConfigTest, ExampleTest, GoogleRedirectFrontendOriginTest, IndonesianLocaleTest, MachineOrderTest, QrControllerLocaleTest (+19 more)

### Community 8 - "Illuminate\Http\JsonResponse"
Cohesion: 0.08
Nodes (3): AdminController, AdminTableExport, Illuminate\Http\JsonResponse

### Community 9 - "RewardItem"
Cohesion: 0.09
Nodes (6): RewardItem, AdminRewardItemsCrudTest, RewardCatalogTest, RewardItemAvailabilityTest, RewardRedeemTest, UploadedFile

### Community 11 - "GpioDriver"
Cohesion: 0.06
Nodes (22): GpioDriver, HardwareError, Real GPIO driver for the 2-bin DSME machine (HW_DRIVER=gpio). Ported from…, Stop every motor and close the flap. Called after any failure., Open the flap and hold it so the item drops into the compactor., Press the batch, then bring the compactor back., Tilt to the material's bin, hold, then return to the limit switch., Release the pins (tests and shutdown). (+14 more)

### Community 12 - "ScanView.vue"
Cohesion: 0.07
Nodes (30): scanOutcome(), activeMachines, activeStore, auth, cameraActive, cameraError, cameraSupported, canvasRef (+22 more)

### Community 13 - "FormalReportService"
Cohesion: 0.06
Nodes (17): FormalReportService, ReadsExcelDownloads, AdminDataScopeTest, LastLoginTest, UserDisplayNumberTest, FormalReportServiceTest, Illuminate\Testing\TestResponse, PhpOffice\PhpSpreadsheet\Cell\Coordinate (+9 more)

### Community 14 - "♻️ Reverse Vending Machine (RVM) — Full Stack Web System"
Cohesion: 0.05
Nodes (38): 0. Prasyarat ✅ (sudah diverifikasi), 10. Opsional — HTTPS dengan sertifikat terpercaya (Let's Encrypt), 1. Install paket sistem, 2. Permission GPIO & kamera, 3. Clone project & setup database, 4. Backend (Laravel), 5. AI service (kamera + YOLO + servo), 6. Frontend (build production) (+30 more)

### Community 15 - "RegisterView.vue"
Cohesion: 0.11
Nodes (22): auth, clearDraft(), error, form, handleRegister(), handleResendOtp(), handleVerifyOtp(), loading (+14 more)

### Community 17 - ".config"
Cohesion: 0.14
Nodes (4): AuthController, FonnteService, SecurityLog, Illuminate\Http\RedirectResponse

### Community 18 - "Illuminate\Database\Eloquent\Model"
Cohesion: 0.08
Nodes (8): CashOutNotification, CompactorBatch, ComposterDeposit, RewardItemImage, UserImpactService, AvatarIcon, Illuminate\Database\Eloquent\Model, Illuminate\Database\Eloquent\Relations\BelongsTo

### Community 20 - "fetchTabData"
Cohesion: 0.05
Nodes (48): filterHidden(), pruneSettled(), removeLog(), restoreLog(), a, b, c, isFresh() (+40 more)

### Community 21 - "CashOutForm.vue"
Cohesion: 0.07
Nodes (30): accounts, auth, balance, balanceSen, bankName(), blockReason, busy, chipIndex (+22 more)

### Community 22 - "DetectionLog"
Cohesion: 0.10
Nodes (5): OrganizeDetectionCaptures, DetectionLog, DetectionCaptureStorage, AdminDetectionLogsTest, OrganizeDetectionCapturesTest

### Community 23 - "GoogleMapsLinkService"
Cohesion: 0.15
Nodes (5): GoogleMapsLinkService, DueDateTest, ExampleTest, GoogleMapsLinkParseTest, PHPUnit\Framework\TestCase

### Community 24 - "machineAlerts.test.js"
Cohesion: 0.27
Nodes (9): buildMachineAlerts(), connectivitySummary(), now, machineAvailability(), machineConnectivity(), ONLINE_WINDOW_MS, now, machineAlerts (+1 more)

### Community 25 - "LoginView.vue"
Cohesion: 0.10
Nodes (20): LoginView(), auth, error, form, handleEmailLogin(), handleResendLoginOtp(), handleSendOtp(), handleVerifyLoginOtp() (+12 more)

### Community 26 - "ActivityView.vue"
Cohesion: 0.06
Nodes (35): ActivityView(), activeFilterCount(), buildActivityTimeline(), filterTimeline(), groupByDay(), RANGE_DAYS, RECYCLING_KINDS, SIMULATED_SOURCES (+27 more)

### Community 27 - "Illuminate\Http\Request"
Cohesion: 0.13
Nodes (6): TransactionController, Authenticate, PlatformRequest, Illuminate\Auth\Middleware\Authenticate, Illuminate\Contracts\Http\Kernel, Illuminate\Http\Request

### Community 28 - "router/index.js"
Cohesion: 0.06
Nodes (38): AdminView(), DashboardView(), GoodbyeView(), GoogleCallbackView(), KioskLandingView(), LandingView(), NotFoundView(), RegisterView() (+30 more)

### Community 29 - "RewardsView.vue"
Cohesion: 0.12
Nodes (19): RewardsView(), activeCategory, activeVoucher, auth, categories, detailItem, fetchItems(), fetchVouchers() (+11 more)

### Community 31 - "t"
Cohesion: 0.08
Nodes (39): cleanParams(), downloadExcel(), excelFilename(), kioskLink(), buildRewardUpdatePayload(), addRewardItem(), askConfirm(), barChartOptions (+31 more)

### Community 32 - "SessionSummaryView.vue"
Cohesion: 0.11
Nodes (22): shouldAutoReturn(), startCountdown(), onEnded(), SessionSummaryView(), setKioskToken(), isDemoKioskPath(), kioskBase(), pathOf() (+14 more)

### Community 33 - "transactionDisplay.js"
Cohesion: 0.17
Nodes (15): AI_CONFIDENCE_MIN, BIN_LETTERS, cap(), confidenceLevel(), isKnown(), itemLabel(), percentOf(), RESULT_CODES (+7 more)

### Community 34 - "Backend Build Config"
Cohesion: 0.14
Nodes (12): devDependencies, axios, laravel-vite-plugin, vite, axios, vite, private, scripts (+4 more)

### Community 35 - "DemoDataGenerator"
Cohesion: 0.18
Nodes (3): DemoDataGenerator, Carbon, Carbon\CarbonInterface

### Community 36 - "api.js"
Cohesion: 0.12
Nodes (21): SESSION_ENDED_MS, useKioskSessionGuard(), mount(), useSessionWatch(), demoMachineGuard(), api, registerClearAuth(), storedKioskToken (+13 more)

### Community 37 - "App & Broadcast Providers"
Cohesion: 0.20
Nodes (5): AppServiceProvider, BroadcastServiceProvider, Illuminate\Support\Facades\Broadcast, Illuminate\Support\Facades\Facade, Illuminate\Support\ServiceProvider

### Community 38 - "dependencies"
Cohesion: 0.14
Nodes (14): dependencies, axios, chart.js, jsqr, leaflet, lenis, @phosphor-icons/vue, pinia (+6 more)

### Community 39 - "KioskQrView.vue"
Cohesion: 0.11
Nodes (28): KioskQrView(), DELAYS_MS, isTemporaryQrError(), qrRetryDelay(), base, clearIntervals(), currentToken, elsewhereMsg (+20 more)

### Community 40 - "Transaction"
Cohesion: 0.10
Nodes (6): Transaction, AdminExportExcelTest, SessionEndBalanceTest, SessionSummaryReceiptTest, TransactionCompleteAtomicityTest, TransactionRejectNoDeductionTest

### Community 42 - "DemoKioskSessionView.vue"
Cohesion: 0.07
Nodes (35): DemoKioskSessionView(), aiConfidence, auth, autoStartFlow(), awardPoints(), cameraCountdown, cameraFlash, chooseItem() (+27 more)

### Community 43 - "vue"
Cohesion: 0.11
Nodes (24): IDLE_COUNTDOWN_MS, IDLE_MS, mount(), useIdleTimer(), applyLanguage(), browserStorage(), CODES, htmlLang() (+16 more)

### Community 45 - "detectionDateRange.js"
Cohesion: 0.48
Nodes (5): dayOffset(), DETECTION_DATE_PRESETS, detectionDateRange(), toLocalDateInput(), setDetectionDatePreset()

### Community 46 - "ai_service_4bin/app.py"
Cohesion: 0.14
Nodes (22): capture(), classify(), _drop(), drop_back_left(), drop_back_right(), drop_front_left(), drop_front_right(), _generate_mjpeg() (+14 more)

### Community 47 - "Event Service Provider"
Cohesion: 0.29
Nodes (5): EventServiceProvider, Illuminate\Auth\Events\Registered, Illuminate\Auth\Listeners\SendEmailVerificationNotification, Illuminate\Foundation\Support\Providers\EventServiceProvider, Illuminate\Support\Facades\Event

### Community 48 - "ActiveSessionSheet.vue"
Cohesion: 0.06
Nodes (29): cancelBtn, closeBtn, confirming, dialogEl, emit, endBtn, endError, ending (+21 more)

### Community 49 - "Closure"
Cohesion: 0.09
Nodes (14): AdminMiddleware, EnforceIdleTimeout, EnsureAccountActive, EnsurePlatformMode, KioskAuthMiddleware, MachineAuthMiddleware, RedirectIfAuthenticated, SetLocaleFromHeader (+6 more)

### Community 50 - "Console Kernel Scheduling"
Cohesion: 0.47
Nodes (3): Kernel, Illuminate\Console\Scheduling\Schedule, Illuminate\Foundation\Console\Kernel

### Community 51 - "@phosphor-icons/vue"
Cohesion: 0.10
Nodes (21): auth, route, showAppNav, showKioskDemo, showToast(), theme, toastState, toggleTheme() (+13 more)

### Community 52 - "useIdleLogout.js"
Cohesion: 0.20
Nodes (16): ACTIVITY_EVENTS, useIdleLogout(), arm(), attachListeners(), clearTimer(), detachListeners(), disarm(), expire() (+8 more)

### Community 53 - "Exception Handler"
Cohesion: 0.50
Nodes (3): Handler, Illuminate\Foundation\Exceptions\Handler, Throwable

### Community 54 - "Logging Configuration"
Cohesion: 0.40
Nodes (4): Monolog\Handler\NullHandler, Monolog\Handler\StreamHandler, Monolog\Handler\SyslogUdpHandler, Monolog\Processor\PsrLogMessageProcessor

### Community 55 - "Test Application Bootstrap"
Cohesion: 0.50
Nodes (3): CreatesApplication, Illuminate\Contracts\Console\Kernel, Illuminate\Foundation\Application

### Community 56 - "BackEnd/README.md"
Cohesion: 0.22
Nodes (8): About Laravel, Code of Conduct, Contributing, Laravel Sponsors, Learning Laravel, License, Premium Partners, Security Vulnerabilities

### Community 60 - "E-wallet cash-out with real money (manual payout now, Billplz later): design"
Cohesion: 0.10
Nodes (20): 10. Open items, 11. Calls Claude made (please check), 12. Left to the builder, 1. Intent and why, 2. Goals, non-goals, anti-goals, 3. Constraints found in the code, 4. Approaches considered, 5. Decisions (Adi) (+12 more)

### Community 61 - "ImageCropper.vue"
Cohesion: 0.11
Nodes (35): baseName(), exportFile(), frame, frameEl, framePoint(), imageStyle, imageUrl, load() (+27 more)

### Community 66 - "AdminLog"
Cohesion: 0.07
Nodes (6): AdminLog, MaintenanceRecord, AdminAuditLogTest, AdminEmailFormalReportTest, MaintenanceRecordsTest, Illuminate\Http\UploadedFile

### Community 72 - "correctDisabledReason"
Cohesion: 0.24
Nodes (12): closeDetectionViewer(), correctDisabledReason(), isReviewable(), isUnknownPrediction(), markCorrect(), normalizedPrediction(), openIncorrectReview(), reviewDisabledReason() (+4 more)

### Community 92 - "Machine"
Cohesion: 0.17
Nodes (3): Machine, Ask the driver whether the machine is safe to run (flap closed, tilt at its…, Chamber material/count once the running and queued jobs finish, plus the…

### Community 93 - "SessionFloat.vue"
Cohesion: 0.12
Nodes (17): summary, auth, isUserRoute, mode, route, shape, store, summary (+9 more)

### Community 94 - "CashOutCreateTest"
Cohesion: 0.12
Nodes (3): AppSetting, UserPayoutAccount, CashOutCreateTest

### Community 95 - "Review Focus"
Cohesion: 0.14
Nodes (13): Cash-out to e-wallet or bank (manual payout) Implementation Plan, Global Constraints, Review Focus, Task 10: Rollout runbook and dry run, Task 1: Data model and migrations, Task 2: Cash-out settings in the database, Task 3: Destination rules (e-wallets, banks, normalising, masking), Task 4: Create a cash-out request (user side API) (+5 more)

### Community 96 - "swipe.js"
Cohesion: 0.19
Nodes (19): applyTouchAction(), isEnabled(), mounted(), prefersReducedMotion(), setFeedback(), setOffset(), snapBack(), updated() (+11 more)

### Community 97 - "MaintenanceHistoryModal.vue"
Cohesion: 0.11
Nodes (18): actionTaken, closeBtn, closeError, closeRecord(), closingId, emit, errorMessage(), form (+10 more)

### Community 98 - "toDatetimeLocalValue"
Cohesion: 0.29
Nodes (6): toDatetimeLocalValue(), applyRewardCrop(), openAddRewardItem(), openEditRewardItem(), resetRewardImage(), setRewardImagePreview()

### Community 99 - "FrontEnd/package.json"
Cohesion: 0.11
Nodes (15): axios, vite, name, private, version, AI_SERVICE_API_KEY, autoprefixer, chart.js (+7 more)

### Community 100 - "MachineApiTest"
Cohesion: 0.13
Nodes (4): create_machine_blueprint(), HTTP routes for the 2-bin compactor (see hardware.Machine). Laravel proxies…, fake_require_api_key(), MachineApiTest

### Community 101 - "DestinationPicker.vue"
Cohesion: 0.11
Nodes (20): account, accountOk, bankKey, emit, filteredBanks, full, mobile, mobileOk (+12 more)

### Community 103 - "AppSelect.vue"
Cohesion: 0.10
Nodes (29): bounds, changePage(), changePerPage(), emit, pageItems, props, { t, locale }, button (+21 more)

### Community 105 - "Discussion: e-wallet cash-out"
Cohesion: 0.09
Nodes (22): [Claude] 2026-11-29 12:45, [Claude] 2026-11-29 12:50, [Claude] 2026-11-29 13:05, [Claude] 2026-11-29 13:25, [Claude] 2026-11-29 13:35, [Claude] 2026-11-29 13:50, [Claude] 2026-11-29 14:05, [Claude] 2026-11-29 14:40 (+14 more)

### Community 108 - "PlaceholderDriver"
Cohesion: 0.15
Nodes (6): chamber_capacity(), PlaceholderDriver, Compactor hardware for the 2-bin DSME RVM. A gate (flap) servo holds the item…, A deposit's capacity: a whole number 1..MAX_CHAMBER_CAPACITY, else the default., Stands in for the real GPIO driver: same timing, no hardware., PlaceholderDriverTest

### Community 109 - "payout.js"
Cohesion: 0.27
Nodes (11): chips, sheetDestination, amountChips(), formatMobile(), maskAccount(), pointsForSen(), senForPoints(), senPerUnit() (+3 more)

### Community 110 - "vue-i18n"
Cohesion: 0.07
Nodes (31): numberFormatter, fmt(), activity, error, page, pending, props, { t } (+23 more)

### Community 112 - "RvmMachine"
Cohesion: 0.08
Nodes (8): RvmMachine, MachineDeleteGuardTest, MachineTypeIsolationTest, PlatformTickTest, PublicStatsTest, PlatformTelemetryTest, Illuminate\Support\Facades\Cache, Illuminate\Support\Facades\Log

### Community 113 - ".mail"
Cohesion: 0.09
Nodes (6): AdminBinCollectionEmailTest, AuthVerificationGateTest, CashOutDeletionTest, CashOutNotificationTest, Closure, RuntimeException

### Community 114 - "LanguagePill.vue"
Cohesion: 0.24
Nodes (10): act(), emit, onClick(), onKey(), onPointer(), open, props, root (+2 more)

### Community 116 - "tapGesture.test.js"
Cohesion: 0.26
Nodes (9): installGhostClickGuard(), mounted(), GHOST_CLICK_MS, GHOST_CLICK_RADIUS_PX, isGhostClick(), isTap(), TAP_MAX_MOVE_PX, TAP_MAX_MS (+1 more)

### Community 118 - "vitest"
Cohesion: 0.12
Nodes (12): sourceFiles(), SRC, __dirname, leaves(), flattenKeys(), __dirname, leaves(), messages (+4 more)

### Community 121 - "PlatformSimulation"
Cohesion: 0.14
Nodes (6): DemoData, MachineKey, PlatformTick, Carbon, PlatformSimulation, Illuminate\Console\Command

### Community 122 - "UserAvatar.vue"
Cohesion: 0.18
Nodes (13): iconSize, initial, picked, props, style, AVATAR_COLOURS, AVATAR_ICONS, DEFAULT_AVATAR (+5 more)

### Community 125 - "CountUp.vue"
Cohesion: 0.29
Nodes (7): el, props, reducedMotion(), run(), seen, shown, text

### Community 126 - "User"
Cohesion: 0.07
Nodes (12): User, AdminCarbonStatsTest, AdminMapsLinkTest, AuthControllerLocaleTest, SecurityLogTest, TransactionControllerLocaleTest, CollidingUser, Illuminate\Database\UniqueConstraintViolationException (+4 more)

### Community 127 - "test_yolo.py"
Cohesion: 0.46
Nodes (7): drop_back_left(), drop_back_right(), drop_front_left(), drop_front_right(), move_slowly(), reset_servo_initial(), trigger_servo_thread()

### Community 128 - "PlatformMachineDashboard.vue"
Cohesion: 0.09
Nodes (27): fields, across, avgOf(), barOptions, co2Week, color, donutData, donutOptions (+19 more)

### Community 130 - "dataScope.test.js"
Cohesion: 0.17
Nodes (9): DATA_SCOPE_KEY, DATA_SCOPES, isStaleScope(), readDataScope(), writeDataScope(), DAYS, weekdayLabel(), fetchChartData() (+1 more)

### Community 131 - "adminTabState.js"
Cohesion: 0.32
Nodes (6): buildAdminQuery(), DEFAULT_ADMIN_TAB, DEFAULT_DETECTION_VIEW, DETECTION_VIEWS, parseAdminQuery(), TABS

### Community 132 - "DashboardView.vue"
Cohesion: 0.08
Nodes (19): demoDataLabel, googleLoginEnabled, platformMode, splitColumns(), auth, AVAILABILITY_LABEL, binTypes, loadingMachines (+11 more)

### Community 134 - "api.php"
Cohesion: 0.09
Nodes (9): MachineController, QrController, RouteServiceProvider, PlatformFlagTest, Illuminate\Cache\RateLimiting\Limit, Illuminate\Foundation\Support\Providers\RouteServiceProvider, Illuminate\Support\Facades\RateLimiter, Illuminate\Support\Facades\Route (+1 more)

### Community 135 - "compactorFlow.js"
Cohesion: 0.24
Nodes (13): ACCEPTED_2BIN, AUTO_END_SECONDS, limitEndsSession(), limitFor(), oneDecision(), readDepositResult(), SESSION_LIMIT_PER_MATERIAL, sessionLimitReached() (+5 more)

### Community 137 - "depositAndWait"
Cohesion: 0.36
Nodes (8): depositItem(), claimSwitchDecision(), continueSwitch, depositAndWait(), openMaterialSwitch(), recordInvalidItem(), simulateInsert(), stopSwitchTimer()

### Community 138 - "Handler"
Cohesion: 0.33
Nodes (3): BaseHTTPRequestHandler, Handler, Local-only companion for the RVM kiosk's admin "Maintenance" action. Runs as…

### Community 139 - "rvm-kiosk-launch.sh"
Cohesion: 0.60
Nodes (5): new_bytes(), rvm-kiosk-launch.sh script, size_of(), start_ai(), uptime_s()

### Community 140 - "extractQrToken"
Cohesion: 0.43
Nodes (7): extractQrToken(), closeMaintenance(), scanMaintFrame(), startMaintCamera(), stopMaintCamera(), submitMaintenance(), toggleMaintCamera()

### Community 141 - "Carbon\Carbon"
Cohesion: 0.23
Nodes (3): PlatformController, PlatformTelemetry, Carbon\Carbon

### Community 144 - "locales/index.js"
Cohesion: 0.14
Nodes (9): adminUi, SOURCES, used, LANGS, cashOutMessages, en, id, my (+1 more)

### Community 145 - "autoStartFlow"
Cohesion: 0.32
Nodes (8): isFlapEmpty(), autoStartFlow(), delay(), ensureFlapEmpty(), machineLocked(), recycleAgain(), refreshChamber(), takeBackSwitch()

### Community 146 - "vercel.json"
Cohesion: 0.50
Nodes (3): framework, rewrites, $schema

### Community 150 - "CarbonService"
Cohesion: 0.17
Nodes (4): PublicStatsController, CarbonService, CarbonSourcesTest, CarbonServiceTest

### Community 153 - "_UsbCameraWrapper"
Cohesion: 0.23
Nodes (5): Wraps an OpenCV VideoCapture (USB webcam) behind the same capture_array() ->…, _UsbCameraWrapper, Wraps an OpenCV VideoCapture (USB webcam) behind the same capture_array() ->…, _UsbCameraWrapper, RuntimeError

### Community 154 - "CashOutHistoryList.vue"
Cohesion: 0.17
Nodes (13): editBtn, props, date(), detail(), icons, { t, te, locale }, DARK_BG, needsDark (+5 more)

### Community 157 - "AuthController.php"
Cohesion: 0.11
Nodes (10): self, UserFactory, GoogleCallbackAccountLinkTest, Illuminate\Database\Eloquent\Factories\Factory, Illuminate\Support\Facades\Hash, Illuminate\Validation\Rule, Laravel\Socialite\Facades\Socialite, Laravel\Socialite\Two\User (+2 more)

### Community 158 - "PointsHistory"
Cohesion: 0.09
Nodes (7): PointsHistory, AccountSummaryTest, AdminUpdateUserTest, PlatformCreditTest, PointsHistoryLocaleTest, PointsHistoryOrderTest, PointsHistoryRedeemedTypeTest

### Community 159 - "MapsLinkField.vue"
Cohesion: 0.15
Nodes (14): busy, emit, error, found, onPaste(), resolve(), { t }, url (+6 more)

### Community 163 - "devDependencies"
Cohesion: 0.25
Nodes (8): devDependencies, autoprefixer, postcss, tailwindcss, vite, @vitejs/plugin-basic-ssl, @vitejs/plugin-vue, vitest

### Community 164 - "Controller"
Cohesion: 0.18
Nodes (6): CarbonSourcesController, Controller, SessionController, Illuminate\Foundation\Auth\Access\AuthorizesRequests, Illuminate\Foundation\Validation\ValidatesRequests, Illuminate\Routing\Controller

### Community 168 - "RewardConfigService"
Cohesion: 0.13
Nodes (6): self, PlatformCreditService, PlatformSettingsService, RewardConfigService, Illuminate\Filesystem\Filesystem, InvalidArgumentException

### Community 169 - "RVM Web Application: Test Plan Results (T01–T09) and Issue Register"
Cohesion: 0.40
Nodes (4): Issue Register (§8), Not covered by this run, Results, RVM Web Application: Test Plan Results (T01–T09) and Issue Register

### Community 170 - "awardPoints"
Cohesion: 0.43
Nodes (6): isNetworkError(), newIdempotencyKey(), retryOnce(), saveUserItem(), awardPoints(), randomPointsFallback()

### Community 172 - "Location"
Cohesion: 0.32
Nodes (3): Location, PlatformPublicTest, Illuminate\Database\Eloquent\Relations\HasMany

### Community 176 - "VoucherView.vue"
Cohesion: 0.15
Nodes (11): VoucherView(), auth, error, load(), loading, markError, marking, markUsed() (+3 more)

### Community 177 - "LanguageSwitch.vue"
Cohesion: 0.26
Nodes (9): act(), button, choose(), { locale, languages, currentLanguage, setLanguage }, onKey, onPointer(), open, root (+1 more)

### Community 178 - "countMachinesInScope"
Cohesion: 0.43
Nodes (5): countMachinesInScope(), machinesInScope(), machines, scopedMachines, statsCards

### Community 182 - "CarbonSourcesNote.vue"
Cohesion: 0.22
Nodes (6): displayedSource(), error, loading, sources, { t }, formatSourceLine()

### Community 185 - "LocationCard.vue"
Cohesion: 0.29
Nodes (7): icons, { t }, isRvmMachine(), pillTone(), statusPill(), tones, isRvmCard()

### Community 186 - "rewardCategory.test.js"
Cohesion: 0.53
Nodes (3): KNOWN, rewardCategoryKey(), rewardCategoryLabel()

### Community 187 - "normalize_material"
Cohesion: 0.31
Nodes (3): normalize_material(), Material slugs for the 2-bin DSME machine. Only tin (aluminum) and plastic have…, NormalizeMaterialTest

### Community 189 - "machineCodes.js"
Cohesion: 0.50
Nodes (3): plannedCodes(), SUFFIX, plannedMachineCodes

### Community 190 - "Claude ↔ Codex shared folder"
Cohesion: 0.40
Nodes (4): Claude ↔ Codex shared folder, How to talk in `discussion.md`, Language, Layout

### Community 195 - "RecyclingSession"
Cohesion: 0.12
Nodes (7): ExpireStaleSessions, QrSession, RecyclingSession, DemoSessionMachineTest, QrLifetimeTest, SessionStatusAndGraceTest, Illuminate\Support\Carbon

### Community 198 - "startLimitEnd"
Cohesion: 0.50
Nodes (5): flushChamber(), confirmEndSession(), materialLimit(), { showOverlay: showIdleOverlay, msLeft: idleMsLeft, poke: pokeIdle, sessionEnded, endingSession }, startLimitEnd()

### Community 201 - "PlatformSettingsCard.vue"
Cohesion: 0.22
Nodes (6): fields, error, saved, saving, settings, { t }

### Community 202 - "VoucherModal.vue"
Cohesion: 0.18
Nodes (14): formatDate(), isUsed, props, qrDataUrl, saveError, saveImage(), saving, { t } (+6 more)

### Community 203 - "CashOutStatus.vue"
Cohesion: 0.25
Nodes (7): icons, meta, props, providerLabel, reasonText, { t, te, locale }, statusMeta()

### Community 204 - "ManageDestinations.vue"
Cohesion: 0.28
Nodes (8): busy, cancelBtn, emit, error, remove(), showToast, { t }, target

### Community 206 - "normalizeMachine"
Cohesion: 0.31
Nodes (5): BIN_LEVEL_KEYS, normalizeMachine(), validateMachineName(), addMachine(), saveMachine()

### Community 208 - "intl"
Cohesion: 0.13
Nodes (18): AUDIT_ACTION_LABELS, detailsMessage(), formatAuditLog(), base, titleCase(), auditActionLabel(), auditLabel(), auditMessage() (+10 more)

### Community 209 - "RewardRedemption"
Cohesion: 0.12
Nodes (5): RewardRedemption, CashOutException, CashOutService, DueDate, Illuminate\Pagination\LengthAwarePaginator

### Community 213 - "IdleOverlay.vue"
Cohesion: 0.50
Nodes (3): progress, props, seconds

### Community 214 - "kioskDemo.js"
Cohesion: 0.39
Nodes (7): DEMO_ITEMS, itemCounts(), itemSaveOutcome(), RESUME_TO_CHOOSE, resumeStep(), sessionMatchesMachine(), simulatedConfidence()

### Community 216 - "PrivacyView.vue"
Cohesion: 0.32
Nodes (4): PrivacyView(), content, doc, { locale }

### Community 217 - "scripts"
Cohesion: 0.40
Nodes (5): scripts, build, dev, preview, test

### Community 219 - "LandingView.vue"
Cohesion: 0.09
Nodes (22): getLenis(), acceptedChips, barLabel, heroEl, intlLocale, itemsText(), { locale, t }, machineTypes (+14 more)

### Community 231 - "heartbeat.js"
Cohesion: 0.38
Nodes (4): HEARTBEAT_INTERVAL_MS, startHeartbeat(), tick(), isMachineFault()

### Community 241 - "qrToken.js"
Cohesion: 0.70
Nodes (3): afterQrExpiry(), QR_LIFETIME_SECONDS, QR_MAX_REFRESHES

## Knowledge Gaps
- **862 isolated node(s):** `name`, `type`, `description`, `keywords`, `license` (+857 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 1356 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **58 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `User` connect `User` to `BinCollectionRequested`, `TestCase`, `Illuminate\Http\JsonResponse`, `RewardItem`, `FormalReportService`, `AdminPlatformTest`, `AdminCachingTest`, `.config`, `Illuminate\Database\Eloquent\Model`, `AdminPaginationTest`, `DetectionLog`, `AdminPlatformSettingsTest`, `AdminKioskMaintenanceTest`, `AuthController.php`, `PointsHistory`, `UserPlatformImpactTest.php`, `DemoDataGenerator`, `Controller`, `Transaction`, `RewardConfigService`, `CashOutSettingsTest`, `DemoDataGeneratorTest`, `CashOutNotifier`, `Location`, `AdminTableExportTest`, `Closure`, `CashOutSettings`, `ActiveSessionTest`, `AdminLog`, `RecyclingSession`, `RewardRedemption`, `RewardVoucherTest`, `CashOutCreateTest`, `DetectionLogTest.php`, `EnforceIdleTimeoutTest.php`, `AdminCompactorSettingsTest`, `CashOutMigrationTest`, `CashOutAdminTest`, `MachineHeartbeatTest`, `RvmMachine`, `.mail`, `ExpireStaleSessionsTest`, `CashRedeemTest`, `AccountSuspensionTest`, `DemoFlagTest`, `PlatformSimulation`, `AdminTransactionFiltersTest`, `OneMachineRuleTest`?**
  _High betweenness centrality (0.052) - this node is a cross-community bridge._
- **Why does `TestCase` connect `TestCase` to `HardwareCompactorProxyTest`, `api.php`, `RewardItem`, `FormalReportService`, `AdminPlatformTest`, `AdminCachingTest`, `AdminPaginationTest`, `CompactorSettingsService`, `DetectionLog`, `CarbonService`, `AiService`, `AdminPlatformSettingsTest`, `AdminKioskMaintenanceTest`, `AuthController.php`, `PointsHistory`, `UserPlatformImpactTest.php`, `Transaction`, `CashOutSettingsTest`, `DemoDataGeneratorTest`, `Location`, `AdminTableExportTest`, `Test Application Bootstrap`, `ActiveSessionTest`, `AdminLog`, `RecyclingSession`, `RewardVoucherTest`, `CashOutCreateTest`, `DetectionLogTest.php`, `EnforceIdleTimeoutTest.php`, `AdminCompactorSettingsTest`, `CashOutMigrationTest`, `PayoutDestination`, `CashOutAdminTest`, `MachineHeartbeatTest`, `RvmMachine`, `.mail`, `ExpireStaleSessionsTest`, `CashRedeemTest`, `AccountSuspensionTest`, `DemoFlagTest`, `AdminTransactionFiltersTest`, `OneMachineRuleTest`, `User`?**
  _High betweenness centrality (0.035) - this node is a cross-community bridge._
- **Why does `RvmMachine` connect `RvmMachine` to `BinCollectionRequested`, `api.php`, `TestCase`, `Illuminate\Http\JsonResponse`, `Carbon\Carbon`, `FormalReportService`, `AdminPlatformTest`, `.config`, `Illuminate\Database\Eloquent\Model`, `AdminPaginationTest`, `CarbonService`, `Illuminate\Http\Request`, `AdminKioskMaintenanceTest`, `AuthController.php`, `PointsHistory`, `UserPlatformImpactTest.php`, `DemoDataGenerator`, `Controller`, `Transaction`, `RewardConfigService`, `DemoDataGeneratorTest`, `Location`, `AdminTableExportTest`, `Closure`, `ActiveSessionTest`, `AdminLog`, `RecyclingSession`, `CashOutCreateTest`, `DetectionLogTest.php`, `EnforceIdleTimeoutTest.php`, `MachineHeartbeatTest`, `ExpireStaleSessionsTest`, `.mail`, `Illuminate\Database\Eloquent\Builder`, `DemoFlagTest`, `PlatformSimulation`, `AdminTransactionFiltersTest`, `OneMachineRuleTest`, `User`?**
  _High betweenness centrality (0.028) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `RvmMachine` (e.g. with `.booted()` and `.booted()`) actually correct?**
  _`RvmMachine` has 2 INFERRED edges - model-reasoned connections that need verification._
- **What connects `name`, `type`, `description` to the rest of the system?**
  _862 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `AdminView.vue` be split into smaller, more focused modules?**
  _Cohesion score 0.010362146444620671 - nodes in this community are weakly interconnected._
- **Should `BinCollectionRequested` be split into smaller, more focused modules?**
  _Cohesion score 0.11693548387096774 - nodes in this community are weakly interconnected._