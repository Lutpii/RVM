# Graph Report - RVM  (2026-11-29)

## Corpus Check
- 500 files · ~330,581 words
- Verdict: corpus is large enough that graph structure adds value.

## Summary
- 3669 nodes · 8360 edges · 231 communities (119 shown, 58 thin omitted)
- Extraction: 97% EXTRACTED · 3% INFERRED · 0% AMBIGUOUS · INFERRED: 274 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `d00dd5e3`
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
- Illuminate\Http\Request
- RewardItem
- Controller
- GpioDriver
- ScanView.vue
- FormalReportService
- ♻️ Reverse Vending Machine (RVM) — Full Stack Web System
- RegisterView.vue
- AdminCachingTest
- .config
- AdminBinCollectionEmailTest
- AdminPaginationTest
- fetchTabData
- SessionStatusAndGraceTest
- DetectionLog
- CarbonService
- LocationCard.vue
- LoginView.vue
- ActivityView.vue
- Illuminate\Http\JsonResponse
- router/index.js
- RewardsView.vue
- AdminController.php
- t
- SessionSummaryView.vue
- transactionDisplay.js
- Backend Build Config
- DemoDataGenerator
- SessionFloat.vue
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
- RvmMachine
- auth.js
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
- TrustProxies.php
- Signed URL Middleware
- CSRF Verification Middleware
- Database Connection Helper
- MachineTest
- correctDisabledReason
- Machine
- PlatformSimulation
- CashOutCreateTest
- Review Focus
- swipe.js
- MaintenanceHistoryModal.vue
- toDatetimeLocalValue
- FrontEnd/package.json
- MachineApiTest
- DemoFlagTest
- AppSelect.vue
- AdminCompactorSettingsTest
- Discussion: e-wallet cash-out
- PayoutDestination
- CashOutAdminTest
- PlaceholderDriver
- Illuminate\Console\Command
- @phosphor-icons/vue
- MachineHeartbeatTest
- AdminLog
- CashRedeemTest
- LanguagePill.vue
- PlatformAdminController
- tapGesture.test.js
- AiService
- vitest
- AccountSuspensionTest
- PointsHistory
- GpioDriverTest
- UserAvatar.vue
- AdminTransactionFiltersTest
- OneMachineRuleTest
- AdminPagination.vue
- CashOutDeletionTest
- test_yolo.py
- PlatformMachineDashboard.vue
- HardwareCompactorProxyTest
- dataScope.test.js
- adminTabState.js
- DashboardView.vue
- LanguageSwitch.vue
- compactorFlow.js
- CashOutAdminController
- Carbon\Carbon
- Handler
- rvm-kiosk-launch.sh
- extractQrToken
- redeemNow
- AdminPlatformTest
- AuthVerificationGateTest
- startCameraMode
- vercel.json
- CompactorSettingsService
- normalizeMachine
- intlLocale
- Illuminate\Support\Facades\Schema
- _UsbCameraWrapper
- DueDate
- AdminPlatformSettingsTest
- AdminKioskMaintenanceTest
- static
- PlatformCreditService
- MapsLinkField.vue
- UserController
- ai_service_4bin/README.md
- start.sh
- devDependencies
- api.php
- RewardConfigService
- RVM Web Application: Test Plan Results (T01–T09) and Issue Register
- awardPoints
- Illuminate\Database\Schema\Blueprint
- MachineTypeIsolationTest
- LastLoginTest.php
- AdminCarbonStatsTest.php
- CashOutController.php
- CountUp.vue
- countMachinesInScope
- depositAndWait
- heartbeat.js
- AdminExportExcelTest.php
- MachineDeleteGuardTest.php
- AdminCashRedeemSettingsTest
- formatUserId
- machineCodes.js
- Claude ↔ Codex shared folder
- index.php
- 2026_11_15_000001_add_display_no_to_users_table.php
- RecyclingSession
- startLimitEnd
- Illuminate\Support\Facades\DB
- VoucherModal.vue
- voucher.js
- platformNavGroups
- intl
- User
- vue
- PlatformCreditTest
- FrontEnd/vite.config.js
- scripts
- LandingView.vue
- Authenticate.php
- changePassword
- num
- AGENTS.md

## God Nodes (most connected - your core abstractions)
1. `User` - 272 edges
2. `RvmMachine` - 209 edges
3. `TestCase` - 169 edges
4. `RecyclingSession` - 112 edges
5. `t` - 101 edges
6. `RewardRedemption` - 95 edges
7. `Transaction` - 84 edges
8. `AdminController` - 75 edges
9. `vitest` - 74 edges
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

## Communities (231 total, 58 thin omitted)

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
Nodes (40): aiConfidence, aiDetected, annotatedImageDataUrl, auth, cameraCountdown, cameraMode, cameraStreamUrl, canvasRef (+32 more)

### Community 4 - "ai_service/app.py"
Cohesion: 0.13
Nodes (14): capture(), classify(), _generate_mjpeg(), health(), _PiCameraWrapper, route, Wraps Picamera2 so capture_array() always returns true RGB. Picamera2's…, Frees the USB webcam handle (no-op for the Pi's dedicated CSI camera) so a… (+6 more)

### Community 6 - "UserSettingsView.vue"
Cohesion: 0.04
Nodes (40): auth, carbonText, confirmDelete, conversionRate, deleteConfirmText, deletingAccount, draft, draftHex (+32 more)

### Community 7 - "TestCase"
Cohesion: 0.04
Nodes (26): AdminMapsLinkTest, AdminRedemptionsListTest, AdminRewardConfigTest, AuthControllerLocaleTest, ExampleTest, GoogleRedirectFrontendOriginTest, IndonesianLocaleTest, MachineOrderTest (+18 more)

### Community 8 - "Illuminate\Http\Request"
Cohesion: 0.10
Nodes (3): AdminController, AdminTableExport, Illuminate\Http\Request

### Community 9 - "RewardItem"
Cohesion: 0.07
Nodes (8): RewardItem, RewardItemImage, AdminRewardItemsCrudTest, RewardCatalogTest, RewardItemAvailabilityTest, RewardRedeemTest, RewardVoucherTest, UploadedFile

### Community 10 - "Controller"
Cohesion: 0.15
Nodes (6): CarbonSourcesController, Controller, RewardController, Illuminate\Foundation\Auth\Access\AuthorizesRequests, Illuminate\Foundation\Validation\ValidatesRequests, Illuminate\Routing\Controller

### Community 11 - "GpioDriver"
Cohesion: 0.11
Nodes (15): GpioDriver, HardwareError, Real GPIO driver for the 2-bin DSME machine (HW_DRIVER=gpio). Ported from…, Stop every motor and close the flap. Called after any failure., Open the flap and hold it so the item drops into the compactor., Press the batch, then bring the compactor back., Tilt to the material's bin, hold, then return to the limit switch., Release the pins (tests and shutdown). (+7 more)

### Community 12 - "ScanView.vue"
Cohesion: 0.07
Nodes (30): scanOutcome(), activeMachines, activeStore, auth, cameraActive, cameraError, cameraSupported, canvasRef (+22 more)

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
Cohesion: 0.12
Nodes (6): AuthController, FonnteService, PlatformRequest, SecurityLog, Illuminate\Http\RedirectResponse, Illuminate\Validation\Rule

### Community 20 - "fetchTabData"
Cohesion: 0.06
Nodes (35): isFresh(), resolveLoadingFlag(), TAB_LOADING_FLAG, changeAuditPerPage(), changeDetectionPerPage(), changeRedemptionsPerPage(), changeRewardItemsPerPage(), changeSessionsPerPage() (+27 more)

### Community 22 - "DetectionLog"
Cohesion: 0.09
Nodes (6): OrganizeDetectionCaptures, DetectionLog, DetectionCaptureStorage, AdminDetectionLogsTest, OrganizeDetectionCapturesTest, RuntimeException

### Community 23 - "CarbonService"
Cohesion: 0.08
Nodes (9): PublicStatsController, CarbonService, GoogleMapsLinkService, ActiveSessionTest, CarbonSourcesTest, CarbonServiceTest, ExampleTest, GoogleMapsLinkParseTest (+1 more)

### Community 24 - "LocationCard.vue"
Cohesion: 0.15
Nodes (16): icons, { t }, buildMachineAlerts(), connectivitySummary(), now, machineAvailability(), machineConnectivity(), ONLINE_WINDOW_MS (+8 more)

### Community 25 - "LoginView.vue"
Cohesion: 0.10
Nodes (20): LoginView(), auth, error, form, handleEmailLogin(), handleResendLoginOtp(), handleSendOtp(), handleVerifyLoginOtp() (+12 more)

### Community 26 - "ActivityView.vue"
Cohesion: 0.06
Nodes (35): ActivityView(), activeFilterCount(), buildActivityTimeline(), filterTimeline(), groupByDay(), RANGE_DAYS, RECYCLING_KINDS, SIMULATED_SOURCES (+27 more)

### Community 27 - "Illuminate\Http\JsonResponse"
Cohesion: 0.14
Nodes (3): MachineController, TransactionController, Illuminate\Http\JsonResponse

### Community 28 - "router/index.js"
Cohesion: 0.05
Nodes (46): { t }, AdminView(), DemoKioskSessionView(), GoodbyeView(), GoogleCallbackView(), KioskQrView(), NotFoundView(), PrivacyView() (+38 more)

### Community 29 - "RewardsView.vue"
Cohesion: 0.10
Nodes (22): RewardsView(), KNOWN, rewardCategoryKey(), rewardCategoryLabel(), activeCategory, activeVoucher, auth, categories (+14 more)

### Community 30 - "AdminController.php"
Cohesion: 0.10
Nodes (8): SecurityLogTest, Illuminate\Foundation\Inspiring, Illuminate\Support\Facades\Artisan, Illuminate\Support\Facades\Hash, Illuminate\Support\Facades\Http, Illuminate\Support\Facades\Log, PhpOffice\PhpSpreadsheet\Style\Alignment, PhpOffice\PhpSpreadsheet\Style\Border

### Community 31 - "t"
Cohesion: 0.08
Nodes (36): cleanParams(), downloadExcel(), excelFilename(), kioskLink(), buildRewardUpdatePayload(), addRewardItem(), askConfirm(), barChartOptions (+28 more)

### Community 32 - "SessionSummaryView.vue"
Cohesion: 0.08
Nodes (30): shouldAutoReturn(), startCountdown(), KioskLandingView(), SessionSummaryView(), isDemoKioskPath(), kioskBase(), pathOf(), transactionPoints() (+22 more)

### Community 33 - "transactionDisplay.js"
Cohesion: 0.17
Nodes (15): AI_CONFIDENCE_MIN, BIN_LETTERS, cap(), confidenceLevel(), isKnown(), itemLabel(), percentOf(), RESULT_CODES (+7 more)

### Community 34 - "Backend Build Config"
Cohesion: 0.14
Nodes (12): devDependencies, axios, laravel-vite-plugin, vite, axios, vite, private, scripts (+4 more)

### Community 35 - "DemoDataGenerator"
Cohesion: 0.21
Nodes (3): DemoDataGenerator, Carbon, Carbon\CarbonInterface

### Community 36 - "SessionFloat.vue"
Cohesion: 0.12
Nodes (17): summary, auth, isUserRoute, mode, route, shape, store, summary (+9 more)

### Community 37 - "App & Broadcast Providers"
Cohesion: 0.20
Nodes (5): AppServiceProvider, BroadcastServiceProvider, Illuminate\Support\Facades\Broadcast, Illuminate\Support\Facades\Facade, Illuminate\Support\ServiceProvider

### Community 38 - "dependencies"
Cohesion: 0.14
Nodes (14): dependencies, axios, chart.js, jsqr, leaflet, lenis, @phosphor-icons/vue, pinia (+6 more)

### Community 39 - "KioskQrView.vue"
Cohesion: 0.10
Nodes (30): DELAYS_MS, isTemporaryQrError(), qrRetryDelay(), afterQrExpiry(), QR_LIFETIME_SECONDS, QR_MAX_REFRESHES, base, clearIntervals() (+22 more)

### Community 40 - "saveDetectionReview"
Cohesion: 0.15
Nodes (16): filterHidden(), pruneSettled(), removeLog(), restoreLog(), a, b, c, closeIncorrectReview() (+8 more)

### Community 42 - "DemoKioskSessionView.vue"
Cohesion: 0.07
Nodes (40): DEMO_ITEMS, itemCounts(), itemSaveOutcome(), RESUME_TO_CHOOSE, resumeStep(), sessionMatchesMachine(), simulatedConfidence(), aiConfidence (+32 more)

### Community 43 - "useLanguage.js"
Cohesion: 0.16
Nodes (16): applyLanguage(), browserStorage(), CODES, htmlLang(), INTL, isLanguage(), LANGUAGES, resolveStoredLanguage() (+8 more)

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
Cohesion: 0.06
Nodes (29): cancelBtn, closeBtn, confirming, dialogEl, emit, endBtn, endError, ending (+21 more)

### Community 49 - "Closure"
Cohesion: 0.09
Nodes (14): AdminMiddleware, EnforceIdleTimeout, EnsureAccountActive, EnsurePlatformMode, KioskAuthMiddleware, MachineAuthMiddleware, RedirectIfAuthenticated, SetLocaleFromHeader (+6 more)

### Community 50 - "Console Kernel Scheduling"
Cohesion: 0.47
Nodes (3): Kernel, Illuminate\Console\Scheduling\Schedule, Illuminate\Foundation\Console\Kernel

### Community 51 - "RvmMachine"
Cohesion: 0.04
Nodes (16): CashOutNotification, CompactorBatch, ComposterDeposit, Location, RvmMachine, UserImpactService, PlatformPublicTest, PlatformTickTest (+8 more)

### Community 52 - "auth.js"
Cohesion: 0.08
Nodes (36): auth, route, showAppNav, showKioskDemo, showToast(), theme, toastState, toggleTheme() (+28 more)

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

### Community 103 - "AppSelect.vue"
Cohesion: 0.16
Nodes (19): button, choose(), close(), emit, enabled, focusItem(), hasValue, label (+11 more)

### Community 105 - "Discussion: e-wallet cash-out"
Cohesion: 0.10
Nodes (20): [Claude] 2026-11-29 12:45, [Claude] 2026-11-29 12:50, [Claude] 2026-11-29 13:05, [Claude] 2026-11-29 13:25, [Claude] 2026-11-29 13:35, [Claude] 2026-11-29 13:50, [Claude] 2026-11-29 14:05, [Claude] 2026-11-29 14:40 (+12 more)

### Community 108 - "PlaceholderDriver"
Cohesion: 0.15
Nodes (6): chamber_capacity(), PlaceholderDriver, Compactor hardware for the 2-bin DSME RVM. A gate (flap) servo holds the item…, A deposit's capacity: a whole number 1..MAX_CHAMBER_CAPACITY, else the default., Stands in for the real GPIO driver: same timing, no hardware., PlaceholderDriverTest

### Community 109 - "Illuminate\Console\Command"
Cohesion: 0.21
Nodes (5): DemoData, ExpireStaleSessions, MachineKey, PlatformTick, Illuminate\Console\Command

### Community 110 - "@phosphor-icons/vue"
Cohesion: 0.11
Nodes (15): activeKey, route, displayedSource(), error, loading, sources, { t }, machines (+7 more)

### Community 112 - "AdminLog"
Cohesion: 0.08
Nodes (5): AdminLog, MaintenanceRecord, AdminAuditLogTest, AdminEmailFormalReportTest, MaintenanceRecordsTest

### Community 114 - "LanguagePill.vue"
Cohesion: 0.24
Nodes (10): act(), emit, onClick(), onKey(), onPointer(), open, props, root (+2 more)

### Community 116 - "tapGesture.test.js"
Cohesion: 0.26
Nodes (9): installGhostClickGuard(), mounted(), GHOST_CLICK_MS, GHOST_CLICK_RADIUS_PX, isGhostClick(), isTap(), TAP_MAX_MOVE_PX, TAP_MAX_MS (+1 more)

### Community 118 - "vitest"
Cohesion: 0.09
Nodes (16): sourceFiles(), SRC, adminUi, SOURCES, used, LANGS, flattenKeys(), __dirname (+8 more)

### Community 120 - "PointsHistory"
Cohesion: 0.13
Nodes (4): PointsHistory, AccountSummaryTest, AdminUpdateUserTest, PointsHistoryLocaleTest

### Community 121 - "GpioDriverTest"
Cohesion: 0.14
Nodes (7): duty(), GpioDriverTest, run(), PWM duty of a servo pulse of `ms` milliseconds at 50 Hz., Switch releases when the tilt drives out; presses again shortly after the…, [(on_time, off_time), ...] of a relay pin., skipIf

### Community 122 - "UserAvatar.vue"
Cohesion: 0.18
Nodes (13): iconSize, initial, picked, props, style, AVATAR_COLOURS, AVATAR_ICONS, DEFAULT_AVATAR (+5 more)

### Community 125 - "AdminPagination.vue"
Cohesion: 0.22
Nodes (11): bounds, changePage(), changePerPage(), emit, numberFormatter, pageItems, props, { t, locale } (+3 more)

### Community 127 - "test_yolo.py"
Cohesion: 0.46
Nodes (7): drop_back_left(), drop_back_right(), drop_front_left(), drop_front_right(), move_slowly(), reset_servo_initial(), trigger_servo_thread()

### Community 128 - "PlatformMachineDashboard.vue"
Cohesion: 0.08
Nodes (28): fields, fields, across, avgOf(), barOptions, co2Week, color, donutData (+20 more)

### Community 130 - "dataScope.test.js"
Cohesion: 0.17
Nodes (9): DATA_SCOPE_KEY, DATA_SCOPES, isStaleScope(), readDataScope(), writeDataScope(), DAYS, weekdayLabel(), fetchChartData() (+1 more)

### Community 131 - "adminTabState.js"
Cohesion: 0.32
Nodes (6): buildAdminQuery(), DEFAULT_ADMIN_TAB, DEFAULT_DETECTION_VIEW, DETECTION_VIEWS, parseAdminQuery(), TABS

### Community 132 - "DashboardView.vue"
Cohesion: 0.08
Nodes (20): DashboardView(), demoDataLabel, googleLoginEnabled, platformMode, splitColumns(), auth, AVAILABILITY_LABEL, binTypes (+12 more)

### Community 134 - "LanguageSwitch.vue"
Cohesion: 0.26
Nodes (9): act(), button, choose(), { locale, languages, currentLanguage, setLanguage }, onKey, onPointer(), open, root (+1 more)

### Community 135 - "compactorFlow.js"
Cohesion: 0.22
Nodes (15): ACCEPTED_2BIN, AUTO_END_SECONDS, limitEndsSession(), limitFor(), oneDecision(), readDepositResult(), SESSION_LIMIT_PER_MATERIAL, sessionLimitReached() (+7 more)

### Community 137 - "Carbon\Carbon"
Cohesion: 0.31
Nodes (3): PlatformController, PlatformTelemetry, Carbon\Carbon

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

### Community 145 - "startCameraMode"
Cohesion: 0.24
Nodes (10): isFlapEmpty(), autoStartFlow(), captureFromHardware(), delay(), ensureFlapEmpty(), openCamera(), recycleAgain(), refreshChamber() (+2 more)

### Community 146 - "vercel.json"
Cohesion: 0.50
Nodes (3): framework, rewrites, $schema

### Community 150 - "normalizeMachine"
Cohesion: 0.31
Nodes (5): BIN_LEVEL_KEYS, normalizeMachine(), validateMachineName(), addMachine(), saveMachine()

### Community 151 - "intlLocale"
Cohesion: 0.13
Nodes (18): fmt(), barData, chart, colors, error, format(), kpis, options (+10 more)

### Community 153 - "_UsbCameraWrapper"
Cohesion: 0.23
Nodes (5): Wraps an OpenCV VideoCapture (USB webcam) behind the same capture_array() ->…, _UsbCameraWrapper, Wraps an OpenCV VideoCapture (USB webcam) behind the same capture_array() ->…, _UsbCameraWrapper, RuntimeError

### Community 154 - "DueDate"
Cohesion: 0.25
Nodes (3): DueDate, DueDateTest, PHPUnit\Framework\Attributes\DataProvider

### Community 157 - "static"
Cohesion: 0.24
Nodes (4): self, UserFactory, Illuminate\Database\Eloquent\Factories\Factory, static

### Community 158 - "PlatformCreditService"
Cohesion: 0.33
Nodes (3): self, PlatformCreditService, InvalidArgumentException

### Community 159 - "MapsLinkField.vue"
Cohesion: 0.22
Nodes (10): busy, emit, error, found, onPaste(), resolve(), { t }, url (+2 more)

### Community 163 - "devDependencies"
Cohesion: 0.25
Nodes (8): devDependencies, autoprefixer, postcss, tailwindcss, vite, @vitejs/plugin-basic-ssl, @vitejs/plugin-vue, vitest

### Community 164 - "api.php"
Cohesion: 0.11
Nodes (7): SessionController, RouteServiceProvider, PlatformFlagTest, Illuminate\Cache\RateLimiting\Limit, Illuminate\Foundation\Support\Providers\RouteServiceProvider, Illuminate\Support\Facades\RateLimiter, Illuminate\Support\Facades\Route

### Community 168 - "RewardConfigService"
Cohesion: 0.17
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

### Community 177 - "CountUp.vue"
Cohesion: 0.29
Nodes (7): el, props, reducedMotion(), run(), seen, shown, text

### Community 178 - "countMachinesInScope"
Cohesion: 0.43
Nodes (5): countMachinesInScope(), machinesInScope(), machines, scopedMachines, statsCards

### Community 180 - "depositAndWait"
Cohesion: 0.32
Nodes (8): depositItem(), claimSwitchDecision(), continueSwitch, depositAndWait(), openMaterialSwitch(), recordInvalidItem(), stopSwitchTimer(), takeBackSwitch()

### Community 182 - "heartbeat.js"
Cohesion: 0.32
Nodes (5): HEARTBEAT_INTERVAL_MS, startHeartbeat(), tick(), isMachineFault(), machineLocked()

### Community 189 - "machineCodes.js"
Cohesion: 0.50
Nodes (3): plannedCodes(), SUFFIX, plannedMachineCodes

### Community 190 - "Claude ↔ Codex shared folder"
Cohesion: 0.40
Nodes (4): Claude ↔ Codex shared folder, How to talk in `discussion.md`, Language, Layout

### Community 195 - "RecyclingSession"
Cohesion: 0.07
Nodes (10): QrController, QrSession, RecyclingSession, DemoSessionMachineTest, DetectionLogTest, EnforceIdleTimeoutTest, ExpireStaleSessionsTest, QrLifetimeTest (+2 more)

### Community 198 - "startLimitEnd"
Cohesion: 0.67
Nodes (4): flushChamber(), confirmEndSession(), { showOverlay: showIdleOverlay, msLeft: idleMsLeft, poke: pokeIdle, sessionEnded, endingSession }, startLimitEnd()

### Community 201 - "Illuminate\Support\Facades\DB"
Cohesion: 0.10
Nodes (7): CashRedeemSettingsService, CollidingUser, Illuminate\Database\QueryException, Illuminate\Foundation\Testing\DatabaseMigrations, Illuminate\Support\Facades\DB, Illuminate\Support\Facades\Validator, Illuminate\Support\Str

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
Cohesion: 0.07
Nodes (12): RewardRedemption, User, CashOutException, CashOutNotifier, CashOutService, CashOutMigrationTest, RewardRedemptionCashColumnsTest, Illuminate\Database\UniqueConstraintViolationException (+4 more)

### Community 213 - "vue"
Cohesion: 0.06
Nodes (39): activity, error, page, pending, props, { t }, error, saved (+31 more)

### Community 216 - "FrontEnd/vite.config.js"
Cohesion: 0.33
Nodes (3): AI_SERVICE_API_KEY, @vitejs/plugin-basic-ssl, @vitejs/plugin-vue

### Community 217 - "scripts"
Cohesion: 0.40
Nodes (5): scripts, build, dev, preview, test

### Community 219 - "LandingView.vue"
Cohesion: 0.08
Nodes (24): getLenis(), LandingView(), acceptedChips, barLabel, heroEl, intlLocale, itemsText(), { locale, t } (+16 more)

## Knowledge Gaps
- **810 isolated node(s):** `name`, `type`, `description`, `keywords`, `license` (+805 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 1292 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **58 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `User` connect `User` to `TestCase`, `Illuminate\Http\Request`, `RewardItem`, `FormalReportService`, `AdminPlatformTest`, `AdminCachingTest`, `.config`, `AdminBinCollectionEmailTest`, `AdminPaginationTest`, `AuthVerificationGateTest`, `SessionStatusAndGraceTest`, `DetectionLog`, `CarbonService`, `AdminPlatformSettingsTest`, `AdminKioskMaintenanceTest`, `static`, `PlatformCreditService`, `AdminController.php`, `DemoDataGenerator`, `api.php`, `CashOutSettingsTest`, `Transaction`, `LastLoginTest.php`, `MachineTypeIsolationTest`, `AdminCarbonStatsTest.php`, `Closure`, `RvmMachine`, `AdminExportExcelTest.php`, `MachineDeleteGuardTest.php`, `AdminCashRedeemSettingsTest`, `RecyclingSession`, `Illuminate\Support\Facades\DB`, `PlatformCreditTest`, `PlatformSimulation`, `CashOutCreateTest`, `DemoFlagTest`, `AdminCompactorSettingsTest`, `CashOutAdminTest`, `MachineHeartbeatTest`, `AdminLog`, `CashRedeemTest`, `AccountSuspensionTest`, `PointsHistory`, `AdminTransactionFiltersTest`, `OneMachineRuleTest`, `CashOutDeletionTest`?**
  _High betweenness centrality (0.056) - this node is a cross-community bridge._
- **Why does `TestCase` connect `TestCase` to `HardwareCompactorProxyTest`, `RewardItem`, `FormalReportService`, `AdminPlatformTest`, `AdminCachingTest`, `AuthVerificationGateTest`, `AdminBinCollectionEmailTest`, `AdminPaginationTest`, `SessionStatusAndGraceTest`, `DetectionLog`, `CarbonService`, `DueDate`, `AdminPlatformSettingsTest`, `AdminKioskMaintenanceTest`, `AdminController.php`, `api.php`, `CashOutSettingsTest`, `Transaction`, `LastLoginTest.php`, `MachineTypeIsolationTest`, `AdminCarbonStatsTest.php`, `RvmMachine`, `Test Application Bootstrap`, `AdminExportExcelTest.php`, `MachineDeleteGuardTest.php`, `AdminCashRedeemSettingsTest`, `RecyclingSession`, `Illuminate\Support\Facades\DB`, `User`, `PlatformCreditTest`, `CashOutCreateTest`, `DemoFlagTest`, `AdminCompactorSettingsTest`, `PayoutDestination`, `CashOutAdminTest`, `MachineHeartbeatTest`, `AdminLog`, `CashRedeemTest`, `AiService`, `AccountSuspensionTest`, `PointsHistory`, `AdminTransactionFiltersTest`, `OneMachineRuleTest`, `CashOutDeletionTest`?**
  _High betweenness centrality (0.033) - this node is a cross-community bridge._
- **Why does `RvmMachine` connect `RvmMachine` to `BinCollectionRequested`, `TestCase`, `Illuminate\Http\Request`, `Carbon\Carbon`, `FormalReportService`, `AdminPlatformTest`, `.config`, `AdminBinCollectionEmailTest`, `AdminPaginationTest`, `SessionStatusAndGraceTest`, `CarbonService`, `Illuminate\Http\JsonResponse`, `AdminKioskMaintenanceTest`, `PlatformCreditService`, `AdminController.php`, `DemoDataGenerator`, `api.php`, `Transaction`, `MachineTypeIsolationTest`, `AdminCarbonStatsTest.php`, `Closure`, `AdminExportExcelTest.php`, `MachineDeleteGuardTest.php`, `RecyclingSession`, `Illuminate\Support\Facades\DB`, `User`, `PlatformCreditTest`, `PlatformSimulation`, `CashOutCreateTest`, `DemoFlagTest`, `Illuminate\Console\Command`, `MachineHeartbeatTest`, `AdminLog`, `PlatformAdminController`, `AiService`, `PointsHistory`, `AdminTransactionFiltersTest`, `OneMachineRuleTest`, `CashOutDeletionTest`?**
  _High betweenness centrality (0.026) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `RvmMachine` (e.g. with `.booted()` and `.booted()`) actually correct?**
  _`RvmMachine` has 2 INFERRED edges - model-reasoned connections that need verification._
- **What connects `name`, `type`, `description` to the rest of the system?**
  _810 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `AdminView.vue` be split into smaller, more focused modules?**
  _Cohesion score 0.010362146444620671 - nodes in this community are weakly interconnected._
- **Should `BinCollectionRequested` be split into smaller, more focused modules?**
  _Cohesion score 0.12258064516129032 - nodes in this community are weakly interconnected._