# Cash-out UI polish (after the first live test, 29 Nov 2026)

## Intent

Adi tested the live cash-out (deployed 29 Nov, main 429bbd0) and found it hard to use and hard to find.
Fix the user-side experience before the SWCorp demo: let users choose their own amount, tell them when
the money was sent, make destination icons consistent, make cash-out easy to find, and make toasts look
right. Rate stays 100 pts = RM1.00, min 500 pts (RM5), RM50/day.

## Goals

1. Amount: users type their own RM amount; preset chips are shortcuts only.
2. In-app notice when a cash-out is Paid, Rejected or Failed.
3. All destination icons look the same (same tile size/shape).
4. Cash-out has its own page, reachable from Home, Rewards and Account.
5. One toast style app-wide that follows ui-ux-pro-max (no emoji icons).
6. Admin detail no longer says "Email: sent" while live mail goes to the log.

## Non-goals

- Real e-mail delivery (deferred: needs Brevo or an own domain + Resend; Render free blocks SMTP).
- Push notifications, a notification inbox, or a server-side "seen" flag (Adi chose device storage).
- Billplz / automatic payout. Any change to rates, limits or money paths.

## Anti-goals

- Any change to how points are debited, refunded or validated on the server.
- A chip or input that lets the user submit an amount the server will reject without saying why first.

## Constraints

- Frontend Vue 3 + vue-i18n (en / my / id). Tests are pure-util Vitest (no component mounting).
- Backend change limited to `CashOutNotifier` (no migration), so the deploy needs no write gate.
- RVM UI changes are audited against ui-ux-pro-max (touch >= 44 px, labels, contrast, SVG icons).
- Kiosk-token sessions must not reach cash-out (backend already refuses; the new page must not break that).

## Approaches considered

- Entry point: (A) own page `/cash-out` + 3 entries, (B) tab inside Rewards, (C) Home CTA into the
  Account view. **Adi picked A**: shareable link, cash-out is visible where users look for value
  (Home balance, Rewards) and still in Account.
- "Seen" state for the in-app notice: (A) device storage, (B) server column + migration + backend deploy.
  **Adi picked A**: frontend-only; the cost is that a second device shows the notice once more.
- Amount, icons, toast: one sensible way each (below).

## Design

1. **Amount** (`CashOutForm`, `utils/payout.js`)
   - Labelled RM input (`inputmode="decimal"`), helper line "Minimum RM5 · max today RM50 · = 1,200 pts".
   - Points derived as today (`pointsForSen`, rounded up to whole units), so the shown RM equals what the
     server records (X36 rule kept).
   - Inline errors next to the field: below minimum, above balance, above today's allowance, not a whole unit.
   - Chips RM5 / RM10 / All. A chip is **hidden** (not greyed) when it is below min_points or above
     balance or allowance; "All" = largest valid amount. Fixes today's bug: chips ignore min_points.
2. **In-app notice** (new util + Home card + red dot)
   - Source: `GET /user/redemptions` (has status, paid_at, payout_reference, reject_reason). Live rows only.
   - Show the newest settled item (`paid`, `rejected`, `failed`) whose `id:status` is not yet seen.
     Card on Home: "RM5 sent to ShopeePay •••9008 · ref 123456" / "RM5 returned as 500 pts · reason".
     Dismiss (X) or opening `/cash-out` marks it seen. Red dot on the Home cash-out button and on the
     Account menu row while unseen.
   - Seen keys in localStorage per user id (`rvm_cashout_seen_<userId>`).
3. **Icons** (`ProviderLogo`): every destination is a 40×40 white tile, 10 px radius, 1 px border, logo
   centred and scaled to fit; bank keeps the building icon in the same tile. Boost keeps its brand red tile.
4. **Entry points**: new route `/cash-out` (auth required, same guard as `/account`) hosting the form,
   status and history. Entries: button "Cash out to e-wallet" in the Home points card, a top card
   "Turn points into cash" on Rewards, and the existing Account menu row (now links to `/cash-out`).
5. **Toast** (`App.vue`): Phosphor SVG icon (check / warning), tinted background per type, thin shadow,
   sits above the bottom nav and safe area, max width on desktop, close button (44 px target), auto-hide
   ~4 s, `role="status"` (error: `role="alert"`), reduced-motion respected.
6. **Admin "Email" label**: when `config('mail.default') === 'log'`, `CashOutNotifier` does not queue the
   e-mail step; the detail sheet shows "Email: not active" instead of "sent". Tests: mailer log → no mail
   row; other mailers unchanged.

## Left to the builder

Exact copy in en/my/id, spacing tokens, icon choice within Phosphor, where the red dot sits on small
screens, and test cases for the new amount and notice utils.
