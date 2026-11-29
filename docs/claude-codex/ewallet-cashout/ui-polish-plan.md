# Cash-out UI Polish Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
> **Executor = Codex** (`codex exec`). The Codex sandbox cannot write `.git`: do NOT stage or commit. After each task, append a short `## [Codex]` note (task, files, test command + result) to `docs/claude-codex/ewallet-cashout/discussion.md` and stop at the review gates marked below; Claude reviews and commits.

**Goal:** Make the live cash-out easy to use and find: typed amount, in-app "money sent" notice, consistent icons, its own page with three entries, a proper toast, and an honest admin e-mail label.

**Architecture:** Frontend-only except Task 7. Pure logic goes into small utils with Vitest tests (the repo has no component-mount tests); components consume them. The "seen" state of the notice lives in localStorage per user.

**Tech Stack:** Vue 3 + vue-router + vue-i18n (en/my/id in one file per area), Phosphor icons, Vitest; Laravel 10/PHPUnit for Task 7.

**Spec:** `docs/claude-codex/ewallet-cashout/ui-polish-design.md`

## Global Constraints

- Rate/limits unchanged: 100 pts = RM1.00, min_points 500 (RM5), daily_max_sen 5000. Never hard-code them: read `config.settings`.
- No change to server money paths (create/claim/paid/reject/refund) and no migration.
- Every new user-facing string exists in en, my and id (`FrontEnd/src/locales/cashOut.js`, `dashboard`/`rewards` keys in `locales/index.js` + `locales/id.js`); `i18n-completeness.test.js` and `idParity.test.js` must stay green.
- `received.*` texts must never say the money was sent (existing `cashOutLocales.test.js` rule); only the Paid notice may say "sent".
- ui-ux-pro-max: touch targets >= 44 px, visible labels (no placeholder-only), errors next to the field, SVG icons (no emoji), contrast >= 4.5:1, `prefers-reduced-motion` respected.
- Kiosk-token sessions never reach cash-out (backend refuses; UI must show the error, not crash).

## Review Focus

1. Typed amounts like `12`, `12.00`, `RM 12`, `12,00` and junk (`abc`, empty, `-5`): accepted or a clear inline error, never a request the server rejects. Pinned in Task 1.
2. Balance below the minimum (e.g. 300 pts): no chips, input disabled with the existing "not enough points" reason. Pinned in Task 1.
3. localStorage unavailable (private mode, quota, throws): notice util returns "nothing seen" and never throws. Pinned in Task 4.
4. A pending/processing request must not show the "sent" notice; only `paid`, `rejected`, `failed` on `provenance === 'live'` rows. Pinned in Task 4.
5. Old links `/account?view=redeem` and `/account?view=history` keep working (redirect to `/cash-out`). Pinned in Task 5.

---

### Task 1: Amount validation and chips (util)

**Files:**
- Modify: `FrontEnd/src/utils/payout.js` (`amountChips`)
- Test: `FrontEnd/src/utils/payout.test.js`

**Interfaces:**
- Produces: `parseRmInput(text: string): number|null` (sen; accepts `12`, `12.5`, `12,50`, optional `RM` prefix and spaces; returns null for empty/invalid/negative).
- Produces: `validateAmount(settings, balancePoints: number, remainingSen: number, sen: number|null): { sen, points, error }` where `error` is one of `null | 'empty' | 'not_unit' | 'below_min' | 'above_balance' | 'above_daily'` (checked in this order). `points = sen / senPerUnit * points_per_unit`; `not_unit` when `sen % senPerUnit !== 0`.
- Produces: `amountChips(settings, balancePoints, remainingSen)` now returns ONLY valid chips: candidates RM5 (`500` sen) and RM10 (`1000` sen) plus `all`; a candidate is dropped when `validateAmount` returns an error; `all` = largest valid amount (dropped when below min); a fixed chip equal to `all`'s sen is dropped. Chip shape stays `{ key, label, points, sen }` (no `disabled`).

- [ ] **Step 1: Write failing tests** in `payout.test.js` (settings `RM1 = { points_per_unit: 100, rm_per_unit: 1, min_points: 500 }`):
  - `parseRmInput`: `'12'→1200`, `'12.00'→1200`, `'RM 12'→1200`, `'12,50'→1250`, `''→null`, `'abc'→null`, `'-5'→null`.
  - `validateAmount(RM1, 1250, 5000, 1200)` → `{ sen: 1200, points: 1200, error: null }`; `sen 400` → `below_min`; `sen 1300` (balance 1250) → `above_balance`; `validateAmount(RM1, 10000, 300, 500)` → `above_daily`; `sen 1250` → `not_unit`; `null` → `empty`.
  - `amountChips(RM1, 1250, 5000)` keys → `['rm5', 'rm10', 'all']`, all sen 1200; `amountChips(RM1, 300, 5000)` → `[]`; `amountChips(RM1, 10000, 700)` keys → `['rm5', 'all']` (all sen 700); `amountChips(RM1, 1000, 5000)` keys → `['rm5', 'all']` (RM10 equals all → dropped). Replace the old chip tests that expect `disabled`.
- [ ] **Step 2: Run** `cd FrontEnd && npx vitest run src/utils/payout.test.js` → new tests FAIL.
- [ ] **Step 3: Implement** the three functions in `payout.js` (keep `pointsForSen`, `senForPoints`, `rmLabel`).
- [ ] **Step 4: Run** the same command → PASS.

### Task 2: Typed amount in the form

**Files:**
- Modify: `FrontEnd/src/components/cashout/CashOutForm.vue`
- Modify: `FrontEnd/src/locales/cashOut.js` (en/my/id)
- Test: `FrontEnd/src/locales/cashOutLocales.test.js` (add key presence)

**Interfaces:**
- Consumes: `parseRmInput`, `validateAmount`, `amountChips` (Task 1).

- [ ] **Step 1: Add failing locale test** asserting en/my/id each define `amountLabel`, `amountHelp` (`{min}`, `{max}`, `{points}` placeholders), `amountErrors.not_unit`, `amountErrors.below_min`, `amountErrors.above_balance`, `amountErrors.above_daily`.
- [ ] **Step 2: Run** `npx vitest run src/locales/cashOutLocales.test.js` → FAIL.
- [ ] **Step 3: Implement**: labelled input (`<label for>`; `inputmode="decimal"`, prefix "RM") bound to a string ref; `amount = validateAmount(settings, balance, remaining, parseRmInput(text))`; helper line `amountHelp` (min = RM of min_points, max = RM of min(balance, remaining)); inline error under the input (`aria-describedby`, `role="alert"`) once the field was touched; chips set the input text; Continue enabled only when `error === null` and a destination is chosen. Keep `operationId` renewal on amount/destination change and the `settings_changed` path (re-validate the typed amount; close the sheet if it became invalid). Remove `chipIndex`. Below-minimum balance: input disabled, existing `reason.notEnough` shown.
- [ ] **Step 4: Run** `npx vitest run` (whole frontend) → PASS; `npm run build` → OK.
- [ ] **Review gate A** (Claude reviews Tasks 1-2 and commits).

### Task 3: Uniform destination icons

**Files:**
- Modify: `FrontEnd/src/components/cashout/ProviderLogo.vue`

- [ ] **Step 1: Implement** a square tile for every type: `width = height = size` (default 40), `border-radius: 10px`, `border: 1px solid var(--border)`, white background (`#fff`, also in dark theme so dark-on-transparent logos stay visible), logo `max-width/height: 78%` centred with `object-fit: contain`; bank keeps `PhBank` in the same tile with `color: var(--text-secondary)`; Boost keeps its red tile (`#ee3124`) and white logo. Update callers that passed a non-square `size` only if they break the layout (`DestinationPicker`, `ManageDestinations`, `CashOutConfirmSheet`, `CashOutStatus`, history, admin queue/detail).
- [ ] **Step 2: Run** `npm run build` → OK. Note in discussion.md which callers changed.

### Task 4: "Money sent" notice (util)

**Files:**
- Create: `FrontEnd/src/utils/cashOutNotice.js`
- Test: `FrontEnd/src/utils/cashOutNotice.test.js`

**Interfaces:**
- Produces: `loadSeen(userId, storage = globalThis.localStorage): Record<string, string>` (key `rvm_cashout_seen_<userId>`; returns `{}` on missing/invalid JSON/throwing storage).
- Produces: `latestUnseenResult(items, seen): item|null`: newest by `id` among `provenance === 'live'` and `status in ['paid','rejected','failed']` with `seen[id] !== status`.
- Produces: `markSeen(userId, items, storage = globalThis.localStorage): void` (records `id → status` for every settled live item; swallows storage errors).

- [ ] **Step 1: Write failing tests**: paid id 7 unseen → returned; `seen {7:'paid'}` → null; pending/processing only → null; legacy paid → null; newest wins (ids 5 rejected, 9 paid → 9); seen `{9:'processing'}` but now `paid` → returned; `loadSeen` with a storage whose `getItem` throws → `{}`; `markSeen` with a throwing `setItem` → no throw; round trip `markSeen` then `loadSeen` → `{ 9: 'paid', 5: 'rejected' }`.
- [ ] **Step 2: Run** `npx vitest run src/utils/cashOutNotice.test.js` → FAIL.
- [ ] **Step 3: Implement** the three functions.
- [ ] **Step 4: Run** → PASS.

### Task 5: `/cash-out` page and three entries

**Files:**
- Create: `FrontEnd/src/views/CashOutView.vue` (page title, `CashOutForm`, then `CashOutHistoryList` fed by `GET /user/redemptions`; calls `markSeen` after the history loads)
- Create: `FrontEnd/src/components/cashout/CashOutHomeCard.vue` (CTA "Cash out to e-wallet" → `/cash-out`; when `latestUnseenResult` returns an item, shows the notice: Paid "RM {rm} sent to {provider} {masked} · ref {ref}", Rejected/Failed "RM {rm} returned as {points} pts · {reason}", with an X (44 px) that calls `markSeen`; a red dot on the CTA while unseen)
- Modify: `FrontEnd/src/router/index.js` (route `{ path: '/cash-out', name: 'cash-out', component: CashOutView, meta: { title: 'Cash out - Ultra RVM', requiresAuth: true, showAppNav: true } }`)
- Modify: `FrontEnd/src/views/DashboardView.vue` (render `CashOutHomeCard` under the points card in both platform and non-platform branches)
- Modify: `FrontEnd/src/views/RewardsView.vue` (top card "Turn points into cash" with the user's RM value → `/cash-out`)
- Modify: `FrontEnd/src/views/UserSettingsView.vue` (menu rows `redeemEwallet` and `redemptionHistory` become `RouterLink to="/cash-out"`; `?view=redeem|history` → `router.replace('/cash-out')`; red dot on the row while unseen; remove the in-page redeem/history views)
- Modify: `FrontEnd/src/locales/cashOut.js`, `locales/index.js`, `locales/id.js` (new keys, en/my/id)
- Test: a router test `FrontEnd/src/router/cashOutRoute.test.js` asserting the route exists with `requiresAuth: true` and that `resolveLegacyAccountView('redeem')`/`('history')` → `'/cash-out'`, `('info')` → `null` (export this helper from `UserSettingsView`'s util file, e.g. `FrontEnd/src/utils/accountViews.js`).

**Interfaces:**
- Consumes: `loadSeen`, `latestUnseenResult`, `markSeen` (Task 4); `ProviderLogo` (Task 3).
- Produces: `resolveLegacyAccountView(view: string): string|null` in `FrontEnd/src/utils/accountViews.js`.
- Produces: `isKioskMode(): boolean` in `FrontEnd/src/services/api.js`.

- [ ] **Step 1: Write failing tests** (router + `resolveLegacyAccountView`).
- [ ] **Step 2: Run** `npx vitest run src/router src/utils/accountViews.test.js` → FAIL.
- [ ] **Step 3: Implement** the files above. Add `export function isKioskMode(): boolean` to `FrontEnd/src/services/api.js` (returns the existing private `_kioskMode`). The Home card and `CashOutView` skip their fetches when `isKioskMode()` is true (the Home card then renders nothing; the page shows the existing "own account only" message). The Home card fetches `/user/redemptions` once on mount; failures are silent (no toast).
- [ ] **Step 4: Run** `npx vitest run` → PASS; `npm run build` → OK.
- [ ] **Review gate B** (Claude reviews Tasks 3-5, checks the pages on localhost, commits).

### Task 6: Toast

**Files:**
- Modify: `FrontEnd/src/App.vue` (template + `.toast*` styles)

- [ ] **Step 1: Implement**: replace the emoji with Phosphor `PhCheckCircle` (success) / `PhWarningCircle` (error) (`aria-hidden`); tinted background (success `rgba(22,163,74,.10)` + green border, error `rgba(220,38,38,.10)` + red border; readable text in both themes); `box-shadow: 0 4px 12px rgba(0,0,0,.12)`; `border-radius: 12px`; `max-width: min(92vw, 440px)`; position `bottom: calc(84px + env(safe-area-inset-bottom))` on mobile (above the fixed bottom nav) and `24px` from 768 px up; a close button (44×44, `aria-label` from i18n `common.close` or a new key in en/my/id) that hides it; auto-hide 4000 ms; `role="alert"` for errors, `role="status"` otherwise; keep the reduced-motion rule.
- [ ] **Step 2: Run** `npx vitest run` → PASS; `npm run build` → OK.

### Task 7: Honest admin e-mail label

**Files:**
- Modify: `BackEnd/app/Services/CashOut/CashOutNotifier.php` (`queueFor`)
- Modify: `BackEnd/app/Http/Controllers/Admin/CashOutAdminController.php` (detail/queue payload)
- Modify: `FrontEnd/src/components/admin/cashout/CashOutDetailSheet.vue` (`notifText` for e-mail), `FrontEnd/src/locales/adminCashOut.js` (`notifInactive`, en/my/id)
- Test: `BackEnd/tests/Feature/CashOut/CashOutNotificationTest.php`

**Interfaces:**
- Produces: admin cash-out payload field `email_enabled: bool` (= `config('mail.default') !== 'log'`).

- [ ] **Step 1: Write failing tests**: `test_log_mailer_queues_no_email_step` (`config(['mail.default' => 'log'])`, create + pay → no `cash_out_notifications` row with `channel = 'email'`, telegram rows unchanged); `test_admin_detail_reports_email_enabled` (`log` → `email_enabled` false; default testing mailer → true).
- [ ] **Step 2: Run** `cd BackEnd && php vendor/phpunit/phpunit/phpunit --do-not-cache-result --filter 'test_log_mailer_queues_no_email_step|test_admin_detail_reports_email_enabled'` → FAIL.
- [ ] **Step 3: Implement**: `queueFor` skips the `['email','mail']` step when `config('mail.default') === 'log'`; controller adds `email_enabled`; the sheet shows `adminUi.cashOut.detail.notifInactive` ("not active") for e-mail when `email_enabled === false`.
- [ ] **Step 4: Run** the filter → PASS; then `php vendor/phpunit/phpunit/phpunit --do-not-cache-result --filter 'CashOut'` → PASS; `npx vitest run` → PASS.
- [ ] **Review gate C** (Claude: full backend suite in the background, frontend suite + build, ui-ux-pro-max audit of Tasks 2/3/5/6, commit).
