# Graph Report - RVM  (2026-11-29)

## Corpus Check
- 555 files · ~363,147 words
- Verdict: corpus is large enough that graph structure adds value.

## Summary
- 4209 nodes · 9594 edges · 245 communities (130 shown, 56 thin omitted)
- Extraction: 96% EXTRACTED · 4% INFERRED · 0% AMBIGUOUS · INFERRED: 343 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `42061e1a`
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
- MachineDetailPanel.vue
- LoginView.vue
- ActivityView.vue
- Illuminate\Http\Request
- router/index.js
- RewardsView.vue
- CashOutCreateTest.php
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
- DemoDataGeneratorTest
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
- RvmMachine
- .mail
- machineStations.js
- Illuminate\Database\Eloquent\Builder
- tapGesture.test.js
- vue
- vitest
- AdminLog
- DemoFlagTest
- SettingsStoreTest
- GpioDriverTest
- AdminTransactionFiltersTest
- brandLocales.test.js
- App.vue
- User
- test_yolo.py
- saveDetectionReview
- activityTimeline.test.js
- dataScope.test.js
- CashOutTab.vue
- DashboardView.vue
- Controller
- compactorFlow.js
- UserAvatar.vue
- CashOutDeletionTest
- Handler
- rvm-kiosk-launch.sh
- extractQrToken
- PlatformTelemetry
- AdminPlatformTest
- Illuminate\Database\Schema\Blueprint
- AdminTableExportTest
- depositAndWait
- vercel.json
- LastLoginTest.php
- CashOutAdminController
- AiService
- _UsbCameraWrapper
- CashOutStatus.vue
- AdminPlatformSettingsTest
- intlLocale
- PlatformOverview.vue
- CashOutMigrationTest
- autoStartFlow
- UserController
- ai_service_4bin/README.md
- start.sh
- devDependencies
- CashOutController
- AppSetting
- RVM Web Application: Test Plan Results (T01–T09) and Issue Register
- awardPoints
- machines/StationCard.vue
- CashOutNotifier
- ActiveSessionTest
- HardwareCompactorProxyTest
- CompactorBatch
- countMachinesInScope
- AdminController.php
- CarbonSourcesNote.vue
- PlatformTelemetryTest
- PlatformCreditTest
- Cash-out rollout runbook (manual payout)
- DemoSessionMachineTest
- rewardCategory.test.js
- CashOutSettings
- machineCodes.js
- Claude ↔ Codex shared folder
- RecyclingSession
- 2026_11_15_000001_add_display_no_to_users_table.php
- SessionStatusAndGraceTest
- startLimitEnd
- PlatformMachineDashboard.vue
- VoucherModal.vue
- AdminCarbonStatsTest.php
- ManageDestinations.vue
- heartbeat.js
- platformNavGroups
- intl
- RewardRedemption
- DetectionLogTest.php
- EnforceIdleTimeoutTest
- ExpireStaleSessionsTest
- adminCashOut.js
- cashOut.js
- LandingView.vue
- EmulatesTidbSnapshot
- AdminCashRedeemSettingsTest
- formatUserId
- QrSession
- AGENTS.md
- localeChecks.test.js
- api.js
- rewardConfig.test.js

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

## Communities (245 total, 56 thin omitted)

### Community 0 - "AdminView.vue"
Cohesion: 0.01
Nodes (179): activeDetectionDateFilter, activeMachines, activeTab, adminMachines, adminRedemptions, applyingRewardCrop, auditAction, auditActions (+171 more)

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
Cohesion: 0.13
Nodes (14): capture(), classify(), _generate_mjpeg(), health(), _PiCameraWrapper, route, Wraps Picamera2 so capture_array() always returns true RGB. Picamera2's…, Frees the USB webcam handle (no-op for the Pi's dedicated CSI camera) so a… (+6 more)

### Community 6 - "UserSettingsView.vue"
Cohesion: 0.04
Nodes (42): auth, cancelEditPassword(), carbonText, changePassword(), confirmDelete, conversionRate, deleteAccount(), deleteConfirmText (+34 more)

### Community 7 - "TestCase"
Cohesion: 0.05
Nodes (25): AdminRedemptionsListTest, AdminRewardConfigTest, AuthControllerLocaleTest, ExampleTest, GoogleRedirectFrontendOriginTest, IndonesianLocaleTest, MachineOrderTest, PointsHistoryOrderTest (+17 more)

### Community 8 - "Illuminate\Http\JsonResponse"
Cohesion: 0.07
Nodes (3): AdminController, AdminTableExport, Illuminate\Http\JsonResponse

### Community 9 - "RewardItem"
Cohesion: 0.07
Nodes (8): RewardItem, RewardItemImage, AdminRewardItemsCrudTest, RewardCatalogTest, RewardItemAvailabilityTest, RewardRedeemTest, RewardVoucherTest, UploadedFile

### Community 11 - "GpioDriver"
Cohesion: 0.11
Nodes (15): GpioDriver, HardwareError, Real GPIO driver for the 2-bin DSME machine (HW_DRIVER=gpio). Ported from…, Stop every motor and close the flap. Called after any failure., Open the flap and hold it so the item drops into the compactor., Press the batch, then bring the compactor back., Tilt to the material's bin, hold, then return to the limit switch., Release the pins (tests and shutdown). (+7 more)

### Community 12 - "ScanView.vue"
Cohesion: 0.07
Nodes (30): scanOutcome(), activeMachines, activeStore, auth, cameraActive, cameraError, cameraSupported, canvasRef (+22 more)

### Community 13 - "FormalReportService"
Cohesion: 0.07
Nodes (11): FormalReportService, ReadsExcelDownloads, AdminDataScopeTest, LastLoginTest, UserDisplayNumberTest, FormalReportServiceTest, Illuminate\Testing\TestResponse, PhpOffice\PhpSpreadsheet\IOFactory (+3 more)

### Community 14 - "♻️ Reverse Vending Machine (RVM) — Full Stack Web System"
Cohesion: 0.05
Nodes (38): 0. Prasyarat ✅ (sudah diverifikasi), 10. Opsional — HTTPS dengan sertifikat terpercaya (Let's Encrypt), 1. Install paket sistem, 2. Permission GPIO & kamera, 3. Clone project & setup database, 4. Backend (Laravel), 5. AI service (kamera + YOLO + servo), 6. Frontend (build production) (+30 more)

### Community 15 - "RegisterView.vue"
Cohesion: 0.10
Nodes (23): RegisterView(), auth, clearDraft(), error, form, handleRegister(), handleResendOtp(), handleVerifyOtp() (+15 more)

### Community 17 - ".config"
Cohesion: 0.12
Nodes (6): AuthController, TrustProxies, FonnteService, SecurityLog, Illuminate\Http\Middleware\TrustProxies, Illuminate\Http\RedirectResponse

### Community 18 - "CashOutDetailSheet.vue"
Cohesion: 0.06
Nodes (39): act(), auth, busy, canPay, claimToken, closeBtn, copied, copyAccount (+31 more)

### Community 20 - "fetchTabData"
Cohesion: 0.05
Nodes (39): BIN_LEVEL_KEYS, normalizeMachine(), isFresh(), resolveLoadingFlag(), TAB_LOADING_FLAG, validateMachineName(), addMachine(), changeAuditPerPage() (+31 more)

### Community 21 - "CashOutForm.vue"
Cohesion: 0.07
Nodes (29): accounts, auth, balance, balanceSen, bankName(), blockReason, busy, chipIndex (+21 more)

### Community 22 - "DetectionLog"
Cohesion: 0.10
Nodes (5): OrganizeDetectionCaptures, DetectionLog, DetectionCaptureStorage, AdminDetectionLogsTest, OrganizeDetectionCapturesTest

### Community 23 - "GoogleMapsLinkService"
Cohesion: 0.19
Nodes (4): GoogleMapsLinkService, ExampleTest, GoogleMapsLinkParseTest, PHPUnit\Framework\TestCase

### Community 24 - "MachineDetailPanel.vue"
Cohesion: 0.08
Nodes (30): binLevel(), cancelDelete, closeDelete(), confirmDelete, connection, deleteDialog, emit, handleKeys() (+22 more)

### Community 25 - "LoginView.vue"
Cohesion: 0.10
Nodes (20): LoginView(), auth, error, form, handleEmailLogin(), handleResendLoginOtp(), handleSendOtp(), handleVerifyLoginOtp() (+12 more)

### Community 26 - "ActivityView.vue"
Cohesion: 0.08
Nodes (21): ActivityView(), clock(), dayLabel(), filters, hasLoadError, loading, materialList(), MATERIALS (+13 more)

### Community 27 - "Illuminate\Http\Request"
Cohesion: 0.12
Nodes (6): TransactionController, Authenticate, PlatformRequest, Illuminate\Auth\Middleware\Authenticate, Illuminate\Contracts\Http\Kernel, Illuminate\Http\Request

### Community 28 - "router/index.js"
Cohesion: 0.05
Nodes (45): AdminView(), DemoKioskSessionView(), GoodbyeView(), GoogleCallbackView(), KioskLandingView(), NotFoundView(), PrivacyView(), router (+37 more)

### Community 29 - "RewardsView.vue"
Cohesion: 0.12
Nodes (19): RewardsView(), activeCategory, activeVoucher, auth, categories, detailItem, fetchItems(), fetchVouchers() (+11 more)

### Community 30 - "CashOutCreateTest.php"
Cohesion: 0.11
Nodes (12): UserFactory, CashOutNotificationRaceTest, Illuminate\Database\Eloquent\Factories\Factory, Illuminate\Database\QueryException, Illuminate\Foundation\Testing\DatabaseMigrations, Illuminate\Support\Facades\Hash, Illuminate\Support\Facades\Http, Illuminate\Support\Facades\Log (+4 more)

### Community 31 - "t"
Cohesion: 0.09
Nodes (33): cleanParams(), downloadExcel(), excelFilename(), REWARD_TRANSLATION_FIELDS, rewardTranslationFields(), addRewardItem(), askConfirm(), barChartOptions (+25 more)

### Community 32 - "SessionSummaryView.vue"
Cohesion: 0.08
Nodes (28): shouldAutoReturn(), startCountdown(), isDemoKioskPath(), kioskBase(), pathOf(), transactionPoints(), confirmEndSession(), { showOverlay: showIdleOverlay, msLeft: idleMsLeft, poke: pokeIdle, sessionEnded, endingSession } (+20 more)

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
Cohesion: 0.06
Nodes (50): act(), emit, onClick(), onKey(), onPointer(), open, props, root (+42 more)

### Community 40 - "Illuminate\Database\Eloquent\Model"
Cohesion: 0.07
Nodes (9): CashOutPaidMail, self, CashOutRejectedMail, self, CashOutAction, CashOutNotification, DueDateTest, Illuminate\Database\Eloquent\Model (+1 more)

### Community 42 - "DemoKioskSessionView.vue"
Cohesion: 0.07
Nodes (40): DEMO_ITEMS, itemCounts(), itemSaveOutcome(), RESUME_TO_CHOOSE, resumeStep(), sessionMatchesMachine(), simulatedConfidence(), aiConfidence (+32 more)

### Community 43 - "useLanguage.js"
Cohesion: 0.16
Nodes (16): applyLanguage(), browserStorage(), CODES, htmlLang(), INTL, isLanguage(), LANGUAGES, resolveStoredLanguage() (+8 more)

### Community 44 - "DemoDataGeneratorTest"
Cohesion: 0.11
Nodes (3): MaintenanceRecord, DemoDataGeneratorTest, Carbon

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
Cohesion: 0.08
Nodes (15): AdminMiddleware, EnforceIdleTimeout, EnsureAccountActive, EnsurePlatformMode, MachineAuthMiddleware, RedirectIfAuthenticated, SetLocaleFromHeader, RouteServiceProvider (+7 more)

### Community 50 - "Console Kernel Scheduling"
Cohesion: 0.47
Nodes (3): Kernel, Illuminate\Console\Scheduling\Schedule, Illuminate\Foundation\Console\Kernel

### Community 51 - "@phosphor-icons/vue"
Cohesion: 0.12
Nodes (18): apply(), dailyMaxRm, error, form, save(), saving, settings, showToast (+10 more)

### Community 52 - "auth.js"
Cohesion: 0.14
Nodes (22): ACTIVITY_EVENTS, useIdleLogout(), arm(), attachListeners(), clearTimer(), detachListeners(), disarm(), expire() (+14 more)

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
Cohesion: 0.16
Nodes (5): PublicStatsController, CarbonService, CarbonSourcesTest, CarbonServiceTest, Illuminate\Container\Container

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
Cohesion: 0.09
Nodes (20): axios, vite, name, private, scripts, build, dev, preview (+12 more)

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
Nodes (25): [Claude] 2026-11-29 12:45, [Claude] 2026-11-29 12:50, [Claude] 2026-11-29 13:05, [Claude] 2026-11-29 13:25, [Claude] 2026-11-29 13:35, [Claude] 2026-11-29 13:50, [Claude] 2026-11-29 14:05, [Claude] 2026-11-29 14:40 (+17 more)

### Community 106 - "PayoutDestination"
Cohesion: 0.06
Nodes (15): DemoData, ExportLegacySettings, ImportLegacySettings, MachineKey, PlatformTick, Handler, PayoutDestination, self (+7 more)

### Community 108 - "PlaceholderDriver"
Cohesion: 0.15
Nodes (6): chamber_capacity(), PlaceholderDriver, Compactor hardware for the 2-bin DSME RVM. A gate (flap) servo holds the item…, A deposit's capacity: a whole number 1..MAX_CHAMBER_CAPACITY, else the default., Stands in for the real GPIO driver: same timing, no hardware., PlaceholderDriverTest

### Community 109 - "payout.js"
Cohesion: 0.21
Nodes (15): accountDisplay, chips, sheetDestination, amountChips(), formatMobile(), maskAccount(), newOperationId(), pointsForSen() (+7 more)

### Community 110 - "AdminPagination.vue"
Cohesion: 0.23
Nodes (11): bounds, changePage(), changePerPage(), emit, pageItems, props, { t, locale }, overflowPage() (+3 more)

### Community 112 - "RvmMachine"
Cohesion: 0.09
Nodes (9): Location, RvmMachine, MachineDeleteGuardTest, MachineTypeIsolationTest, PlatformPublicTest, PlatformTickTest, PublicStatsTest, Illuminate\Database\Eloquent\Relations\HasMany (+1 more)

### Community 113 - ".mail"
Cohesion: 0.06
Nodes (7): AdminBinCollectionEmailTest, AdminCarbonFactorsTest, AuthVerificationGateTest, CashOutNotificationTest, Closure, CashRedeemTest, RuntimeException

### Community 114 - "machineStations.js"
Cohesion: 0.11
Nodes (27): icons, { t }, { t }, balanceColumns(), chipCounts(), filterStations(), matchesChip(), MATERIALS (+19 more)

### Community 116 - "tapGesture.test.js"
Cohesion: 0.26
Nodes (9): installGhostClickGuard(), mounted(), GHOST_CLICK_MS, GHOST_CLICK_RADIUS_PX, isGhostClick(), isTap(), TAP_MAX_MOVE_PX, TAP_MAX_MS (+1 more)

### Community 117 - "vue"
Cohesion: 0.14
Nodes (17): progress, props, seconds, IDLE_COUNTDOWN_MS, IDLE_MS, mount(), useIdleTimer(), SESSION_ENDED_MS (+9 more)

### Community 118 - "vitest"
Cohesion: 0.12
Nodes (13): __dirname, leaves(), __dirname, leaves(), flattenKeys(), __dirname, leaves(), messages (+5 more)

### Community 119 - "AdminLog"
Cohesion: 0.11
Nodes (4): AdminLog, AccountSuspensionTest, AdminAuditLogTest, AdminUpdateUserTest

### Community 122 - "GpioDriverTest"
Cohesion: 0.14
Nodes (7): duty(), GpioDriverTest, run(), PWM duty of a servo pulse of `ms` milliseconds at 50 Hz., Switch releases when the tilt drives out; presses again shortly after the…, [(on_time, off_time), ...] of a relay pin., skipIf

### Community 124 - "brandLocales.test.js"
Cohesion: 0.14
Nodes (7): adminUi, SOURCES, used, LANGS, machineCards, machineSettings, content

### Community 125 - "App.vue"
Cohesion: 0.15
Nodes (14): auth, route, showAppNav, showKioskDemo, showToast(), theme, toastState, toggleTheme() (+6 more)

### Community 126 - "User"
Cohesion: 0.05
Nodes (13): self, User, AdminEmailFormalReportTest, AdminMapsLinkTest, SecurityLogTest, TransactionControllerLocaleTest, CollidingUser, UserPlatformImpactTest (+5 more)

### Community 127 - "test_yolo.py"
Cohesion: 0.46
Nodes (7): drop_back_left(), drop_back_right(), drop_front_left(), drop_front_right(), move_slowly(), reset_servo_initial(), trigger_servo_thread()

### Community 128 - "saveDetectionReview"
Cohesion: 0.10
Nodes (27): filterHidden(), pruneSettled(), removeLog(), restoreLog(), a, b, c, closeDetectionViewer() (+19 more)

### Community 129 - "activityTimeline.test.js"
Cohesion: 0.16
Nodes (14): activeFilterCount(), buildActivityTimeline(), filterTimeline(), groupByDay(), RANGE_DAYS, RECYCLING_KINDS, SIMULATED_SOURCES, history (+6 more)

### Community 130 - "dataScope.test.js"
Cohesion: 0.17
Nodes (9): DATA_SCOPE_KEY, DATA_SCOPES, isStaleScope(), readDataScope(), writeDataScope(), DAYS, weekdayLabel(), fetchChartData() (+1 more)

### Community 131 - "CashOutTab.vue"
Cohesion: 0.09
Nodes (26): closeDetail(), detailId, emit, error, fetchRows(), icons, lastPage, loading (+18 more)

### Community 132 - "DashboardView.vue"
Cohesion: 0.07
Nodes (23): chips, searchInput, { t }, DashboardView(), demoDataLabel, googleLoginEnabled, platformMode, splitColumns() (+15 more)

### Community 134 - "Controller"
Cohesion: 0.12
Nodes (7): CarbonSourcesController, Controller, MachineController, SessionController, Illuminate\Foundation\Auth\Access\AuthorizesRequests, Illuminate\Foundation\Validation\ValidatesRequests, Illuminate\Routing\Controller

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

### Community 140 - "extractQrToken"
Cohesion: 0.43
Nodes (7): extractQrToken(), closeMaintenance(), scanMaintFrame(), startMaintCamera(), stopMaintCamera(), submitMaintenance(), toggleMaintCamera()

### Community 145 - "depositAndWait"
Cohesion: 0.36
Nodes (8): depositItem(), claimSwitchDecision(), continueSwitch, depositAndWait(), openMaterialSwitch(), recordInvalidItem(), simulateInsert(), stopSwitchTimer()

### Community 146 - "vercel.json"
Cohesion: 0.50
Nodes (3): framework, rewrites, $schema

### Community 148 - "LastLoginTest.php"
Cohesion: 0.35
Nodes (4): GoogleCallbackAccountLinkTest, Laravel\Socialite\Facades\Socialite, Laravel\Socialite\Two\User, Mockery

### Community 153 - "_UsbCameraWrapper"
Cohesion: 0.23
Nodes (5): Wraps an OpenCV VideoCapture (USB webcam) behind the same capture_array() ->…, _UsbCameraWrapper, Wraps an OpenCV VideoCapture (USB webcam) behind the same capture_array() ->…, _UsbCameraWrapper, RuntimeError

### Community 154 - "CashOutStatus.vue"
Cohesion: 0.10
Nodes (22): meta, StatusTag(), editBtn, props, date(), detail(), icons, { t, te, locale } (+14 more)

### Community 156 - "intlLocale"
Cohesion: 0.21
Nodes (10): numberFormatter, fmt(), barData, date(), number(), { t, locale }, number(), { t, locale } (+2 more)

### Community 157 - "PlatformOverview.vue"
Cohesion: 0.20
Nodes (11): chart, colors, error, format(), kpis, options, overview, props (+3 more)

### Community 159 - "autoStartFlow"
Cohesion: 0.38
Nodes (7): isFlapEmpty(), autoStartFlow(), delay(), ensureFlapEmpty(), recycleAgain(), refreshChamber(), takeBackSwitch()

### Community 160 - "UserController"
Cohesion: 0.12
Nodes (3): UserController, PlatformFlagTest, Illuminate\Support\Facades\Route

### Community 163 - "devDependencies"
Cohesion: 0.25
Nodes (8): devDependencies, autoprefixer, postcss, tailwindcss, vite, @vitejs/plugin-basic-ssl, @vitejs/plugin-vue, vitest

### Community 168 - "AppSetting"
Cohesion: 0.09
Nodes (8): AppSetting, CarbonFactorService, CompactorSettingsService, PlatformSettingsService, RewardConfigService, SettingsStore, Illuminate\Database\Events\QueryExecuted, Illuminate\Support\Facades\DB

### Community 169 - "RVM Web Application: Test Plan Results (T01–T09) and Issue Register"
Cohesion: 0.40
Nodes (4): Issue Register (§8), Not covered by this run, Results, RVM Web Application: Test Plan Results (T01–T09) and Issue Register

### Community 170 - "awardPoints"
Cohesion: 0.43
Nodes (6): isNetworkError(), newIdempotencyKey(), retryOnce(), saveUserItem(), awardPoints(), randomPointsFallback()

### Community 172 - "machines/StationCard.vue"
Cohesion: 0.22
Nodes (8): emit, menuButton, menuOpen, menuRoot, move(), openMenu(), { t }, toggleMenu()

### Community 177 - "CompactorBatch"
Cohesion: 0.11
Nodes (7): CompactorBatch, ComposterDeposit, PlatformCreditService, Carbon, PlatformSimulation, UserImpactService, Illuminate\Database\Eloquent\Relations\BelongsTo

### Community 178 - "countMachinesInScope"
Cohesion: 0.43
Nodes (5): countMachinesInScope(), machinesInScope(), machines, scopedMachines, statsCards

### Community 180 - "AdminController.php"
Cohesion: 0.31
Nodes (6): PhpOffice\PhpSpreadsheet\Cell\Coordinate, PhpOffice\PhpSpreadsheet\Spreadsheet, PhpOffice\PhpSpreadsheet\Style\Alignment, PhpOffice\PhpSpreadsheet\Style\Border, PhpOffice\PhpSpreadsheet\Style\Fill, PhpOffice\PhpSpreadsheet\Writer\Xlsx

### Community 182 - "CarbonSourcesNote.vue"
Cohesion: 0.22
Nodes (6): displayedSource(), error, loading, sources, { t }, formatSourceLine()

### Community 185 - "Cash-out rollout runbook (manual payout)"
Cohesion: 0.20
Nodes (9): 1. What changes for users and admins, 2. Before deploying, 3. Deploy (with a write gate, X38), 4. After deploying, 5. What to watch in the first days, 6. Rolling back, 7. Dry run (Task 10), 29 Nov 2026, 8. Dry run after merging codex/admin-machines-redesign, 29 Nov 2026 (+1 more)

### Community 187 - "rewardCategory.test.js"
Cohesion: 0.43
Nodes (5): KNOWN, rewardCategoryKey(), rewardCategoryLabel(), rewardItemCategoryLabel(), categoryLabel()

### Community 188 - "CashOutSettings"
Cohesion: 0.16
Nodes (3): CashOutSettings, CashRedeemSettingsService, Illuminate\Support\Facades\Validator

### Community 189 - "machineCodes.js"
Cohesion: 0.50
Nodes (3): plannedCodes(), SUFFIX, plannedMachineCodes

### Community 190 - "Claude ↔ Codex shared folder"
Cohesion: 0.40
Nodes (4): Claude ↔ Codex shared folder, How to talk in `discussion.md`, Language, Layout

### Community 191 - "RecyclingSession"
Cohesion: 0.07
Nodes (11): ExpireStaleSessions, PointsHistory, RecyclingSession, Transaction, AccountSummaryTest, AdminExportExcelTest, PointsHistoryLocaleTest, SessionEndBalanceTest (+3 more)

### Community 195 - "SessionStatusAndGraceTest"
Cohesion: 0.17
Nodes (3): AdminKioskMaintenanceTest, OneMachineRuleTest, SessionStatusAndGraceTest

### Community 198 - "startLimitEnd"
Cohesion: 0.50
Nodes (5): flushChamber(), confirmEndSession(), materialLimit(), { showOverlay: showIdleOverlay, msLeft: idleMsLeft, poke: pokeIdle, sessionEnded, endingSession }, startLimitEnd()

### Community 201 - "PlatformMachineDashboard.vue"
Cohesion: 0.08
Nodes (28): fields, fields, across, avgOf(), barOptions, co2Week, color, donutData (+20 more)

### Community 202 - "VoucherModal.vue"
Cohesion: 0.13
Nodes (18): formatDate(), isUsed, props, qrDataUrl, rewardName, saveError, saveImage(), saving (+10 more)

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
Cohesion: 0.11
Nodes (6): RewardRedemption, CashOutException, CashOutService, DueDate, AvatarIcon, Illuminate\Pagination\LengthAwarePaginator

### Community 216 - "adminCashOut.js"
Cohesion: 0.40
Nodes (4): adminCashOut, en, id, my

### Community 217 - "cashOut.js"
Cohesion: 0.40
Nodes (4): cashOutMessages, en, id, my

### Community 219 - "LandingView.vue"
Cohesion: 0.06
Nodes (31): el, props, reducedMotion(), run(), seen, shown, text, getLenis() (+23 more)

### Community 229 - "QrSession"
Cohesion: 0.18
Nodes (6): QrController, KioskAuthMiddleware, QrSession, Illuminate\Support\Facades\Auth, Laravel\Sanctum\TransientToken, SimpleSoftwareIO\QrCode\Facades\QrCode

### Community 243 - "api.js"
Cohesion: 0.12
Nodes (17): activity, error, page, pending, props, { t }, mounted(), prefersReducedMotion() (+9 more)

## Knowledge Gaps
- **969 isolated node(s):** `name`, `type`, `description`, `keywords`, `license` (+964 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 1502 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **56 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `User` connect `User` to `BinCollectionRequested`, `Controller`, `TestCase`, `Illuminate\Http\JsonResponse`, `RewardItem`, `CashOutDeletionTest`, `FormalReportService`, `AdminPlatformTest`, `AdminCachingTest`, `.config`, `AdminTableExportTest`, `AdminPaginationTest`, `LastLoginTest.php`, `DetectionLog`, `AdminPlatformSettingsTest`, `CashOutCreateTest.php`, `CashOutMigrationTest`, `Carbon\Carbon`, `Illuminate\Database\Eloquent\Model`, `CashOutSettingsTest`, `DemoDataGeneratorTest`, `CashOutNotifier`, `ActiveSessionTest`, `CompactorBatch`, `Closure`, `AdminController.php`, `PlatformCreditTest`, `DemoSessionMachineTest`, `CashOutSettings`, `RecyclingSession`, `MaintenanceRecordsTest`, `SessionStatusAndGraceTest`, `AdminCarbonStatsTest.php`, `RewardRedemption`, `DetectionLogTest.php`, `EnforceIdleTimeoutTest`, `ExpireStaleSessionsTest`, `CashOutCreateTest`, `AdminCashRedeemSettingsTest`, `AdminCompactorSettingsTest`, `CashOutAdminTest`, `MachineHeartbeatTest`, `RvmMachine`, `.mail`, `AdminLog`, `DemoFlagTest`, `AdminTransactionFiltersTest`?**
  _High betweenness centrality (0.062) - this node is a cross-community bridge._
- **Why does `TestCase` connect `TestCase` to `RewardItem`, `CashOutDeletionTest`, `FormalReportService`, `AdminPlatformTest`, `AdminCachingTest`, `AdminTableExportTest`, `AdminPaginationTest`, `LastLoginTest.php`, `DetectionLog`, `AiService`, `AdminPlatformSettingsTest`, `CashOutCreateTest.php`, `CashOutMigrationTest`, `UserController`, `Illuminate\Database\Eloquent\Model`, `CashOutSettingsTest`, `AppSetting`, `DemoDataGeneratorTest`, `ActiveSessionTest`, `HardwareCompactorProxyTest`, `Test Application Bootstrap`, `PlatformCreditTest`, `PlatformTelemetryTest`, `DemoSessionMachineTest`, `RecyclingSession`, `MaintenanceRecordsTest`, `SessionStatusAndGraceTest`, `CarbonService`, `AdminCarbonStatsTest.php`, `DetectionLogTest.php`, `EnforceIdleTimeoutTest`, `ExpireStaleSessionsTest`, `AdminCashRedeemSettingsTest`, `CashOutCreateTest`, `AdminCompactorSettingsTest`, `PayoutDestination`, `CashOutAdminTest`, `MachineHeartbeatTest`, `RvmMachine`, `.mail`, `AdminLog`, `DemoFlagTest`, `SettingsStoreTest`, `AdminTransactionFiltersTest`, `User`?**
  _High betweenness centrality (0.042) - this node is a cross-community bridge._
- **Why does `vue` connect `vue` to `AdminView.vue`, `CashOutTab.vue`, `DashboardView.vue`, `RvmSessionView.vue`, `UserSettingsView.vue`, `UserAvatar.vue`, `ScanView.vue`, `RegisterView.vue`, `CashOutDetailSheet.vue`, `CashOutForm.vue`, `MachineDetailPanel.vue`, `LoginView.vue`, `CashOutStatus.vue`, `ActivityView.vue`, `router/index.js`, `PlatformOverview.vue`, `RewardsView.vue`, `SessionSummaryView.vue`, `MapsLinkField.vue`, `KioskQrView.vue`, `DemoKioskSessionView.vue`, `useLanguage.js`, `machines/StationCard.vue`, `ActiveSessionSheet.vue`, `@phosphor-icons/vue`, `auth.js`, `MachineSettingsPanel.vue`, `CarbonSourcesNote.vue`, `ImageCropper.vue`, `PlatformMachineDashboard.vue`, `VoucherModal.vue`, `ManageDestinations.vue`, `LandingView.vue`, `SessionFloat.vue`, `MaintenanceHistoryModal.vue`, `FrontEnd/package.json`, `DestinationPicker.vue`, `AppSelect.vue`, `AdminPagination.vue`, `api.js`, `App.vue`?**
  _High betweenness centrality (0.036) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `RvmMachine` (e.g. with `.booted()` and `.booted()`) actually correct?**
  _`RvmMachine` has 2 INFERRED edges - model-reasoned connections that need verification._
- **What connects `name`, `type`, `description` to the rest of the system?**
  _969 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `AdminView.vue` be split into smaller, more focused modules?**
  _Cohesion score 0.010199004975124378 - nodes in this community are weakly interconnected._
- **Should `BinCollectionRequested` be split into smaller, more focused modules?**
  _Cohesion score 0.11693548387096774 - nodes in this community are weakly interconnected._