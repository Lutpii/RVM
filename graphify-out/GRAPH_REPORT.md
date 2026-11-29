# Graph Report - RVM  (2026-11-29)

## Corpus Check
- 524 files · ~348,010 words
- Verdict: corpus is large enough that graph structure adds value.

## Summary
- 3926 nodes · 8942 edges · 244 communities (132 shown, 56 thin omitted)
- Extraction: 96% EXTRACTED · 4% INFERRED · 0% AMBIGUOUS · INFERRED: 330 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `a4a1ef75`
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
- CashOutDetailSheet.vue
- AdminPaginationTest
- fetchTabData
- CashOutForm.vue
- DetectionLog
- GoogleMapsLinkService
- LocationCard.vue
- LoginView.vue
- ActivityView.vue
- Illuminate\Http\Request
- router/index.js
- RewardsView.vue
- AdminController.php
- t
- SessionSummaryView.vue
- transactionDisplay.js
- Backend Build Config
- Carbon\Carbon
- MapsLinkField.vue
- App & Broadcast Providers
- dependencies
- KioskQrView.vue
- Illuminate\Database\Eloquent\Model
- CashOutSettingsTest
- DemoKioskSessionView.vue
- useLanguage.js
- AdminLog
- loadDetectionData
- ai_service_4bin/app.py
- Event Service Provider
- SessionDetailModal.vue
- Closure
- Console Kernel Scheduling
- @phosphor-icons/vue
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
- MaintenanceRecordsTest
- Signed URL Middleware
- CSRF Verification Middleware
- Database Connection Helper
- MachineTest
- CarbonService
- Machine
- ActiveSessionSheet.vue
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
- LanguageSwitch.vue
- PlatformAdminController
- tapGesture.test.js
- vitest
- locales/index.js
- AccountSuspensionTest
- DemoFlagTest
- PlatformSimulation
- Location
- AdminTransactionFiltersTest
- OneMachineRuleTest
- CountUp.vue
- User
- test_yolo.py
- saveDetectionReview
- CompactorSettingsService
- dataScope.test.js
- CashOutTab.vue
- DashboardView.vue
- api.php
- compactorFlow.js
- Authenticate.php
- CashOutDeletionTest
- Handler
- rvm-kiosk-launch.sh
- extractQrToken
- PlatformTelemetry
- AdminPlatformTest
- CashRedeemTest
- depositAndWait
- vercel.json
- LastLoginTest.php
- CashOutSettingsCard.vue
- AiService
- Illuminate\Support\Facades\Schema
- _UsbCameraWrapper
- CashOutHistoryList.vue
- AdminPlatformSettingsTest
- AdminKioskMaintenanceTest
- static
- PointsHistory
- startCameraMode
- Controller
- ai_service_4bin/README.md
- start.sh
- devDependencies
- CashOutController
- RewardConfigService
- RVM Web Application: Test Plan Results (T01–T09) and Issue Register
- awardPoints
- Illuminate\Database\Schema\Blueprint
- UserPlatformImpactTest.php
- CashOutNotifier
- ActiveSessionTest
- VoucherView.vue
- CompactorBatch
- countMachinesInScope
- RecordingDriver
- CarbonSourcesNote.vue
- Cash-out rollout runbook (manual payout)
- DemoSessionMachineTest
- normalize_material
- CashOutSettings
- machineCodes.js
- Claude ↔ Codex shared folder
- RecyclingSession
- 2026_11_15_000001_add_display_no_to_users_table.php
- SessionStatusAndGraceTest
- startLimitEnd
- PlatformMachineDashboard.vue
- VoucherModal.vue
- CashOutStatus.vue
- ManageDestinations.vue
- heartbeat.js
- platformNavGroups
- intl
- RewardRedemption
- IdleOverlay.vue
- kioskDemo.js
- RewardVoucherTest
- voucher.js
- scripts
- LandingView.vue
- AdminBinCollectionEmailTest
- AdminCashRedeemSettingsTest
- QrSession
- AuthVerificationGateTest
- FrontEnd/vite.config.js
- CashOutPaidMail
- AGENTS.md
- CashOutRejectedMail
- setKioskToken
- qrToken.js
- TrustProxies.php
- scrollReveal.js

## God Nodes (most connected - your core abstractions)
1. `User` - 279 edges
2. `RvmMachine` - 209 edges
3. `TestCase` - 171 edges
4. `t` - 115 edges
5. `RewardRedemption` - 113 edges
6. `RecyclingSession` - 112 edges
7. `Transaction` - 84 edges
8. `vitest` - 77 edges
9. `AdminController` - 75 edges
10. `vue` - 66 edges

## Surprising Connections (you probably didn't know these)
- `label()` --calls--> `t`  [INFERRED]
  FrontEnd/src/components/ActiveSessionSheet.vue → FrontEnd/src/views/MaintenanceView.vue
- `materialLabel()` --calls--> `t`  [INFERRED]
  FrontEnd/src/components/SessionDetailModal.vue → FrontEnd/src/views/MaintenanceView.vue
- `statusText` --calls--> `t`  [INFERRED]
  FrontEnd/src/components/admin/cashout/CashOutDetailSheet.vue → FrontEnd/src/views/MaintenanceView.vue
- `reasonOptions` --calls--> `t`  [INFERRED]
  FrontEnd/src/components/admin/cashout/CashOutDetailSheet.vue → FrontEnd/src/views/MaintenanceView.vue
- `reasonLabel()` --calls--> `t`  [INFERRED]
  FrontEnd/src/components/admin/cashout/CashOutDetailSheet.vue → FrontEnd/src/views/MaintenanceView.vue

## Import Cycles
- None detected.

## Communities (244 total, 56 thin omitted)

### Community 0 - "AdminView.vue"
Cohesion: 0.01
Nodes (170): activeDetectionDateFilter, activeMachines, activeTab, adminMachines, adminRedemptions, applyingRewardCrop, auditAction, auditActions (+162 more)

### Community 1 - "BinCollectionRequested"
Cohesion: 0.13
Nodes (16): BinCollectionRequested, Content, Envelope, FormalReportGenerated, Content, Envelope, OtpMail, Content (+8 more)

### Community 2 - "Composer Configuration"
Cohesion: 0.04
Nodes (47): pestphp/pest-plugin, php-http/discovery, autoload, autoload-dev, psr-4, psr-4, config, allow-plugins (+39 more)

### Community 3 - "RvmSessionView.vue"
Cohesion: 0.05
Nodes (40): aiConfidence, aiDetected, annotatedImageDataUrl, auth, cameraCountdown, cameraMode, cameraStreamUrl, canvasRef (+32 more)

### Community 4 - "ai_service/app.py"
Cohesion: 0.22
Nodes (11): capture(), classify(), _generate_mjpeg(), health(), _PiCameraWrapper, route, Wraps Picamera2 so capture_array() always returns true RGB. Picamera2's…, Frees the USB webcam handle (no-op for the Pi's dedicated CSI camera) so a… (+3 more)

### Community 6 - "UserSettingsView.vue"
Cohesion: 0.04
Nodes (53): iconSize, initial, picked, props, style, AVATAR_COLOURS, AVATAR_ICONS, DEFAULT_AVATAR (+45 more)

### Community 7 - "TestCase"
Cohesion: 0.05
Nodes (24): AdminRedemptionsListTest, AdminRewardConfigTest, AuthControllerLocaleTest, ExampleTest, GoogleRedirectFrontendOriginTest, IndonesianLocaleTest, MachineOrderTest, PointsHistoryOrderTest (+16 more)

### Community 8 - "Illuminate\Http\JsonResponse"
Cohesion: 0.08
Nodes (3): AdminController, AdminTableExport, Illuminate\Http\JsonResponse

### Community 9 - "RewardItem"
Cohesion: 0.07
Nodes (7): RewardItem, AdminRewardItemsCrudTest, AdminTableExportTest, RewardCatalogTest, RewardItemAvailabilityTest, RewardRedeemTest, UploadedFile

### Community 11 - "GpioDriver"
Cohesion: 0.06
Nodes (22): GpioDriver, HardwareError, Real GPIO driver for the 2-bin DSME machine (HW_DRIVER=gpio). Ported from…, Stop every motor and close the flap. Called after any failure., Open the flap and hold it so the item drops into the compactor., Press the batch, then bring the compactor back., Tilt to the material's bin, hold, then return to the limit switch., Release the pins (tests and shutdown). (+14 more)

### Community 12 - "ScanView.vue"
Cohesion: 0.08
Nodes (24): scanOutcome(), activeMachines, activeStore, auth, cameraActive, cameraError, cameraSupported, canvasRef (+16 more)

### Community 13 - "FormalReportService"
Cohesion: 0.06
Nodes (17): FormalReportService, ReadsExcelDownloads, AdminDataScopeTest, LastLoginTest, UserDisplayNumberTest, FormalReportServiceTest, Illuminate\Testing\TestResponse, PhpOffice\PhpSpreadsheet\Cell\Coordinate (+9 more)

### Community 14 - "♻️ Reverse Vending Machine (RVM) — Full Stack Web System"
Cohesion: 0.05
Nodes (38): 0. Prasyarat ✅ (sudah diverifikasi), 10. Opsional — HTTPS dengan sertifikat terpercaya (Let's Encrypt), 1. Install paket sistem, 2. Permission GPIO & kamera, 3. Clone project & setup database, 4. Backend (Laravel), 5. AI service (kamera + YOLO + servo), 6. Frontend (build production) (+30 more)

### Community 15 - "RegisterView.vue"
Cohesion: 0.10
Nodes (23): RegisterView(), auth, clearDraft(), error, form, handleRegister(), handleResendOtp(), handleVerifyOtp() (+15 more)

### Community 17 - ".config"
Cohesion: 0.14
Nodes (4): AuthController, FonnteService, SecurityLog, Illuminate\Http\RedirectResponse

### Community 18 - "CashOutDetailSheet.vue"
Cohesion: 0.06
Nodes (37): act(), auth, busy, canPay, claimToken, closeBtn, copied, copyAccount (+29 more)

### Community 20 - "fetchTabData"
Cohesion: 0.07
Nodes (30): BIN_LEVEL_KEYS, normalizeMachine(), resolveLoadingFlag(), TAB_LOADING_FLAG, validateMachineName(), addMachine(), changeAuditPerPage(), changeRedemptionsPerPage() (+22 more)

### Community 21 - "CashOutForm.vue"
Cohesion: 0.07
Nodes (30): accounts, auth, balance, balanceSen, bankName(), blockReason, busy, chipIndex (+22 more)

### Community 22 - "DetectionLog"
Cohesion: 0.10
Nodes (5): OrganizeDetectionCaptures, DetectionLog, DetectionCaptureStorage, AdminDetectionLogsTest, OrganizeDetectionCapturesTest

### Community 23 - "GoogleMapsLinkService"
Cohesion: 0.15
Nodes (5): GoogleMapsLinkService, DueDateTest, ExampleTest, GoogleMapsLinkParseTest, PHPUnit\Framework\TestCase

### Community 24 - "LocationCard.vue"
Cohesion: 0.14
Nodes (17): icons, { t }, buildMachineAlerts(), connectivitySummary(), now, machineAvailability(), machineConnectivity(), ONLINE_WINDOW_MS (+9 more)

### Community 25 - "LoginView.vue"
Cohesion: 0.10
Nodes (20): LoginView(), auth, error, form, handleEmailLogin(), handleResendLoginOtp(), handleSendOtp(), handleVerifyLoginOtp() (+12 more)

### Community 26 - "ActivityView.vue"
Cohesion: 0.06
Nodes (35): ActivityView(), activeFilterCount(), buildActivityTimeline(), filterTimeline(), groupByDay(), RANGE_DAYS, RECYCLING_KINDS, SIMULATED_SOURCES (+27 more)

### Community 27 - "Illuminate\Http\Request"
Cohesion: 0.16
Nodes (4): TransactionController, PlatformRequest, Illuminate\Contracts\Http\Kernel, Illuminate\Http\Request

### Community 28 - "router/index.js"
Cohesion: 0.05
Nodes (43): AdminView(), DashboardView(), DemoKioskSessionView(), GoodbyeView(), GoogleCallbackView(), KioskLandingView(), LandingView(), NotFoundView() (+35 more)

### Community 29 - "RewardsView.vue"
Cohesion: 0.12
Nodes (19): RewardsView(), activeCategory, activeVoucher, auth, categories, detailItem, fetchItems(), fetchVouchers() (+11 more)

### Community 30 - "AdminController.php"
Cohesion: 0.09
Nodes (13): Illuminate\Database\QueryException, Illuminate\Database\UniqueConstraintViolationException, Illuminate\Foundation\Testing\DatabaseMigrations, Illuminate\Support\Facades\DB, Illuminate\Support\Facades\Hash, Illuminate\Support\Facades\Http, Illuminate\Support\Facades\Log, Illuminate\Support\Facades\Mail (+5 more)

### Community 31 - "t"
Cohesion: 0.07
Nodes (39): cleanParams(), downloadExcel(), excelFilename(), kioskLink(), buildRewardUpdatePayload(), formatUserId(), addRewardItem(), askConfirm() (+31 more)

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
Cohesion: 0.19
Nodes (4): DemoDataGenerator, Carbon, Carbon\Carbon, Carbon\CarbonInterface

### Community 36 - "MapsLinkField.vue"
Cohesion: 0.22
Nodes (10): busy, emit, error, found, onPaste(), resolve(), { t }, url (+2 more)

### Community 37 - "App & Broadcast Providers"
Cohesion: 0.20
Nodes (5): AppServiceProvider, BroadcastServiceProvider, Illuminate\Support\Facades\Broadcast, Illuminate\Support\Facades\Facade, Illuminate\Support\ServiceProvider

### Community 38 - "dependencies"
Cohesion: 0.14
Nodes (14): dependencies, axios, chart.js, jsqr, leaflet, lenis, @phosphor-icons/vue, pinia (+6 more)

### Community 39 - "KioskQrView.vue"
Cohesion: 0.11
Nodes (28): KioskQrView(), DELAYS_MS, isTemporaryQrError(), qrRetryDelay(), base, clearIntervals(), currentToken, elsewhereMsg (+20 more)

### Community 40 - "Illuminate\Database\Eloquent\Model"
Cohesion: 0.11
Nodes (3): RewardItemImage, Illuminate\Database\Eloquent\Builder, Illuminate\Database\Eloquent\Model

### Community 42 - "DemoKioskSessionView.vue"
Cohesion: 0.07
Nodes (26): aiConfidence, auth, cameraCountdown, cameraFlash, chosenId, confirmEndSession(), currentStepLabel, displayPoints (+18 more)

### Community 43 - "useLanguage.js"
Cohesion: 0.16
Nodes (16): applyLanguage(), browserStorage(), CODES, htmlLang(), INTL, isLanguage(), LANGUAGES, resolveStoredLanguage() (+8 more)

### Community 44 - "AdminLog"
Cohesion: 0.09
Nodes (5): AdminLog, MaintenanceRecord, AdminAuditLogTest, DemoDataGeneratorTest, Carbon

### Community 45 - "loadDetectionData"
Cohesion: 0.13
Nodes (15): dayOffset(), DETECTION_DATE_PRESETS, detectionDateRange(), toLocalDateInput(), isFresh(), changeDetectionPerPage(), goToDetectionPage(), loadDetectionData() (+7 more)

### Community 46 - "ai_service_4bin/app.py"
Cohesion: 0.14
Nodes (22): capture(), classify(), _drop(), drop_back_left(), drop_back_right(), drop_front_left(), drop_front_right(), _generate_mjpeg() (+14 more)

### Community 47 - "Event Service Provider"
Cohesion: 0.29
Nodes (5): EventServiceProvider, Illuminate\Auth\Events\Registered, Illuminate\Auth\Listeners\SendEmailVerificationNotification, Illuminate\Foundation\Support\Providers\EventServiceProvider, Illuminate\Support\Facades\Event

### Community 48 - "SessionDetailModal.vue"
Cohesion: 0.14
Nodes (11): closeBtn, emit, items, loadError, loading, materialLabel(), props, summary (+3 more)

### Community 49 - "Closure"
Cohesion: 0.08
Nodes (18): AdminMiddleware, EnforceIdleTimeout, EnsureAccountActive, EnsurePlatformMode, KioskAuthMiddleware, MachineAuthMiddleware, RedirectIfAuthenticated, SetLocaleFromHeader (+10 more)

### Community 50 - "Console Kernel Scheduling"
Cohesion: 0.47
Nodes (3): Kernel, Illuminate\Console\Scheduling\Schedule, Illuminate\Foundation\Console\Kernel

### Community 51 - "@phosphor-icons/vue"
Cohesion: 0.13
Nodes (15): auth, route, showAppNav, showKioskDemo, showToast(), theme, toastState, toggleTheme() (+7 more)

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

### Community 72 - "CarbonService"
Cohesion: 0.17
Nodes (4): PublicStatsController, CarbonService, CarbonSourcesTest, CarbonServiceTest

### Community 92 - "Machine"
Cohesion: 0.17
Nodes (3): Machine, Ask the driver whether the machine is safe to run (flap closed, tilt at its…, Chamber material/count once the running and queued jobs finish, plus the…

### Community 93 - "ActiveSessionSheet.vue"
Cohesion: 0.06
Nodes (33): cancelBtn, closeBtn, confirming, dialogEl, emit, endBtn, endError, ending (+25 more)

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
Cohesion: 0.15
Nodes (12): axios, vite, name, private, version, autoprefixer, chart.js, jsqr (+4 more)

### Community 100 - "MachineApiTest"
Cohesion: 0.13
Nodes (4): create_machine_blueprint(), HTTP routes for the 2-bin compactor (see hardware.Machine). Laravel proxies…, fake_require_api_key(), MachineApiTest

### Community 101 - "DestinationPicker.vue"
Cohesion: 0.11
Nodes (20): account, accountOk, bankKey, emit, filteredBanks, full, mobile, mobileOk (+12 more)

### Community 103 - "AppSelect.vue"
Cohesion: 0.16
Nodes (19): button, choose(), close(), emit, enabled, focusItem(), hasValue, label (+11 more)

### Community 105 - "Discussion: e-wallet cash-out"
Cohesion: 0.08
Nodes (23): [Claude] 2026-11-29 12:45, [Claude] 2026-11-29 12:50, [Claude] 2026-11-29 13:05, [Claude] 2026-11-29 13:25, [Claude] 2026-11-29 13:35, [Claude] 2026-11-29 13:50, [Claude] 2026-11-29 14:05, [Claude] 2026-11-29 14:40 (+15 more)

### Community 108 - "PlaceholderDriver"
Cohesion: 0.15
Nodes (6): chamber_capacity(), PlaceholderDriver, Compactor hardware for the 2-bin DSME RVM. A gate (flap) servo holds the item…, A deposit's capacity: a whole number 1..MAX_CHAMBER_CAPACITY, else the default., Stands in for the real GPIO driver: same timing, no hardware., PlaceholderDriverTest

### Community 109 - "payout.js"
Cohesion: 0.23
Nodes (13): accountDisplay, chips, sheetDestination, amountChips(), formatMobile(), maskAccount(), pointsForSen(), senForPoints() (+5 more)

### Community 110 - "vue-i18n"
Cohesion: 0.06
Nodes (39): bounds, changePage(), changePerPage(), emit, numberFormatter, pageItems, props, { t, locale } (+31 more)

### Community 112 - "RvmMachine"
Cohesion: 0.10
Nodes (6): RvmMachine, ExpireStaleSessionsTest, MachineDeleteGuardTest, MachineTypeIsolationTest, PlatformTickTest, PlatformTelemetryTest

### Community 113 - ".mail"
Cohesion: 0.19
Nodes (3): CashOutNotificationTest, Closure, RuntimeException

### Community 114 - "LanguageSwitch.vue"
Cohesion: 0.12
Nodes (21): act(), emit, onClick(), onKey(), onPointer(), open, props, root (+13 more)

### Community 116 - "tapGesture.test.js"
Cohesion: 0.26
Nodes (9): installGhostClickGuard(), mounted(), GHOST_CLICK_MS, GHOST_CLICK_RADIUS_PX, isGhostClick(), isTap(), TAP_MAX_MOVE_PX, TAP_MAX_MS (+1 more)

### Community 117 - "vitest"
Cohesion: 0.11
Nodes (24): IDLE_COUNTDOWN_MS, IDLE_MS, mount(), useIdleTimer(), SESSION_ENDED_MS, useKioskSessionGuard(), mount(), useSessionWatch() (+16 more)

### Community 118 - "locales/index.js"
Cohesion: 0.05
Nodes (28): adminCashOut, en, id, my, __dirname, leaves(), adminUi, SOURCES (+20 more)

### Community 121 - "PlatformSimulation"
Cohesion: 0.15
Nodes (6): DemoData, MachineKey, PlatformTick, Carbon, PlatformSimulation, Illuminate\Console\Command

### Community 122 - "Location"
Cohesion: 0.32
Nodes (3): Location, PlatformPublicTest, Illuminate\Database\Eloquent\Relations\HasMany

### Community 125 - "CountUp.vue"
Cohesion: 0.29
Nodes (7): el, props, reducedMotion(), run(), seen, shown, text

### Community 126 - "User"
Cohesion: 0.08
Nodes (9): User, AdminCarbonStatsTest, AdminEmailFormalReportTest, AdminMapsLinkTest, SecurityLogTest, CollidingUser, Illuminate\Foundation\Auth\User, Illuminate\Notifications\Notifiable (+1 more)

### Community 127 - "test_yolo.py"
Cohesion: 0.46
Nodes (7): drop_back_left(), drop_back_right(), drop_front_left(), drop_front_right(), move_slowly(), reset_servo_initial(), trigger_servo_thread()

### Community 128 - "saveDetectionReview"
Cohesion: 0.10
Nodes (27): filterHidden(), pruneSettled(), removeLog(), restoreLog(), a, b, c, closeDetectionViewer() (+19 more)

### Community 130 - "dataScope.test.js"
Cohesion: 0.17
Nodes (9): DATA_SCOPE_KEY, DATA_SCOPES, isStaleScope(), readDataScope(), writeDataScope(), DAYS, weekdayLabel(), fetchChartData() (+1 more)

### Community 131 - "CashOutTab.vue"
Cohesion: 0.09
Nodes (26): closeDetail(), detailId, emit, error, fetchRows(), icons, lastPage, loading (+18 more)

### Community 132 - "DashboardView.vue"
Cohesion: 0.09
Nodes (18): demoDataLabel, googleLoginEnabled, platformMode, splitColumns(), auth, AVAILABILITY_LABEL, binTypes, loadingMachines (+10 more)

### Community 134 - "api.php"
Cohesion: 0.11
Nodes (4): MachineController, SessionController, PlatformFlagTest, Illuminate\Support\Facades\Route

### Community 135 - "compactorFlow.js"
Cohesion: 0.22
Nodes (15): ACCEPTED_2BIN, AUTO_END_SECONDS, limitEndsSession(), limitFor(), oneDecision(), readDepositResult(), SESSION_LIMIT_PER_MATERIAL, sessionLimitReached() (+7 more)

### Community 138 - "Handler"
Cohesion: 0.33
Nodes (3): BaseHTTPRequestHandler, Handler, Local-only companion for the RVM kiosk's admin "Maintenance" action. Runs as…

### Community 139 - "rvm-kiosk-launch.sh"
Cohesion: 0.60
Nodes (5): new_bytes(), rvm-kiosk-launch.sh script, size_of(), start_ai(), uptime_s()

### Community 140 - "extractQrToken"
Cohesion: 0.22
Nodes (13): extractQrToken(), closeMaintenance(), scanMaintFrame(), startMaintCamera(), stopMaintCamera(), submitMaintenance(), toggleMaintCamera(), handleScan() (+5 more)

### Community 145 - "depositAndWait"
Cohesion: 0.32
Nodes (8): depositItem(), claimSwitchDecision(), continueSwitch, depositAndWait(), openMaterialSwitch(), recordInvalidItem(), stopSwitchTimer(), takeBackSwitch()

### Community 146 - "vercel.json"
Cohesion: 0.50
Nodes (3): framework, rewrites, $schema

### Community 148 - "LastLoginTest.php"
Cohesion: 0.35
Nodes (4): GoogleCallbackAccountLinkTest, Laravel\Socialite\Facades\Socialite, Laravel\Socialite\Two\User, Mockery

### Community 150 - "CashOutSettingsCard.vue"
Cohesion: 0.24
Nodes (9): apply(), dailyMaxRm, error, form, save(), saving, settings, showToast (+1 more)

### Community 151 - "AiService"
Cohesion: 0.09
Nodes (3): AiService, GuestCarbonTest, HardwareCompactorProxyTest

### Community 153 - "_UsbCameraWrapper"
Cohesion: 0.23
Nodes (5): Wraps an OpenCV VideoCapture (USB webcam) behind the same capture_array() ->…, _UsbCameraWrapper, Wraps an OpenCV VideoCapture (USB webcam) behind the same capture_array() ->…, _UsbCameraWrapper, RuntimeError

### Community 154 - "CashOutHistoryList.vue"
Cohesion: 0.17
Nodes (13): editBtn, props, date(), detail(), icons, { t, te, locale }, DARK_BG, needsDark (+5 more)

### Community 157 - "static"
Cohesion: 0.19
Nodes (4): self, UserFactory, Illuminate\Database\Eloquent\Factories\Factory, static

### Community 158 - "PointsHistory"
Cohesion: 0.09
Nodes (6): PointsHistory, AccountSummaryTest, AdminUpdateUserTest, CashOutMigrationTest, PlatformCreditTest, PointsHistoryLocaleTest

### Community 159 - "startCameraMode"
Cohesion: 0.24
Nodes (10): isFlapEmpty(), autoStartFlow(), captureFromHardware(), delay(), ensureFlapEmpty(), openCamera(), recycleAgain(), refreshChamber() (+2 more)

### Community 160 - "Controller"
Cohesion: 0.13
Nodes (6): CarbonSourcesController, Controller, UserController, Illuminate\Foundation\Auth\Access\AuthorizesRequests, Illuminate\Foundation\Validation\ValidatesRequests, Illuminate\Routing\Controller

### Community 163 - "devDependencies"
Cohesion: 0.25
Nodes (8): devDependencies, autoprefixer, postcss, tailwindcss, vite, @vitejs/plugin-basic-ssl, @vitejs/plugin-vue, vitest

### Community 168 - "RewardConfigService"
Cohesion: 0.14
Nodes (6): self, PlatformCreditService, PlatformSettingsService, RewardConfigService, Illuminate\Filesystem\Filesystem, InvalidArgumentException

### Community 169 - "RVM Web Application: Test Plan Results (T01–T09) and Issue Register"
Cohesion: 0.40
Nodes (4): Issue Register (§8), Not covered by this run, Results, RVM Web Application: Test Plan Results (T01–T09) and Issue Register

### Community 170 - "awardPoints"
Cohesion: 0.43
Nodes (6): isNetworkError(), newIdempotencyKey(), retryOnce(), saveUserItem(), awardPoints(), randomPointsFallback()

### Community 173 - "CashOutNotifier"
Cohesion: 0.19
Nodes (3): CashOutNotification, CashOutNotifier, TelegramClient

### Community 176 - "VoucherView.vue"
Cohesion: 0.15
Nodes (11): VoucherView(), auth, error, load(), loading, markError, marking, markUsed() (+3 more)

### Community 177 - "CompactorBatch"
Cohesion: 0.13
Nodes (6): PlatformController, CompactorBatch, ComposterDeposit, UserImpactService, AvatarIcon, Illuminate\Database\Eloquent\Relations\BelongsTo

### Community 178 - "countMachinesInScope"
Cohesion: 0.43
Nodes (5): countMachinesInScope(), machinesInScope(), machines, scopedMachines, statsCards

### Community 182 - "CarbonSourcesNote.vue"
Cohesion: 0.22
Nodes (6): displayedSource(), error, loading, sources, { t }, formatSourceLine()

### Community 185 - "Cash-out rollout runbook (manual payout)"
Cohesion: 0.22
Nodes (8): 1. What changes for users and admins, 2. Before deploying, 3. Deploy, 4. After deploying, 5. What to watch in the first days, 6. Rolling back, 7. Dry run (Task 10), 29 Nov 2026, Cash-out rollout runbook (manual payout)

### Community 187 - "normalize_material"
Cohesion: 0.31
Nodes (3): normalize_material(), Material slugs for the 2-bin DSME machine. Only tin (aluminum) and plastic have…, NormalizeMaterialTest

### Community 189 - "machineCodes.js"
Cohesion: 0.50
Nodes (3): plannedCodes(), SUFFIX, plannedMachineCodes

### Community 190 - "Claude ↔ Codex shared folder"
Cohesion: 0.40
Nodes (4): Claude ↔ Codex shared folder, How to talk in `discussion.md`, Language, Layout

### Community 191 - "RecyclingSession"
Cohesion: 0.07
Nodes (9): RecyclingSession, Transaction, AdminExportExcelTest, DetectionLogTest, PublicStatsTest, SessionSummaryReceiptTest, TransactionCompleteAtomicityTest, WeighAwardsConfiguredPointsTest (+1 more)

### Community 198 - "startLimitEnd"
Cohesion: 0.67
Nodes (4): flushChamber(), confirmEndSession(), { showOverlay: showIdleOverlay, msLeft: idleMsLeft, poke: pokeIdle, sessionEnded, endingSession }, startLimitEnd()

### Community 201 - "PlatformMachineDashboard.vue"
Cohesion: 0.06
Nodes (33): fields, fields, across, avgOf(), barOptions, co2Week, color, donutData (+25 more)

### Community 202 - "VoucherModal.vue"
Cohesion: 0.25
Nodes (8): formatDate(), isUsed, props, qrDataUrl, saveError, saveImage(), saving, { t }

### Community 203 - "CashOutStatus.vue"
Cohesion: 0.20
Nodes (9): meta, StatusTag(), icons, meta, props, providerLabel, reasonText, { t, te, locale } (+1 more)

### Community 204 - "ManageDestinations.vue"
Cohesion: 0.28
Nodes (8): busy, cancelBtn, emit, error, remove(), showToast, { t }, target

### Community 206 - "heartbeat.js"
Cohesion: 0.32
Nodes (5): HEARTBEAT_INTERVAL_MS, startHeartbeat(), tick(), isMachineFault(), machineLocked()

### Community 208 - "intl"
Cohesion: 0.13
Nodes (18): AUDIT_ACTION_LABELS, detailsMessage(), formatAuditLog(), base, titleCase(), auditActionLabel(), auditLabel(), auditMessage() (+10 more)

### Community 209 - "RewardRedemption"
Cohesion: 0.09
Nodes (7): CashOutAdminController, RewardRedemption, CashOutException, CashOutService, DueDate, Illuminate\Database\Eloquent\Collection, Illuminate\Pagination\LengthAwarePaginator

### Community 213 - "IdleOverlay.vue"
Cohesion: 0.50
Nodes (3): progress, props, seconds

### Community 214 - "kioskDemo.js"
Cohesion: 0.22
Nodes (13): DEMO_ITEMS, itemCounts(), itemSaveOutcome(), RESUME_TO_CHOOSE, resumeStep(), sessionMatchesMachine(), simulatedConfidence(), autoStartFlow() (+5 more)

### Community 216 - "voucher.js"
Cohesion: 0.39
Nodes (6): loadImage(), voucherImageDataUrl(), voucherLink(), voucherQrDataUrl(), wrapLines(), qrcode

### Community 217 - "scripts"
Cohesion: 0.40
Nodes (5): scripts, build, dev, preview, test

### Community 219 - "LandingView.vue"
Cohesion: 0.07
Nodes (29): getLenis(), NO_LENIS_ROUTES, start(), stop(), sync(), useLenisScroll(), acceptedChips, barLabel (+21 more)

### Community 229 - "QrSession"
Cohesion: 0.11
Nodes (7): ExpireStaleSessions, QrController, QrSession, EnforceIdleTimeoutTest, QrLifetimeTest, Illuminate\Support\Carbon, SimpleSoftwareIO\QrCode\Facades\QrCode

### Community 232 - "FrontEnd/vite.config.js"
Cohesion: 0.33
Nodes (3): AI_SERVICE_API_KEY, @vitejs/plugin-basic-ssl, @vitejs/plugin-vue

### Community 240 - "setKioskToken"
Cohesion: 0.50
Nodes (4): onEnded(), setKioskToken(), demoMachineId(), ensureSessionOnThisMachine()

### Community 241 - "qrToken.js"
Cohesion: 0.70
Nodes (3): afterQrExpiry(), QR_LIFETIME_SECONDS, QR_MAX_REFRESHES

## Knowledge Gaps
- **918 isolated node(s):** `name`, `type`, `description`, `keywords`, `license` (+913 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 1418 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **56 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `User` connect `User` to `api.php`, `TestCase`, `Illuminate\Http\JsonResponse`, `RewardItem`, `CashOutDeletionTest`, `FormalReportService`, `AdminPlatformTest`, `AdminCachingTest`, `.config`, `CashRedeemTest`, `AdminPaginationTest`, `LastLoginTest.php`, `DetectionLog`, `AdminPlatformSettingsTest`, `AdminKioskMaintenanceTest`, `static`, `PointsHistory`, `AdminController.php`, `Carbon\Carbon`, `RewardConfigService`, `CashOutSettingsTest`, `AdminLog`, `CashOutNotifier`, `UserPlatformImpactTest.php`, `ActiveSessionTest`, `CompactorBatch`, `Closure`, `DemoSessionMachineTest`, `CashOutSettings`, `RecyclingSession`, `MaintenanceRecordsTest`, `SessionStatusAndGraceTest`, `RewardRedemption`, `RewardVoucherTest`, `AdminBinCollectionEmailTest`, `CashOutCreateTest`, `AdminCashRedeemSettingsTest`, `QrSession`, `AuthVerificationGateTest`, `AdminCompactorSettingsTest`, `CashOutAdminTest`, `MachineHeartbeatTest`, `RvmMachine`, `.mail`, `AccountSuspensionTest`, `DemoFlagTest`, `PlatformSimulation`, `Location`, `AdminTransactionFiltersTest`, `OneMachineRuleTest`?**
  _High betweenness centrality (0.051) - this node is a cross-community bridge._
- **Why does `TestCase` connect `TestCase` to `api.php`, `RewardItem`, `CashOutDeletionTest`, `FormalReportService`, `AdminPlatformTest`, `AdminCachingTest`, `CashRedeemTest`, `AdminPaginationTest`, `LastLoginTest.php`, `DetectionLog`, `AiService`, `AdminPlatformSettingsTest`, `AdminKioskMaintenanceTest`, `PointsHistory`, `AdminController.php`, `CashOutSettingsTest`, `AdminLog`, `UserPlatformImpactTest.php`, `ActiveSessionTest`, `Test Application Bootstrap`, `DemoSessionMachineTest`, `RecyclingSession`, `MaintenanceRecordsTest`, `SessionStatusAndGraceTest`, `CarbonService`, `RewardVoucherTest`, `AdminBinCollectionEmailTest`, `AdminCashRedeemSettingsTest`, `CashOutCreateTest`, `QrSession`, `AuthVerificationGateTest`, `AdminCompactorSettingsTest`, `PayoutDestination`, `CashOutAdminTest`, `MachineHeartbeatTest`, `RvmMachine`, `.mail`, `AccountSuspensionTest`, `DemoFlagTest`, `Location`, `AdminTransactionFiltersTest`, `OneMachineRuleTest`, `User`?**
  _High betweenness centrality (0.033) - this node is a cross-community bridge._
- **Why does `vue` connect `vitest` to `AdminView.vue`, `CashOutTab.vue`, `DashboardView.vue`, `RvmSessionView.vue`, `UserSettingsView.vue`, `ScanView.vue`, `RegisterView.vue`, `CashOutDetailSheet.vue`, `CashOutForm.vue`, `CashOutSettingsCard.vue`, `LoginView.vue`, `CashOutHistoryList.vue`, `ActivityView.vue`, `router/index.js`, `RewardsView.vue`, `SessionSummaryView.vue`, `MapsLinkField.vue`, `KioskQrView.vue`, `DemoKioskSessionView.vue`, `useLanguage.js`, `SessionDetailModal.vue`, `VoucherView.vue`, `@phosphor-icons/vue`, `auth.js`, `CarbonSourcesNote.vue`, `ImageCropper.vue`, `PlatformMachineDashboard.vue`, `VoucherModal.vue`, `CashOutStatus.vue`, `ManageDestinations.vue`, `IdleOverlay.vue`, `LandingView.vue`, `ActiveSessionSheet.vue`, `MaintenanceHistoryModal.vue`, `FrontEnd/package.json`, `DestinationPicker.vue`, `AppSelect.vue`, `vue-i18n`, `LanguageSwitch.vue`, `CountUp.vue`?**
  _High betweenness centrality (0.030) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `RvmMachine` (e.g. with `.booted()` and `.booted()`) actually correct?**
  _`RvmMachine` has 2 INFERRED edges - model-reasoned connections that need verification._
- **What connects `name`, `type`, `description` to the rest of the system?**
  _918 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `AdminView.vue` be split into smaller, more focused modules?**
  _Cohesion score 0.010416110250520805 - nodes in this community are weakly interconnected._
- **Should `BinCollectionRequested` be split into smaller, more focused modules?**
  _Cohesion score 0.13054187192118227 - nodes in this community are weakly interconnected._