# Graph Report - RVM  (2026-11-29)

## Corpus Check
- 481 files · ~320,804 words
- Verdict: corpus is large enough that graph structure adds value.

## Summary
- 3452 nodes · 7676 edges · 236 communities (123 shown, 63 thin omitted)
- Extraction: 97% EXTRACTED · 3% INFERRED · 0% AMBIGUOUS · INFERRED: 233 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `c6e18cff`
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
- User
- Illuminate\Http\Request
- RewardItem
- RewardController
- GpioDriver
- ScanView.vue
- FormalReportService
- ♻️ Reverse Vending Machine (RVM) — Full Stack Web System
- RegisterView.vue
- AdminCachingTest
- AuthController
- AdminBinCollectionEmailTest
- AdminPaginationTest
- fetchTabData
- SessionStatusAndGraceTest
- DetectionLog
- CarbonService
- machineAlerts.test.js
- LoginView.vue
- ActivityView.vue
- Illuminate\Http\JsonResponse
- router/index.js
- RewardsView.vue
- App.vue
- t
- SessionSummaryView.vue
- transactionDisplay.js
- Backend Build Config
- Carbon\Carbon
- ActiveSessionSheet.vue
- App & Broadcast Providers
- dependencies
- KioskQrView.vue
- vue
- Illuminate\Database\Eloquent\Model
- DemoKioskSessionView.vue
- useLanguage.js
- RecyclingSession
- loadDetectionData
- ai_service_4bin/app.py
- Event Service Provider
- Location
- Closure
- Console Kernel Scheduling
- CompactorBatch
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
- vue-i18n
- Review Focus
- swipe.js
- LanguageSwitch.vue
- toDatetimeLocalValue
- FrontEnd/package.json
- MachineApiTest
- DemoFlagTest
- AppSelect.vue
- AdminCompactorSettingsTest
- Discussion: e-wallet cash-out
- MaintenanceHistoryModal.vue
- MaintenanceRecordsTest
- PlaceholderDriver
- Illuminate\Console\Command
- static
- MachineHeartbeatTest
- Transaction
- CashRedeemTest
- RecordingDriver
- Controller
- tapGesture.test.js
- AiService
- vitest
- AccountSuspensionTest
- saveDetectionReview
- PointsHistory
- UserAvatar.vue
- AdminTransactionFiltersTest
- OneMachineRuleTest
- VoucherModal.vue
- intl
- test_yolo.py
- PlatformMachineDashboard.vue
- HardwareCompactorProxyTest
- dataScope.test.js
- adminTabState.js
- DashboardView.vue
- normalize_material
- compactorFlow.js
- PlatformTelemetryTest
- PlatformTelemetry
- Handler
- rvm-kiosk-launch.sh
- submitMaintenance
- redeemNow
- AdminPlatformTest
- AuthVerificationGateTest
- CountUp.vue
- vercel.json
- CompactorSettingsService
- brandLocales.test.js
- PlatformOverview.vue
- Illuminate\Database\Schema\Blueprint
- PlatformCreditTest
- PrivacyView.vue
- AdminPlatformSettingsTest
- AdminKioskMaintenanceTest
- AdminAuditLogTest
- MapsLinkField.vue
- PlatformController
- ai_service_4bin/README.md
- start.sh
- devDependencies
- SessionController
- RewardConfigService
- RVM Web Application: Test Plan Results (T01–T09) and Issue Register
- awardPoints
- LastLoginTest.php
- AdminMapsLinkTest
- QrSession
- kioskDemo.js
- countMachinesInScope
- LocationCard.vue
- continueSwitch
- Illuminate\Support\Facades\Schema
- SecurityLogTest
- heartbeat.js
- autoStartFlow
- .makeFixture
- machineCodes.js
- Claude ↔ Codex shared folder
- IdleOverlay.vue
- 2026_11_15_000001_add_display_no_to_users_table.php
- voucher.js
- startLimitEnd
- RvmMachine
- qrToken.js
- Authenticate.php
- setKioskToken
- changePassword
- num
- platformNavGroups
- formatAuditLog
- RewardRedemption
- AvatarIcon
- PlatformRequest.php
- FrontEnd/vite.config.js
- PlatformTickTest
- scripts
- AdminCarbonStatsTest
- LandingView.vue
- AdminCashRedeemSettingsTest
- rewardCategory.test.js
- User.php
- AdminRewardConfigTest
- GoogleRedirectFrontendOriginTest
- Illuminate\Support\Facades\Artisan
- ExampleTest
- localeChecks.test.js
- AGENTS.md
- index.php

## God Nodes (most connected - your core abstractions)
1. `User` - 235 edges
2. `RvmMachine` - 205 edges
3. `TestCase` - 159 edges
4. `RecyclingSession` - 112 edges
5. `t` - 101 edges
6. `Transaction` - 84 edges
7. `vitest` - 74 edges
8. `AdminController` - 71 edges
9. `RewardItem` - 59 edges
10. `vue` - 57 edges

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

## Communities (236 total, 63 thin omitted)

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
Nodes (37): aiConfidence, aiDetected, annotatedImageDataUrl, auth, cameraCountdown, cameraMode, cameraStreamUrl, canvasRef (+29 more)

### Community 4 - "ai_service/app.py"
Cohesion: 0.22
Nodes (11): capture(), classify(), _generate_mjpeg(), health(), _PiCameraWrapper, route, Wraps Picamera2 so capture_array() always returns true RGB. Picamera2's…, Frees the USB webcam handle (no-op for the Pi's dedicated CSI camera) so a… (+3 more)

### Community 6 - "UserSettingsView.vue"
Cohesion: 0.04
Nodes (38): auth, carbonText, confirmDelete, conversionRate, deleteConfirmText, deletingAccount, draft, draftHex (+30 more)

### Community 7 - "User"
Cohesion: 0.06
Nodes (21): User, AdminRedemptionsListTest, AuthControllerLocaleTest, IndonesianLocaleTest, MachineOrderTest, PointsHistoryOrderTest, PointsHistoryRedeemedTypeTest, QrControllerLocaleTest (+13 more)

### Community 8 - "Illuminate\Http\Request"
Cohesion: 0.09
Nodes (3): AdminController, AdminTableExport, Illuminate\Http\Request

### Community 9 - "RewardItem"
Cohesion: 0.08
Nodes (7): RewardItem, AdminRewardItemsCrudTest, RewardCatalogTest, RewardItemAvailabilityTest, RewardRedeemTest, RewardVoucherTest, UploadedFile

### Community 11 - "GpioDriver"
Cohesion: 0.06
Nodes (22): GpioDriver, HardwareError, Real GPIO driver for the 2-bin DSME machine (HW_DRIVER=gpio). Ported from…, Stop every motor and close the flap. Called after any failure., Open the flap and hold it so the item drops into the compactor., Press the batch, then bring the compactor back., Tilt to the material's bin, hold, then return to the limit switch., Release the pins (tests and shutdown). (+14 more)

### Community 12 - "ScanView.vue"
Cohesion: 0.07
Nodes (31): extractQrToken(), scanOutcome(), activeMachines, activeStore, auth, cameraActive, cameraError, cameraSupported (+23 more)

### Community 13 - "FormalReportService"
Cohesion: 0.06
Nodes (16): FormalReportService, ReadsExcelDownloads, AdminDataScopeTest, AdminTableExportTest, LastLoginTest, UserDisplayNumberTest, FormalReportServiceTest, Illuminate\Testing\TestResponse (+8 more)

### Community 14 - "♻️ Reverse Vending Machine (RVM) — Full Stack Web System"
Cohesion: 0.05
Nodes (38): 0. Prasyarat ✅ (sudah diverifikasi), 10. Opsional — HTTPS dengan sertifikat terpercaya (Let's Encrypt), 1. Install paket sistem, 2. Permission GPIO & kamera, 3. Clone project & setup database, 4. Backend (Laravel), 5. AI service (kamera + YOLO + servo), 6. Frontend (build production) (+30 more)

### Community 15 - "RegisterView.vue"
Cohesion: 0.10
Nodes (23): RegisterView(), auth, clearDraft(), error, form, handleRegister(), handleResendOtp(), handleVerifyOtp() (+15 more)

### Community 17 - "AuthController"
Cohesion: 0.13
Nodes (4): AuthController, FonnteService, SecurityLog, Illuminate\Http\RedirectResponse

### Community 20 - "fetchTabData"
Cohesion: 0.07
Nodes (30): BIN_LEVEL_KEYS, normalizeMachine(), resolveLoadingFlag(), TAB_LOADING_FLAG, validateMachineName(), addMachine(), changeAuditPerPage(), changeRedemptionsPerPage() (+22 more)

### Community 22 - "DetectionLog"
Cohesion: 0.10
Nodes (5): OrganizeDetectionCaptures, DetectionLog, DetectionCaptureStorage, AdminDetectionLogsTest, OrganizeDetectionCapturesTest

### Community 23 - "CarbonService"
Cohesion: 0.08
Nodes (10): PublicStatsController, CarbonService, GoogleMapsLinkService, ActiveSessionTest, CarbonSourcesTest, CarbonServiceTest, ExampleTest, GoogleMapsLinkParseTest (+2 more)

### Community 24 - "machineAlerts.test.js"
Cohesion: 0.27
Nodes (9): buildMachineAlerts(), connectivitySummary(), now, machineAvailability(), machineConnectivity(), ONLINE_WINDOW_MS, now, machineAlerts (+1 more)

### Community 25 - "LoginView.vue"
Cohesion: 0.10
Nodes (20): LoginView(), auth, error, form, handleEmailLogin(), handleResendLoginOtp(), handleSendOtp(), handleVerifyLoginOtp() (+12 more)

### Community 26 - "ActivityView.vue"
Cohesion: 0.06
Nodes (34): activeFilterCount(), buildActivityTimeline(), filterTimeline(), groupByDay(), RANGE_DAYS, RECYCLING_KINDS, SIMULATED_SOURCES, history (+26 more)

### Community 27 - "Illuminate\Http\JsonResponse"
Cohesion: 0.11
Nodes (5): CarbonSourcesController, MachineController, TransactionController, UserController, Illuminate\Http\JsonResponse

### Community 28 - "router/index.js"
Cohesion: 0.05
Nodes (41): ActivityView(), AdminView(), DashboardView(), DemoKioskSessionView(), GoodbyeView(), GoogleCallbackView(), KioskLandingView(), LandingView() (+33 more)

### Community 29 - "RewardsView.vue"
Cohesion: 0.12
Nodes (19): RewardsView(), activeCategory, activeVoucher, auth, categories, detailItem, fetchItems(), fetchVouchers() (+11 more)

### Community 30 - "App.vue"
Cohesion: 0.15
Nodes (14): auth, route, showAppNav, showKioskDemo, showToast(), theme, toastState, toggleTheme() (+6 more)

### Community 31 - "t"
Cohesion: 0.06
Nodes (46): cleanParams(), downloadExcel(), excelFilename(), kioskLink(), buildRewardUpdatePayload(), addRewardItem(), askConfirm(), auditActionLabel() (+38 more)

### Community 32 - "SessionSummaryView.vue"
Cohesion: 0.12
Nodes (20): shouldAutoReturn(), startCountdown(), SessionSummaryView(), isDemoKioskPath(), kioskBase(), pathOf(), transactionPoints(), auth (+12 more)

### Community 33 - "transactionDisplay.js"
Cohesion: 0.17
Nodes (15): AI_CONFIDENCE_MIN, BIN_LETTERS, cap(), confidenceLevel(), isKnown(), itemLabel(), percentOf(), RESULT_CODES (+7 more)

### Community 34 - "Backend Build Config"
Cohesion: 0.14
Nodes (12): devDependencies, axios, laravel-vite-plugin, vite, axios, vite, private, scripts (+4 more)

### Community 35 - "Carbon\Carbon"
Cohesion: 0.22
Nodes (4): DemoDataGenerator, Carbon, Carbon\Carbon, Carbon\CarbonInterface

### Community 36 - "ActiveSessionSheet.vue"
Cohesion: 0.06
Nodes (33): cancelBtn, closeBtn, confirming, dialogEl, emit, endBtn, endError, ending (+25 more)

### Community 37 - "App & Broadcast Providers"
Cohesion: 0.20
Nodes (5): AppServiceProvider, BroadcastServiceProvider, Illuminate\Support\Facades\Broadcast, Illuminate\Support\Facades\Facade, Illuminate\Support\ServiceProvider

### Community 38 - "dependencies"
Cohesion: 0.14
Nodes (14): dependencies, axios, chart.js, jsqr, leaflet, lenis, @phosphor-icons/vue, pinia (+6 more)

### Community 39 - "KioskQrView.vue"
Cohesion: 0.11
Nodes (28): KioskQrView(), DELAYS_MS, isTemporaryQrError(), qrRetryDelay(), base, clearIntervals(), currentToken, elsewhereMsg (+20 more)

### Community 40 - "vue"
Cohesion: 0.07
Nodes (33): activity, error, page, pending, props, { t }, error, saved (+25 more)

### Community 41 - "Illuminate\Database\Eloquent\Model"
Cohesion: 0.12
Nodes (6): AppSetting, CashOutAction, CashOutNotification, RewardItemImage, UserPayoutAccount, Illuminate\Database\Eloquent\Model

### Community 42 - "DemoKioskSessionView.vue"
Cohesion: 0.07
Nodes (26): aiConfidence, auth, cameraCountdown, cameraFlash, chosenId, confirmEndSession(), currentStepLabel, displayPoints (+18 more)

### Community 43 - "useLanguage.js"
Cohesion: 0.14
Nodes (18): applyLanguage(), browserStorage(), CODES, htmlLang(), INTL, isLanguage(), LANGUAGES, resolveStoredLanguage() (+10 more)

### Community 44 - "RecyclingSession"
Cohesion: 0.09
Nodes (6): RecyclingSession, AdminExportExcelTest, DetectionLogTest, SessionSummaryReceiptTest, TransactionCompleteAtomicityTest, WeighAwardsConfiguredPointsTest

### Community 45 - "loadDetectionData"
Cohesion: 0.13
Nodes (15): dayOffset(), DETECTION_DATE_PRESETS, detectionDateRange(), toLocalDateInput(), isFresh(), changeDetectionPerPage(), goToDetectionPage(), loadDetectionData() (+7 more)

### Community 46 - "ai_service_4bin/app.py"
Cohesion: 0.09
Nodes (27): capture(), classify(), _drop(), drop_back_left(), drop_back_right(), drop_front_left(), drop_front_right(), _generate_mjpeg() (+19 more)

### Community 47 - "Event Service Provider"
Cohesion: 0.29
Nodes (5): EventServiceProvider, Illuminate\Auth\Events\Registered, Illuminate\Auth\Listeners\SendEmailVerificationNotification, Illuminate\Foundation\Support\Providers\EventServiceProvider, Illuminate\Support\Facades\Event

### Community 48 - "Location"
Cohesion: 0.32
Nodes (3): Location, PlatformPublicTest, Illuminate\Database\Eloquent\Relations\HasMany

### Community 49 - "Closure"
Cohesion: 0.08
Nodes (18): AdminMiddleware, EnforceIdleTimeout, EnsureAccountActive, EnsurePlatformMode, KioskAuthMiddleware, MachineAuthMiddleware, RedirectIfAuthenticated, SetLocaleFromHeader (+10 more)

### Community 50 - "Console Kernel Scheduling"
Cohesion: 0.47
Nodes (3): Kernel, Illuminate\Console\Scheduling\Schedule, Illuminate\Foundation\Console\Kernel

### Community 51 - "CompactorBatch"
Cohesion: 0.19
Nodes (4): CompactorBatch, ComposterDeposit, UserImpactService, Illuminate\Database\Eloquent\Relations\BelongsTo

### Community 52 - "auth.js"
Cohesion: 0.14
Nodes (22): ACTIVITY_EVENTS, useIdleLogout(), arm(), attachListeners(), clearTimer(), detachListeners(), disarm(), expire() (+14 more)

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
Cohesion: 0.15
Nodes (5): chamber_capacity(), Machine, Ask the driver whether the machine is safe to run (flap closed, tilt at its…, Chamber material/count once the running and queued jobs finish, plus the…, A deposit's capacity: a whole number 1..MAX_CHAMBER_CAPACITY, else the default.

### Community 93 - "PlatformSimulation"
Cohesion: 0.23
Nodes (4): PlatformCreditService, Carbon, PlatformSimulation, InvalidArgumentException

### Community 94 - "vue-i18n"
Cohesion: 0.07
Nodes (27): activeKey, route, displayedSource(), error, loading, sources, { t }, machines (+19 more)

### Community 95 - "Review Focus"
Cohesion: 0.14
Nodes (13): Cash-out to e-wallet or bank (manual payout) Implementation Plan, Global Constraints, Review Focus, Task 10: Rollout runbook and dry run, Task 1: Data model and migrations, Task 2: Cash-out settings in the database, Task 3: Destination rules (e-wallets, banks, normalising, masking), Task 4: Create a cash-out request (user side API) (+5 more)

### Community 96 - "swipe.js"
Cohesion: 0.19
Nodes (19): applyTouchAction(), isEnabled(), mounted(), prefersReducedMotion(), setFeedback(), setOffset(), snapBack(), updated() (+11 more)

### Community 97 - "LanguageSwitch.vue"
Cohesion: 0.13
Nodes (19): act(), emit, onClick(), onKey(), onPointer(), open, props, root (+11 more)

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
Cohesion: 0.10
Nodes (29): bounds, changePage(), changePerPage(), emit, pageItems, props, { t, locale }, button (+21 more)

### Community 105 - "Discussion: e-wallet cash-out"
Cohesion: 0.15
Nodes (12): [Claude] 2026-11-29 12:45, [Claude] 2026-11-29 12:50, [Claude] 2026-11-29 13:05, [Claude] 2026-11-29 13:25, [Claude] 2026-11-29 13:35, [Claude] 2026-11-29 13:50, [Claude] 2026-11-29 14:05, [Codex] 2026-11-29 12:27 (+4 more)

### Community 106 - "MaintenanceHistoryModal.vue"
Cohesion: 0.06
Nodes (31): actionTaken, closeBtn, closeError, closeRecord(), closingId, emit, errorMessage(), form (+23 more)

### Community 108 - "PlaceholderDriver"
Cohesion: 0.18
Nodes (4): PlaceholderDriver, Compactor hardware for the 2-bin DSME RVM. A gate (flap) servo holds the item…, Stands in for the real GPIO driver: same timing, no hardware., PlaceholderDriverTest

### Community 109 - "Illuminate\Console\Command"
Cohesion: 0.21
Nodes (5): DemoData, ExpireStaleSessions, MachineKey, PlatformTick, Illuminate\Console\Command

### Community 110 - "static"
Cohesion: 0.24
Nodes (3): UserFactory, Illuminate\Database\Eloquent\Factories\Factory, static

### Community 112 - "Transaction"
Cohesion: 0.09
Nodes (6): AdminLog, MaintenanceRecord, Transaction, AdminEmailFormalReportTest, DemoDataGeneratorTest, Carbon

### Community 115 - "Controller"
Cohesion: 0.13
Nodes (6): PlatformAdminController, Controller, Illuminate\Database\Eloquent\Builder, Illuminate\Foundation\Auth\Access\AuthorizesRequests, Illuminate\Foundation\Validation\ValidatesRequests, Illuminate\Routing\Controller

### Community 116 - "tapGesture.test.js"
Cohesion: 0.26
Nodes (9): installGhostClickGuard(), mounted(), GHOST_CLICK_MS, GHOST_CLICK_RADIUS_PX, isGhostClick(), isTap(), TAP_MAX_MOVE_PX, TAP_MAX_MS (+1 more)

### Community 118 - "vitest"
Cohesion: 0.16
Nodes (9): flattenKeys(), __dirname, leaves(), messages, platformMessages, COMPACTOR_KEYS, __dirname, KEYS (+1 more)

### Community 120 - "saveDetectionReview"
Cohesion: 0.15
Nodes (16): filterHidden(), pruneSettled(), removeLog(), restoreLog(), a, b, c, closeIncorrectReview() (+8 more)

### Community 121 - "PointsHistory"
Cohesion: 0.08
Nodes (14): PointsHistory, AdminUpdateUserTest, Illuminate\Support\Facades\Cache, Illuminate\Support\Facades\DB, Illuminate\Support\Facades\Hash, Illuminate\Support\Facades\Http, Illuminate\Support\Facades\Log, Illuminate\Support\Facades\Mail (+6 more)

### Community 122 - "UserAvatar.vue"
Cohesion: 0.18
Nodes (13): iconSize, initial, picked, props, style, AVATAR_COLOURS, AVATAR_ICONS, DEFAULT_AVATAR (+5 more)

### Community 125 - "VoucherModal.vue"
Cohesion: 0.25
Nodes (8): formatDate(), isUsed, props, qrDataUrl, saveError, saveImage(), saving, { t }

### Community 126 - "intl"
Cohesion: 0.29
Nodes (8): fmtTime(), formatDate(), intl(), timeOnly(), txDate(), txNum(), txTime(), updateClock()

### Community 127 - "test_yolo.py"
Cohesion: 0.46
Nodes (7): drop_back_left(), drop_back_right(), drop_front_left(), drop_front_right(), move_slowly(), reset_servo_initial(), trigger_servo_thread()

### Community 128 - "PlatformMachineDashboard.vue"
Cohesion: 0.06
Nodes (38): numberFormatter, fmt(), fields, fields, across, avgOf(), barData, barOptions (+30 more)

### Community 130 - "dataScope.test.js"
Cohesion: 0.17
Nodes (9): DATA_SCOPE_KEY, DATA_SCOPES, isStaleScope(), readDataScope(), writeDataScope(), DAYS, weekdayLabel(), fetchChartData() (+1 more)

### Community 131 - "adminTabState.js"
Cohesion: 0.32
Nodes (6): buildAdminQuery(), DEFAULT_ADMIN_TAB, DEFAULT_DETECTION_VIEW, DETECTION_VIEWS, parseAdminQuery(), TABS

### Community 132 - "DashboardView.vue"
Cohesion: 0.08
Nodes (19): demoDataLabel, googleLoginEnabled, platformMode, splitColumns(), auth, AVAILABILITY_LABEL, binTypes, loadingMachines (+11 more)

### Community 134 - "normalize_material"
Cohesion: 0.31
Nodes (3): normalize_material(), Material slugs for the 2-bin DSME machine. Only tin (aluminum) and plastic have…, NormalizeMaterialTest

### Community 135 - "compactorFlow.js"
Cohesion: 0.22
Nodes (16): ACCEPTED_2BIN, AUTO_END_SECONDS, limitEndsSession(), limitFor(), oneDecision(), readDepositResult(), SESSION_LIMIT_PER_MATERIAL, sessionLimitReached() (+8 more)

### Community 138 - "Handler"
Cohesion: 0.33
Nodes (3): BaseHTTPRequestHandler, Handler, Local-only companion for the RVM kiosk's admin "Maintenance" action. Runs as…

### Community 139 - "rvm-kiosk-launch.sh"
Cohesion: 0.60
Nodes (5): new_bytes(), rvm-kiosk-launch.sh script, size_of(), start_ai(), uptime_s()

### Community 140 - "submitMaintenance"
Cohesion: 0.47
Nodes (6): closeMaintenance(), scanMaintFrame(), startMaintCamera(), stopMaintCamera(), submitMaintenance(), toggleMaintCamera()

### Community 141 - "redeemNow"
Cohesion: 0.33
Nodes (6): deleteAccount(), loadRedemptionHistory(), loadSummary(), redeemNow(), saveAvatar(), showToast

### Community 145 - "CountUp.vue"
Cohesion: 0.29
Nodes (7): el, props, reducedMotion(), run(), seen, shown, text

### Community 146 - "vercel.json"
Cohesion: 0.50
Nodes (3): framework, rewrites, $schema

### Community 150 - "brandLocales.test.js"
Cohesion: 0.24
Nodes (4): adminUi, SOURCES, used, LANGS

### Community 151 - "PlatformOverview.vue"
Cohesion: 0.20
Nodes (11): chart, colors, error, format(), kpis, options, overview, props (+3 more)

### Community 154 - "PrivacyView.vue"
Cohesion: 0.32
Nodes (4): PrivacyView(), content, doc, { locale }

### Community 159 - "MapsLinkField.vue"
Cohesion: 0.15
Nodes (14): busy, emit, error, found, onPaste(), resolve(), { t }, url (+6 more)

### Community 163 - "devDependencies"
Cohesion: 0.25
Nodes (8): devDependencies, autoprefixer, postcss, tailwindcss, vite, @vitejs/plugin-basic-ssl, @vitejs/plugin-vue, vitest

### Community 164 - "SessionController"
Cohesion: 0.11
Nodes (5): QrController, SessionController, PlatformFlagTest, Illuminate\Support\Facades\Route, SimpleSoftwareIO\QrCode\Facades\QrCode

### Community 168 - "RewardConfigService"
Cohesion: 0.16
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

### Community 176 - "QrSession"
Cohesion: 0.17
Nodes (4): QrSession, DemoSessionMachineTest, EnforceIdleTimeoutTest, QrLifetimeTest

### Community 177 - "kioskDemo.js"
Cohesion: 0.22
Nodes (13): DEMO_ITEMS, itemCounts(), itemSaveOutcome(), RESUME_TO_CHOOSE, resumeStep(), sessionMatchesMachine(), simulatedConfidence(), autoStartFlow() (+5 more)

### Community 178 - "countMachinesInScope"
Cohesion: 0.43
Nodes (5): countMachinesInScope(), machinesInScope(), machines, scopedMachines, statsCards

### Community 180 - "LocationCard.vue"
Cohesion: 0.23
Nodes (8): icons, { t }, { t }, isRvmMachine(), pillTone(), statusPill(), tones, isRvmCard()

### Community 182 - "continueSwitch"
Cohesion: 0.67
Nodes (4): claimSwitchDecision(), continueSwitch, openMaterialSwitch(), stopSwitchTimer()

### Community 186 - "heartbeat.js"
Cohesion: 0.32
Nodes (5): HEARTBEAT_INTERVAL_MS, startHeartbeat(), tick(), isMachineFault(), machineLocked()

### Community 187 - "autoStartFlow"
Cohesion: 0.38
Nodes (7): isFlapEmpty(), autoStartFlow(), delay(), ensureFlapEmpty(), recycleAgain(), refreshChamber(), takeBackSwitch()

### Community 189 - "machineCodes.js"
Cohesion: 0.50
Nodes (3): plannedCodes(), SUFFIX, plannedMachineCodes

### Community 190 - "Claude ↔ Codex shared folder"
Cohesion: 0.40
Nodes (4): Claude ↔ Codex shared folder, How to talk in `discussion.md`, Language, Layout

### Community 191 - "IdleOverlay.vue"
Cohesion: 0.50
Nodes (3): progress, props, seconds

### Community 195 - "voucher.js"
Cohesion: 0.39
Nodes (6): loadImage(), voucherImageDataUrl(), voucherLink(), voucherQrDataUrl(), wrapLines(), qrcode

### Community 198 - "startLimitEnd"
Cohesion: 0.50
Nodes (5): flushChamber(), confirmEndSession(), materialLimit(), { showOverlay: showIdleOverlay, msLeft: idleMsLeft, poke: pokeIdle, sessionEnded, endingSession }, startLimitEnd()

### Community 201 - "RvmMachine"
Cohesion: 0.10
Nodes (6): RvmMachine, ExpireStaleSessionsTest, MachineDeleteGuardTest, MachineTypeIsolationTest, PublicStatsTest, UserPlatformImpactTest

### Community 202 - "qrToken.js"
Cohesion: 0.70
Nodes (3): afterQrExpiry(), QR_LIFETIME_SECONDS, QR_MAX_REFRESHES

### Community 204 - "setKioskToken"
Cohesion: 0.50
Nodes (4): onEnded(), setKioskToken(), demoMachineId(), ensureSessionOnThisMachine()

### Community 208 - "formatAuditLog"
Cohesion: 0.48
Nodes (5): AUDIT_ACTION_LABELS, detailsMessage(), formatAuditLog(), base, titleCase()

### Community 209 - "RewardRedemption"
Cohesion: 0.16
Nodes (3): RewardRedemption, AccountSummaryTest, CashOutMigrationTest

### Community 214 - "FrontEnd/vite.config.js"
Cohesion: 0.33
Nodes (3): AI_SERVICE_API_KEY, @vitejs/plugin-basic-ssl, @vitejs/plugin-vue

### Community 216 - "scripts"
Cohesion: 0.40
Nodes (5): scripts, build, dev, preview, test

### Community 219 - "LandingView.vue"
Cohesion: 0.09
Nodes (23): getLenis(), acceptedChips, barLabel, heroEl, intlLocale, itemsText(), { locale, t }, machineTypes (+15 more)

### Community 222 - "rewardCategory.test.js"
Cohesion: 0.53
Nodes (3): KNOWN, rewardCategoryKey(), rewardCategoryLabel()

### Community 223 - "User.php"
Cohesion: 0.40
Nodes (4): Illuminate\Database\UniqueConstraintViolationException, Illuminate\Foundation\Auth\User, Illuminate\Notifications\Notifiable, Laravel\Sanctum\HasApiTokens

## Knowledge Gaps
- **802 isolated node(s):** `name`, `type`, `description`, `keywords`, `license` (+797 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 1257 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **63 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `User` connect `User` to `Illuminate\Http\Request`, `RewardItem`, `FormalReportService`, `AdminPlatformTest`, `AdminCachingTest`, `AuthController`, `AdminBinCollectionEmailTest`, `AdminPaginationTest`, `AuthVerificationGateTest`, `SessionStatusAndGraceTest`, `DetectionLog`, `CarbonService`, `PlatformCreditTest`, `AdminPlatformSettingsTest`, `AdminKioskMaintenanceTest`, `AdminAuditLogTest`, `Carbon\Carbon`, `SessionController`, `RecyclingSession`, `LastLoginTest.php`, `AdminMapsLinkTest`, `QrSession`, `Closure`, `Location`, `CompactorBatch`, `SecurityLogTest`, `.makeFixture`, `RvmMachine`, `RewardRedemption`, `PlatformTickTest`, `AdminCarbonStatsTest`, `AdminCashRedeemSettingsTest`, `PlatformSimulation`, `User.php`, `AdminRewardConfigTest`, `DemoFlagTest`, `AdminCompactorSettingsTest`, `MaintenanceRecordsTest`, `static`, `MachineHeartbeatTest`, `Transaction`, `CashRedeemTest`, `AccountSuspensionTest`, `PointsHistory`, `AdminTransactionFiltersTest`, `OneMachineRuleTest`?**
  _High betweenness centrality (0.044) - this node is a cross-community bridge._
- **Why does `RvmMachine` connect `RvmMachine` to `BinCollectionRequested`, `User`, `Illuminate\Http\Request`, `PlatformTelemetry`, `PlatformTelemetryTest`, `FormalReportService`, `AdminPlatformTest`, `AuthController`, `AdminBinCollectionEmailTest`, `AdminPaginationTest`, `SessionStatusAndGraceTest`, `CarbonService`, `PlatformCreditTest`, `Illuminate\Http\JsonResponse`, `AdminKioskMaintenanceTest`, `PlatformController`, `Carbon\Carbon`, `SessionController`, `Illuminate\Database\Eloquent\Model`, `RecyclingSession`, `QrSession`, `Closure`, `Location`, `CompactorBatch`, `SecurityLogTest`, `.makeFixture`, `RewardRedemption`, `PlatformTickTest`, `AdminCarbonStatsTest`, `PlatformSimulation`, `DemoFlagTest`, `MaintenanceRecordsTest`, `Illuminate\Console\Command`, `static`, `MachineHeartbeatTest`, `Transaction`, `Controller`, `PointsHistory`, `AdminTransactionFiltersTest`, `OneMachineRuleTest`?**
  _High betweenness centrality (0.032) - this node is a cross-community bridge._
- **Why does `vue` connect `vue` to `PlatformMachineDashboard.vue`, `AdminView.vue`, `RvmSessionView.vue`, `DashboardView.vue`, `UserSettingsView.vue`, `ScanView.vue`, `RegisterView.vue`, `CountUp.vue`, `PlatformOverview.vue`, `LoginView.vue`, `ActivityView.vue`, `PrivacyView.vue`, `router/index.js`, `RewardsView.vue`, `App.vue`, `MapsLinkField.vue`, `SessionSummaryView.vue`, `ActiveSessionSheet.vue`, `KioskQrView.vue`, `DemoKioskSessionView.vue`, `useLanguage.js`, `auth.js`, `ImageCropper.vue`, `IdleOverlay.vue`, `LandingView.vue`, `vue-i18n`, `LanguageSwitch.vue`, `FrontEnd/package.json`, `AppSelect.vue`, `MaintenanceHistoryModal.vue`, `UserAvatar.vue`, `VoucherModal.vue`?**
  _High betweenness centrality (0.026) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `RvmMachine` (e.g. with `.booted()` and `.booted()`) actually correct?**
  _`RvmMachine` has 2 INFERRED edges - model-reasoned connections that need verification._
- **What connects `name`, `type`, `description` to the rest of the system?**
  _802 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `AdminView.vue` be split into smaller, more focused modules?**
  _Cohesion score 0.010362146444620671 - nodes in this community are weakly interconnected._
- **Should `BinCollectionRequested` be split into smaller, more focused modules?**
  _Cohesion score 0.12258064516129032 - nodes in this community are weakly interconnected._