# Graph Report - RVM  (2026-11-29)

## Corpus Check
- 508 files · ~334,478 words
- Verdict: corpus is large enough that graph structure adds value.

## Summary
- 3741 nodes · 8603 edges · 220 communities (115 shown, 49 thin omitted)
- Extraction: 96% EXTRACTED · 4% INFERRED · 0% AMBIGUOUS · INFERRED: 314 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `12d32eec`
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
- AdminController.php
- AdminPaginationTest
- fetchTabData
- SessionStatusAndGraceTest
- DetectionLog
- CarbonService
- LocationCard.vue
- LoginView.vue
- ActivityView.vue
- TransactionController
- router/index.js
- RewardsView.vue
- UserPlatformImpactTest
- t
- SessionSummaryView.vue
- transactionDisplay.js
- Backend Build Config
- Carbon\Carbon
- api.js
- App & Broadcast Providers
- dependencies
- KioskQrView.vue
- saveDetectionReview
- CashOutSettingsTest
- DemoKioskSessionView.vue
- useLanguage.js
- Transaction
- detectionDateRange.js
- ai_service_4bin/app.py
- Event Service Provider
- ActiveSessionSheet.vue
- Closure
- Console Kernel Scheduling
- Illuminate\Support\Facades\DB
- App.vue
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
- MaintenanceRecord
- Signed URL Middleware
- CSRF Verification Middleware
- Database Connection Helper
- MachineTest
- correctDisabledReason
- Machine
- AdminAuditLogTest
- CashOutCreateTest
- Review Focus
- swipe.js
- MaintenanceHistoryModal.vue
- toDatetimeLocalValue
- FrontEnd/package.json
- MachineApiTest
- SessionDetailModal.vue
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
- LanguageSwitch.vue
- Illuminate\Database\Eloquent\Builder
- tapGesture.test.js
- CashRedeemTest
- vitest
- AccountSuspensionTest
- RecyclingSession
- GpioDriverTest
- UserAvatar.vue
- AdminTransactionFiltersTest
- OneMachineRuleTest
- CountUp.vue
- AdminCarbonStatsTest.php
- test_yolo.py
- PlatformMachineDashboard.vue
- HardwareCompactorProxyTest
- dataScope.test.js
- adminTabState.js
- DashboardView.vue
- QrController.php
- compactorFlow.js
- Illuminate\Http\Request
- continueSwitch
- Handler
- rvm-kiosk-launch.sh
- extractQrToken
- redeemNow
- AdminPlatformTest
- brandLocales.test.js
- depositAndWait
- vercel.json
- CompactorSettingsService
- Illuminate\Support\Facades\Schema
- _UsbCameraWrapper
- AdminPlatformSettingsTest
- AdminKioskMaintenanceTest
- static
- PointsHistory
- startCameraMode
- UserController
- ai_service_4bin/README.md
- start.sh
- devDependencies
- Controller
- RewardConfigService
- RVM Web Application: Test Plan Results (T01–T09) and Issue Register
- awardPoints
- Illuminate\Database\Schema\Blueprint
- LastLoginTest.php
- countMachinesInScope
- rewardCategory.test.js
- AdminCashRedeemSettingsTest
- machineCodes.js
- Claude ↔ Codex shared folder
- 2026_11_15_000001_add_display_no_to_users_table.php
- QrSession
- startLimitEnd
- VoucherModal.vue
- scrollReveal.js
- voucher.js
- platformNavGroups
- intl
- User
- vue
- FrontEnd/vite.config.js
- scripts
- LandingView.vue
- localeChecks.test.js
- changePassword
- num
- AGENTS.md

## God Nodes (most connected - your core abstractions)
1. `User` - 279 edges
2. `RvmMachine` - 209 edges
3. `TestCase` - 171 edges
4. `RewardRedemption` - 113 edges
5. `RecyclingSession` - 112 edges
6. `t` - 101 edges
7. `Transaction` - 84 edges
8. `AdminController` - 75 edges
9. `vitest` - 75 edges
10. `PointsHistory` - 62 edges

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

## Communities (220 total, 49 thin omitted)

### Community 0 - "AdminView.vue"
Cohesion: 0.01
Nodes (171): activeDetectionDateFilter, activeMachines, activeTab, adminMachines, adminRedemptions, applyingRewardCrop, auditAction, auditActions (+163 more)

### Community 1 - "BinCollectionRequested"
Cohesion: 0.10
Nodes (19): BinCollectionRequested, Content, Envelope, CashOutRejectedMail, self, FormalReportGenerated, Content, Envelope (+11 more)

### Community 2 - "Composer Configuration"
Cohesion: 0.04
Nodes (47): pestphp/pest-plugin, php-http/discovery, autoload, autoload-dev, psr-4, psr-4, config, allow-plugins (+39 more)

### Community 3 - "RvmSessionView.vue"
Cohesion: 0.05
Nodes (39): aiConfidence, aiDetected, annotatedImageDataUrl, auth, cameraCountdown, cameraMode, cameraStreamUrl, canvasRef (+31 more)

### Community 4 - "ai_service/app.py"
Cohesion: 0.13
Nodes (14): capture(), classify(), _generate_mjpeg(), health(), _PiCameraWrapper, route, Wraps Picamera2 so capture_array() always returns true RGB. Picamera2's…, Frees the USB webcam handle (no-op for the Pi's dedicated CSI camera) so a… (+6 more)

### Community 6 - "UserSettingsView.vue"
Cohesion: 0.04
Nodes (38): auth, carbonText, confirmDelete, conversionRate, deleteConfirmText, deletingAccount, draft, draftHex (+30 more)

### Community 7 - "TestCase"
Cohesion: 0.04
Nodes (27): AdminLog, AdminMapsLinkTest, AdminRewardConfigTest, AuthControllerLocaleTest, ExampleTest, GoogleRedirectFrontendOriginTest, IndonesianLocaleTest, MachineOrderTest (+19 more)

### Community 8 - "Illuminate\Http\JsonResponse"
Cohesion: 0.08
Nodes (3): AdminController, AdminTableExport, Illuminate\Http\JsonResponse

### Community 9 - "RewardItem"
Cohesion: 0.07
Nodes (8): RewardItem, RewardItemImage, AdminRewardItemsCrudTest, RewardCatalogTest, RewardItemAvailabilityTest, RewardRedeemTest, RewardVoucherTest, UploadedFile

### Community 11 - "GpioDriver"
Cohesion: 0.11
Nodes (15): GpioDriver, HardwareError, Real GPIO driver for the 2-bin DSME machine (HW_DRIVER=gpio). Ported from…, Stop every motor and close the flap. Called after any failure., Open the flap and hold it so the item drops into the compactor., Press the batch, then bring the compactor back., Tilt to the material's bin, hold, then return to the limit switch., Release the pins (tests and shutdown). (+7 more)

### Community 12 - "ScanView.vue"
Cohesion: 0.07
Nodes (31): ScanView(), scanOutcome(), activeMachines, activeStore, auth, cameraActive, cameraError, cameraSupported (+23 more)

### Community 13 - "FormalReportService"
Cohesion: 0.06
Nodes (16): FormalReportService, ReadsExcelDownloads, AdminDataScopeTest, AdminTableExportTest, LastLoginTest, UserDisplayNumberTest, FormalReportServiceTest, Illuminate\Testing\TestResponse (+8 more)

### Community 14 - "♻️ Reverse Vending Machine (RVM) — Full Stack Web System"
Cohesion: 0.05
Nodes (38): 0. Prasyarat ✅ (sudah diverifikasi), 10. Opsional — HTTPS dengan sertifikat terpercaya (Let's Encrypt), 1. Install paket sistem, 2. Permission GPIO & kamera, 3. Clone project & setup database, 4. Backend (Laravel), 5. AI service (kamera + YOLO + servo), 6. Frontend (build production) (+30 more)

### Community 15 - "RegisterView.vue"
Cohesion: 0.10
Nodes (23): RegisterView(), auth, clearDraft(), error, form, handleRegister(), handleResendOtp(), handleVerifyOtp() (+15 more)

### Community 17 - ".config"
Cohesion: 0.06
Nodes (11): AuthController, MachineAuthMiddleware, TrustProxies, TelegramClient, FonnteService, PlatformRequest, SecurityLog, PlatformFlagTest (+3 more)

### Community 18 - "AdminController.php"
Cohesion: 0.06
Nodes (16): CompactorBatch, ComposterDeposit, Location, Carbon, PlatformSimulation, UserImpactService, PlatformPublicTest, PlatformTickTest (+8 more)

### Community 20 - "fetchTabData"
Cohesion: 0.05
Nodes (40): BIN_LEVEL_KEYS, normalizeMachine(), isFresh(), resolveLoadingFlag(), TAB_LOADING_FLAG, validateMachineName(), addMachine(), changeAuditPerPage() (+32 more)

### Community 22 - "DetectionLog"
Cohesion: 0.07
Nodes (11): DemoData, ExpireStaleSessions, MachineKey, OrganizeDetectionCaptures, PlatformTick, DetectionLog, DetectionCaptureStorage, AdminDetectionLogsTest (+3 more)

### Community 23 - "CarbonService"
Cohesion: 0.07
Nodes (10): PublicStatsController, CarbonService, GoogleMapsLinkService, ActiveSessionTest, CarbonSourcesTest, CarbonServiceTest, DueDateTest, ExampleTest (+2 more)

### Community 24 - "LocationCard.vue"
Cohesion: 0.14
Nodes (17): icons, { t }, buildMachineAlerts(), connectivitySummary(), now, machineAvailability(), machineConnectivity(), ONLINE_WINDOW_MS (+9 more)

### Community 25 - "LoginView.vue"
Cohesion: 0.10
Nodes (20): LoginView(), auth, error, form, handleEmailLogin(), handleResendLoginOtp(), handleSendOtp(), handleVerifyLoginOtp() (+12 more)

### Community 26 - "ActivityView.vue"
Cohesion: 0.06
Nodes (35): ActivityView(), activeFilterCount(), buildActivityTimeline(), filterTimeline(), groupByDay(), RANGE_DAYS, RECYCLING_KINDS, SIMULATED_SOURCES (+27 more)

### Community 28 - "router/index.js"
Cohesion: 0.04
Nodes (50): activeKey, route, AdminView(), DemoKioskSessionView(), GoodbyeView(), KioskLandingView(), NotFoundView(), PrivacyView() (+42 more)

### Community 29 - "RewardsView.vue"
Cohesion: 0.12
Nodes (19): RewardsView(), activeCategory, activeVoucher, auth, categories, detailItem, fetchItems(), fetchVouchers() (+11 more)

### Community 31 - "t"
Cohesion: 0.08
Nodes (39): cleanParams(), downloadExcel(), excelFilename(), kioskLink(), buildRewardUpdatePayload(), addRewardItem(), askConfirm(), barChartOptions (+31 more)

### Community 32 - "SessionSummaryView.vue"
Cohesion: 0.10
Nodes (23): shouldAutoReturn(), startCountdown(), onEnded(), SessionSummaryView(), setKioskToken(), isDemoKioskPath(), kioskBase(), pathOf() (+15 more)

### Community 33 - "transactionDisplay.js"
Cohesion: 0.17
Nodes (15): AI_CONFIDENCE_MIN, BIN_LETTERS, cap(), confidenceLevel(), isKnown(), itemLabel(), percentOf(), RESULT_CODES (+7 more)

### Community 34 - "Backend Build Config"
Cohesion: 0.14
Nodes (12): devDependencies, axios, laravel-vite-plugin, vite, axios, vite, private, scripts (+4 more)

### Community 35 - "Carbon\Carbon"
Cohesion: 0.07
Nodes (8): PlatformController, AiService, DemoDataGenerator, Carbon, PlatformTelemetry, GuestCarbonTest, Carbon\Carbon, Carbon\CarbonInterface

### Community 36 - "api.js"
Cohesion: 0.12
Nodes (20): demoMachineGuard(), GoogleCallbackView(), api, registerClearAuth(), storedKioskToken, useActiveSessionStore, useAuthStore, isDemoMachine() (+12 more)

### Community 37 - "App & Broadcast Providers"
Cohesion: 0.20
Nodes (5): AppServiceProvider, BroadcastServiceProvider, Illuminate\Support\Facades\Broadcast, Illuminate\Support\Facades\Facade, Illuminate\Support\ServiceProvider

### Community 38 - "dependencies"
Cohesion: 0.14
Nodes (14): dependencies, axios, chart.js, jsqr, leaflet, lenis, @phosphor-icons/vue, pinia (+6 more)

### Community 39 - "KioskQrView.vue"
Cohesion: 0.10
Nodes (31): KioskQrView(), DELAYS_MS, isTemporaryQrError(), qrRetryDelay(), afterQrExpiry(), QR_LIFETIME_SECONDS, QR_MAX_REFRESHES, base (+23 more)

### Community 40 - "saveDetectionReview"
Cohesion: 0.15
Nodes (16): filterHidden(), pruneSettled(), removeLog(), restoreLog(), a, b, c, closeIncorrectReview() (+8 more)

### Community 42 - "DemoKioskSessionView.vue"
Cohesion: 0.07
Nodes (40): DEMO_ITEMS, itemCounts(), itemSaveOutcome(), RESUME_TO_CHOOSE, resumeStep(), sessionMatchesMachine(), simulatedConfidence(), aiConfidence (+32 more)

### Community 43 - "useLanguage.js"
Cohesion: 0.12
Nodes (20): applyLanguage(), browserStorage(), CODES, htmlLang(), INTL, isLanguage(), LANGUAGES, resolveStoredLanguage() (+12 more)

### Community 44 - "Transaction"
Cohesion: 0.10
Nodes (4): Transaction, DemoDataGeneratorTest, Carbon, TransactionCompleteAtomicityTest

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
Cohesion: 0.07
Nodes (28): cancelBtn, closeBtn, confirming, dialogEl, emit, endBtn, endError, ending (+20 more)

### Community 49 - "Closure"
Cohesion: 0.08
Nodes (17): AdminMiddleware, EnforceIdleTimeout, EnsureAccountActive, EnsurePlatformMode, KioskAuthMiddleware, RedirectIfAuthenticated, SetLocaleFromHeader, RouteServiceProvider (+9 more)

### Community 50 - "Console Kernel Scheduling"
Cohesion: 0.47
Nodes (3): Kernel, Illuminate\Console\Scheduling\Schedule, Illuminate\Foundation\Console\Kernel

### Community 51 - "Illuminate\Support\Facades\DB"
Cohesion: 0.10
Nodes (7): CashRedeemSettingsService, CollidingUser, Illuminate\Database\QueryException, Illuminate\Foundation\Testing\DatabaseMigrations, Illuminate\Support\Facades\DB, Illuminate\Support\Facades\Validator, Illuminate\Support\Str

### Community 52 - "App.vue"
Cohesion: 0.11
Nodes (24): auth, route, showAppNav, showKioskDemo, showToast(), theme, toastState, toggleTheme() (+16 more)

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

### Community 72 - "correctDisabledReason"
Cohesion: 0.27
Nodes (11): closeDetectionViewer(), correctDisabledReason(), isReviewable(), isUnknownPrediction(), markCorrect(), normalizedPrediction(), openIncorrectReview(), reviewDisabledReason() (+3 more)

### Community 92 - "Machine"
Cohesion: 0.17
Nodes (3): Machine, Ask the driver whether the machine is safe to run (flap closed, tilt at its…, Chamber material/count once the running and queued jobs finish, plus the…

### Community 94 - "CashOutCreateTest"
Cohesion: 0.10
Nodes (4): AppSetting, UserPayoutAccount, CashOutSettings, CashOutCreateTest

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
Cohesion: 0.15
Nodes (12): axios, vite, name, private, version, autoprefixer, chart.js, jsqr (+4 more)

### Community 100 - "MachineApiTest"
Cohesion: 0.13
Nodes (4): create_machine_blueprint(), HTTP routes for the 2-bin compactor (see hardware.Machine). Laravel proxies…, fake_require_api_key(), MachineApiTest

### Community 101 - "SessionDetailModal.vue"
Cohesion: 0.13
Nodes (13): closeBtn, emit, items, loadError, loading, materialLabel(), props, summary (+5 more)

### Community 103 - "AppSelect.vue"
Cohesion: 0.10
Nodes (29): bounds, changePage(), changePerPage(), emit, pageItems, props, { t, locale }, button (+21 more)

### Community 105 - "Discussion: e-wallet cash-out"
Cohesion: 0.09
Nodes (22): [Claude] 2026-11-29 12:45, [Claude] 2026-11-29 12:50, [Claude] 2026-11-29 13:05, [Claude] 2026-11-29 13:25, [Claude] 2026-11-29 13:35, [Claude] 2026-11-29 13:50, [Claude] 2026-11-29 14:05, [Claude] 2026-11-29 14:40 (+14 more)

### Community 106 - "PayoutDestination"
Cohesion: 0.12
Nodes (3): PayoutDestination, self, PayoutDestinationTest

### Community 108 - "PlaceholderDriver"
Cohesion: 0.15
Nodes (6): chamber_capacity(), PlaceholderDriver, Compactor hardware for the 2-bin DSME RVM. A gate (flap) servo holds the item…, A deposit's capacity: a whole number 1..MAX_CHAMBER_CAPACITY, else the default., Stands in for the real GPIO driver: same timing, no hardware., PlaceholderDriverTest

### Community 109 - "payout.js"
Cohesion: 0.27
Nodes (12): amountChips(), maskAccount(), newOperationId(), normalizeBankAccount(), normalizeMobile(), pointsForSen(), senForPoints(), senPerUnit() (+4 more)

### Community 110 - "vue-i18n"
Cohesion: 0.05
Nodes (28): busy, error, found, { t }, url, activity, error, page (+20 more)

### Community 112 - "RvmMachine"
Cohesion: 0.07
Nodes (8): RvmMachine, ExpireStaleSessionsTest, MachineDeleteGuardTest, MachineTypeIsolationTest, PublicStatsTest, SecurityLogTest, PlatformTelemetryTest, Illuminate\Support\Facades\Log

### Community 113 - ".mail"
Cohesion: 0.08
Nodes (6): AdminBinCollectionEmailTest, AdminEmailFormalReportTest, AuthVerificationGateTest, CashOutDeletionTest, CashOutNotificationTest, Closure

### Community 114 - "LanguageSwitch.vue"
Cohesion: 0.13
Nodes (19): act(), emit, onClick(), onKey(), onPointer(), open, props, root (+11 more)

### Community 116 - "tapGesture.test.js"
Cohesion: 0.26
Nodes (9): installGhostClickGuard(), mounted(), GHOST_CLICK_MS, GHOST_CLICK_RADIUS_PX, isGhostClick(), isTap(), TAP_MAX_MOVE_PX, TAP_MAX_MS (+1 more)

### Community 118 - "vitest"
Cohesion: 0.16
Nodes (9): flattenKeys(), __dirname, leaves(), messages, platformMessages, COMPACTOR_KEYS, __dirname, KEYS (+1 more)

### Community 120 - "RecyclingSession"
Cohesion: 0.08
Nodes (6): RecyclingSession, AccountSummaryTest, AdminExportExcelTest, DemoFlagTest, DetectionLogTest, WeighAwardsConfiguredPointsTest

### Community 121 - "GpioDriverTest"
Cohesion: 0.14
Nodes (7): duty(), GpioDriverTest, run(), PWM duty of a servo pulse of `ms` milliseconds at 50 Hz., Switch releases when the tilt drives out; presses again shortly after the…, [(on_time, off_time), ...] of a relay pin., skipIf

### Community 122 - "UserAvatar.vue"
Cohesion: 0.18
Nodes (13): iconSize, initial, picked, props, style, AVATAR_COLOURS, AVATAR_ICONS, DEFAULT_AVATAR (+5 more)

### Community 125 - "CountUp.vue"
Cohesion: 0.29
Nodes (7): el, props, reducedMotion(), run(), seen, shown, text

### Community 127 - "test_yolo.py"
Cohesion: 0.46
Nodes (7): drop_back_left(), drop_back_right(), drop_front_left(), drop_front_right(), move_slowly(), reset_servo_initial(), trigger_servo_thread()

### Community 128 - "PlatformMachineDashboard.vue"
Cohesion: 0.05
Nodes (49): numberFormatter, fmt(), fields, fields, across, avgOf(), barData, barOptions (+41 more)

### Community 130 - "dataScope.test.js"
Cohesion: 0.17
Nodes (9): DATA_SCOPE_KEY, DATA_SCOPES, isStaleScope(), readDataScope(), writeDataScope(), DAYS, weekdayLabel(), fetchChartData() (+1 more)

### Community 131 - "adminTabState.js"
Cohesion: 0.32
Nodes (6): buildAdminQuery(), DEFAULT_ADMIN_TAB, DEFAULT_DETECTION_VIEW, DETECTION_VIEWS, parseAdminQuery(), TABS

### Community 132 - "DashboardView.vue"
Cohesion: 0.08
Nodes (19): DashboardView(), demoDataLabel, googleLoginEnabled, platformMode, splitColumns(), auth, AVAILABILITY_LABEL, binTypes (+11 more)

### Community 135 - "compactorFlow.js"
Cohesion: 0.24
Nodes (13): ACCEPTED_2BIN, AUTO_END_SECONDS, limitEndsSession(), limitFor(), oneDecision(), readDepositResult(), SESSION_LIMIT_PER_MATERIAL, sessionLimitReached() (+5 more)

### Community 136 - "Illuminate\Http\Request"
Cohesion: 0.15
Nodes (7): CashOutAdminController, CashOutController, Authenticate, DueDate, Illuminate\Auth\Middleware\Authenticate, Illuminate\Contracts\Http\Kernel, Illuminate\Http\Request

### Community 137 - "continueSwitch"
Cohesion: 0.50
Nodes (5): claimSwitchDecision(), continueSwitch, openMaterialSwitch(), stopSwitchTimer(), takeBackSwitch()

### Community 138 - "Handler"
Cohesion: 0.33
Nodes (3): BaseHTTPRequestHandler, Handler, Local-only companion for the RVM kiosk's admin "Maintenance" action. Runs as…

### Community 139 - "rvm-kiosk-launch.sh"
Cohesion: 0.60
Nodes (5): new_bytes(), rvm-kiosk-launch.sh script, size_of(), start_ai(), uptime_s()

### Community 140 - "extractQrToken"
Cohesion: 0.43
Nodes (7): extractQrToken(), closeMaintenance(), scanMaintFrame(), startMaintCamera(), stopMaintCamera(), submitMaintenance(), toggleMaintCamera()

### Community 141 - "redeemNow"
Cohesion: 0.33
Nodes (6): deleteAccount(), loadRedemptionHistory(), loadSummary(), redeemNow(), saveAvatar(), showToast

### Community 144 - "brandLocales.test.js"
Cohesion: 0.19
Nodes (5): adminUi, SOURCES, used, LANGS, content

### Community 145 - "depositAndWait"
Cohesion: 0.20
Nodes (14): depositItem(), getHardwareState(), isFlapEmpty(), tick(), isMachineFault(), autoStartFlow(), delay(), depositAndWait() (+6 more)

### Community 146 - "vercel.json"
Cohesion: 0.50
Nodes (3): framework, rewrites, $schema

### Community 153 - "_UsbCameraWrapper"
Cohesion: 0.23
Nodes (5): Wraps an OpenCV VideoCapture (USB webcam) behind the same capture_array() ->…, _UsbCameraWrapper, Wraps an OpenCV VideoCapture (USB webcam) behind the same capture_array() ->…, _UsbCameraWrapper, RuntimeError

### Community 157 - "static"
Cohesion: 0.24
Nodes (4): self, UserFactory, Illuminate\Database\Eloquent\Factories\Factory, static

### Community 158 - "PointsHistory"
Cohesion: 0.10
Nodes (7): PointsHistory, PlatformCreditService, AdminUpdateUserTest, PlatformCreditTest, PointsHistoryLocaleTest, TransactionRejectNoDeductionTest, InvalidArgumentException

### Community 159 - "startCameraMode"
Cohesion: 0.22
Nodes (9): emit, onPaste(), resolve(), captureFromCamera(), captureFromHardware(), drawBoundingBoxes(), openCamera(), startCameraMode() (+1 more)

### Community 163 - "devDependencies"
Cohesion: 0.25
Nodes (8): devDependencies, autoprefixer, postcss, tailwindcss, vite, @vitejs/plugin-basic-ssl, @vitejs/plugin-vue, vitest

### Community 164 - "Controller"
Cohesion: 0.13
Nodes (7): CarbonSourcesController, Controller, MachineController, SessionController, Illuminate\Foundation\Auth\Access\AuthorizesRequests, Illuminate\Foundation\Validation\ValidatesRequests, Illuminate\Routing\Controller

### Community 168 - "RewardConfigService"
Cohesion: 0.18
Nodes (3): PlatformSettingsService, RewardConfigService, Illuminate\Filesystem\Filesystem

### Community 169 - "RVM Web Application: Test Plan Results (T01–T09) and Issue Register"
Cohesion: 0.40
Nodes (4): Issue Register (§8), Not covered by this run, Results, RVM Web Application: Test Plan Results (T01–T09) and Issue Register

### Community 170 - "awardPoints"
Cohesion: 0.43
Nodes (6): isNetworkError(), newIdempotencyKey(), retryOnce(), saveUserItem(), awardPoints(), randomPointsFallback()

### Community 173 - "LastLoginTest.php"
Cohesion: 0.35
Nodes (4): GoogleCallbackAccountLinkTest, Laravel\Socialite\Facades\Socialite, Laravel\Socialite\Two\User, Mockery

### Community 178 - "countMachinesInScope"
Cohesion: 0.43
Nodes (5): countMachinesInScope(), machinesInScope(), machines, scopedMachines, statsCards

### Community 186 - "rewardCategory.test.js"
Cohesion: 0.53
Nodes (3): KNOWN, rewardCategoryKey(), rewardCategoryLabel()

### Community 189 - "machineCodes.js"
Cohesion: 0.50
Nodes (3): plannedCodes(), SUFFIX, plannedMachineCodes

### Community 190 - "Claude ↔ Codex shared folder"
Cohesion: 0.40
Nodes (4): Claude ↔ Codex shared folder, How to talk in `discussion.md`, Language, Layout

### Community 195 - "QrSession"
Cohesion: 0.13
Nodes (5): QrSession, DemoSessionMachineTest, EnforceIdleTimeoutTest, QrLifetimeTest, Illuminate\Support\Carbon

### Community 198 - "startLimitEnd"
Cohesion: 0.50
Nodes (5): flushChamber(), confirmEndSession(), materialLimit(), { showOverlay: showIdleOverlay, msLeft: idleMsLeft, poke: pokeIdle, sessionEnded, endingSession }, startLimitEnd()

### Community 202 - "VoucherModal.vue"
Cohesion: 0.25
Nodes (8): formatDate(), isUsed, props, qrDataUrl, saveError, saveImage(), saving, { t }

### Community 206 - "voucher.js"
Cohesion: 0.39
Nodes (6): loadImage(), voucherImageDataUrl(), voucherLink(), voucherQrDataUrl(), wrapLines(), qrcode

### Community 208 - "intl"
Cohesion: 0.13
Nodes (18): AUDIT_ACTION_LABELS, detailsMessage(), formatAuditLog(), base, titleCase(), auditActionLabel(), auditLabel(), auditMessage() (+10 more)

### Community 209 - "User"
Cohesion: 0.05
Nodes (18): CashOutPaidMail, self, CashOutAction, CashOutNotification, RewardRedemption, User, CashOutException, CashOutNotifier (+10 more)

### Community 213 - "vue"
Cohesion: 0.14
Nodes (18): progress, props, seconds, IDLE_COUNTDOWN_MS, IDLE_MS, mount(), useIdleTimer(), SESSION_ENDED_MS (+10 more)

### Community 216 - "FrontEnd/vite.config.js"
Cohesion: 0.33
Nodes (3): AI_SERVICE_API_KEY, @vitejs/plugin-basic-ssl, @vitejs/plugin-vue

### Community 217 - "scripts"
Cohesion: 0.40
Nodes (5): scripts, build, dev, preview, test

### Community 219 - "LandingView.vue"
Cohesion: 0.07
Nodes (30): getLenis(), NO_LENIS_ROUTES, start(), stop(), sync(), useLenisScroll(), LandingView(), acceptedChips (+22 more)

## Knowledge Gaps
- **815 isolated node(s):** `name`, `type`, `description`, `keywords`, `license` (+810 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 1303 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **49 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `User` connect `User` to `TestCase`, `Illuminate\Http\JsonResponse`, `RewardItem`, `FormalReportService`, `AdminPlatformTest`, `AdminCachingTest`, `.config`, `AdminController.php`, `AdminPaginationTest`, `SessionStatusAndGraceTest`, `DetectionLog`, `CarbonService`, `AdminPlatformSettingsTest`, `AdminKioskMaintenanceTest`, `static`, `PointsHistory`, `UserPlatformImpactTest`, `Carbon\Carbon`, `Controller`, `CashOutSettingsTest`, `Transaction`, `LastLoginTest.php`, `Closure`, `Illuminate\Support\Facades\DB`, `AdminCashRedeemSettingsTest`, `MaintenanceRecord`, `QrSession`, `AdminAuditLogTest`, `CashOutCreateTest`, `AdminCompactorSettingsTest`, `CashOutAdminTest`, `MachineHeartbeatTest`, `RvmMachine`, `.mail`, `CashRedeemTest`, `AccountSuspensionTest`, `RecyclingSession`, `AdminTransactionFiltersTest`, `OneMachineRuleTest`, `AdminCarbonStatsTest.php`?**
  _High betweenness centrality (0.054) - this node is a cross-community bridge._
- **Why does `TestCase` connect `TestCase` to `HardwareCompactorProxyTest`, `RewardItem`, `FormalReportService`, `AdminPlatformTest`, `AdminCachingTest`, `.config`, `AdminController.php`, `AdminPaginationTest`, `CompactorSettingsService`, `SessionStatusAndGraceTest`, `DetectionLog`, `CarbonService`, `AdminPlatformSettingsTest`, `AdminKioskMaintenanceTest`, `PointsHistory`, `UserPlatformImpactTest`, `Carbon\Carbon`, `CashOutSettingsTest`, `Transaction`, `LastLoginTest.php`, `Illuminate\Support\Facades\DB`, `Test Application Bootstrap`, `AdminCashRedeemSettingsTest`, `MaintenanceRecord`, `QrSession`, `User`, `AdminAuditLogTest`, `CashOutCreateTest`, `AdminCompactorSettingsTest`, `PayoutDestination`, `CashOutAdminTest`, `MachineHeartbeatTest`, `RvmMachine`, `.mail`, `CashRedeemTest`, `AccountSuspensionTest`, `RecyclingSession`, `AdminTransactionFiltersTest`, `OneMachineRuleTest`, `AdminCarbonStatsTest.php`?**
  _High betweenness centrality (0.036) - this node is a cross-community bridge._
- **Why does `vitest` connect `vitest` to `PlatformMachineDashboard.vue`, `dataScope.test.js`, `adminTabState.js`, `DashboardView.vue`, `compactorFlow.js`, `ScanView.vue`, `brandLocales.test.js`, `depositAndWait`, `fetchTabData`, `LocationCard.vue`, `ActivityView.vue`, `router/index.js`, `t`, `SessionSummaryView.vue`, `transactionDisplay.js`, `api.js`, `KioskQrView.vue`, `saveDetectionReview`, `DemoKioskSessionView.vue`, `useLanguage.js`, `awardPoints`, `detectionDateRange.js`, `ActiveSessionSheet.vue`, `countMachinesInScope`, `App.vue`, `rewardCategory.test.js`, `ImageCropper.vue`, `machineCodes.js`, `voucher.js`, `platformNavGroups`, `intl`, `vue`, `localeChecks.test.js`, `swipe.js`, `toDatetimeLocalValue`, `FrontEnd/package.json`, `SessionDetailModal.vue`, `AppSelect.vue`, `payout.js`, `vue-i18n`, `LanguageSwitch.vue`, `tapGesture.test.js`, `UserAvatar.vue`?**
  _High betweenness centrality (0.026) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `RvmMachine` (e.g. with `.booted()` and `.booted()`) actually correct?**
  _`RvmMachine` has 2 INFERRED edges - model-reasoned connections that need verification._
- **What connects `name`, `type`, `description` to the rest of the system?**
  _815 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `AdminView.vue` be split into smaller, more focused modules?**
  _Cohesion score 0.010362146444620671 - nodes in this community are weakly interconnected._
- **Should `BinCollectionRequested` be split into smaller, more focused modules?**
  _Cohesion score 0.1 - nodes in this community are weakly interconnected._