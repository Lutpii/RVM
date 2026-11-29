# Graph Report - RVM  (2026-11-29)

## Corpus Check
- 555 files · ~366,957 words
- Verdict: corpus is large enough that graph structure adds value.

## Summary
- 4217 nodes · 9607 edges · 264 communities (127 shown, 78 thin omitted)
- Extraction: 96% EXTRACTED · 4% INFERRED · 0% AMBIGUOUS · INFERRED: 343 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `f5666452`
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
- RvmMachine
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
- InvalidArgumentException
- MachineDetailPanel.vue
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
- intlLocale
- CashOutSettingsTest
- DemoKioskSessionView.vue
- useLanguage.js
- LanguagePill.vue
- detectionDateRange.js
- ai_service_4bin/app.py
- Event Service Provider
- ActiveSessionSheet.vue
- Closure
- Console Kernel Scheduling
- @phosphor-icons/vue
- auth.js
- MachineSettingsPanel.vue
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
- SessionFloat.vue
- CashOutCreateTest
- Review Focus
- swipe.js
- MaintenanceHistoryModal.vue
- toDatetimeLocalValue
- FrontEnd/package.json
- MachineApiTest
- DestinationPicker.vue
- Illuminate\Support\Facades\Schema
- AppSelect.vue
- AdminCompactorSettingsTest
- Discussion: e-wallet cash-out
- PayoutDestination
- CashOutAdminTest
- PlaceholderDriver
- payout.js
- AdminPagination.vue
- MachineHeartbeatTest
- Illuminate\Database\Eloquent\Model
- .mail
- machineStations.js
- PlatformAdminController
- tapGesture.test.js
- vue
- vitest
- AccountSuspensionTest
- DemoFlagTest
- AppSetting
- PlatformSimulation
- AdminTransactionFiltersTest
- adminUi.js
- App.vue
- UserPlatformImpactTest
- test_yolo.py
- correctDisabledReason
- LanguageSwitch.vue
- dataScope.test.js
- CashOutTab.vue
- DashboardView.vue
- UserController
- compactorFlow.js
- UserAvatar.vue
- CashOutDeletionTest
- Handler
- rvm-kiosk-launch.sh
- static
- CashOutStatus.vue
- AdminPlatformTest
- Illuminate\Database\Schema\Blueprint
- api.php
- CashOutSettingsCard.vue
- vercel.json
- LastLoginTest.php
- PlatformTelemetry
- AiService
- _UsbCameraWrapper
- ManageDestinations.vue
- AdminPlatformSettingsTest
- SessionController
- MachineTypeIsolationTest
- Location
- AdminAuditLogTest
- CashOutAdminController
- ai_service_4bin/README.md
- start.sh
- AccountSummaryTest
- RecordingDriver
- CompactorSettingsService
- RVM Web Application: Test Plan Results (T01–T09) and Issue Register
- awardPoints
- machines/StationCard.vue
- AdminRewardConfigTest
- PointsHistory
- GoogleRedirectFrontendOriginTest
- MachineDeleteGuardTest
- countMachinesInScope
- OneMachineRuleTest
- CarbonSourcesNote.vue
- normalize_material
- PlatformCreditTest
- Cash-out rollout runbook (manual payout)
- HardwareCompactorProxyTest
- WeighAwardsConfiguredPointsTest
- CashOutSettings
- machineCodes.js
- Claude ↔ Codex shared folder
- AdminLog
- 2026_11_15_000001_add_display_no_to_users_table.php
- SessionStatusAndGraceTest
- TelegramClient
- PlatformMachineDashboard.vue
- VoucherModal.vue
- AdminCarbonStatsTest
- DemoSessionMachineTest
- tabLoading.js
- platformNavGroups
- intl
- User
- DetectionLogTest
- deleteAccount
- ExpireStaleSessionsTest
- adminCashOut.js
- PlatformTelemetryTest
- LandingView.vue
- CashOutNotificationRaceTest
- AdminCashRedeemSettingsTest
- devDependencies
- QrSession
- AGENTS.md
- localeChecks.test.js
- depositAndWait
- rewardConfig.test.js
- heartbeat.js
- rewardCategory.test.js
- AdminMapsLinkTest
- brandLocales.test.js
- autoStartFlow
- extractQrToken
- AdminExportExcelTest
- IndonesianLocaleTest
- scripts
- startLimitEnd
- downloadExcel
- PlatformTickTest
- scrollReveal.js
- cashOutLocales.test.js
- rewardTranslations.js
- formatUserId
- Illuminate\Support\Facades\Artisan
- ExampleTest
- SessionControllerLocaleTest

## God Nodes (most connected - your core abstractions)
1. `User` - 286 edges
2. `RvmMachine` - 211 edges
3. `TestCase` - 177 edges
4. `t` - 119 edges
5. `RewardRedemption` - 118 edges
6. `RecyclingSession` - 112 edges
7. `Transaction` - 84 edges
8. `vitest` - 84 edges
9. `AdminController` - 79 edges
10. `vue` - 71 edges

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

## Communities (264 total, 78 thin omitted)

### Community 0 - "AdminView.vue"
Cohesion: 0.01
Nodes (180): activeDetectionDateFilter, activeMachines, activeTab, adminMachines, adminRedemptions, applyingRewardCrop, auditAction, auditActions (+172 more)

### Community 1 - "BinCollectionRequested"
Cohesion: 0.12
Nodes (17): BinCollectionRequested, Content, Envelope, FormalReportGenerated, Content, Envelope, OtpMail, Content (+9 more)

### Community 2 - "Composer Configuration"
Cohesion: 0.04
Nodes (47): pestphp/pest-plugin, php-http/discovery, autoload, autoload-dev, psr-4, psr-4, config, allow-plugins (+39 more)

### Community 3 - "RvmSessionView.vue"
Cohesion: 0.05
Nodes (39): aiConfidence, aiDetected, annotatedImageDataUrl, auth, cameraCountdown, cameraMode, cameraStreamUrl, canvasRef (+31 more)

### Community 4 - "ai_service/app.py"
Cohesion: 0.22
Nodes (11): capture(), classify(), _generate_mjpeg(), health(), _PiCameraWrapper, route, Wraps Picamera2 so capture_array() always returns true RGB. Picamera2's…, Frees the USB webcam handle (no-op for the Pi's dedicated CSI camera) so a… (+3 more)

### Community 6 - "UserSettingsView.vue"
Cohesion: 0.04
Nodes (39): auth, cancelEditPassword(), carbonText, changePassword(), confirmDelete, conversionRate, deleteConfirmText, deletingAccount (+31 more)

### Community 7 - "RvmMachine"
Cohesion: 0.06
Nodes (22): RecyclingSession, RvmMachine, Transaction, AdminRedemptionsListTest, MachineOrderTest, PointsHistoryOrderTest, PublicStatsTest, QrControllerLocaleTest (+14 more)

### Community 8 - "Illuminate\Http\JsonResponse"
Cohesion: 0.08
Nodes (3): AdminController, AdminTableExport, Illuminate\Http\JsonResponse

### Community 9 - "RewardItem"
Cohesion: 0.07
Nodes (8): RewardItem, RewardItemImage, AdminRewardItemsCrudTest, RewardCatalogTest, RewardItemAvailabilityTest, RewardRedeemTest, RewardVoucherTest, UploadedFile

### Community 11 - "GpioDriver"
Cohesion: 0.06
Nodes (22): GpioDriver, HardwareError, Real GPIO driver for the 2-bin DSME machine (HW_DRIVER=gpio). Ported from…, Stop every motor and close the flap. Called after any failure., Open the flap and hold it so the item drops into the compactor., Press the batch, then bring the compactor back., Tilt to the material's bin, hold, then return to the limit switch., Release the pins (tests and shutdown). (+14 more)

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
Cohesion: 0.11
Nodes (5): AuthController, TrustProxies, FonnteService, Illuminate\Http\Middleware\TrustProxies, Illuminate\Http\RedirectResponse

### Community 18 - "CashOutDetailSheet.vue"
Cohesion: 0.06
Nodes (40): act(), auth, busy, canPay, claimToken, closeBtn, copied, copyAccount (+32 more)

### Community 20 - "fetchTabData"
Cohesion: 0.05
Nodes (49): filterHidden(), pruneSettled(), removeLog(), restoreLog(), a, b, c, isFresh() (+41 more)

### Community 21 - "CashOutForm.vue"
Cohesion: 0.07
Nodes (30): accounts, auth, balance, balanceSen, bankName(), blockReason, busy, chipIndex (+22 more)

### Community 22 - "DetectionLog"
Cohesion: 0.09
Nodes (6): OrganizeDetectionCaptures, DetectionLog, DetectionCaptureStorage, AdminDetectionLogsTest, OrganizeDetectionCapturesTest, RuntimeException

### Community 23 - "InvalidArgumentException"
Cohesion: 0.14
Nodes (9): ExportLegacySettings, ImportLegacySettings, Handler, LegacySettingsSnapshot, PlatformCreditService, Illuminate\Filesystem\Filesystem, Illuminate\Foundation\Exceptions\Handler, InvalidArgumentException (+1 more)

### Community 24 - "MachineDetailPanel.vue"
Cohesion: 0.08
Nodes (28): binLevel(), cancelDelete, closeDelete(), confirmDelete, connection, deleteDialog, emit, handleKeys() (+20 more)

### Community 25 - "LoginView.vue"
Cohesion: 0.10
Nodes (20): LoginView(), auth, error, form, handleEmailLogin(), handleResendLoginOtp(), handleSendOtp(), handleVerifyLoginOtp() (+12 more)

### Community 26 - "ActivityView.vue"
Cohesion: 0.06
Nodes (35): ActivityView(), activeFilterCount(), buildActivityTimeline(), filterTimeline(), groupByDay(), RANGE_DAYS, RECYCLING_KINDS, SIMULATED_SOURCES (+27 more)

### Community 27 - "Illuminate\Http\Request"
Cohesion: 0.15
Nodes (5): TransactionController, Authenticate, Illuminate\Auth\Middleware\Authenticate, Illuminate\Contracts\Http\Kernel, Illuminate\Http\Request

### Community 28 - "router/index.js"
Cohesion: 0.05
Nodes (47): { t }, AdminView(), DemoKioskSessionView(), demoMachineGuard(), GoodbyeView(), GoogleCallbackView(), NotFoundView(), PrivacyView() (+39 more)

### Community 29 - "RewardsView.vue"
Cohesion: 0.12
Nodes (19): RewardsView(), activeCategory, activeVoucher, auth, categories, detailItem, fetchItems(), fetchVouchers() (+11 more)

### Community 30 - "AdminController.php"
Cohesion: 0.06
Nodes (17): CashRedeemSettingsService, SecurityLog, SecurityLogTest, Illuminate\Database\Events\QueryExecuted, Illuminate\Database\QueryException, Illuminate\Foundation\Testing\DatabaseMigrations, Illuminate\Support\Facades\DB, Illuminate\Support\Facades\Hash (+9 more)

### Community 31 - "t"
Cohesion: 0.09
Nodes (33): BIN_LEVEL_KEYS, normalizeMachine(), validateMachineName(), addMachine(), addRewardItem(), askConfirm(), barChartOptions, buildRewardItemFormData() (+25 more)

### Community 32 - "SessionSummaryView.vue"
Cohesion: 0.07
Nodes (32): shouldAutoReturn(), startCountdown(), onEnded(), KioskLandingView(), SessionSummaryView(), setKioskToken(), isDemoKioskPath(), kioskBase() (+24 more)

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
Cohesion: 0.15
Nodes (14): busy, emit, error, found, onPaste(), resolve(), { t }, url (+6 more)

### Community 37 - "App & Broadcast Providers"
Cohesion: 0.20
Nodes (5): AppServiceProvider, BroadcastServiceProvider, Illuminate\Support\Facades\Broadcast, Illuminate\Support\Facades\Facade, Illuminate\Support\ServiceProvider

### Community 38 - "dependencies"
Cohesion: 0.14
Nodes (14): dependencies, axios, chart.js, jsqr, leaflet, lenis, @phosphor-icons/vue, pinia (+6 more)

### Community 39 - "KioskQrView.vue"
Cohesion: 0.10
Nodes (31): KioskQrView(), DELAYS_MS, isTemporaryQrError(), qrRetryDelay(), afterQrExpiry(), QR_LIFETIME_SECONDS, QR_MAX_REFRESHES, base (+23 more)

### Community 40 - "intlLocale"
Cohesion: 0.11
Nodes (20): fmt(), barData, chart, colors, error, format(), kpis, options (+12 more)

### Community 42 - "DemoKioskSessionView.vue"
Cohesion: 0.06
Nodes (43): progress, props, seconds, DEMO_ITEMS, itemCounts(), itemSaveOutcome(), RESUME_TO_CHOOSE, resumeStep() (+35 more)

### Community 43 - "useLanguage.js"
Cohesion: 0.16
Nodes (16): applyLanguage(), browserStorage(), CODES, htmlLang(), INTL, isLanguage(), LANGUAGES, resolveStoredLanguage() (+8 more)

### Community 44 - "LanguagePill.vue"
Cohesion: 0.24
Nodes (10): act(), emit, onClick(), onKey(), onPointer(), open, props, root (+2 more)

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
Cohesion: 0.29
Nodes (6): { t }, activeKey, route, NAV_ITEMS, resolveActiveNavKey(), @phosphor-icons/vue

### Community 52 - "auth.js"
Cohesion: 0.16
Nodes (20): ACTIVITY_EVENTS, useIdleLogout(), arm(), attachListeners(), clearTimer(), detachListeners(), disarm(), expire() (+12 more)

### Community 53 - "MachineSettingsPanel.vue"
Cohesion: 0.05
Nodes (54): activeTab, cancelCarbon(), cancelPoints(), carbonChanges, carbonRows, carbonValid, changes, clone() (+46 more)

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
Cohesion: 0.05
Nodes (12): PublicStatsController, CarbonService, GoogleMapsLinkService, ActiveSessionTest, AdminCarbonFactorsTest, CarbonSourcesTest, CarbonServiceTest, DueDateTest (+4 more)

### Community 92 - "Machine"
Cohesion: 0.17
Nodes (3): Machine, Ask the driver whether the machine is safe to run (flap closed, tilt at its…, Chamber material/count once the running and queued jobs finish, plus the…

### Community 93 - "SessionFloat.vue"
Cohesion: 0.12
Nodes (17): summary, auth, isUserRoute, mode, route, shape, store, summary (+9 more)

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
Cohesion: 0.16
Nodes (19): button, choose(), close(), emit, enabled, focusItem(), hasValue, label (+11 more)

### Community 105 - "Discussion: e-wallet cash-out"
Cohesion: 0.06
Nodes (30): [Claude] 2026-11-29 12:45, [Claude] 2026-11-29 12:50, [Claude] 2026-11-29 13:05, [Claude] 2026-11-29 13:25, [Claude] 2026-11-29 13:35, [Claude] 2026-11-29 13:50, [Claude] 2026-11-29 14:05, [Claude] 2026-11-29 14:40 (+22 more)

### Community 106 - "PayoutDestination"
Cohesion: 0.07
Nodes (10): CarbonSourcesController, CashOutController, Controller, DueDate, PayoutDestination, self, PayoutDestinationTest, Illuminate\Foundation\Auth\Access\AuthorizesRequests (+2 more)

### Community 108 - "PlaceholderDriver"
Cohesion: 0.15
Nodes (6): chamber_capacity(), PlaceholderDriver, Compactor hardware for the 2-bin DSME RVM. A gate (flap) servo holds the item…, A deposit's capacity: a whole number 1..MAX_CHAMBER_CAPACITY, else the default., Stands in for the real GPIO driver: same timing, no hardware., PlaceholderDriverTest

### Community 109 - "payout.js"
Cohesion: 0.22
Nodes (14): accountDisplay, chips, sheetDestination, amountChips(), formatMobile(), maskAccount(), pointsForSen(), rmLabel() (+6 more)

### Community 110 - "AdminPagination.vue"
Cohesion: 0.21
Nodes (12): bounds, changePage(), changePerPage(), emit, numberFormatter, pageItems, props, { t, locale } (+4 more)

### Community 112 - "Illuminate\Database\Eloquent\Model"
Cohesion: 0.08
Nodes (7): CashOutNotification, CompactorBatch, ComposterDeposit, UserImpactService, Illuminate\Database\Eloquent\Builder, Illuminate\Database\Eloquent\Model, Illuminate\Database\Eloquent\Relations\BelongsTo

### Community 113 - ".mail"
Cohesion: 0.08
Nodes (6): AdminBinCollectionEmailTest, AdminEmailFormalReportTest, AuthVerificationGateTest, CashOutNotificationTest, Closure, CashRedeemTest

### Community 114 - "machineStations.js"
Cohesion: 0.11
Nodes (27): icons, { t }, balanceColumns(), chipCounts(), filterStations(), matchesChip(), MATERIALS, mergeMachineTelemetry() (+19 more)

### Community 116 - "tapGesture.test.js"
Cohesion: 0.26
Nodes (9): installGhostClickGuard(), mounted(), GHOST_CLICK_MS, GHOST_CLICK_RADIUS_PX, isGhostClick(), isTap(), TAP_MAX_MOVE_PX, TAP_MAX_MS (+1 more)

### Community 117 - "vue"
Cohesion: 0.10
Nodes (26): activity, error, page, pending, props, { t }, IDLE_COUNTDOWN_MS, IDLE_MS (+18 more)

### Community 118 - "vitest"
Cohesion: 0.14
Nodes (11): __dirname, leaves(), flattenKeys(), __dirname, leaves(), messages, platformMessages, COMPACTOR_KEYS (+3 more)

### Community 122 - "PlatformSimulation"
Cohesion: 0.15
Nodes (7): DemoData, ExpireStaleSessions, MachineKey, PlatformTick, Carbon, PlatformSimulation, Illuminate\Console\Command

### Community 124 - "adminUi.js"
Cohesion: 0.22
Nodes (5): adminUi, SOURCES, used, machineCards, machineSettings

### Community 125 - "App.vue"
Cohesion: 0.16
Nodes (15): auth, route, showAppNav, showKioskDemo, showToast(), theme, toastState, toggleTheme() (+7 more)

### Community 127 - "test_yolo.py"
Cohesion: 0.46
Nodes (7): drop_back_left(), drop_back_right(), drop_front_left(), drop_front_right(), move_slowly(), reset_servo_initial(), trigger_servo_thread()

### Community 128 - "correctDisabledReason"
Cohesion: 0.27
Nodes (11): closeDetectionViewer(), correctDisabledReason(), isReviewable(), isUnknownPrediction(), markCorrect(), normalizedPrediction(), openIncorrectReview(), reviewDisabledReason() (+3 more)

### Community 129 - "LanguageSwitch.vue"
Cohesion: 0.26
Nodes (9): act(), button, choose(), { locale, languages, currentLanguage, setLanguage }, onKey, onPointer(), open, root (+1 more)

### Community 130 - "dataScope.test.js"
Cohesion: 0.17
Nodes (9): DATA_SCOPE_KEY, DATA_SCOPES, isStaleScope(), readDataScope(), writeDataScope(), DAYS, weekdayLabel(), fetchChartData() (+1 more)

### Community 131 - "CashOutTab.vue"
Cohesion: 0.09
Nodes (26): closeDetail(), detailId, emit, error, fetchRows(), icons, lastPage, loading (+18 more)

### Community 132 - "DashboardView.vue"
Cohesion: 0.07
Nodes (22): chips, searchInput, { t }, DashboardView(), demoDataLabel, googleLoginEnabled, platformMode, splitColumns() (+14 more)

### Community 135 - "compactorFlow.js"
Cohesion: 0.24
Nodes (13): ACCEPTED_2BIN, AUTO_END_SECONDS, limitEndsSession(), limitFor(), oneDecision(), readDepositResult(), SESSION_LIMIT_PER_MATERIAL, sessionLimitReached() (+5 more)

### Community 136 - "UserAvatar.vue"
Cohesion: 0.18
Nodes (13): iconSize, initial, picked, props, style, AVATAR_COLOURS, AVATAR_ICONS, DEFAULT_AVATAR (+5 more)

### Community 138 - "Handler"
Cohesion: 0.33
Nodes (3): BaseHTTPRequestHandler, Handler, Local-only companion for the RVM kiosk's admin "Maintenance" action. Runs as…

### Community 139 - "rvm-kiosk-launch.sh"
Cohesion: 0.60
Nodes (5): new_bytes(), rvm-kiosk-launch.sh script, size_of(), start_ai(), uptime_s()

### Community 140 - "static"
Cohesion: 0.21
Nodes (4): self, UserFactory, Illuminate\Database\Eloquent\Factories\Factory, static

### Community 141 - "CashOutStatus.vue"
Cohesion: 0.20
Nodes (9): meta, StatusTag(), icons, meta, props, providerLabel, reasonText, { t, te, locale } (+1 more)

### Community 144 - "api.php"
Cohesion: 0.11
Nodes (7): MachineController, RouteServiceProvider, PlatformFlagTest, Illuminate\Cache\RateLimiting\Limit, Illuminate\Foundation\Support\Providers\RouteServiceProvider, Illuminate\Support\Facades\RateLimiter, Illuminate\Support\Facades\Route

### Community 145 - "CashOutSettingsCard.vue"
Cohesion: 0.24
Nodes (9): apply(), dailyMaxRm, error, form, save(), saving, settings, showToast (+1 more)

### Community 146 - "vercel.json"
Cohesion: 0.50
Nodes (3): framework, rewrites, $schema

### Community 148 - "LastLoginTest.php"
Cohesion: 0.35
Nodes (4): GoogleCallbackAccountLinkTest, Laravel\Socialite\Facades\Socialite, Laravel\Socialite\Two\User, Mockery

### Community 153 - "_UsbCameraWrapper"
Cohesion: 0.23
Nodes (5): Wraps an OpenCV VideoCapture (USB webcam) behind the same capture_array() ->…, _UsbCameraWrapper, Wraps an OpenCV VideoCapture (USB webcam) behind the same capture_array() ->…, _UsbCameraWrapper, RuntimeError

### Community 154 - "ManageDestinations.vue"
Cohesion: 0.11
Nodes (20): editBtn, props, date(), detail(), icons, { t, te, locale }, busy, cancelBtn (+12 more)

### Community 158 - "Location"
Cohesion: 0.32
Nodes (3): Location, PlatformPublicTest, Illuminate\Database\Eloquent\Relations\HasMany

### Community 168 - "CompactorSettingsService"
Cohesion: 0.09
Nodes (5): CarbonFactorService, CompactorSettingsService, PlatformSettingsService, RewardConfigService, SettingsStore

### Community 169 - "RVM Web Application: Test Plan Results (T01–T09) and Issue Register"
Cohesion: 0.40
Nodes (4): Issue Register (§8), Not covered by this run, Results, RVM Web Application: Test Plan Results (T01–T09) and Issue Register

### Community 170 - "awardPoints"
Cohesion: 0.43
Nodes (6): isNetworkError(), newIdempotencyKey(), retryOnce(), saveUserItem(), awardPoints(), randomPointsFallback()

### Community 172 - "machines/StationCard.vue"
Cohesion: 0.22
Nodes (8): emit, menuButton, menuOpen, menuRoot, move(), openMenu(), { t }, toggleMenu()

### Community 175 - "PointsHistory"
Cohesion: 0.09
Nodes (6): PointsHistory, AdminUpdateUserTest, CashOutMigrationTest, PointsHistoryLocaleTest, PointsHistoryRedeemedTypeTest, TransactionCompleteAtomicityTest

### Community 178 - "countMachinesInScope"
Cohesion: 0.43
Nodes (5): countMachinesInScope(), machinesInScope(), machines, scopedMachines, statsCards

### Community 182 - "CarbonSourcesNote.vue"
Cohesion: 0.22
Nodes (6): displayedSource(), error, loading, sources, { t }, formatSourceLine()

### Community 183 - "normalize_material"
Cohesion: 0.31
Nodes (3): normalize_material(), Material slugs for the 2-bin DSME machine. Only tin (aluminum) and plastic have…, NormalizeMaterialTest

### Community 185 - "Cash-out rollout runbook (manual payout)"
Cohesion: 0.20
Nodes (9): 1. What changes for users and admins, 2. Before deploying, 3. Deploy (with a write gate, X38), 4. After deploying, 5. What to watch in the first days, 6. Rolling back, 7. Dry run (Task 10), 29 Nov 2026, 8. Dry run after merging codex/admin-machines-redesign, 29 Nov 2026 (+1 more)

### Community 189 - "machineCodes.js"
Cohesion: 0.50
Nodes (3): plannedCodes(), SUFFIX, plannedMachineCodes

### Community 190 - "Claude ↔ Codex shared folder"
Cohesion: 0.40
Nodes (4): Claude ↔ Codex shared folder, How to talk in `discussion.md`, Language, Layout

### Community 191 - "AdminLog"
Cohesion: 0.10
Nodes (6): AdminLog, MaintenanceRecord, DemoDataGeneratorTest, Carbon, Illuminate\Validation\ValidationException, PHPUnit\Framework\Attributes\DataProvider

### Community 201 - "PlatformMachineDashboard.vue"
Cohesion: 0.08
Nodes (28): fields, fields, across, avgOf(), barOptions, co2Week, color, donutData (+20 more)

### Community 202 - "VoucherModal.vue"
Cohesion: 0.13
Nodes (18): formatDate(), isUsed, props, qrDataUrl, rewardName, saveError, saveImage(), saving (+10 more)

### Community 208 - "intl"
Cohesion: 0.13
Nodes (18): AUDIT_ACTION_LABELS, detailsMessage(), formatAuditLog(), base, titleCase(), auditActionLabel(), auditLabel(), auditMessage() (+10 more)

### Community 209 - "User"
Cohesion: 0.06
Nodes (18): CashOutPaidMail, self, CashOutRejectedMail, self, CashOutAction, RewardRedemption, User, CashOutException (+10 more)

### Community 214 - "deleteAccount"
Cohesion: 0.67
Nodes (3): deleteAccount(), saveAvatar(), showToast

### Community 216 - "adminCashOut.js"
Cohesion: 0.18
Nodes (8): adminCashOut, en, id, my, cashOutMessages, en, id, my

### Community 219 - "LandingView.vue"
Cohesion: 0.06
Nodes (33): el, props, reducedMotion(), run(), seen, shown, text, machines (+25 more)

### Community 224 - "devDependencies"
Cohesion: 0.25
Nodes (8): devDependencies, autoprefixer, postcss, tailwindcss, vite, @vitejs/plugin-basic-ssl, @vitejs/plugin-vue, vitest

### Community 229 - "QrSession"
Cohesion: 0.19
Nodes (4): QrController, QrSession, EnforceIdleTimeoutTest, SimpleSoftwareIO\QrCode\Facades\QrCode

### Community 243 - "depositAndWait"
Cohesion: 0.36
Nodes (8): depositItem(), claimSwitchDecision(), continueSwitch, depositAndWait(), openMaterialSwitch(), recordInvalidItem(), simulateInsert(), stopSwitchTimer()

### Community 245 - "heartbeat.js"
Cohesion: 0.32
Nodes (5): HEARTBEAT_INTERVAL_MS, startHeartbeat(), tick(), isMachineFault(), machineLocked()

### Community 246 - "rewardCategory.test.js"
Cohesion: 0.43
Nodes (5): KNOWN, rewardCategoryKey(), rewardCategoryLabel(), rewardItemCategoryLabel(), categoryLabel()

### Community 249 - "autoStartFlow"
Cohesion: 0.38
Nodes (7): isFlapEmpty(), autoStartFlow(), delay(), ensureFlapEmpty(), recycleAgain(), refreshChamber(), takeBackSwitch()

### Community 250 - "extractQrToken"
Cohesion: 0.43
Nodes (7): extractQrToken(), closeMaintenance(), scanMaintFrame(), startMaintCamera(), stopMaintCamera(), submitMaintenance(), toggleMaintCamera()

### Community 253 - "scripts"
Cohesion: 0.40
Nodes (5): scripts, build, dev, preview, test

### Community 254 - "startLimitEnd"
Cohesion: 0.50
Nodes (5): flushChamber(), confirmEndSession(), materialLimit(), { showOverlay: showIdleOverlay, msLeft: idleMsLeft, poke: pokeIdle, sessionEnded, endingSession }, startLimitEnd()

### Community 255 - "downloadExcel"
Cohesion: 0.90
Nodes (3): cleanParams(), downloadExcel(), excelFilename()

## Knowledge Gaps
- **974 isolated node(s):** `name`, `type`, `description`, `keywords`, `license` (+969 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 1507 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **78 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `User` connect `User` to `PlatformTickTest`, `RvmMachine`, `Illuminate\Http\JsonResponse`, `CashOutDeletionTest`, `RewardItem`, `SessionControllerLocaleTest`, `static`, `FormalReportService`, `AdminPlatformTest`, `AdminCachingTest`, `.config`, `AdminPaginationTest`, `LastLoginTest.php`, `DetectionLog`, `InvalidArgumentException`, `AdminPlatformSettingsTest`, `SessionController`, `MachineTypeIsolationTest`, `AdminController.php`, `AdminAuditLogTest`, `Location`, `Carbon\Carbon`, `AccountSummaryTest`, `CashOutSettingsTest`, `AdminRewardConfigTest`, `PointsHistory`, `Closure`, `MachineDeleteGuardTest`, `OneMachineRuleTest`, `PlatformCreditTest`, `WeighAwardsConfiguredPointsTest`, `CashOutSettings`, `AdminLog`, `MaintenanceRecordsTest`, `SessionStatusAndGraceTest`, `CarbonService`, `AdminCarbonStatsTest`, `DemoSessionMachineTest`, `DetectionLogTest`, `ExpireStaleSessionsTest`, `AdminMapsLinkTest`, `CashOutNotificationRaceTest`, `AdminCashRedeemSettingsTest`, `CashOutCreateTest`, `QrSession`, `AdminCompactorSettingsTest`, `AdminTransactionFiltersTest`, `CashOutAdminTest`, `MachineHeartbeatTest`, `Illuminate\Database\Eloquent\Model`, `.mail`, `AccountSuspensionTest`, `DemoFlagTest`, `PlatformSimulation`, `AdminExportExcelTest`, `IndonesianLocaleTest`, `UserPlatformImpactTest`?**
  _High betweenness centrality (0.066) - this node is a cross-community bridge._
- **Why does `TestCase` connect `RvmMachine` to `PlatformTickTest`, `ExampleTest`, `SessionControllerLocaleTest`, `CashOutDeletionTest`, `RewardItem`, `FormalReportService`, `AdminPlatformTest`, `AdminCachingTest`, `api.php`, `AdminPaginationTest`, `LastLoginTest.php`, `DetectionLog`, `AiService`, `AdminPlatformSettingsTest`, `MachineTypeIsolationTest`, `AdminController.php`, `AdminAuditLogTest`, `Location`, `AccountSummaryTest`, `CashOutSettingsTest`, `AdminRewardConfigTest`, `PointsHistory`, `GoogleRedirectFrontendOriginTest`, `MachineDeleteGuardTest`, `OneMachineRuleTest`, `Test Application Bootstrap`, `PlatformCreditTest`, `HardwareCompactorProxyTest`, `WeighAwardsConfiguredPointsTest`, `AdminLog`, `MaintenanceRecordsTest`, `SessionStatusAndGraceTest`, `CarbonService`, `AdminCarbonStatsTest`, `DemoSessionMachineTest`, `User`, `DetectionLogTest`, `AccountSuspensionTest`, `ExpireStaleSessionsTest`, `PlatformTelemetryTest`, `CashOutNotificationRaceTest`, `AdminCashRedeemSettingsTest`, `CashOutCreateTest`, `QrSession`, `AdminCompactorSettingsTest`, `PayoutDestination`, `AdminTransactionFiltersTest`, `CashOutAdminTest`, `MachineHeartbeatTest`, `.mail`, `AdminMapsLinkTest`, `DemoFlagTest`, `AppSetting`, `AdminExportExcelTest`, `IndonesianLocaleTest`, `UserPlatformImpactTest`?**
  _High betweenness centrality (0.043) - this node is a cross-community bridge._
- **Why does `vue` connect `vue` to `AdminView.vue`, `LanguageSwitch.vue`, `CashOutTab.vue`, `DashboardView.vue`, `RvmSessionView.vue`, `UserSettingsView.vue`, `UserAvatar.vue`, `ScanView.vue`, `CashOutStatus.vue`, `RegisterView.vue`, `CashOutSettingsCard.vue`, `CashOutDetailSheet.vue`, `CashOutForm.vue`, `MachineDetailPanel.vue`, `LoginView.vue`, `ManageDestinations.vue`, `ActivityView.vue`, `router/index.js`, `RewardsView.vue`, `SessionSummaryView.vue`, `MapsLinkField.vue`, `KioskQrView.vue`, `intlLocale`, `DemoKioskSessionView.vue`, `useLanguage.js`, `machines/StationCard.vue`, `LanguagePill.vue`, `ActiveSessionSheet.vue`, `@phosphor-icons/vue`, `auth.js`, `MachineSettingsPanel.vue`, `CarbonSourcesNote.vue`, `ImageCropper.vue`, `PlatformMachineDashboard.vue`, `VoucherModal.vue`, `LandingView.vue`, `SessionFloat.vue`, `MaintenanceHistoryModal.vue`, `FrontEnd/package.json`, `DestinationPicker.vue`, `AppSelect.vue`, `AdminPagination.vue`, `App.vue`?**
  _High betweenness centrality (0.037) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `RvmMachine` (e.g. with `.booted()` and `.booted()`) actually correct?**
  _`RvmMachine` has 2 INFERRED edges - model-reasoned connections that need verification._
- **What connects `name`, `type`, `description` to the rest of the system?**
  _974 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `AdminView.vue` be split into smaller, more focused modules?**
  _Cohesion score 0.010196542042263928 - nodes in this community are weakly interconnected._
- **Should `BinCollectionRequested` be split into smaller, more focused modules?**
  _Cohesion score 0.12258064516129032 - nodes in this community are weakly interconnected._