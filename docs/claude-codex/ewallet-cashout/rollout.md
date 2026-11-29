# Cash-out rollout runbook (manual payout)

Branch `feat/cash-out`. Spec `design.md` v4, plan `plan.md` (Tasks 1–10). Billplz is not part of
this rollout (separate plan, sandbox only).

`feat/cash-out` already contains `codex/admin-machines-redesign` (merged 29 Nov 2026). That branch
creates `app_settings` (`2026_11_24_000001`); cash-out's `2026_11_30_000001` now only adds the
`version` column to it.

## 1. What changes for users and admins

- Users cash out points to Touch 'n Go, ShopeePay, GrabPay, Boost or a Malaysian bank account.
  A request is **Awaiting transfer** until the admin pays it; the history shows Paid / Rejected.
- Admins get a **Cash-out** menu: Start transfer → pay in the Maybank app → Mark as paid with the
  bank reference (or Release / Needs check / Reject with refund). Telegram @DSMEBOT gets a message
  per request with an "Open in admin" button; Paid / Rejected edits it and replies.
- The cash rate lives in the database. **On the live site cash-out stays closed until the admin
  saves the Cash-out settings once.**
- The old fake "completed" cash rows become **Paid · LEGACY** (excluded from paid totals).

## 2. Before deploying

1. **Back up TiDB.** Render runs `php artisan migrate --force` on every container start
   (`BackEnd/docker/start.sh`), so the new migrations (`2026_11_23_000001`, `2026_11_24_000001`,
   `2026_11_30_000001 … 000008`) run on TiDB as soon as the backend deploys.
   Take a TiDB Cloud backup/export first. If possible, test the migrations once on a TiDB branch or
   a copy: the dry run below used local MySQL 8.0, and two steps differ on TiDB (`->change()` that
   makes `reward_redemptions.user_id` nullable, and dropping/re-adding its foreign key).
2. **Keep the current admin settings.** The Render disk is wiped on deploy and the settings now move
   from JSON files into `app_settings`. Before deploying, run `php artisan settings:export-legacy <path>`
   on the running backend and keep the file outside the container; after deploying, run
   `php artisan settings:import-legacy <path>`. Otherwise points, compactor limits and CO₂ factors fall
   back to their defaults. The old cash rate is imported as `cash_redeem_settings` and only pre-fills
   the cash-out settings form; cash-out stays closed until the admin saves.
3. **Render environment** (Dashboard → rvm-backend → Environment), paste yourself, never in git:
   - `TELEGRAM_BOT_TOKEN` = the @DSMEBOT token from BotFather
   - `TELEGRAM_ADMIN_CHAT_ID` = Adi's chat id (the one used in the test message)
   - check `FRONTEND_URL` = `https://rvm-eight.vercel.app` (the Telegram button links to
     `FRONTEND_URL/#/admin?tab=cashout&id=…`)
   - mail settings already exist (Resend); no change.
4. **Deploy backend and frontend together** (merge to `main` → Render + Vercel). The old frontend
   posts the old `/user/redeem` payload, which the new backend refuses.
5. Agree the rate with Prof K before step 4 below. Local file today: 100 pts = RM 1.00;
   plastic bottle = 15 pts.

## 3. Deploy

1. Merge `feat/cash-out` into `main`, push (Adi does this; commits have no co-author lines).
2. Watch the Render deploy log: the 10 migrations `2026_11_23_000001`, `2026_11_24_000001` and
   `2026_11_30_000001 … 000008` must say `DONE`.
   If one fails, stop and restore the backup (section 6).
3. Vercel builds the frontend automatically.

## 4. After deploying

1. Log in as admin → **Cash-out** → Cash-out settings: set points per unit, RM per unit, minimum
   points, daily maximum (RM 50) → **Save settings**. The notice must change to "Cash-out is open".
2. Live RM 1 tests to Adi's own accounts, one at a time (one active request per user):
   - [ ] Touch 'n Go  - [ ] ShopeePay  - [ ] GrabPay  - [ ] Boost
   - [ ] Maybank account (Maybank → Transfer → Maybank account)
   - [ ] Other bank account (Maybank → Transfer → other bank, DuitNow/instant)
   For each: user creates the request → Telegram message with "Open in admin" → button opens the
   request → Start transfer → pay in the Maybank app (note the exact menu names) → Mark as paid
   with the reference → check: user e-mail received, Telegram message edited to PAID and a reply
   sent, user history shows Paid with the reference, admin Paid tab and "Paid this month".
3. One reject test: create RM 1, Reject (reason "Name does not match") → points back, e-mail,
   Telegram edited to REJECTED.
4. If a notification shows failed in the detail sheet, use **Resend**.

## 5. What to watch in the first days

- Requests older than 1 working day show **Overdue** (Fri 15:00 → due Mon 15:00).
- Never pay a request that is not "In transfer by you". If unsure whether money moved, use
  **Not sure, needs check**, look at the bank, then resolve.

## 6. Rolling back

- Before any real cash-out exists: restore the TiDB backup and redeploy the previous `main`
  commit. (`php artisan migrate:rollback --step=10` also works, see dry run 8, but restoring the
  backup is safer on TiDB.)
- After real cash-outs exist: do not roll back the database; fix forward.

## 7. Dry run (Task 10), 29 Nov 2026

Separate local database `rvm_cashout_dryrun` (MySQL 8.0.30, Laragon), copied from the local dev
database `rvm_db` with mysqldump. Log: `.superpowers/sdd/cashout-plan/dryrun.log`.

| Step | Result |
|---|---|
| Rollback the 8 cash-out migrations (back to the live shape) | all 8 `DONE` |
| Pre-state | 4 cash rows, no `payout_status` column |
| `php artisan migrate` | all 8 `DONE` (000002 took 430 ms) |
| Backfill | 4 rows → `legacy · paid · LEGACY`, 950 sen in total |
| Voucher rows | 147 untouched (`payout_status` stays null) |
| `points_history.type` | `enum('earned','deducted','redeemed','refund')` |
| Rollback `--step=8` again, then migrate again | all `DONE`; still 4 legacy rows |

Not covered by the dry run: TiDB itself (see 2.1), Telegram with the real token (tested by hand
earlier with a test message), Resend e-mail to a real address.

## 8. Dry run after merging codex/admin-machines-redesign, 29 Nov 2026

Separate local database `rvm_merge_dryrun` (MySQL 8.0.30), copied from `rvm_db` and rolled back to the
live shape (no `app_settings`, no cash-out tables).

| Step | Result |
|---|---|
| `php artisan migrate` | 10 `DONE`: `2026_11_23_000001`, `2026_11_24_000001` (create `app_settings`), `2026_11_30_000001` (add `version`), `000002 … 000008` |
| `app_settings` columns | `key varchar(64)`, `value json`, `version int unsigned`, timestamps |
| Backfill | 4 rows → `paid · LEGACY`, 950 sen; 147 voucher rows untouched |
| Rollback `--step=10`, then migrate again | all `DONE`, same counts |
