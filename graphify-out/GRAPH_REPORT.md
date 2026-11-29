# Graph Report - RVM  (2026-11-29)

## Corpus Check
- 573 files · ~379,288 words
- Verdict: corpus is large enough that graph structure adds value.

## Summary
- 4328 nodes · 9841 edges · 245 communities (127 shown, 59 thin omitted)
- Extraction: 96% EXTRACTED · 4% INFERRED · 0% AMBIGUOUS · INFERRED: 353 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `0c3a462f`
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
- Illuminate\Database\Eloquent\Model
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
- AdminCarbonFactorsTest
- MachineDetailPanel.vue
- LoginView.vue
- ActivityView.vue
- Illuminate\Http\JsonResponse
- router/index.js
- Controller
- AdminController.php
- t
- SessionStatusAndGraceTest
- transactionDisplay.js
- Backend Build Config
- Carbon\Carbon
- MapsLinkField.vue
- App & Broadcast Providers
- dependencies
- KioskQrView.vue
- ActiveSessionTest
- CashOutSettingsTest
- DemoKioskSessionView.vue
- vue-i18n
- LanguageSwitch.vue
- detectionDateRange.js
- ai_service_4bin/app.py
- Event Service Provider
- ActiveSessionSheet.vue
- Closure
- Console Kernel Scheduling
- AdminKioskMaintenanceTest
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
- AdminLog
- Signed URL Middleware
- CSRF Verification Middleware
- Database Connection Helper
- MachineTest
- CarbonService
- Machine
- Location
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
- CompactorBatch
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
- DueDate
- @phosphor-icons/vue
- GoogleMapsLinkService
- test_yolo.py
- correctDisabledReason
- OneMachineRuleTest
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
- RewardController
- Review Focus
- vercel.json
- LastLoginTest.php
- PlatformTelemetry
- AiService
- _UsbCameraWrapper
- ManageDestinations.vue
- AdminPlatformSettingsTest
- CarbonSourcesNote.vue
- startPoll
- RvmMachine
- Cash-out UI polish (after the first live test, 29 Nov 2026)
- CashOutAdminController
- ai_service_4bin/README.md
- start.sh
- qrRetry.js
- RecordingDriver
- CompactorSettingsService
- RVM Web Application: Test Plan Results (T01–T09) and Issue Register
- awardPoints
- machines/StationCard.vue
- cashOutAccessibility.test.js
- PointsHistory
- scanOutcome
- PlatformTelemetryTest
- CashOutHomeCard.vue
- devDependencies
- VoucherView.vue
- normalize_material
- PlatformCreditTest
- Cash-out rollout runbook (manual payout)
- HardwareCompactorProxyTest
- CountUp.vue
- CashOutSettings
- machineCodes.js
- Claude ↔ Codex shared folder
- Transaction
- 2026_11_15_000001_add_display_no_to_users_table.php
- depositAndWait
- PlatformSettingsService
- PlatformMachineDashboard.vue
- RewardsView.vue
- heartbeat.js
- DemoSessionMachineTest
- countMachinesInScope
- platformNavGroups
- intl
- RewardRedemption
- downloadExcel
- Authenticate.php
- TrustProxies.php
- startLimitEnd
- accountViews.js
- LandingView.vue
- CashOutNotificationRaceTest
- RecyclingSession
- AGENTS.md
- User
- startCameraMode
- qrToken.js
- rewardTranslations.js
- formatUserId

## God Nodes (most connected - your core abstractions)
1. `User` - 287 edges
2. `RvmMachine` - 211 edges
3. `TestCase` - 177 edges
4. `t` - 121 edges
5. `RewardRedemption` - 118 edges
6. `RecyclingSession` - 112 edges
7. `vitest` - 94 edges
8. `Transaction` - 84 edges
9. `AdminController` - 79 edges
10. `vue` - 78 edges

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

## Communities (245 total, 59 thin omitted)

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
Nodes (40): aiConfidence, aiDetected, annotatedImageDataUrl, auth, cameraCountdown, cameraMode, cameraStreamUrl, canvasRef (+32 more)

### Community 4 - "ai_service/app.py"
Cohesion: 0.22
Nodes (11): capture(), classify(), _generate_mjpeg(), health(), _PiCameraWrapper, route, Wraps Picamera2 so capture_array() always returns true RGB. Picamera2's…, Frees the USB webcam handle (no-op for the Pi's dedicated CSI camera) so a… (+3 more)

### Community 6 - "UserSettingsView.vue"
Cohesion: 0.04
Nodes (38): auth, cancelEditPassword(), carbonText, changePassword(), confirmDelete, conversionRate, deleteAccount(), deleteConfirmText (+30 more)

### Community 7 - "TestCase"
Cohesion: 0.04
Nodes (27): CashRedeemSettingsService, AdminCashRedeemSettingsTest, AdminRedemptionsListTest, AdminRewardConfigTest, AuthControllerLocaleTest, ExampleTest, GoogleRedirectFrontendOriginTest, IndonesianLocaleTest (+19 more)

### Community 8 - "Illuminate\Http\Request"
Cohesion: 0.09
Nodes (4): AdminController, AdminTableExport, Illuminate\Contracts\Http\Kernel, Illuminate\Http\Request

### Community 9 - "RewardItem"
Cohesion: 0.07
Nodes (8): RewardItem, RewardItemImage, AdminRewardItemsCrudTest, RewardCatalogTest, RewardItemAvailabilityTest, RewardRedeemTest, RewardVoucherTest, UploadedFile

### Community 11 - "GpioDriver"
Cohesion: 0.06
Nodes (22): GpioDriver, HardwareError, Real GPIO driver for the 2-bin DSME machine (HW_DRIVER=gpio). Ported from…, Stop every motor and close the flap. Called after any failure., Open the flap and hold it so the item drops into the compactor., Press the batch, then bring the compactor back., Tilt to the material's bin, hold, then return to the limit switch., Release the pins (tests and shutdown). (+14 more)

### Community 12 - "ScanView.vue"
Cohesion: 0.08
Nodes (26): activeMachines, activeStore, auth, cameraActive, cameraError, cameraSupported, canvasRef, elsewhere (+18 more)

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
Cohesion: 0.14
Nodes (4): AuthController, FonnteService, SecurityLog, Illuminate\Http\RedirectResponse

### Community 18 - "CashOutDetailSheet.vue"
Cohesion: 0.06
Nodes (40): act(), auth, busy, canPay, claimToken, closeBtn, copied, copyAccount (+32 more)

### Community 20 - "fetchTabData"
Cohesion: 0.05
Nodes (51): filterHidden(), pruneSettled(), removeLog(), restoreLog(), a, b, c, isFresh() (+43 more)

### Community 21 - "CashOutForm.vue"
Cohesion: 0.06
Nodes (35): accounts, amountText, auth, balance, balanceSen, bankName(), blockReason, busy (+27 more)

### Community 22 - "DetectionLog"
Cohesion: 0.06
Nodes (16): DemoData, ExportLegacySettings, ImportLegacySettings, MachineKey, OrganizeDetectionCaptures, PlatformTick, Handler, DetectionLog (+8 more)

### Community 24 - "MachineDetailPanel.vue"
Cohesion: 0.08
Nodes (29): binLevel(), cancelDelete, closeDelete(), confirmDelete, connection, deleteDialog, emit, handleKeys() (+21 more)

### Community 25 - "LoginView.vue"
Cohesion: 0.10
Nodes (20): LoginView(), auth, error, form, handleEmailLogin(), handleResendLoginOtp(), handleSendOtp(), handleVerifyLoginOtp() (+12 more)

### Community 26 - "ActivityView.vue"
Cohesion: 0.06
Nodes (35): ActivityView(), activeFilterCount(), buildActivityTimeline(), filterTimeline(), groupByDay(), RANGE_DAYS, RECYCLING_KINDS, SIMULATED_SOURCES (+27 more)

### Community 27 - "Illuminate\Http\JsonResponse"
Cohesion: 0.13
Nodes (4): CarbonSourcesController, MachineController, TransactionController, Illuminate\Http\JsonResponse

### Community 28 - "router/index.js"
Cohesion: 0.05
Nodes (46): AdminView(), DashboardView(), DemoKioskSessionView(), GoodbyeView(), GoogleCallbackView(), KioskLandingView(), LandingView(), NotFoundView() (+38 more)

### Community 29 - "Controller"
Cohesion: 0.10
Nodes (8): CashOutController, Controller, SessionController, PlatformFlagTest, Illuminate\Foundation\Auth\Access\AuthorizesRequests, Illuminate\Foundation\Validation\ValidatesRequests, Illuminate\Routing\Controller, Illuminate\Support\Facades\Route

### Community 30 - "AdminController.php"
Cohesion: 0.11
Nodes (7): SecurityLogTest, Illuminate\Foundation\Inspiring, Illuminate\Support\Facades\Artisan, Illuminate\Support\Facades\Http, Illuminate\Support\Facades\Log, PhpOffice\PhpSpreadsheet\Style\Alignment, PhpOffice\PhpSpreadsheet\Style\Border

### Community 31 - "t"
Cohesion: 0.08
Nodes (38): BIN_LEVEL_KEYS, normalizeMachine(), validateMachineName(), addMachine(), addRewardItem(), askConfirm(), barChartOptions, buildRewardItemFormData() (+30 more)

### Community 33 - "transactionDisplay.js"
Cohesion: 0.17
Nodes (15): AI_CONFIDENCE_MIN, BIN_LETTERS, cap(), confidenceLevel(), isKnown(), itemLabel(), percentOf(), RESULT_CODES (+7 more)

### Community 34 - "Backend Build Config"
Cohesion: 0.14
Nodes (12): devDependencies, axios, laravel-vite-plugin, vite, axios, vite, private, scripts (+4 more)

### Community 35 - "Carbon\Carbon"
Cohesion: 0.24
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
Cohesion: 0.12
Nodes (16): KioskQrView(), base, currentToken, elsewhereMsg, expiresInSec, loadingQr, qrSvgSrc, retryingQr (+8 more)

### Community 42 - "DemoKioskSessionView.vue"
Cohesion: 0.04
Nodes (63): shouldAutoReturn(), startCountdown(), onEnded(), SessionSummaryView(), setKioskToken(), isDemoKioskPath(), kioskBase(), pathOf() (+55 more)

### Community 43 - "vue-i18n"
Cohesion: 0.06
Nodes (41): { t }, fmt(), barData, chart, colors, error, format(), kpis (+33 more)

### Community 44 - "LanguageSwitch.vue"
Cohesion: 0.13
Nodes (19): act(), emit, onClick(), onKey(), onPointer(), open, props, root (+11 more)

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
Nodes (18): AdminMiddleware, EnforceIdleTimeout, EnsureAccountActive, EnsurePlatformMode, KioskAuthMiddleware, MachineAuthMiddleware, RedirectIfAuthenticated, SetLocaleFromHeader (+10 more)

### Community 50 - "Console Kernel Scheduling"
Cohesion: 0.47
Nodes (3): Kernel, Illuminate\Console\Scheduling\Schedule, Illuminate\Foundation\Console\Kernel

### Community 52 - "auth.js"
Cohesion: 0.08
Nodes (36): summary, auth, isUserRoute, mode, route, shape, store, summary (+28 more)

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

### Community 66 - "AdminLog"
Cohesion: 0.09
Nodes (4): AdminLog, MaintenanceRecord, AdminAuditLogTest, MaintenanceRecordsTest

### Community 72 - "CarbonService"
Cohesion: 0.15
Nodes (5): PublicStatsController, CarbonService, CarbonSourcesTest, CarbonServiceTest, Illuminate\Container\Container

### Community 92 - "Machine"
Cohesion: 0.17
Nodes (3): Machine, Ask the driver whether the machine is safe to run (flap closed, tilt at its…, Chamber material/count once the running and queued jobs finish, plus the…

### Community 93 - "Location"
Cohesion: 0.32
Nodes (3): Location, PlatformPublicTest, Illuminate\Database\Eloquent\Relations\HasMany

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
Nodes (19): axios, vite, name, private, scripts, build, dev, preview (+11 more)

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
Cohesion: 0.04
Nodes (48): [Adi] 2026-11-29 21:25 (recorded by Claude), [Claude] 2026-11-29 12:45, [Claude] 2026-11-29 12:50, [Claude] 2026-11-29 13:05, [Claude] 2026-11-29 13:25, [Claude] 2026-11-29 13:35, [Claude] 2026-11-29 13:50, [Claude] 2026-11-29 14:05 (+40 more)

### Community 106 - "PayoutDestination"
Cohesion: 0.12
Nodes (3): PayoutDestination, self, PayoutDestinationTest

### Community 108 - "PlaceholderDriver"
Cohesion: 0.15
Nodes (6): chamber_capacity(), PlaceholderDriver, Compactor hardware for the 2-bin DSME RVM. A gate (flap) servo holds the item…, A deposit's capacity: a whole number 1..MAX_CHAMBER_CAPACITY, else the default., Stands in for the real GPIO driver: same timing, no hardware., PlaceholderDriverTest

### Community 109 - "payout.js"
Cohesion: 0.22
Nodes (17): accountDisplay, amount, amountChips(), formatMobile(), maskAccount(), newOperationId(), parseRmInput(), pointsForSen() (+9 more)

### Community 110 - "AdminPagination.vue"
Cohesion: 0.21
Nodes (12): bounds, changePage(), changePerPage(), emit, numberFormatter, pageItems, props, { t, locale } (+4 more)

### Community 112 - "CompactorBatch"
Cohesion: 0.16
Nodes (5): PlatformController, CompactorBatch, ComposterDeposit, UserImpactService, Illuminate\Database\Eloquent\Relations\BelongsTo

### Community 113 - ".mail"
Cohesion: 0.08
Nodes (7): CashOutNotification, AdminBinCollectionEmailTest, AuthVerificationGateTest, CashOutNotificationTest, Closure, CashRedeemTest, RuntimeException

### Community 114 - "machineStations.js"
Cohesion: 0.12
Nodes (25): icons, { t }, balanceColumns(), chipCounts(), filterStations(), matchesChip(), MATERIALS, mergeMachineTelemetry() (+17 more)

### Community 116 - "tapGesture.test.js"
Cohesion: 0.26
Nodes (9): installGhostClickGuard(), mounted(), GHOST_CLICK_MS, GHOST_CLICK_RADIUS_PX, isGhostClick(), isTap(), TAP_MAX_MOVE_PX, TAP_MAX_MS (+1 more)

### Community 117 - "vue"
Cohesion: 0.08
Nodes (32): activity, error, page, pending, props, { t }, progress, props (+24 more)

### Community 118 - "vitest"
Cohesion: 0.05
Nodes (31): sourceFiles(), SRC, adminCashOut, en, id, my, __dirname, leaves() (+23 more)

### Community 122 - "PlatformSimulation"
Cohesion: 0.23
Nodes (3): PlatformCreditService, Carbon, PlatformSimulation

### Community 124 - "DueDate"
Cohesion: 0.24
Nodes (4): DueDate, DueDateTest, ExampleTest, PHPUnit\Framework\TestCase

### Community 125 - "@phosphor-icons/vue"
Cohesion: 0.08
Nodes (24): auth, route, showAppNav, showKioskDemo, theme, { toastState, showToast, hideToast }, toggleTheme(), apply() (+16 more)

### Community 127 - "test_yolo.py"
Cohesion: 0.46
Nodes (7): drop_back_left(), drop_back_right(), drop_front_left(), drop_front_right(), move_slowly(), reset_servo_initial(), trigger_servo_thread()

### Community 128 - "correctDisabledReason"
Cohesion: 0.27
Nodes (11): closeDetectionViewer(), correctDisabledReason(), isReviewable(), isUnknownPrediction(), markCorrect(), normalizedPrediction(), openIncorrectReview(), reviewDisabledReason() (+3 more)

### Community 130 - "dataScope.test.js"
Cohesion: 0.17
Nodes (9): DATA_SCOPE_KEY, DATA_SCOPES, isStaleScope(), readDataScope(), writeDataScope(), DAYS, weekdayLabel(), fetchChartData() (+1 more)

### Community 131 - "CashOutTab.vue"
Cohesion: 0.09
Nodes (26): closeDetail(), detailId, emit, error, fetchRows(), icons, lastPage, loading (+18 more)

### Community 132 - "DashboardView.vue"
Cohesion: 0.07
Nodes (22): chips, searchInput, { t }, demoDataLabel, googleLoginEnabled, platformMode, splitColumns(), auth (+14 more)

### Community 135 - "compactorFlow.js"
Cohesion: 0.22
Nodes (15): ACCEPTED_2BIN, AUTO_END_SECONDS, limitEndsSession(), limitFor(), oneDecision(), readDepositResult(), SESSION_LIMIT_PER_MATERIAL, sessionLimitReached() (+7 more)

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
Cohesion: 0.19
Nodes (4): self, UserFactory, Illuminate\Database\Eloquent\Factories\Factory, static

### Community 141 - "CashOutStatus.vue"
Cohesion: 0.20
Nodes (9): meta, StatusTag(), icons, meta, props, providerLabel, reasonText, { t, te, locale } (+1 more)

### Community 145 - "Review Focus"
Cohesion: 0.18
Nodes (10): Cash-out UI Polish Implementation Plan, Global Constraints, Review Focus, Task 1: Amount validation and chips (util), Task 2: Typed amount in the form, Task 3: Uniform destination icons, Task 4: "Money sent" notice (util), Task 5: `/cash-out` page and three entries (+2 more)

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
Cohesion: 0.10
Nodes (23): editBtn, props, date(), detail(), icons, { t, te, locale }, noticeText, busy (+15 more)

### Community 156 - "CarbonSourcesNote.vue"
Cohesion: 0.22
Nodes (6): displayedSource(), error, loading, sources, { t }, formatSourceLine()

### Community 157 - "startPoll"
Cohesion: 0.50
Nodes (8): clearIntervals(), generateQr(), handleExpiry(), returnToKiosk(), setTheme, startAsGuest(), startPoll(), startTimer()

### Community 158 - "RvmMachine"
Cohesion: 0.09
Nodes (7): RvmMachine, AdminExportExcelTest, MachineDeleteGuardTest, MachineTypeIsolationTest, PlatformTickTest, PublicStatsTest, Illuminate\Support\Facades\Cache

### Community 159 - "Cash-out UI polish (after the first live test, 29 Nov 2026)"
Cohesion: 0.20
Nodes (9): Anti-goals, Approaches considered, Cash-out UI polish (after the first live test, 29 Nov 2026), Constraints, Design, Goals, Intent, Left to the builder (+1 more)

### Community 163 - "qrRetry.js"
Cohesion: 0.47
Nodes (4): DELAYS_MS, isTemporaryQrError(), qrRetryDelay(), scheduleQrRetry()

### Community 168 - "CompactorSettingsService"
Cohesion: 0.11
Nodes (3): CompactorSettingsService, RewardConfigService, SettingsStore

### Community 169 - "RVM Web Application: Test Plan Results (T01–T09) and Issue Register"
Cohesion: 0.40
Nodes (4): Issue Register (§8), Not covered by this run, Results, RVM Web Application: Test Plan Results (T01–T09) and Issue Register

### Community 170 - "awardPoints"
Cohesion: 0.43
Nodes (6): isNetworkError(), newIdempotencyKey(), retryOnce(), saveUserItem(), awardPoints(), randomPointsFallback()

### Community 172 - "machines/StationCard.vue"
Cohesion: 0.22
Nodes (8): emit, menuButton, menuOpen, menuRoot, move(), openMenu(), { t }, toggleMenu()

### Community 173 - "cashOutAccessibility.test.js"
Cohesion: 0.24
Nodes (8): app, color(), contrast(), declaration(), form, history, luminance(), postcss

### Community 175 - "PointsHistory"
Cohesion: 0.09
Nodes (6): PointsHistory, AccountSummaryTest, AdminUpdateUserTest, CashOutMigrationTest, PointsHistoryLocaleTest, TransactionRejectNoDeductionTest

### Community 178 - "CashOutHomeCard.vue"
Cohesion: 0.10
Nodes (26): auth, dismiss(), items, kiosk, notice, { t, te }, CashOutView(), isKioskMode() (+18 more)

### Community 180 - "devDependencies"
Cohesion: 0.25
Nodes (8): devDependencies, autoprefixer, postcss, tailwindcss, vite, @vitejs/plugin-basic-ssl, @vitejs/plugin-vue, vitest

### Community 182 - "VoucherView.vue"
Cohesion: 0.07
Nodes (29): formatDate(), isUsed, props, qrDataUrl, rewardName, saveError, saveImage(), saving (+21 more)

### Community 183 - "normalize_material"
Cohesion: 0.31
Nodes (3): normalize_material(), Material slugs for the 2-bin DSME machine. Only tin (aluminum) and plastic have…, NormalizeMaterialTest

### Community 185 - "Cash-out rollout runbook (manual payout)"
Cohesion: 0.20
Nodes (9): 1. What changes for users and admins, 2. Before deploying, 3. Deploy (with a write gate, X38), 4. After deploying, 5. What to watch in the first days, 6. Rolling back, 7. Dry run (Task 10), 29 Nov 2026, 8. Dry run after merging codex/admin-machines-redesign, 29 Nov 2026 (+1 more)

### Community 187 - "CountUp.vue"
Cohesion: 0.29
Nodes (7): el, props, reducedMotion(), run(), seen, shown, text

### Community 189 - "machineCodes.js"
Cohesion: 0.50
Nodes (3): plannedCodes(), SUFFIX, plannedMachineCodes

### Community 190 - "Claude ↔ Codex shared folder"
Cohesion: 0.40
Nodes (4): Claude ↔ Codex shared folder, How to talk in `discussion.md`, Language, Layout

### Community 191 - "Transaction"
Cohesion: 0.10
Nodes (4): Transaction, DemoDataGeneratorTest, Carbon, TransactionCompleteAtomicityTest

### Community 195 - "depositAndWait"
Cohesion: 0.32
Nodes (8): depositItem(), claimSwitchDecision(), continueSwitch, depositAndWait(), openMaterialSwitch(), recordInvalidItem(), stopSwitchTimer(), takeBackSwitch()

### Community 198 - "PlatformSettingsService"
Cohesion: 0.10
Nodes (4): CarbonFactorService, TelegramClient, PlatformSettingsService, PlatformRequest

### Community 201 - "PlatformMachineDashboard.vue"
Cohesion: 0.08
Nodes (28): fields, fields, across, avgOf(), barOptions, co2Week, color, donutData (+20 more)

### Community 202 - "RewardsView.vue"
Cohesion: 0.09
Nodes (26): RewardsView(), KNOWN, rewardCategoryKey(), rewardCategoryLabel(), rewardItemCategoryLabel(), activeCategory, activeVoucher, auth (+18 more)

### Community 203 - "heartbeat.js"
Cohesion: 0.32
Nodes (5): HEARTBEAT_INTERVAL_MS, startHeartbeat(), tick(), isMachineFault(), machineLocked()

### Community 206 - "countMachinesInScope"
Cohesion: 0.43
Nodes (5): countMachinesInScope(), machinesInScope(), machines, scopedMachines, statsCards

### Community 208 - "intl"
Cohesion: 0.13
Nodes (18): AUDIT_ACTION_LABELS, detailsMessage(), formatAuditLog(), base, titleCase(), auditActionLabel(), auditLabel(), auditMessage() (+10 more)

### Community 209 - "RewardRedemption"
Cohesion: 0.05
Nodes (20): CashOutPaidMail, self, CashOutRejectedMail, self, CashOutAction, RewardRedemption, CashOutException, CashOutNotifier (+12 more)

### Community 213 - "downloadExcel"
Cohesion: 0.90
Nodes (3): cleanParams(), downloadExcel(), excelFilename()

### Community 216 - "startLimitEnd"
Cohesion: 0.67
Nodes (4): flushChamber(), confirmEndSession(), { showOverlay: showIdleOverlay, msLeft: idleMsLeft, poke: pokeIdle, sessionEnded, endingSession }, startLimitEnd()

### Community 219 - "LandingView.vue"
Cohesion: 0.07
Nodes (29): getLenis(), NO_LENIS_ROUTES, start(), stop(), sync(), useLenisScroll(), acceptedChips, barLabel (+21 more)

### Community 229 - "RecyclingSession"
Cohesion: 0.07
Nodes (11): ExpireStaleSessions, QrController, QrSession, RecyclingSession, DetectionLogTest, EnforceIdleTimeoutTest, ExpireStaleSessionsTest, QrLifetimeTest (+3 more)

### Community 247 - "User"
Cohesion: 0.07
Nodes (10): User, AdminCarbonStatsTest, AdminEmailFormalReportTest, AdminMapsLinkTest, TransactionControllerLocaleTest, CollidingUser, UserPlatformImpactTest, Illuminate\Foundation\Auth\User (+2 more)

### Community 249 - "startCameraMode"
Cohesion: 0.24
Nodes (10): isFlapEmpty(), autoStartFlow(), captureFromHardware(), delay(), ensureFlapEmpty(), openCamera(), recycleAgain(), refreshChamber() (+2 more)

### Community 250 - "qrToken.js"
Cohesion: 0.43
Nodes (6): afterQrExpiry(), extractQrToken(), QR_LIFETIME_SECONDS, QR_MAX_REFRESHES, handleScan(), onQrDetected()

## Knowledge Gaps
- **1024 isolated node(s):** `name`, `type`, `description`, `keywords`, `license` (+1019 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 1567 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **59 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `User` connect `User` to `OneMachineRuleTest`, `TestCase`, `Illuminate\Http\Request`, `RewardItem`, `CashOutDeletionTest`, `static`, `FormalReportService`, `AdminPlatformTest`, `AdminCachingTest`, `.config`, `AdminPaginationTest`, `LastLoginTest.php`, `DetectionLog`, `AdminCarbonFactorsTest`, `AdminPlatformSettingsTest`, `Controller`, `RvmMachine`, `AdminController.php`, `SessionStatusAndGraceTest`, `Carbon\Carbon`, `ActiveSessionTest`, `CashOutSettingsTest`, `PointsHistory`, `Closure`, `AdminKioskMaintenanceTest`, `PlatformCreditTest`, `CashOutSettings`, `Transaction`, `AdminLog`, `DemoSessionMachineTest`, `RewardRedemption`, `CashOutNotificationRaceTest`, `Location`, `CashOutCreateTest`, `RecyclingSession`, `AdminCompactorSettingsTest`, `CashOutAdminTest`, `MachineHeartbeatTest`, `CompactorBatch`, `.mail`, `AccountSuspensionTest`, `DemoFlagTest`, `PlatformSimulation`, `AdminTransactionFiltersTest`?**
  _High betweenness centrality (0.058) - this node is a cross-community bridge._
- **Why does `TestCase` connect `TestCase` to `OneMachineRuleTest`, `RewardItem`, `CashOutDeletionTest`, `FormalReportService`, `AdminPlatformTest`, `AdminCachingTest`, `AdminPaginationTest`, `LastLoginTest.php`, `DetectionLog`, `AdminCarbonFactorsTest`, `AiService`, `AdminPlatformSettingsTest`, `Controller`, `RvmMachine`, `AdminController.php`, `SessionStatusAndGraceTest`, `ActiveSessionTest`, `CashOutSettingsTest`, `PointsHistory`, `PlatformTelemetryTest`, `AdminKioskMaintenanceTest`, `Test Application Bootstrap`, `PlatformCreditTest`, `HardwareCompactorProxyTest`, `Transaction`, `AdminLog`, `CarbonService`, `DemoSessionMachineTest`, `RewardRedemption`, `User`, `CashOutNotificationRaceTest`, `Location`, `CashOutCreateTest`, `RecyclingSession`, `AdminCompactorSettingsTest`, `PayoutDestination`, `CashOutAdminTest`, `MachineHeartbeatTest`, `.mail`, `AccountSuspensionTest`, `DemoFlagTest`, `AppSetting`, `AdminTransactionFiltersTest`?**
  _High betweenness centrality (0.040) - this node is a cross-community bridge._
- **Why does `vue` connect `vue` to `AdminView.vue`, `CashOutTab.vue`, `DashboardView.vue`, `RvmSessionView.vue`, `UserSettingsView.vue`, `UserAvatar.vue`, `ScanView.vue`, `CashOutStatus.vue`, `RegisterView.vue`, `CashOutDetailSheet.vue`, `CashOutForm.vue`, `MachineDetailPanel.vue`, `LoginView.vue`, `ManageDestinations.vue`, `ActivityView.vue`, `CarbonSourcesNote.vue`, `router/index.js`, `MapsLinkField.vue`, `KioskQrView.vue`, `DemoKioskSessionView.vue`, `vue-i18n`, `machines/StationCard.vue`, `LanguageSwitch.vue`, `ActiveSessionSheet.vue`, `CashOutHomeCard.vue`, `auth.js`, `MachineSettingsPanel.vue`, `VoucherView.vue`, `CountUp.vue`, `ImageCropper.vue`, `PlatformMachineDashboard.vue`, `RewardsView.vue`, `LandingView.vue`, `MaintenanceHistoryModal.vue`, `FrontEnd/package.json`, `DestinationPicker.vue`, `AppSelect.vue`, `AdminPagination.vue`, `vitest`, `@phosphor-icons/vue`?**
  _High betweenness centrality (0.040) - this node is a cross-community bridge._
- **Are the 2 inferred relationships involving `RvmMachine` (e.g. with `.booted()` and `.booted()`) actually correct?**
  _`RvmMachine` has 2 INFERRED edges - model-reasoned connections that need verification._
- **What connects `name`, `type`, `description` to the rest of the system?**
  _1024 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `AdminView.vue` be split into smaller, more focused modules?**
  _Cohesion score 0.010248756218905473 - nodes in this community are weakly interconnected._
- **Should `BinCollectionRequested` be split into smaller, more focused modules?**
  _Cohesion score 0.12258064516129032 - nodes in this community are weakly interconnected._