import { isKioskFlowRoute, KIOSK_ENTRY_ROUTE_NAMES } from '@/utils/kioskFlow'
import { createRouter, createWebHashHistory } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import { setKioskToken } from '@/services/api'
import { leaveKioskFlow } from '@/utils/authIdentity'
import { isDemoMachine } from '@/utils/demoMachine'
import { redirectLegacyRewardHistory } from '@/utils/accountViews'

// The per-code kiosk lookup confirms an active demo machine (fails closed).
// Role-filtered phone discovery intentionally cannot bootstrap these routes.
async function demoMachineGuard(to) {
  const machineCode = to.params.machineCode
  if (await isDemoMachine(machineCode)) return true
  return { name: 'demo-kiosk-landing', params: { machineCode } }
}

// Views (lazy-loaded — each becomes its own chunk, fetched only when visited)
const LandingView        = () => import('@/views/LandingView.vue')
const LoginView          = () => import('@/views/LoginView.vue')
const RegisterView       = () => import('@/views/RegisterView.vue')
const DashboardView      = () => import('@/views/DashboardView.vue')
const ScanView           = () => import('@/views/ScanView.vue')
const RvmSessionView     = () => import('@/views/RvmSessionView.vue')
const SessionSummaryView = () => import('@/views/SessionSummaryView.vue')
const AdminView          = () => import('@/views/AdminView.vue')
const CashOutView = () => import('@/views/CashOutView.vue')
const UserSettingsView   = () => import('@/views/UserSettingsView.vue')
const ActivityView       = () => import('@/views/ActivityView.vue')
const SessionConnectedView = () => import('@/views/SessionConnectedView.vue')
const RewardsView        = () => import('@/views/RewardsView.vue')
const VoucherHistoryView = () => import('@/views/VoucherHistoryView.vue')
const CashOutHistoryView = () => import('@/views/CashOutHistoryView.vue')
const NotFoundView       = () => import('@/views/NotFoundView.vue')
const KioskLandingView      = () => import('@/views/KioskLandingView.vue')
const DemoKioskSessionView  = () => import('@/views/DemoKioskSessionView.vue')
const KioskQrView           = () => import('@/views/KioskQrView.vue')
const GoogleCallbackView    = () => import('@/views/GoogleCallbackView.vue')
const WelcomeView           = () => import('@/views/WelcomeView.vue')
const GoodbyeView           = () => import('@/views/GoodbyeView.vue')
const VoucherView           = () => import('@/views/VoucherView.vue')
const PrivacyView           = () => import('@/views/PrivacyView.vue')

const routes = [
  // ── Kiosk routes (RVM machine side — no auth required) ──────────────────
  {
    path: '/kiosk/:machineCode',
    name: 'kiosk-landing',
    component: KioskLandingView,
    meta: { title: 'Ultra RVM Kiosk' },
  },
  {
    path: '/kiosk/:machineCode/qr',
    name: 'kiosk-qr',
    component: KioskQrView,
    meta: { title: 'Scan QR - Ultra RVM Kiosk' },
  },
  {
    path: '/kiosk/:machineCode/session',
    name: 'kiosk-session',
    component: RvmSessionView,
    meta: { title: 'Guest Recycling - Ultra RVM Kiosk' },
  },
  {
    path: '/kiosk/:machineCode/summary',
    name: 'kiosk-summary',
    component: SessionSummaryView,
    meta: { title: 'Session Summary - Ultra RVM Kiosk' },
  },

  {
    path: '/demo-kiosk/:machineCode',
    name: 'demo-kiosk-landing',
    component: KioskLandingView,
    meta: { title: 'Demo Kiosk' },
  },
  {
    path: '/demo-kiosk/:machineCode/qr',
    name: 'demo-kiosk-qr',
    beforeEnter: demoMachineGuard,
    component: KioskQrView,
    meta: { title: 'Scan QR - Demo Kiosk' },
  },
  {
    path: '/demo-kiosk/:machineCode/session',
    name: 'demo-kiosk-session',
    beforeEnter: demoMachineGuard,
    component: DemoKioskSessionView,
    meta: { title: 'Demo Session - Demo Kiosk' },
  },
  {
    path: '/demo-kiosk/:machineCode/summary',
    name: 'demo-kiosk-summary',
    component: SessionSummaryView,
    meta: { title: 'Session Summary - Demo Kiosk' },
  },

  // ── User (phone) routes ──────────────────────────────────────────────────
  {
    path: '/',
    name: 'landing',
    component: LandingView,
    meta: { title: 'Ultra RVM - Smart Recycling', guestOnly: true },
  },
  {
    path: '/login',
    name: 'login',
    component: LoginView,
    meta: { title: 'Login - Ultra RVM', guestOnly: true },
  },
  {
    path: '/auth/callback',
    name: 'google-callback',
    component: GoogleCallbackView,
    meta: { title: 'Signing in...' },
  },
  {
    // No requiresAuth: also used by the kiosk after a phone-scanned login,
    // where the kiosk's own browser session only holds a kiosk_token, not a
    // Sanctum session (see KioskQrView.vue's scanned-QR handler).
    path: '/welcome',
    name: 'welcome',
    component: WelcomeView,
    meta: { title: 'Welcome - Ultra RVM' },
  },
  {
    // No requiresAuth — same reasoning as /welcome above: reached from the
    // kiosk's End Session button for both guests and phone-logged-in users.
    path: '/thank-you',
    name: 'thank-you',
    component: GoodbyeView,
    meta: { title: 'Thank You - Ultra RVM' },
  },
  {
    path: '/register',
    name: 'register',
    component: RegisterView,
    meta: { title: 'Register - Ultra RVM', guestOnly: true },
  },
  {
    path: '/dashboard',
    name: 'dashboard',
    component: DashboardView,
    meta: { title: 'Dashboard - Ultra RVM', requiresAuth: true, showAppNav: true },
  },
  {
    path: '/activity',
    name: 'activity',
    component: ActivityView,
    meta: { title: 'Activity - Ultra RVM', requiresAuth: true, showAppNav: true },
  },
  {
    path: '/connected',
    name: 'session-connected',
    component: SessionConnectedView,
    meta: { title: 'Connected - Ultra RVM', requiresAuth: true },
  },
  {
    path: '/scan',
    name: 'scan',
    component: ScanView,
    meta: { title: 'Scan QR - Ultra RVM', requiresAuth: true },
  },
  {
    path: '/session',
    name: 'session',
    component: RvmSessionView,
    meta: { title: 'Recycling Session - Ultra RVM', requiresAuth: true },
  },
  {
    path: '/session/summary',
    name: 'session-summary',
    component: SessionSummaryView,
    meta: { title: 'Session Summary - Ultra RVM', requiresAuth: true },
  },
  {
    path: '/rewards',
    name: 'rewards',
    component: RewardsView,
    beforeEnter: redirectLegacyRewardHistory,
    meta: { title: 'Rewards - Ultra RVM', requiresAuth: true, showAppNav: true },
  },
  {
    // Rewards opens the catalogue directly; the old vouchers URL keeps working.
    path: '/rewards/vouchers', name: 'reward-vouchers', component: RewardsView,
    beforeEnter: to => redirectLegacyRewardHistory(to) || { path: '/rewards', query: to.query, replace: true },
    meta: { title: 'Vouchers - Ultra RVM', requiresAuth: true, showAppNav: true },
  },
  {
    path: '/rewards/vouchers/history', name: 'voucher-history', component: VoucherHistoryView,
    meta: { title: 'My vouchers - Ultra RVM', requiresAuth: true, showAppNav: true },
  },
  {
    path: '/cash-out/history', name: 'cash-out-history', component: CashOutHistoryView,
    meta: { title: 'Cash-out history - Ultra RVM', requiresAuth: true, showAppNav: true },
  },
  {
    path: '/cash-out',
    name: 'cash-out',
    component: CashOutView,
    beforeEnter: redirectLegacyRewardHistory,
    meta: { title: 'Cash out - Ultra RVM', requiresAuth: true, showAppNav: true },
  },
  {
    path: '/account',
    name: 'account',
    component: UserSettingsView,
    meta: { title: 'Account - Ultra RVM', requiresAuth: true, showAppNav: true },
  },
  {
    path: '/admin',
    name: 'admin',
    component: AdminView,
    meta: { title: 'Admin Panel - Ultra RVM', requiresAuth: true, requiresAdmin: true },
  },
  // Public: the QR on a redeemed reward opens this, so shops/admins can check it
  {
    path: '/voucher/:code',
    name: 'voucher',
    component: VoucherView,
    meta: { title: 'Voucher - Ultra RVM' },
  },
  // Public: linked from the Google OAuth consent screen
  {
    path: '/privacy',
    name: 'privacy',
    component: PrivacyView,
    meta: { title: 'Privacy Policy - Ultra RVM' },
  },
  {
    path: '/:pathMatch(.*)*',
    name: 'not-found',
    component: NotFoundView,
  },
]

const router = createRouter({
  history: createWebHashHistory(),
  routes,
  scrollBehavior: to => {
    return { top: 0 }
  },
})

// Navigation guards
router.beforeEach(async (to, from, next) => {
  const legacyHistory = redirectLegacyRewardHistory(to)
  if (legacyHistory) return next(legacyHistory)
  document.title = to.meta.title || 'Ultra RVM'

  const authStore = useAuthStore()
  // Callback adoption validates the existing per-tab attempt; it never begins
  // a replacement attempt that could displace a newer password/kiosk session.
  if (to.name !== 'google-callback' || !authStore.resumeGoogleAttempt(to.query.ticket, to.fullPath)) {
    authStore.setAuthContext(to.fullPath)
  }

  if (authStore.isLoggedIn && authStore.mustChangePassword
      && !(to.path === '/account' && to.query.view === 'password')) {
    return next({ path: '/account', query: { view: 'password' } })
  }

  // A kiosk screen always starts guest and waits for a QR scan — never
  // silently inherit a regular Bearer session left in this browser's
  // storage (e.g. from testing both the phone and kiosk flows on one
  // machine). Only the pre-scan entry points need this; kiosk-session and
  // kiosk-summary are reached solely via the legitimate scan flow afterward.
  if (KIOSK_ENTRY_ROUTE_NAMES.includes(to.name)) {
    authStore.suspendForKiosk()
  } else if (isKioskFlowRoute(from) && !isKioskFlowRoute(to)) {
    // Leaving the kiosk flow entirely (the /welcome and /thank-you transition
    // pages count as part of it) — restore this browser's own login (if any)
    // from storage, since suspendForKiosk() only cleared the in-memory state,
    // never localStorage itself.
    // Security #10: the kiosk grant goes first, so the restored login is never sent with it.
    leaveKioskFlow({ clearKioskToken: () => setKioskToken(null), rehydrate: () => authStore.rehydrate() })
  }

  if (to.meta.requiresAuth && !authStore.isLoggedIn) {
    return next({ name: 'login', query: { redirect: to.fullPath } })
  }

  if (to.meta.guestOnly && authStore.isLoggedIn) {
    // Already logged in (e.g. the user trimmed /dashboard off the URL, or
    // scanned a kiosk QR that sends them through /login?redirect=...) —
    // skip the guest page and go where they were headed. Only same-app
    // paths are honored ('/x', never '//host'), so redirect can't be used
    // to bounce the user off-site.
    const redirect = to.query.redirect
    if (typeof redirect === 'string' && redirect.startsWith('/') && !redirect.startsWith('//')) {
      return next(redirect)
    }
    return next({ name: 'dashboard' })
  }

  if (to.meta.requiresAdmin && !authStore.isAdmin) {
    // The cached rvm_user (and its role) is only ever refreshed on the
    // Dashboard/Settings pages mounting — a browser that's been sitting
    // logged in since before an admin promoted this user still has the old
    // role cached, so a direct /admin visit would wrongly bounce them to
    // /dashboard. Re-check against the server once before deciding, instead
    // of trusting a role that may be stale.
    if (authStore.token) {
      await authStore.fetchMe()
    }
    if (!authStore.isAdmin) {
      return next({ name: 'dashboard' })
    }
  }

  if (authStore.isLoggedIn && authStore.mustChangePassword
      && !(to.path === '/account' && to.query.view === 'password')) {
    return next({ path: '/account', query: { view: 'password' } })
  }
  next()
})

export default router
