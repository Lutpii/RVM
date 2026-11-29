# E-wallet cash-out with real money (manual payout now, Billplz later): design

Date: 2026-11-29. Status: **v4**, draft for the user's approval (v1 + Codex reviews X1–X18 +
Adi's answers, see `discussion.md`). X14 resolved: MAE and DuitNow ID removed. v4 adds **bank account** as a second destination type.
Mockups: `mockups/user-flow-v4.html`, `mockups/saved-numbers-v3.html`, `mockups/bank-option.html`,
`mockups/admin-queue-v3.html`
(open in a browser).

## 1. Intent and why

Prof Kamarul (26 Nov 2026) wants the DSME Ultra RVM web to show **one full cycle ending in real
money**: deposit items, earn points, cash the points out to a **Malaysian e-wallet**. It will be
tested on the real machine at DSME (Puchong) and then presented to **SWCorp**.

Today the web only *pretends*: `RewardController::redeemCash` deducts points, stores
`cash_amount_rm / ewallet_provider / ewallet_account`, answers "cash sent", and the history always
says `completed`. **No money moves.**

A payout API (Billplz Payment Order) needs an SSM-registered organisation, a corporate bank account
and eKYC, and e-wallet payouts need Payment Order **V6 (beta, selected merchants)**. That account
must come from Arfa Prima or DSME later. So money moves **by hand now**: Adi (the only admin who
pays) transfers from his own Maybank app and records it in the web.

## 2. Goals, non-goals, anti-goals

Goals
- Cash out points to an e-wallet (Touch 'n Go, ShopeePay, GrabPay, Boost) **or a Malaysian bank
  account**, with an honest status:
  **Awaiting transfer → Paid**, or **Rejected** (points returned).
- Admin gets a Telegram message per request, pays by hand, records the bank reference; the user
  gets an e-mail.
- Billplz plugs in later behind the same service, built and tested on the **sandbox** (local only).

Non-goals: Billplz production, KYC, Telegram action buttons, receipt upload, Raspberry Pi.

Anti-goals: telling a user money was sent when it was not; paying twice; refunding twice or
losing points; the rate changing silently after a deploy; a notification failure breaking a
redeem or a payment record; sandbox data touching real users.

## 3. Constraints found in the code

- Backend on **Render** (Docker, disk wiped on every deploy), DB **TiDB**, frontend **Vercel**.
  `QUEUE_CONNECTION=sync`, no worker, no scheduler.
- `storage/app/*` is git-ignored → `cash_redeem_settings.json` vanishes on deploy and
  `CashRedeemSettingsService::DEFAULTS` (100 pts = RM 0.10, min 500) take over silently.
  Uploads on the `public` disk vanish too (hence no receipt upload).
- TiDB: **one column per `Schema::table` call** when using `->after()`.
- `points_history.type` enum is `earned, deducted` today: add `refund` before using it.
- `UserController::deleteAccount` hard-deletes; `reward_redemptions.user_id` cascades.
- The authenticated route group also accepts kiosk tokens: every new user cash-out route must
  reject `via_kiosk_token`, like `redeemCash` does.
- Voucher history, admin redemption list and export return all redemption rows today.
- Texts in **EN / MY / ID**. Keep the current look (green `#16a34a`, DM Sans / Plus Jakarta Sans,
  ~10px radius, no glass, Phosphor icons) and the ui-ux-pro-max checks (44px targets, 8px gaps,
  status not by colour alone, feedback after actions, errors next to fields, empty states, 16px
  inputs, confirm destructive actions).
- Localhost first; migrations and scripts dry-run on a separate local DB before live TiDB.

## 4. Approaches considered

| | How | Trade-off |
|---|---|---|
| A. Manual payout | Awaiting transfer, admin pays by hand and records it | Real money now, no paperwork; manual work |
| B. Billplz Payment Order | API pays, callback settles | No manual work; blocked by company docs + V6 approval |
| **C. A now, B behind the same service (chosen 29 Nov)** | Manual for the demo, Billplz adapter on sandbox | Demo guaranteed; Billplz later without a rewrite |

## 5. Decisions (Adi)

- **E-wallets only**, in this order: **Touch 'n Go, ShopeePay, GrabPay, Boost** (Ipsos 2026:
  TNG 81 %, ShopeePay 9 %, GrabPay 6 %, Boost 2 % of e-wallet users). **MAE and DuitNow ID were
  removed** (Adi, 29 Nov, X14): MAE is a Maybank account and a DuitNow mobile/IC transfer lands in
  whatever account the number is linked to, so neither guarantees the chosen destination. Setel
  left out (receiving transfers not confirmed). 2×2 logo tiles; logos already in
  `FrontEnd/src/assets/ewallet`.
- **Mobile number only** for e-wallets, `+60` fixed.
- **Bank account option (Adi, 29 Nov, v4):** "Add" has a segmented switch **E-wallet | Bank
  account**. Bank = **bank picker** (search, popular first: Maybank, CIMB, Public Bank, RHB, then
  all Malaysian banks A–Z **including digital banks** such as GXBank, AEON Bank, Boost Bank, Ryt
  Bank, KAF) + **account number** (digits only). **No account-holder name field** (Adi's bank app
  shows the name; same name rule as e-wallets). Billplz may need a recipient name later; decided
  when the real account exists. Mockup `bank-option.html`. Bank is also the first destination that
  Billplz can automate (Payment Order V5, not beta).
- 2 steps: amount (RM chips) + destination, then a confirmation bottom sheet.
- **Saved destinations** (e-wallets and bank accounts in one list): auto-saved, last used
  preselected, max 5 in total, not editable, remove with confirm. Bank accounts shown masked
  (•••• last 4) to the user.
  A **6th number can be used without saving** ("Save" unticked and disabled, with a note).
- **Adi pays himself**, promise **1 working day** = 24 weekday hours (Mon–Fri, holidays ignored).
  Example: created Fri 15:00 → due Mon 15:00.
- **How Adi pays** (checked in his Maybank app): e-wallet = **Transfer → e-wallet → that provider →
  mobile number** (lands in the chosen wallet); bank, chosen by the stored `bank_code` (X20):
  **Maybank account → Transfer → Maybank account (same bank) → account number**; **any other bank →
  Transfer → other bank (DuitNow / instant) → that bank → account number**. Both target the chosen
  account directly, never a mobile DuitNow ID. The admin detail sheet shows the line for the
  request. (Adi to confirm the exact menu names during the RM 1 tests.)
- **Name check**: names may differ in format (passport vs IC style, short forms, order). That is
  fine. Reject only when it is clearly a different person ("Name does not match").
- **Claim before paying, no Undo**: "Start transfer" → processing (claimed by Adi), then pay, then
  type the bank reference → saved at once. "Release (no money sent)" with a confirm if he stops.
- **Telegram** (@DSMEBOT): message per request with an "Open in admin" URL button; on Paid /
  Rejected the original message is edited **and** a short reply is sent.
- **Limits**: one active request per user, **max RM 50 per user per day** (editable).
- **Rate not final**: stored in the DB, editable; cash-out stays **closed in production until the
  admin saves the rate once**.
- **Old fake rows** become Paid with provenance `LEGACY` (labelled, excluded from paid totals).

## 6. Design

### 6.1 Data

`reward_redemptions` (cash rows = `ewallet_provider` not null), new columns, one `ALTER` each:
- `payout_status`: `pending | processing | paid | rejected | failed` (UI: Awaiting transfer,
  In transfer, Paid, Rejected, Failed)
- `payout_method` (`manual | billplz`), `gateway_driver_version`, `gateway_environment`,
  `gateway_collection_id`, `gateway_ref`, `gateway_raw_status`
- `amount_sen` (int, snapshot), `rate_snapshot` (JSON: points_per_unit, rm_per_unit, settings
  version), `destination_type` (`ewallet | bank`), `bank_code` (our bank key, null for e-wallets)
- `claimed_by` (FK users, nullOnDelete), `claimed_at`, `claim_token` (UUID, new on every claim)
- `payout_reference`, `paid_at`, `paid_by` (FK users, nullOnDelete), `reject_reason`
- `refunded_at` + `refund_points_history_id` (unique): the single refund marker
- `operation_id` (UUID) with unique `(user_id, operation_id)` + `create_payload_hash`
  (canonical points + destination type + provider/bank key + normalised account, the same for a saved
  id and for raw input) + `source_payout_account_id` (nullable, no FK: snapshot of the saved id used,
  so a retry still matches after that saved destination was removed; X27)
- `needs_reconciliation` (bool) + `reconciliation_note`: set when the outcome is unknown
- `gateway_submission_state`: `reserved | submitted | accepted | unknown | confirmed_failure`

`cash_out_actions` (durable admin action log, X15): `id, redemption_id, action (claim|release|
paid|reject|resend), action_id (UUID, unique), payload_hash, claim_token, actor_id, result (JSON),
created_at`. The same `action_id` + same payload returns the stored result; same `action_id` +
different payload → 409.
- `user_name_snapshot`, `user_email_snapshot`; `user_id` FK changed to **nullOnDelete** (nullable)
- `telegram_message_id`, `provenance` (`live | legacy`)

Backfill: existing cash rows → `paid`, `manual`, `payout_reference='LEGACY'`,
`provenance='legacy'`, `paid_at=created_at`, `amount_sen` from `cash_amount_rm`.

`points_history.type` enum + `refund`.

`user_payout_accounts`: `id, user_id (cascade), destination_type, provider (e-wallet name or bank
key), account, last_used_at,
timestamps`, unique `(user_id, destination_type, provider, account)`; max 5 checked under the user-row lock.

`app_settings`: `key` primary, `value` JSON, `version` int, timestamps. Key `cash_out`:
`points_per_unit, rm_per_unit, min_points, daily_max_sen (5000), payout_method, confirmed`
(false until the admin saves once). No silent import of a missing file in production.

`cash_out_notifications`: `id, redemption_id, channel (telegram|email), event (created|paid|
rejected|failed), status (pending|sent|failed), attempts, last_error, sent_at`.

E-wallet providers stored as display names, same four as today (`Touch 'n Go eWallet`,
`ShopeePay`, `GrabPay`, `Boost`), so old rows stay compatible; for banks `ewallet_provider` holds
the bank display name and `bank_code` our key (one config list of banks: key, display name,
popular flag, later the Billplz bank code). E-wallet accounts normalised to mobile `601XXXXXXXX`
(`^601[0-9]{8,9}$`, accepts `12-345 6789`, `0123456789`, `60123456789`). Bank account numbers:
digits only, 6–20 digits (exact length per bank not enforced). The user sees bank accounts masked;
the admin detail and the admin Telegram message show them in full.

### 6.2 Service and transitions

All logic in **`CashOutService`**; controllers only validate and call it. Money in integer sen.

| From | Action | To | Who |
|---|---|---|---|
| — | create (manual) | `pending` | user |
| — | create (billplz) | `processing` + `reserved`, committed **before** the gateway call | user |
| `pending` | start transfer (claim) | `processing` + new `claim_token` | admin |
| `pending` | reject | `rejected` + refund | admin |
| `processing` (manual) | paid `{reference, claim_token}` | `paid` | holder of the current token |
| `processing` (manual) | release `{claim_token}` (no money sent) | `pending` | holder of the current token, confirm |
| `processing` (manual) | mark "needs check" `{claim_token}` (outcome unsure) | stays `processing`, `needs_reconciliation` | holder of the current token |
| `processing` (billplz) | verified gateway result | `paid` / `failed` + refund | gateway only |
| `processing` (manual) + `needs_reconciliation` | resolve `{claim_token, action_id}`: paid `{reference}` or release after checking the bank | `paid` / `pending` | holder of the current token |
| `processing` (billplz) + `needs_reconciliation` | only a verified settlement, or a confirmed final failure / non-submission | `paid` / `failed` + refund | gateway path only, never back to `pending` |
| anything else | any | 409 + current state | — |

Reject is only possible from `pending`, and only for manual requests. A Billplz request can
never be released, rejected or reopened by an admin (X19). A claimed request must be released first, so "no money
sent" is a deliberate step and never a checkbox on a reject (X12). If the admin is unsure whether
money moved, he uses "needs check" and the claim stays until he has looked at his bank.

- **Lock order (X13):** every mutation that touches points takes the **user row first, then the
  redemption row**, inside one transaction, and re-reads state after acquiring the locks. This
  covers create, refund, and account deletion.
- **Create** under the user-row lock: first look up `(user_id, operation_id)`. Found + same
  `create_payload_hash` → return the original result (even if settled, before any settings or
  balance check). Found + different hash → 409. Not found → check settings version (stale → 409,
  frontend asks to reconfirm), balance, active request, today's total (KL time, pending +
  processing + paid, live only), 5-account cap, then debit, redemption row, ledger row,
  notification rows.
- **Admin actions** carry an `action_id` and, for claimed actions, the current `claim_token`.
  Stale token (old tab, after release/reclaim) → 409. Same `action_id` + same payload → stored
  result, so a retried Paid with the same reference succeeds after a lost response; a different
  reference → 409. Every action writes `cash_out_actions` and the admin audit log.
- **Refund** = status + increment exactly `points_spent` + ledger `refund` row +
  `refund_points_history_id`, one transaction, user lock first.
- **Account deletion** locks the user row, checks for pending/processing cash-outs (refuse if any)
  and deletes in the same transaction; afterwards payout rows survive with the name/e-mail snapshot.
- **`due_at`** is computed in the backend and returned by the API (overdue = now > due_at).

### 6.3 API

User (Sanctum, all refuse `via_kiosk_token`):
- `GET /user/cash-out/config`: rate, min, daily max, remaining today, active request, providers,
  settings version, `open` (false until confirmed in production).
- `GET /user/payout-accounts`, `DELETE /user/payout-accounts/{id}`.
- `POST /user/redeem` (extended, see 6.2). Response says "request received", never "sent".
- `GET /user/redemptions`: cash rows only, status, amount, provider, masked account, reference,
  reason, `paid_at`, `due_at`.
- Voucher history (`/user/reward-redemptions`) filters out cash rows.

Admin:
- `GET /admin/cash-outs?status=` (pending oldest first; processing shows who claimed; failed and
  unknown in their own tab) + summary (waiting, paid this month excluding legacy, overdue).
- `GET /admin/cash-outs/{id}`, `POST …/{id}/claim`, `…/release`, `…/paid {reference}`,
  `…/reject {reason_code, reason_text?}`, `…/refresh-status` (billplz), `…/resend-notification`.
- `GET/PUT /admin/cash-out-settings` (old `/admin/cash-redeem-settings` kept as alias for now).
- Admin redemption list/export: vouchers only, or cash rows with masked accounts.

### 6.4 Notifications

Rows in `cash_out_notifications` are written inside the transaction and sent **after commit**,
with a 5 s timeout; failures are stored, never turned into an error response. Admin can Resend.
Each step is its own row (Telegram send, Telegram edit, Telegram reply, e-mail), so a retry only
repeats the failed step (X17). Sends for one redemption are serialised (lock the redemption's
notification rows) and **re-read the latest state** right before sending or editing. The first
stored `message_id` is canonical; if a stale "Awaiting" send finishes after a newer state, it is
edited to the latest state at once. The admin UI shows "Paid" plus the e-mail status
(sent / pending / failed + Resend), never "e-mail sent" unless it was.
- Telegram (`TELEGRAM_BOT_TOKEN`, `TELEGRAM_ADMIN_CHAT_ID`, no-op if missing): new request =
  `sendMessage` HTML (all user text escaped, number and amount in `<code>`), URL button
  `FRONTEND_URL/admin?tab=cashout&id={id}` (the page still requires admin login and returns to
  the URL after login). Paid / Rejected / Failed = `editMessageText` + reply. If `message_id` is
  missing (first send failed), send a fresh message with the latest state.
- E-mail to the user on Paid, Rejected and Failed, in `preferred_language`.

### 6.5 Frontend, user (`UserSettingsView.vue`)

As in `user-flow-v4` and `saved-numbers-v3`, with fixes: "All" = largest valid multiple within
balance and daily allowance; chips disabled when not valid; example numbers consistent with the
rate. "Add" has the E-wallet | Bank account switch (`bank-option.html`); bank picker with search,
popular banks first, then A–Z. Status words: Awaiting transfer / In transfer / Paid / Rejected / Failed. If cash-out is not
open yet or a request is active or the daily limit is reached, say so before the form. EN/MY/ID.

### 6.6 Frontend, admin (`AdminView.vue`)

As in `admin-queue-v3`: Cash-out menu with count, tabs Awaiting / In transfer / **Needs check** /
Paid / Rejected / Failed, summary, oldest first, Copy buttons ("✓ Copied"), overdue tag (icon +
text + colour). Detail sheet: provider, number, amount, name-check hint, **Reject** (only while
awaiting) and **Start transfer**. The "How to pay" line and the Copy buttons become active **only
after the claim succeeded**; if the claim response is lost, the page fetches the request and
offers "Resume transfer" for the holder's claim. Then **Mark as paid** (reference required),
**Release (no money sent)**, or **Not sure, needs check**. After a reload the claim is resumed,
never silently dropped. Other tabs refresh and show "In transfer by Adi" with actions disabled. Empty state. Settings card:
rate, min, daily max, payout method (Billplz only offered when not production and env is set),
and the one-time "confirm rate" that opens cash-out.

### 6.7 Billplz adapter (sandbox, never production)

`PayoutGateway` (versioned adapter): `submit(command)`, `fetchStatus(identity)`,
`verifyAndParseCallback(payload)`. Command = operation id, sen, currency, destination (type + provider/bank + account),
recipient metadata, environment. Result = `accepted | confirmed_failure | unknown` + external id +
raw status. `ManualGateway` and `BillplzV5Gateway` / later `BillplzV6Gateway`.
- The local request (with `operation_id`, `gateway_submission_state=reserved`) is committed
  **before** any network call; no payout call inside a retried transaction. Unknown outcome
  (timeout, 5xx) → `unknown`, stays `processing` with points reserved, `needs_reconciliation`.
- **No lookup by our own reference is assumed** (X16): the documented Get Payment Order routes need
  Billplz's order ID. If the process dies before `gateway_ref` is saved, the request stays
  `processing` + `needs_reconciliation`, shown in the **Needs check** tab, and the admin reconciles
  in the Billplz dashboard. Never an automatic resubmit or refund.
- Callback `POST /api/billplz/payment-order-callback`: verify HMAC-SHA512, then match id,
  collection, amount, destination with the stored request. A callback that arrives before
  `gateway_ref` is stored is correlated by our reference only if the callback carries it (verify);
  otherwise it is stored and flagged. A later submit response never overwrites a settled state.
  Duplicate valid callbacks are acknowledged without side effects; conflicting terminal results
  are flagged.
- V6 (e-wallets) needs `name`, `email`, `resident`, `dnt_collection_id`, `bank_code`
  (the e-wallet) and account number, and has extra intermediate statuses (map to processing). Where recipient
  name and residency come from is **open until the real account**; no silent name field.
  Unverified V6 mappings stay disabled. Verify Billplz deduplication of our reference.
- **Sandbox isolation (X18):** the Billplz driver refuses to run when `APP_ENV=production` **and**
  when the DB host is the live TiDB host; sandbox requests are only created for users flagged
  `is_test` on a local DB, so they can never debit a real user or appear in real history.
  Tests prove both refusals.

## 7. Testing

Backend (PHPUnit): happy paths (create, claim, paid, reject + refund, release); min / multiple /
balance / one active / RM 50 daily across KL midnight; settings version stale → 409; same
`operation_id` → same result; second admin action → 409; two tabs claiming; saved accounts
(dedupe, max 5 across both types, 6th without saving, delete own only); bank: known bank key
only, 6–20 digits, masked for the user, full for admin; kiosk token 403 on every route; deletion
refused while active, payout rows survive deletion; enum `refund`; legacy backfill excluded from
totals; voucher views exclude cash rows; production closed until rate confirmed; Telegram/e-mail
with `Http::fake` / `Mail::fake` (send, edit, reply, failure stored, resend, escaping);
Billplz: checksum valid/invalid, status mapping, unknown outcome, duplicate and conflicting
callbacks, callback before response. Concurrency tests on local MySQL (TiDB-compatible).
Failure cases (X12–X18): stale same-admin tab after release/reclaim; tab closed after paying but
before Paid (claim stays, "needs check"); lost create response and lost Paid response (retry
returns the stored result); retry after a settings change; same operation_id with a different
payload; creation vs deletion and refund vs creation in parallel; timeout after gateway acceptance;
process death before `gateway_ref` is saved; notification race (stale Awaiting after Paid);
partial Telegram success (edit ok, reply failed); production and live-DB refusal of the sandbox
driver; admin release / reject / reopen refused on a Billplz request; reconciliation with a stale
claim token refused (X19).
Frontend (Vitest): phone normalise/validate, bank account digits + bank search, chips and "All", status labels, due/overdue display.
Manual on localhost at laptop and phone widths.

## 8. Rollout

Local DB dry run → tests green → push → Render env (`TELEGRAM_BOT_TOKEN`,
`TELEGRAM_ADMIN_CHAT_ID`) → migrations on TiDB → admin saves the rate (opens cash-out) →
live RM 1 test per e-wallet, one Maybank-to-Maybank and one other-bank transfer to Adi's own accounts → Telegram, e-mail, edit + reply checked.

## 9. Out of scope, noted

`reward_config.json` (points per item) and the compactor / platform settings files reset on deploy
too. Separate fix.

## 10. Open items

- Final rate (with Prof K). Local file: 100 pts = RM 1. Plastic bottle = 15 pts.
- Future Billplz account owner (Arfa Prima or DSME), and V6 recipient name / residency source.

## 11. Calls Claude made (please check)

- Telegram and admin texts in English; user texts in three languages.
- Daily limit counts pending + processing + paid (live rows only), KL time.
- Settings in `app_settings` with a version number; old file not imported in production.
- Admin may reject a claimed request only after confirming no money was sent.

## 12. Left to the builder

File/class names, migration order, Vue component split, i18n keys, sheet animation (respect
reduced motion), whether `/user/cash-out/config` replaces the old rate endpoint.
