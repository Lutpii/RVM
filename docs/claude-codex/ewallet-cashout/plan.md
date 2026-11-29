# Cash-out to e-wallet or bank (manual payout) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the fake "cash sent" redeem with a real, honest manual cash-out (Awaiting transfer → In transfer → Paid / Rejected) to an e-wallet or a Malaysian bank account, with an admin queue and Telegram + e-mail notifications.

**Architecture:** All rules live in `App\Services\CashOut\CashOutService` (create, claim, release, needs-check, resolve, paid, reject) behind thin controllers. State is in `reward_redemptions` plus new tables for settings, saved destinations, admin actions and notification steps. Notifications are rows written in the same transaction and sent after commit by `CashOutNotifier`. Vue screens call new endpoints; pure logic sits in `FrontEnd/src/utils/payout.js`.

**Tech Stack:** Laravel (PHPUnit on MySQL `rvm_db_test`), TiDB in production, Vue 3 + vue-i18n + Phosphor icons, Vitest (pure JS tests only, no component test library), Telegram Bot API over Laravel `Http`.

**Spec:** `docs/claude-codex/ewallet-cashout/design.md` (v4, approved 29 Nov 2026). Mockups in `docs/claude-codex/ewallet-cashout/mockups/`.

**Scope of this plan:** everything in the spec **except §6.7 Billplz**, which gets its own plan (`plan-billplz.md`) after this one ships. Columns and code that only Billplz needs (`gateway_*`, `PayoutGateway`) are added there, not here. `payout_method` is added now with the single value `manual`.

## Global Constraints

- TiDB: **one column per `Schema::table` call** whenever `->after()` is used.
- Money is integer **sen** in code and DB (`amount_sen`); `cash_amount_rm` stays filled for old screens.
- Kiosk tokens: every new user route returns 403 when `$request->attributes->get('via_kiosk_token')` is truthy, message `__('messages.redeem_own_account_only')`.
- E-wallet providers, exact strings: `Touch 'n Go eWallet`, `ShopeePay`, `GrabPay`, `Boost`. No MAE, no DuitNow ID.
- Mobile normalised to `^601[0-9]{8,9}$`; bank account digits only, 6–20 digits; no account-holder name field.
- Max **5** saved destinations per user (both types together); a 6th can be used without saving.
- One active (pending/processing) cash-out per user; daily max **5000 sen** (RM 50), KL time, counting pending + processing + paid, `provenance = live` only.
- Due = 24 weekday hours after `created_at` (Mon–Fri, holidays ignored). Fri 15:00 → Mon 15:00.
- Production (`APP_ENV=production`): cash-out closed until the admin saves the cash-out settings once (`confirmed = true`). No import of `cash_redeem_settings.json` in production.
- User-facing words: Awaiting transfer, In transfer, Paid, Rejected, Failed. Response after create says "request received", never "sent".
- UI: green `#16a34a`, DM Sans / Plus Jakarta Sans, ~10px radius, no glass, Phosphor icons (no emoji); 44px targets, 8px gaps, inputs 16px, status = icon + text + colour, error next to the field, empty states, confirm destructive actions.
- All new UI strings in EN and MY (`FrontEnd/src/locales/index.js`), ID (`locales/id.js`), admin strings in `locales/adminUi.js`; backend messages in `lang/{en,my,id}/messages.php`.
- Secrets (`TELEGRAM_BOT_TOKEN`, `TELEGRAM_ADMIN_CHAT_ID`) only in `.env`; `.env.example` gets empty keys.
- Commits: the user is the sole author, **no co-author lines**. Run `graphify update .` after code changes (project rule).
- Run on localhost only; migrations dry-run on a separate local DB before live TiDB.

## Review Focus

1. **Double tap / lost response on Confirm** (user) and on Mark as paid (admin): a retry with the same id must return the first result, never a second request or a second refund. Pinned in Task 4 and Task 5 tests.
2. **Old admin tab after release and re-claim**: an action with a stale `claim_token` must answer 409 and change nothing. Pinned in Task 5.
3. **Rate changed by the admin while a user sits on the confirm sheet**: create must answer 409 `settings_changed` with the new amount, never debit the old amount silently. Pinned in Task 4.
4. **Number typed in odd formats** (`012-345 6789`, `+60 12 345 6789`, `60123456789`, leading spaces) and a bank number with spaces/dashes: all normalise to the same saved destination, no duplicate entry. Pinned in Task 3 and Task 7.
5. **Telegram down or token missing**: redeem and mark-paid still succeed, the notification row is `failed` with the error, and Resend works later. Pinned in Task 6.

---

### Task 1: Data model and migrations

**Files:**
- Create: `BackEnd/database/migrations/2026_11_30_000001_create_app_settings_table.php`
- Create: `BackEnd/database/migrations/2026_11_30_000002_add_cash_out_columns_to_reward_redemptions_table.php`
- Create: `BackEnd/database/migrations/2026_11_30_000003_create_user_payout_accounts_table.php`
- Create: `BackEnd/database/migrations/2026_11_30_000004_create_cash_out_actions_table.php`
- Create: `BackEnd/database/migrations/2026_11_30_000005_create_cash_out_notifications_table.php`
- Create: `BackEnd/database/migrations/2026_11_30_000006_add_refund_to_points_history_type.php`
- Create: `BackEnd/database/migrations/2026_11_30_000007_backfill_legacy_cash_redemptions.php`
- Create: `BackEnd/app/Models/AppSetting.php`, `UserPayoutAccount.php`, `CashOutAction.php`, `CashOutNotification.php`
- Modify: `BackEnd/app/Models/RewardRedemption.php` (fillable, casts, `isCashOut()` scope)
- Test: `BackEnd/tests/Feature/CashOut/CashOutMigrationTest.php`

**Interfaces:**
- Produces: tables/columns exactly as in spec §6.1 minus `gateway_*`: on `reward_redemptions`: `payout_status`, `payout_method`, `destination_type`, `bank_code`, `amount_sen`, `rate_snapshot` (json), `claimed_by`, `claimed_at`, `claim_token`, `payout_reference`, `paid_at`, `paid_by`, `reject_reason`, `refunded_at`, `refund_points_history_id` (unique), `operation_id`, `create_payload_hash`, `needs_reconciliation` (bool, default false), `reconciliation_note`, `user_name_snapshot`, `user_email_snapshot`, `telegram_message_id`, `provenance` (`live|legacy`); unique `(user_id, operation_id)`; `user_id` nullable + FK nullOnDelete.
- `app_settings(key PK string, value json, version int default 1, timestamps)`.
- `user_payout_accounts(id, user_id FK cascade, destination_type, provider, bank_code null, account, last_used_at null, timestamps)`, unique `(user_id, destination_type, provider, account)`.
- `cash_out_actions(id, redemption_id FK, action, action_id uuid unique, payload_hash, claim_token null, actor_id FK users null, result json, created_at)`.
- `cash_out_notifications(id, redemption_id FK, channel telegram|email, step send|edit|reply|mail, event created|paid|rejected|failed, status pending|sent|failed, attempts int, last_error text null, sent_at null, timestamps)`.
- Model scope `RewardRedemption::scopeCashOut($q)` = `whereNotNull('ewallet_provider')`.

- [x] **Step 1: Write the failing test** `CashOutMigrationTest`:
  `test_cash_out_columns_exist` (Schema::hasColumns on all names above), `test_points_history_accepts_refund_type` (insert a `refund` row), `test_legacy_backfill_marks_old_cash_rows_paid` (seed a cash row before running the backfill migration's `up()` via `require`, assert `payout_status=paid`, `payout_reference='LEGACY'`, `provenance='legacy'`, `amount_sen = cash_amount_rm*100`, `paid_at = created_at`), `test_voucher_rows_untouched_by_backfill`.
- [x] **Step 2: Run** `php artisan test --filter=CashOutMigrationTest` → FAIL (missing columns).
- [x] **Step 3: Write the migrations and models.** Enum: `ALTER TABLE points_history MODIFY COLUMN type ENUM('earned','deducted','redeemed','refund') NOT NULL`; `down()` maps `refund` rows to `earned` first, then narrows. FK change on `user_id`: drop FK, make nullable, re-add with `nullOnDelete()`, each in its own `Schema::table` call.
- [x] **Step 4: Run** the test → PASS. Run the whole suite `php artisan test` → no regressions.
- [ ] **Step 5: Commit** `feat(cash-out): data model for manual cash-out`.

### Task 2: Cash-out settings in the database

**Files:**
- Create: `BackEnd/app/Services/CashOut/CashOutSettings.php`
- Modify: `BackEnd/app/Services/CashRedeemSettingsService.php` (becomes a wrapper that reads/writes through `CashOutSettings`, keeps `path()` for old tests)
- Modify: `BackEnd/app/Http/Controllers/AdminController.php` (new `getCashOutSettings`, `updateCashOutSettings`; old `get/updateCashRedeemSettings` call them)
- Modify: `BackEnd/routes/api.php` (admin group: `GET|PUT /cash-out-settings`)
- Test: `BackEnd/tests/Feature/CashOut/CashOutSettingsTest.php`; keep `AdminCashRedeemSettingsTest` green

**Interfaces:**
- Produces: `CashOutSettings::get(): array` → `['points_per_unit'=>int,'rm_per_unit'=>float,'min_points'=>int,'daily_max_sen'=>int,'payout_method'=>'manual','confirmed'=>bool,'version'=>int]`; `CashOutSettings::save(array $values, User $admin): array` (validates, increments `version`, sets `confirmed=true`, writes admin log `cash_out_settings_updated`); `CashOutSettings::isOpen(): bool` (= `confirmed || !app()->isProduction()`); `CashOutSettings::sensPerPoints(int $points): int` (integer math: `intdiv($points, points_per_unit) * round(rm_per_unit*100)`).
- Defaults when no row: `points_per_unit 100, rm_per_unit 0.10, min_points 500, daily_max_sen 5000, payout_method manual, confirmed false`. Outside production only, if the row is missing and the old JSON file exists, import it once.

- [x] **Step 1: Failing tests:** `test_defaults_when_no_row`, `test_save_increments_version_and_confirms`, `test_save_rejects_invalid_values` (points_per_unit < 1, rm_per_unit <= 0, daily_max_sen < 100 → 422), `test_closed_in_production_until_confirmed` (`app()->detectEnvironment(fn()=>'production')`), `test_file_not_imported_in_production`, `test_sens_per_points_is_integer_math` (1250 pts at 100/1.00 → 1200 sen).
- [x] **Step 2: Run** `php artisan test --filter=CashOutSettingsTest` → FAIL.
- [x] **Step 3: Implement** the service, controller methods and routes.
- [x] **Step 4: Run** the new test and `--filter=AdminCashRedeemSettingsTest` → PASS.
- [ ] **Step 5: Commit** `feat(cash-out): settings stored in the database with a version`.

### Task 3: Destination rules (e-wallets, banks, normalising, masking)

**Files:**
- Create: `BackEnd/config/payout.php` (`ewallets` list, `banks` list of `['key','name','popular'=>bool]`)
- Create: `BackEnd/app/Services/CashOut/PayoutDestination.php`
- Test: `BackEnd/tests/Unit/CashOut/PayoutDestinationTest.php`

**Interfaces:**
- Produces: `PayoutDestination::fromInput(string $type, string $provider, string $account): self` (throws `InvalidArgumentException` with a translation key); readonly props `type` (`ewallet|bank`), `provider` (display name), `bankCode` (?string), `account` (normalised); `masked(): string` (`•••• 4821` for banks, `+60 12-••• 6789` for mobiles); `howToPay(): string` (translation key `cash_out.how_to_pay_ewallet|how_to_pay_maybank|how_to_pay_other_bank` with params); `hash(): string`.
- Bank list (keys): maybank (popular), cimb (popular), public_bank (popular), rhb (popular), hong_leong, ambank, bank_islam, bsn, bank_rakyat, affin, alliance, ocbc, uob, hsbc, standard_chartered, agrobank, muamalat, mbsb, gxbank, aeon_bank, boost_bank, kaf_digital, ryt_bank. `maybank` decides the Maybank-to-Maybank "how to pay" line.

- [ ] **Step 1: Failing tests:** `test_mobile_formats_normalise` (data provider: `0123456789`, `012-345 6789`, `+60 12 345 6789`, `60123456789`, ` 0123456789 ` → `60123456789`; `01112345678` → `601112345678`), `test_invalid_mobile_rejected` (`12345`, `0312345678` landline, `6512345678`), `test_unknown_ewallet_rejected` (`MAE`, `DuitNow ID`), `test_bank_account_digits_only` (`7012-3456 4821` → `701234564821`; 5 digits and 21 digits rejected), `test_unknown_bank_rejected`, `test_masking`, `test_how_to_pay_maybank_vs_other_bank`.
- [ ] **Step 2: Run** `php artisan test --filter=PayoutDestinationTest` → FAIL.
- [ ] **Step 3: Implement** `config/payout.php` and the value object.
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(cash-out): e-wallet and bank destination rules`.

### Task 4: Create a cash-out request (user side API)

**Files:**
- Create: `BackEnd/app/Services/CashOut/CashOutService.php` (create part), `BackEnd/app/Services/CashOut/CashOutException.php` (code + http status + payload)
- Create: `BackEnd/app/Services/CashOut/DueDate.php`
- Create: `BackEnd/app/Http/Controllers/CashOutController.php` (user endpoints)
- Modify: `BackEnd/routes/api.php` (user group: `GET /user/cash-out/config`, `GET /user/payout-accounts`, `DELETE /user/payout-accounts/{id}`; point `POST /user/redeem` and `GET /user/redemptions` to `CashOutController`)
- Modify: `BackEnd/app/Http/Controllers/RewardController.php` (remove `redeemCash`/`cashHistory`; `history()` adds `->whereNull('ewallet_provider')`)
- Modify: `BackEnd/lang/{en,my,id}/messages.php` (`cash_out_received`, `cash_out_closed`, `cash_out_active_exists`, `cash_out_daily_limit`, `cash_out_settings_changed`, `cash_out_operation_conflict`, `cash_out_invalid_mobile`, `cash_out_invalid_bank_account`, `cash_out_unknown_provider`)
- Modify: `BackEnd/tests/Feature/CashRedeemTest.php` (update expectations to the new contract)
- Test: `BackEnd/tests/Feature/CashOut/CashOutCreateTest.php`, `BackEnd/tests/Unit/CashOut/DueDateTest.php`

**Interfaces:**
- Consumes: `CashOutSettings`, `PayoutDestination`.
- Produces: `CashOutService::create(User $user, array $input): RewardRedemption` where `$input = ['operation_id'=>uuid,'settings_version'=>int,'points'=>int,'payout_account_id'=>?int,'destination_type'=>?string,'provider'=>?string,'account'=>?string,'save'=>bool]`; throws `CashOutException` codes `closed`, `operation_conflict` (409), `settings_changed` (409, payload `settings`), `active_exists` (422), `daily_limit` (422, payload `remaining_sen`), `insufficient_points`, `min_points`, `not_multiple`, `invalid_destination` (422).
- `DueDate::for(Carbon $createdAt): Carbon` (24 weekday hours, KL time).
- `GET /user/cash-out/config` → `{open, settings:{points_per_unit, rm_per_unit, min_points, daily_max_sen, version}, remaining_today_sen, active:{id,status}|null, ewallets:[...], banks:[{key,name,popular}]}`.
- `POST /user/redeem` → 201 `{success, redemption:{id,status:'pending',amount_sen,destination:{type,provider,masked},due_at}, total_points, message}`.
- `GET /user/redemptions` → cash rows only: `{id, status, amount_sen, points_spent, destination:{type,provider,masked}, payout_reference, reject_reason, paid_at, due_at, created_at, provenance}`.

Order inside `create` (one transaction, spec §6.2): lock user row → look up `(user_id, operation_id)` (same `create_payload_hash` → return it; different → `operation_conflict`) → `isOpen` → settings version → points rules → active request → daily total → destination (saved id must belong to the user) → debit, redemption row (`payout_status=pending`, `payout_method=manual`, `provenance=live`, snapshots), `PointsHistory` (`redeemed`), save/update `user_payout_accounts` (`last_used_at`; skip saving when 5 exist), notification rows (create `CashOutNotifier` with an empty `queueFor($redemption, $event)` here; Task 6 fills it in).

- [ ] **Step 1: Failing tests** in `CashOutCreateTest`: `test_creates_pending_request_and_debits_points`, `test_response_never_says_sent`, `test_same_operation_id_returns_original_even_after_paid`, `test_same_operation_id_different_payload_is_409`, `test_stale_settings_version_is_409_with_new_settings` (Review Focus 3), `test_second_active_request_rejected`, `test_daily_limit_counts_pending_processing_paid_live_only` (legacy row of RM 40 does not count), `test_daily_limit_resets_at_kl_midnight` (`Carbon::setTestNow`), `test_min_points_and_multiple_rules`, `test_insufficient_points`, `test_unknown_provider_mae_rejected`, `test_bank_destination_saved_and_masked`, `test_odd_mobile_formats_reuse_one_saved_account` (Review Focus 4), `test_sixth_destination_used_without_saving`, `test_saved_account_of_other_user_rejected`, `test_kiosk_token_forbidden_on_all_new_user_routes`, `test_closed_in_production_until_confirmed`, `test_user_row_is_locked_during_create` (second connection `mysql` clone holds `SELECT … FOR UPDATE` on the user with `innodb_lock_wait_timeout=1`; create must throw a lock-wait exception), `test_voucher_history_excludes_cash_rows`, `test_delete_own_payout_account_only`.
  `DueDateTest`: Mon 10:00 → Tue 10:00; Fri 15:00 → Mon 15:00; Sat 11:00 → Tue 00:00; Sun 23:00 → Tue 00:00.
- [ ] **Step 2: Run** `php artisan test --filter='CashOutCreateTest|DueDateTest'` → FAIL.
- [ ] **Step 3: Implement** service, exception, due date, controller, routes, messages. Controller maps `CashOutException` to `{success:false, code, message, ...payload}` with its status.
- [ ] **Step 4: Run** the filter, then the full suite → PASS (update `CashRedeemTest` to the new contract where it asserted the old fake behaviour).
- [ ] **Step 5: Commit** `feat(cash-out): honest pending cash-out requests with saved destinations`.

### Task 5: Admin actions, queue and account-deletion guard

**Files:**
- Modify: `BackEnd/app/Services/CashOut/CashOutService.php` (admin part)
- Create: `BackEnd/app/Http/Controllers/Admin/CashOutAdminController.php`
- Modify: `BackEnd/routes/api.php` (admin group: `GET /cash-outs`, `GET /cash-outs/{id}`, `POST /cash-outs/{id}/claim|release|needs-check|resolve|paid|reject`)
- Modify: `BackEnd/app/Http/Controllers/UserController.php::deleteAccount` (user lock + refuse while active)
- Modify: `BackEnd/app/Http/Controllers/AdminController.php::redemptions/exportRedemptions` (vouchers only in the list; export masks cash accounts)
- Test: `BackEnd/tests/Feature/CashOut/CashOutAdminTest.php`, `BackEnd/tests/Feature/CashOut/CashOutDeletionTest.php`

**Interfaces:**
- Consumes: Task 4 model state, `DueDate`.
- Produces (all take `string $actionId` and write `cash_out_actions` + admin log; same `actionId` + same payload returns the stored result, different payload → `operation_conflict` 409):
  `claim(RewardRedemption $r, User $admin, string $actionId): array` → `{status:'processing', claim_token}`;
  `release(…, string $claimToken)`; `markNeedsCheck(…, string $claimToken, ?string $note)`;
  `markPaid(…, string $claimToken, string $reference)`; `reject(…, string $reasonCode, ?string $reasonText)` (only from manual `pending`; `reason_code in [not_registered, name_mismatch, other]`, text required for `other`);
  `resolve(…, string $claimToken, 'paid'|'release', ?string $reference)` (only when `needs_reconciliation`).
  Stale/missing token → `stale_claim` 409; wrong state → `invalid_state` 409 with `current_status`.
  Refund (reject) = user lock → redemption lock → increment `points_spent` → `PointsHistory` type `refund` → `refunded_at`, `refund_points_history_id`; a second refund attempt is impossible (unique column + state check).
- `GET /admin/cash-outs?status=awaiting|in_transfer|needs_check|paid|rejected|failed&page=` → paginated rows `{id, user:{id,name}, destination:{type,provider,bank_code,account (full), how_to_pay}, amount_sen, points_spent, status, claimed_by:{id,name}|null, due_at, overdue, created_at, provenance, notifications:{telegram, email}}` + `summary:{waiting_count, waiting_sen, paid_month_count, paid_month_sen (live only), overdue_count}`. Awaiting sorted `created_at asc`.

- [ ] **Step 1: Failing tests** `CashOutAdminTest`: `test_claim_returns_token_and_sets_processing`, `test_paid_requires_current_token`, `test_stale_token_from_old_tab_is_409_and_changes_nothing` (claim → release → claim again → old token Paid → 409; Review Focus 2), `test_paid_same_action_id_same_reference_returns_stored_result` (Review Focus 1), `test_paid_same_action_id_other_reference_is_409`, `test_release_returns_to_pending`, `test_reject_only_from_pending`, `test_reject_refunds_exactly_once` (two reject calls with different action ids → second 409, balance +points once, one `refund` history row), `test_reject_other_requires_text`, `test_needs_check_keeps_claim_and_flags`, `test_resolve_needs_token_and_flag`, `test_list_filters_and_summary_exclude_legacy`, `test_awaiting_sorted_oldest_first`, `test_overdue_flag_uses_due_date`, `test_non_admin_forbidden`, `test_admin_redemptions_list_excludes_cash_rows`, `test_export_masks_cash_accounts`.
  `CashOutDeletionTest`: `test_delete_refused_while_active`, `test_delete_allowed_after_paid_and_row_survives_with_snapshot` (row `user_id` null, `user_name_snapshot` kept), `test_delete_takes_user_lock` (second connection holds the user lock → delete times out).
- [ ] **Step 2: Run** `php artisan test --filter='CashOutAdminTest|CashOutDeletionTest'` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the filter, then the full suite → PASS.
- [ ] **Step 5: Commit** `feat(cash-out): admin claim, paid, release, reject and reconciliation`.

### Task 6: Notifications (Telegram + e-mail)

**Files:**
- Create: `BackEnd/app/Services/CashOut/CashOutNotifier.php`, `BackEnd/app/Services/CashOut/TelegramClient.php`
- Create: `BackEnd/app/Mail/CashOutPaidMail.php`, `CashOutRejectedMail.php`; views `resources/views/emails/cash-out-paid.blade.php`, `cash-out-rejected.blade.php`
- Modify: `BackEnd/config/services.php` (`telegram.bot_token`, `telegram.admin_chat_id`), `BackEnd/.env.example` (empty keys)
- Modify: `BackEnd/app/Services/CashOut/CashOutService.php` (call `queueFor` inside transactions, `DB::afterCommit(fn() => $notifier->dispatch($id))`)
- Modify: `BackEnd/routes/api.php` (admin: `POST /cash-outs/{id}/resend-notification`)
- Test: `BackEnd/tests/Feature/CashOut/CashOutNotificationTest.php`

**Interfaces:**
- Produces: `CashOutNotifier::queueFor(RewardRedemption $r, string $event): void` (inserts rows: `created` → telegram/send; `paid|rejected|failed` → telegram/edit, telegram/reply, email/mail); `dispatch(int $redemptionId): void` (locks the redemption's pending notification rows, re-reads the redemption, sends each step, stores `status/attempts/last_error/sent_at`; never throws); `resend(RewardRedemption $r): void`.
- `TelegramClient::send(string $html, ?array $urlButton, ?int $replyTo): ?int` (returns message_id), `edit(int $messageId, string $html, ?array $urlButton): bool`; 5 s timeout; no-op returning null/false when config missing.
- Message HTML (English): `💸 <b>New cash-out #{id}</b>` + user, amount `RM <code>5.00</code> (500 pts)`, destination (provider/bank + `<code>{account}</code>`), how-to-pay line, due time; button `Open in admin` → `config('services.frontend_url')."/#/admin?tab=cashout&id={id}"`. Paid edit: `✅ PAID · #{id} · ref {reference}`; Rejected: `❌ REJECTED · #{id} · {reason} · {points} pts returned`; reply: `✅ Paid by {admin}` / `❌ Rejected by {admin}`. All user/admin text through `e()`.
- If `telegram_message_id` is null when an edit step runs, send a fresh message with the latest state and store its id. If a `created` send finishes after the redemption is no longer pending, edit it to the latest state at once.

- [ ] **Step 1: Failing tests** with `Http::fake` and `Mail::fake`: `test_created_sends_telegram_with_button_and_stores_message_id`, `test_paid_edits_and_replies_and_mails_user`, `test_rejected_edits_replies_and_mails_with_reason`, `test_telegram_failure_does_not_break_create_or_paid` (Review Focus 5; `Http::fake` 500 → create 201, row `failed` with error), `test_missing_token_is_noop_marked_failed`, `test_resend_retries_only_failed_steps` (edit ok, reply failed → resend calls reply only), `test_edit_without_message_id_sends_fresh_message`, `test_stale_created_send_is_corrected_to_latest_state`, `test_html_is_escaped` (user name `<b>x</b>`), `test_mail_uses_preferred_language`.
- [ ] **Step 2: Run** `php artisan test --filter=CashOutNotificationTest` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the filter, then the full suite → PASS.
- [ ] **Step 5: Commit** `feat(cash-out): Telegram and e-mail notifications with retry`.

### Task 7: Frontend pure logic

**Files:**
- Create: `FrontEnd/src/utils/payout.js`
- Test: `FrontEnd/src/utils/payout.test.js`
- Modify: `FrontEnd/src/utils/admin/adminTabState.js` (+ test) to carry `id` for `tab=cashout`

**Interfaces:**
- Produces: `normalizeMobile(input: string): string|null` (same rules as Task 3); `normalizeBankAccount(input: string): string|null`; `maskAccount(type, account): string`; `amountChips(settings, balancePoints, remainingSen): Array<{label, points, sen, disabled}>` for RM 1 / 5 / 10 / All, where All = largest multiple of `points_per_unit` within balance and remaining allowance; `pointsForSen(settings, sen): number`; `statusMeta(status): {labelKey, icon, tone}` for `pending→awaitingTransfer`, `processing→inTransfer`, `paid`, `rejected`, `failed`; `newOperationId(): string` (`crypto.randomUUID()`).
- `parseAdminQuery` returns `cashOutId` (positive integer or null) when `tab === 'cashout'`; `buildAdminQuery({tab, detectionView, cashOutId})` writes `id`.

- [ ] **Step 1: Failing tests:** mobile/bank cases mirroring Task 3; `amountChips` at 100 pts = RM 1 with 1,250 pts and RM 50 left → All = RM 12.00 (1,200 pts), RM 10 enabled, with 80 pts → all disabled; at 100 pts = RM 0.10 → RM 1 = 1,000 pts; `statusMeta('pending').labelKey === 'cashOut.status.awaitingTransfer'`; adminTabState `?tab=cashout&id=42` round-trips, `id=abc` → null.
- [ ] **Step 2: Run** `npx vitest run src/utils/payout.test.js src/utils/admin` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(cash-out): frontend payout helpers`.

### Task 8: User screens (redeem, destinations, confirm, status, history)

**Files:**
- Create: `FrontEnd/src/components/cashout/CashOutForm.vue` (step 1: balance card, chips, destination list), `DestinationPicker.vue` (saved list + "Add" with E-wallet | Bank account switch, 2×2 logo tiles, bank picker with search and popular group, `+60` field, Save checkbox disabled at 5), `CashOutConfirmSheet.vue` (step 2 bottom sheet), `CashOutStatus.vue` (3-step tracker), `CashOutHistoryList.vue`, `ManageDestinations.vue`
- Modify: `FrontEnd/src/views/UserSettingsView.vue` (redeem + history sub-views use the components; remove the old e-wallet modal)
- Modify: `FrontEnd/src/locales/index.js` (en, my), `FrontEnd/src/locales/id.js` (`cashOut.*` keys)
- Test: existing `src/locales/i18n-completeness.test.js` and `idParity.test.js` must pass; add `src/locales/cashOutLocales.test.js` (every `cashOut.*` key present in en/my/id, no "sent" in `cashOut.received*`)

**Interfaces:**
- Consumes: Task 4 endpoints, Task 7 helpers, logos in `src/assets/ewallet/` (tng.png, shopeepay.png, grabpay.png, boost.svg); bank icon `PhBank`.
- Behaviour pinned by the spec: Continue disabled shows its reason; confirm sheet shows number large, amount, points used, points left, wrong-number warning; on `settings_changed` 409 the sheet updates the amount and asks to confirm again; on network error the retry reuses the same `operation_id`; active request / daily limit / closed shown before the form.

- [ ] **Step 1: Failing test** `cashOutLocales.test.js`.
- [ ] **Step 2: Run** `npx vitest run src/locales` → FAIL.
- [ ] **Step 3: Implement** components, view changes and strings.
- [ ] **Step 4: Run** `npx vitest run` → PASS; `npm run build` → no errors.
- [ ] **Step 5: Manual check on localhost** (backend `php artisan serve`, frontend `npm run dev`) at 390 px and 1280 px: add e-wallet, add bank, odd number formats reuse one entry, 6th destination unsaved, confirm, status tracker, history badges with icon + text, kiosk session cannot open it. Run the ui-ux-pro-max checks from Global Constraints and note results in the commit message body.
- [ ] **Step 6: Commit** `feat(cash-out): user cash-out screens`.

### Task 9: Admin Cash-out tab

**Files:**
- Create: `FrontEnd/src/components/admin/cashout/CashOutTab.vue` (summary, status tabs, table ≥ 768 px, cards below), `CashOutDetailSheet.vue` (claim → how to pay + Copy → Mark as paid / Release / Needs check; Reject only while awaiting), `CashOutSettingsCard.vue` (rate, min, daily max, confirm-rate notice)
- Modify: `FrontEnd/src/views/AdminView.vue` (nav item `cashout` with `PhHandCoins` icon and pending count; render the tab; remove the old cash settings card from Rewards), `FrontEnd/src/utils/admin/platformNav.js` (+ test) add `cashout` to the `manage` group
- Modify: `FrontEnd/src/locales/adminUi.js` (`adminUi.cashOut.*` in en/my/id)
- Test: `src/utils/admin/platformNav` test includes `cashout`; `src/locales/adminUi.test.js` covers the new keys

**Interfaces:**
- Consumes: Task 5 endpoints (every action sends `action_id` from `newOperationId()` and, when claimed, `claim_token`), Task 7 `buildAdminQuery/parseAdminQuery` for `?tab=cashout&id=`.
- Behaviour: Copy uses `navigator.clipboard.writeText` and shows "✓ Copied" (Phosphor check) for 2 s; How-to-pay and Copy active only after a successful claim; lost claim response → refetch and offer "Resume transfer" for the holder; 409 → refetch and show the current state; empty state "All caught up"; paid toast shows e-mail status from `notifications.email`; Resend button when a step failed; overdue tag with icon + text.

- [ ] **Step 1: Failing tests** for nav and locales.
- [ ] **Step 2: Run** `npx vitest run src/utils/admin src/locales` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** `npx vitest run` and `npm run build` → PASS.
- [ ] **Step 5: Manual check on localhost** at 390 px and 1280 px with two browser tabs: claim in tab A, tab B shows "In transfer by …" with actions disabled; release in A, re-claim, old tab action gets 409 and refreshes; Telegram button link opens the right request after login.
- [ ] **Step 6: Commit** `feat(cash-out): admin cash-out queue`.

### Task 10: Rollout runbook and dry run

**Files:**
- Create: `docs/claude-codex/ewallet-cashout/rollout.md`
- Modify: `docs/claude-codex/ewallet-cashout/discussion.md` (one [Claude] entry: what shipped, test counts)

- [ ] **Step 1:** Create a separate local DB `rvm_cashout_dryrun`, import a copy of the current schema/data shape (from the local dev DB), run `php artisan migrate` against it, check the legacy backfill counts and that `migrate:rollback --step=7` works. Record the output in `rollout.md`.
- [ ] **Step 2:** Write `rollout.md`: env keys for Render (`TELEGRAM_BOT_TOKEN`, `TELEGRAM_ADMIN_CHAT_ID`), migration order on TiDB, "admin saves the rate once to open cash-out", live RM 1 tests (each e-wallet, one Maybank, one other bank), what to check (Telegram send/edit/reply, e-mail, statuses).
- [ ] **Step 3:** Full suites: `php artisan test` and `npx vitest run` → all green; `graphify update .`.
- [ ] **Step 4: Commit** `docs(cash-out): rollout runbook and dry-run results`.
