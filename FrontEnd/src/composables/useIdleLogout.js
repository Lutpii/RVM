import { onUnmounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import { isKioskFlowRoute } from '@/utils/kioskFlow'
import { IDLE_ACTIVITY_STORAGE_KEY, readIdleActivity, clearIdleActivity } from '@/utils/idleActivity'

import { createIdleClock, IDLE_TIMEOUT_MS } from '@/utils/idleClock'
// Avoid writing to localStorage on every mousemove — only the elapsed-time
// resolution actually matters for a 30-minute timeout.
const ACTIVITY_WRITE_THROTTLE_MS = 5000
const ACTIVITY_EVENTS = ['mousemove', 'mousedown', 'keydown', 'touchstart', 'scroll']

// Called once per component tree (from App.vue) — arms/disarms itself as the
// user logs in/out or enters/leaves the kiosk flow, so callers don't need to
// think about when it's active.
export function useIdleLogout(showToast) {
  const auth = useAuthStore()
  const route = useRoute()
  const router = useRouter()
  const { t } = useI18n()

  let armed = false
  let expiring = false

  async function expire(endedElsewhere = false) {
    // Re-entrancy guard: the backend enforces the same idle timeout on its
    // own clock (EnforceIdleTimeout middleware) and can 401 the /auth/logout
    // call below via the global axios interceptor, which does its own hard
    // `window.location.hash = '/login'` redirect concurrently with this
    // function's — without this guard the two races and nests a `redirect`
    // query inside itself (?redirect=/login?redirect=/dashboard).
    if (expiring) return
    expiring = true
    disarm()
    if (endedElsewhere) auth.clearAuth()
    else await auth.logout()
    clearIdleActivity()
    // Ended in another tab (logout there or its idle expiry): neutral wording, not "inactivity".
    showToast?.(t(endedElsewhere ? 'auth.signedOutElsewhere' : 'auth.sessionExpired'), endedElsewhere ? 'success' : 'error')
    if (route.name !== 'login') {
      router.push({ name: 'login', query: { redirect: route.fullPath } })
    }
    expiring = false
  }

  const clock = createIdleClock({
    timeoutMs: IDLE_TIMEOUT_MS,
    throttleMs: ACTIVITY_WRITE_THROTTLE_MS,
    readLast: readIdleActivity,
    writeLast: ts => localStorage.setItem(IDLE_ACTIVITY_STORAGE_KEY, String(ts)),
    onExpire: expire,
  })
  const onActivity = () => clock.activity()
  const onVisible = () => { if (document.visibilityState === 'visible') clock.resume() }
  const onPageShow = () => clock.resume()
  // Re-check storage when the event is handled: a delayed removal event must not wipe a newer login.
  const onStorage = event => {
    if (event.storageArea !== localStorage || event.newValue !== null) return
    if (event.key !== 'rvm_token' && event.key !== null) return
    if (localStorage.getItem('rvm_token')) return
    expire(true)
  }

  function attachListeners() {
    ACTIVITY_EVENTS.forEach((evt) => window.addEventListener(evt, onActivity, { passive: true }))
    document.addEventListener('visibilitychange', onVisible)
    window.addEventListener('pageshow', onPageShow)
    window.addEventListener('storage', onStorage)
  }

  function detachListeners() {
    ACTIVITY_EVENTS.forEach((evt) => window.removeEventListener(evt, onActivity))
    document.removeEventListener('visibilitychange', onVisible)
    window.removeEventListener('pageshow', onPageShow)
    window.removeEventListener('storage', onStorage)
  }

  function arm() {
    if (armed) return
    armed = true
    attachListeners()
    clock.start()
  }

  function disarm() {
    if (!armed) return
    armed = false
    detachListeners()
    clock.stop()
  }

  // The kiosk flow (a physical machine's own browser) authenticates guests
  // and phone-scanned users differently and must never be idle-logged-out
  // out from under the hardware — see router/index.js's suspendForKiosk/
  // rehydrate handling for the same distinction.
  watch(
    [() => auth.isLoggedIn, () => route.path, () => route.name, () => route.query?.redirect],
    ([loggedIn]) => {
      if (loggedIn && !isKioskFlowRoute(route)) arm()
      else disarm()
    },
    { immediate: true }
  )

  onUnmounted(disarm)
}
