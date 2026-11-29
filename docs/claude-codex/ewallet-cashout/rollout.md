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
   The backup itself is taken in section 3 step 3, after the machines are paused (X78). Before the
   deploy day, if possible, test the migrations once on a TiDB branch or a copy: the dry run below used local MySQL 8.0, and two steps differ on TiDB (`->change()` that
   makes `reward_redemptions.user_id` nullable, and dropping/re-adding its foreign key).
2. **Write down the current admin settings (X37).** The Render disk is wiped on deploy and the
   settings move from JSON files into `app_settings`. `settings:export-legacy` / `import-legacy` exist
   only on this branch, not on the live backend, and the free tier has no Render shell, so they cannot
   be used for this deploy. Instead, on the live admin page take a screenshot of every settings card:
   points per material, compactor limits, CO₂ factors and the old cash rate. They are re-entered in
   section 3 step 7, before the site reopens. The cash rate only pre-fills the new form; cash-out stays
   closed until the admin saves it.
3. **Render environment** (Dashboard → rvm-backend → Environment), paste yourself, never in git:
   - `TELEGRAM_BOT_TOKEN` = the @DSMEBOT token from BotFather
   - `TELEGRAM_ADMIN_CHAT_ID` = Adi's chat id (the one used in the test message)
   - check `FRONTEND_URL` = `https://rvm-eight.vercel.app` (the Telegram button links to
     `FRONTEND_URL/#/admin?tab=cashout&id=…`)
   - mail settings already exist (Resend); no change.
4. **Deploy backend and frontend together** (merge to `main` → Render + Vercel). The old frontend
   posts the old `/user/redeem` payload, which the new backend refuses. Section 3 puts the whole site
   in maintenance during the deploy, so neither old nor new frontend sends requests in between.
5. Agree the rate with Prof K before section 3 step 7. Local file today: 100 pts = RM 1.00;
   plastic bottle = 15 pts.

## 3. Deploy (with a write gate, X38)

Render keeps the OLD backend serving while the new container runs the migrations. A cash-out on the
old backend after the backfill (`2026_11_30_000007`) has scanned would debit points but never appear
in the new admin queue. The maintenance page alone is not enough (X52): it is checked only when a page
loads, so kiosks and tabs that are already open keep the old app and can still post a cash redeem, and
direct API calls are not affected at all. So the old backend itself must refuse cash redeems first.

1. **Close cash redeem on the OLD backend (the real write gate).** Take the section 2 step 2 screenshots
   first (they include the old cash rate). Then, on the live admin page, set the old cash setting
   **minimum points = 1000000** (the largest value the live backend accepts) and save. The old
   backend reads this file on every request, so from now on every cash redeem is refused with
   "minimum 1,000,000 points", from any tab, kiosk or direct call.
   - Check no one can pass it (TiDB SQL editor): `SELECT COUNT(*) FROM users WHERE total_points >= 1000000;`
     must be `0`.
   - Check it works: in a tab that was already open and logged in, try a cash redeem; it must be refused.
   - Write down the time you saved (`T`). A redeem that read the old minimum just before `T` may still
     finish later; this step stops every NEW one. Proving that the earlier ones are gone is done in
     step 6, after the old process no longer exists (X70).
   The new backend does not use this file, and its cash-out stays closed until the admin saves the new
   cash-out settings (step 7), so the gate holds through the whole deploy.
2. **Close the site.** On `main`, set `MAINTENANCE_ON = true` in `FrontEnd/src/utils/maintenance.js`,
   commit, push. The commit must change **only** `FrontEnd/`: Render auto-deploys `main` but its
   `rootDir: BackEnd` (`render.yaml`) skips pushes that change nothing in `BackEnd/` (checked 29 Nov: the
   frontend-only maintenance pushes `14939fe` and `4a18f53` started no Render deploy). A backend redeploy
   here would wipe the disk and with it the step 1 gate, so check Render → Events that no deploy started;
   if one did, redo step 1 after it is Live. Wait for Vercel, then open the site, the admin page and a kiosk link in a fresh tab:
   all must show "Under maintenance". This stops new page loads; kiosks that are already open keep
   running until step 3 pauses the machines.
3. **Pause the machines, then take the backup (X78).** A backup restored after a failed migration
   would erase every deposit made after it, so stop deposits before taking it.
   - Admin page → Machines: set **every** machine (Ultra RVM, Compactor, Composter) to **Inactive**.
     For Ultra RVM the old code then refuses new QR codes and new sessions (`QrController::generate`,
     `SessionController::start`). Other paths are covered by the checks below.
   - Wait until `SELECT COUNT(*) FROM recycling_sessions WHERE status = 'active';` is `0` (stale
     sessions expire on their own).
   - **Fingerprint the data (X84).** Timestamps are not enough: the scheduler's booth simulation can
     credit a real (non-demo) booth account with a back-dated `created_at`, and a tick already running
     when the machines are paused still finishes. So compare totals that change with every write,
     whatever its timestamp:
     ```sql
     SELECT (SELECT COUNT(*) FROM points_history)                     AS ledger_rows,
            (SELECT COALESCE(SUM(points_change), 0) FROM points_history) AS ledger_sum,
            (SELECT COALESCE(SUM(total_points), 0) FROM users)          AS balance_sum,
            (SELECT COUNT(*) FROM users)                                AS user_rows,
            (SELECT COUNT(*) FROM reward_redemptions)                   AS redemption_rows;
     ```
     Run it, wait two minutes, run it again. Repeat until two readings in a row are identical (a tick
     that was still running shows up as a difference). Then the writers are quiet.
   - **Take the backup now as a TiDB Cloud branch.** The cluster is on the Starter plan, which keeps only
     one automatic daily backup and has no manual backup (checked 29 Nov). A branch is a copy-on-write copy
     of the whole database at one point in time. TiDB Cloud → RVMDSME → Branches → **Create Branch**:
     parent = RVMDSME, include data up to = **current point in time**, name `pre-cashout-<date>`. Write
     down the time you click Create (`B`) and wait until the branch is Available. Then run the fingerprint
     once more on the main database; it must equal the quiet reading; keep it (`F_B`). (Free Starter
     also allows creating a branch from any time in the last 24 hours, so a branch at `B` can still be made
     later if needed. Limits: 5 branches per organisation, 10 GiB per branch.)
4. **Merge** `feat/cash-out` into `main` (Adi does this; commits have no co-author lines). Before
   pushing, check that `FrontEnd/src/utils/maintenance.js` on `main` still says `true` (the branch does
   not touch it, so the merge keeps `main`'s value). Push.
5. **Watch the Render deploy log:** the 10 migrations `2026_11_23_000001`, `2026_11_24_000001` and
   `2026_11_30_000001 … 000008` must say `DONE`. If one fails, stop, keep maintenance on and the machines
   Inactive, and follow section 6. Write down the time the deploy shows **Live**.
6. **Wait until the old process is gone, then check that no cash row was missed.** Render moves traffic
   to the new instance, sends `SIGTERM` to the old one 60 seconds later, and `SIGKILL` when the shutdown
   delay ends (default 30 seconds, maximum 300; this service does not set it)
   ([Render: zero-downtime deploys](https://render.com/docs/deploys)). So wait **6 minutes after Live**.
   (Render's pages do not say whether the free tier uses zero-downtime deploys; if it does not, the old
   instance stops before the new one starts, and the 6-minute wait is only more conservative.) Step 7
   can be done during this wait.
   After that no process running the old code exists: anything it committed is in the table, and any
   transaction it left open was rolled back by TiDB when its connection closed. The new code never
   writes a cash row without `payout_status` (only `CashOutService::create` writes cash rows, always
   `pending`).
   **Database-side check first (X73):** a COMMIT that the old process sent just before it died can still
   be finishing inside TiDB. In the TiDB Cloud SQL editor list transactions that started before Live:
   ```sql
   SELECT ID, START_TIME, STATE, DB FROM INFORMATION_SCHEMA.CLUSTER_TIDB_TRX WHERE START_TIME < '<Live time>';
   ```
   It must return no rows (repeat after a minute if it does). If this table is not available on our TiDB
   tier, use `SELECT ID, TIME, STATE, INFO FROM INFORMATION_SCHEMA.CLUSTER_PROCESSLIST;` and check that no
   connection has been open since before Live. Then run the count as a new, separate query (TiDB Cloud SQL
   editor):
   ```sql
   SELECT COUNT(*) FROM reward_redemptions WHERE ewallet_provider IS NOT NULL AND payout_status IS NULL;
   ```
   If it is not `0`, these are redeems that read the old minimum before `T` and committed after the
   backfill. Classify them the same way as the backfill (like every legacy row, no money was sent for
   them), then run the count again; it must be `0` before the site reopens. A count still above `0`
   after the fix means something else is writing: stop and investigate. **Run the same count again the
   next day** (and classify any row it finds the same way): nothing running today can write a cash row
   without `payout_status`, so a late commit, if any, can only show up there.
   ```sql
   UPDATE reward_redemptions r LEFT JOIN users u ON u.id = r.user_id
   SET r.payout_status = 'paid', r.payout_method = 'manual', r.destination_type = 'ewallet',
       r.payout_reference = 'LEGACY', r.provenance = 'legacy', r.paid_at = r.created_at,
       r.amount_sen = ROUND(r.cash_amount_rm * 100), r.user_name_snapshot = u.name, r.user_email_snapshot = u.email
   WHERE r.ewallet_provider IS NOT NULL AND r.payout_status IS NULL;
   ```
7. **Re-enter the settings while the site is still closed** (may overlap the step 6 wait). The public frontend is in maintenance,
   so use a local one: in `FrontEnd`, run `npm run dev` with `VITE_API_URL=https://rvm-backend-utw7.onrender.com/api` and open `https://localhost:5173` (local dev ignores the maintenance switch, and the
   backend's CORS allows that origin). Log in as admin. In **Points & machine settings**, enter the
   values from the screenshots (section 2 step 2) and compare each card. Machines stay Inactive (step 3)
   until step 8, so no deposit can earn default points before the cards are re-entered. Then do
   section 4 step 1
   (cash-out settings). If Edge refuses the local self-signed certificate (it did on 29 Nov), try
   another browser. Plain `http://` does not work: CORS only allows `https://localhost:5173` and
   `:4173`. The in-process scheduler may have stored defaults after the deploy; saving
   from the admin page overwrites them.
8. **Open the site,** only after the step 6 count is `0` and step 7 is done. First set every machine back to **Active** in the admin page (local frontend), then set `MAINTENANCE_ON = false`, commit, push, wait for Vercel.

## 4. After deploying

1. (Done in section 3 step 7, before reopening.) Admin → **Cash-out** → Cash-out settings: set points
   per unit, RM per unit, minimum points, daily maximum (RM 50) → **Save settings**. The notice must
   change to "Cash-out is open".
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
4. If a notification shows failed or pending in the detail sheet (also while a request is still
   Awaiting or In transfer), use **Resend**. It never changes the payout state.

## 5. What to watch in the first days

- Requests older than 1 working day show **Overdue** (Fri 15:00 → due Mon 15:00).
- Never pay a request that is not "In transfer by you". If unsure whether money moved, use
  **Not sure, needs check**, look at the bank, then resolve.

## 6. Rolling back

- Before any real cash-out exists: restore from the `pre-cashout-<date>` branch and redeploy the
  previous `main` commit. Restoring means pointing the backend at the branch: on the branch, Connect →
  Generate Password, then on Render set `DB_HOST`, `DB_USERNAME`, `DB_PASSWORD` (and `DB_DATABASE` if
  it differs) to the branch's values and redeploy the previous `main` commit. The branch then serves as
  the live database. (`php artisan migrate:rollback --step=10` also works, see dry run 8, but needs a
  shell, which the free Render plan does not have.)
  **Before restoring, check that nothing changed after the backup (X78, X84):** run the section 3
  step 3 fingerprint again on the main database and compare it with `F_B`. Identical: restore. Any difference blocks the
  restore until the changes are saved: download `points_history`, `reward_redemptions` and
  `users (id, total_points)` from the SQL editor, restore, then compare with the restored tables (rows
  whose `id` is missing, and users whose balance differs) and re-apply each difference (admin points
  adjustment, re-insert redemptions). A timestamp filter alone must not authorise a restore: the booth
  simulation can back-date its rows.
  Keep maintenance on and the machines Inactive until this is done.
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
