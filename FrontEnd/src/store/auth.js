import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api, { registerClearAuth, registerPasswordRequired, identityGuard } from '@/services/api'
import { resetIdleActivity, clearIdleActivity } from '@/utils/idleActivity'
import { pointBalance } from '@/utils/pointIntegers'

function checkedUser(data) {
  if (!data) return null
  return {...data,total_points:pointBalance(data.total_points ?? 0),demo_total_points:pointBalance(data.demo_total_points ?? 0)}
}
function cachedUser() {
  try { return checkedUser(JSON.parse(localStorage.getItem('rvm_user') || 'null')) }
  catch { return null }
}

export const useAuthStore = defineStore('auth', () => {
  const user  = ref(cachedUser())
  const token = ref(localStorage.getItem('rvm_token') || null)

  const isLoggedIn = computed(() => !!token.value && !!user.value)
  const effectiveRole = computed(() => user.value?.account_role ?? user.value?.role)
  const isAdmin = computed(() => effectiveRole.value === 'admin')
  const isDemo = computed(() => effectiveRole.value === 'demo')
  const displayBalance = computed(() => (isDemo.value ? user.value?.demo_total_points : user.value?.total_points) ?? 0)
  const mustChangePassword = computed(() => user.value?.must_change_password === true)

  function saveUser(userData) {
    userData = checkedUser(userData)
    user.value = userData
    localStorage.setItem('rvm_user', JSON.stringify(userData))
    // Server snapshots replace cached values, including lower balances after a debit/reset.
    for (const [currency, field] of [['real', 'total_points'], ['demo', 'demo_total_points']]) {
      localStorage.setItem(`rvm_points:${userData.id}:${currency}:v2`, JSON.stringify(userData[field]))
    }
    localStorage.removeItem(`rvm_pts_${userData.id}`)
  }

  function setAuth(userData, tokenValue) {
    identityGuard.bump()
    saveUser(userData)
    token.value = tokenValue
    localStorage.setItem('rvm_user', JSON.stringify(userData))
    localStorage.setItem('rvm_token', tokenValue)
    api.defaults.headers.common['Authorization'] = `Bearer ${tokenValue}`
    // A fresh session is "active right now" regardless of whatever idle-clock
    // timestamp (or none at all) was left over from before — otherwise a
    // stale value can make useIdleLogout think 30+ minutes already passed
    // and force-expire the session the instant it arms.
    resetIdleActivity()
  }

  // Used when entering the kiosk flow (see router/index.js) — a kiosk screen
  // must never inherit a regular Bearer session left in this browser's
  // storage (e.g. from testing both the phone and kiosk flows on one
  // machine). Unlike clearAuth(), this never touches localStorage: it only
  // clears this tab's in-memory/axios state, so a real user's own login is
  // untouched if they navigate back to their own dashboard.
  function suspendForKiosk() {
    identityGuard.bump()
    user.value  = null
    token.value = null
    delete api.defaults.headers.common['Authorization']
  }

  // Undoes suspendForKiosk() when navigating back out of the kiosk flow —
  // re-reads whatever this browser's own login (if any) is from localStorage,
  // since suspendForKiosk() never touched storage, only the reactive state.
  function rehydrate() {
    identityGuard.bump()
    const storedUser  = cachedUser()
    const storedToken = localStorage.getItem('rvm_token') || null
    user.value  = storedUser
    token.value = storedToken
    if (storedToken) {
      api.defaults.headers.common['Authorization'] = `Bearer ${storedToken}`
    }
  }

  function clearAuth() {
    identityGuard.bump()
    user.value  = null
    token.value = null
    localStorage.removeItem('rvm_user')
    localStorage.removeItem('rvm_token')
    delete api.defaults.headers.common['Authorization']
    clearIdleActivity()
  }

  async function login(credentials) {
    const res = await api.post('/auth/login', credentials)
    if (res.data.success) {
      setAuth(res.data.user, res.data.token)
    }
    return res.data
  }

  // Normally never calls setAuth() — OTP verification is mandatory before an
  // account is usable at all (see AuthController::register(), which
  // intentionally stopped issuing a token here). verifyOtp() below is what
  // actually starts the session, whether reached from the register or login
  // flow. EXCEPT: the backend includes a token when OTP is switched off by
  // policy (OTP_ENABLED=false, see AuthController::register()) — log straight
  // in then. A failed OTP delivery is a 503 with no token.
  async function register(data) {
    const res = await api.post('/auth/register', data)
    if (res.data.token) {
      setAuth(res.data.user, res.data.token)
    }
    return res.data
  }

  async function loginWithGoogle() {
    // Reached through the Vite dev proxy, which rewrites the Host header to
    // its own backend target — the backend can't infer a caller-reachable
    // address from that alone (e.g. a phone on the same hotspot), so this
    // browser's own known-good hostname is passed through explicitly.
    //
    // `origin` (scheme+host+port) lets the backend send the browser back to
    // wherever this login actually started — localhost, a LAN IP, a phone on
    // the hotspot — instead of one hardcoded FRONTEND_URL that only matches
    // whichever of those was true when .env was last edited. The backend only
    // honors this for a private-network/localhost origin (see
    // AuthController::sanitizeFrontendOrigin) — never a public one.
    const res = await api.get('/auth/google/redirect', {
      params: { host: window.location.hostname, frontend: window.location.origin },
    })
    if (res.data.url) {
      window.location.href = res.data.url
    }
  }

  // identifier is { phone } or { email } — whichever the account was
  // registered/verifying with (backend sends the OTP via WhatsApp for a
  // phone, email otherwise).
  async function sendOtp(identifier) {
    const res = await api.post('/auth/send-otp', identifier)
    return res.data
  }

  async function verifyOtp(identifier, otp) {
    const res = await api.post('/auth/verify-otp', { ...identifier, otp })
    if (res.data.success) {
      setAuth(res.data.user, res.data.token)
    }
    return res.data
  }

  async function logout() {
    try {
      await api.post('/auth/logout')
    } catch {}
    clearAuth()
  }

  async function fetchMe() {
    try {
      if (token.value) {
        api.defaults.headers.common['Authorization'] = `Bearer ${token.value}`
        const ticket = identityGuard.current()
        const res = await api.get('/auth/me')
        // Security #10: a kiosk scan, logout or login happened meanwhile; this answer is stale.
        if (!identityGuard.isCurrent(ticket)) return
        if (res.data.success) {
          saveUser(res.data.user)
        }
      }
    } catch {
      // 401 is already handled by the Axios interceptor (clears token + redirects).
      // For network errors, keep existing auth state so points are not lost.
    }
  }

  function updatePoints(newTotal, currency = 'real') {
    if (!user.value || !['real', 'demo'].includes(currency)) return
    try { newTotal = pointBalance(newTotal) } catch { return }
    const field = currency === 'demo' ? 'demo_total_points' : 'total_points'
    saveUser({ ...user.value, [field]: newTotal })
  }

  function requirePasswordChange() {
    if (user.value) saveUser({ ...user.value, must_change_password: true })
  }

  // Call only after the password endpoint confirms its successful update.
  function passwordChanged() {
    if (user.value) saveUser({ ...user.value, must_change_password: false })
  }

  // Initialize auth header on store creation
  if (token.value) {
    api.defaults.headers.common['Authorization'] = `Bearer ${token.value}`
  }

  // Register clearAuth so the Axios interceptor can clear Pinia state on 401
  registerClearAuth(clearAuth)
  registerPasswordRequired(requirePasswordChange)

  return {
    user, token, isLoggedIn, isAdmin, isDemo, displayBalance, mustChangePassword,
    login, register, loginWithGoogle, sendOtp, verifyOtp, logout, fetchMe, setAuth, clearAuth, suspendForKiosk, rehydrate, updatePoints, passwordChanged,
  }
})
