import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api, { registerClearAuth, registerPasswordRequired, registerLanguageResolver, identityGuard } from '@/services/api'
import { effectiveLanguage, isLanguage, isKioskLanguageRoute, resolveStoredLanguage } from '@/utils/languagePreference'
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
  const routeContext = ref('')
  let activeAttempt = null
  let languageSave = null
  let profileRevision = 0
  let googleExchangeStarted = null
  const opaqueId = () => globalThis.crypto.randomUUID()
  const readSession = key => { try { return sessionStorage.getItem(key) } catch { return null } }
  function invalidateAuthAttempts() {
    identityGuard.bump()
    activeAttempt = null
    try { sessionStorage.removeItem('rvm_google_attempt') } catch { /* epoch change also revokes metadata */ }
    try { sessionStorage.setItem('rvm_auth_epoch', opaqueId()) } catch { /* OAuth refuses without durable metadata */ }
  }
  function setAuthContext(context) {
    if (context === routeContext.value) return
    invalidateAuthAttempts()
    routeContext.value = context
  }
  function beginAuthAttempt(context = routeContext.value) {
    setAuthContext(context)
    invalidateAuthAttempts()
    activeAttempt = { attemptId: opaqueId(), generation: identityGuard.current(), routeContext: context }
    return activeAttempt
  }
  function isAuthAttemptCurrent(ticket, context = routeContext.value) {
    return !!ticket && activeAttempt?.attemptId === ticket.attemptId && ticket.routeContext === context
      && context === routeContext.value && identityGuard.isCurrent(ticket.generation)
  }
  const languageRoute = () => {
    const [path, search] = routeContext.value.split('?')
    return { path, name: path === '/welcome' ? 'welcome' : path === '/thank-you' ? 'thank-you' : undefined,
      query: Object.fromEntries(new URLSearchParams(search || '')) }
  }
  registerLanguageResolver(() => effectiveLanguage({ route: languageRoute(), user: token.value ? user.value : null }))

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

  function setAuth(userData, tokenValue, ticket) {
    if (ticket && !isAuthAttemptCurrent(ticket)) return false
    if (ticket) { identityGuard.bump(); ticket.generation = identityGuard.current() }
    else invalidateAuthAttempts()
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
    return true
  }

  // Used when entering the kiosk flow (see router/index.js) — a kiosk screen
  // must never inherit a regular Bearer session left in this browser's
  // storage (e.g. from testing both the phone and kiosk flows on one
  // machine). Unlike clearAuth(), this never touches localStorage: it only
  // clears this tab's in-memory/axios state, so a real user's own login is
  // untouched if they navigate back to their own dashboard.
  function suspendForKiosk() {
    invalidateAuthAttempts()
    user.value  = null
    token.value = null
    delete api.defaults.headers.common['Authorization']
  }

  // Undoes suspendForKiosk() when navigating back out of the kiosk flow —
  // re-reads whatever this browser's own login (if any) is from localStorage,
  // since suspendForKiosk() never touched storage, only the reactive state.
  function rehydrate() {
    invalidateAuthAttempts()
    const storedUser  = cachedUser()
    const storedToken = localStorage.getItem('rvm_token') || null
    user.value  = storedUser
    token.value = storedToken
    if (storedToken) {
      api.defaults.headers.common['Authorization'] = `Bearer ${storedToken}`
    } else delete api.defaults.headers.common['Authorization']
  }

  function clearAuth() {
    invalidateAuthAttempts()
    user.value  = null
    token.value = null
    localStorage.removeItem('rvm_user')
    localStorage.removeItem('rvm_token')
    delete api.defaults.headers.common['Authorization']
    clearIdleActivity()
  }

  async function authenticate(path, data, ticket = beginAuthAttempt()) {
    if (!isAuthAttemptCurrent(ticket)) return { stale: true, ticket }
    try {
      const res = await api.post(path, data, { identityGeneration: ticket.generation, authAttempt: true })
      if (!isAuthAttemptCurrent(ticket)) return { stale: true, ticket }
      if (res.data.success && res.data.token) setAuth(res.data.user, res.data.token, ticket)
      return { ...res.data, ticket, stale: false }
    } catch (error) {
      if (!isAuthAttemptCurrent(ticket)) return { stale: true, ticket }
      if (path === '/auth/login' && error.response?.status === 403 && error.response.data?.needs_verification) {
        return { ...error.response.data, ticket, stale: false }
      }
      throw error
    }
  }
  const login = (credentials, ticket) => authenticate('/auth/login', credentials, ticket)

  // Normally never calls setAuth() — OTP verification is mandatory before an
  // account is usable at all (see AuthController::register(), which
  // intentionally stopped issuing a token here). verifyOtp() below is what
  // actually starts the session, whether reached from the register or login
  // flow. EXCEPT: the backend includes a token when OTP is switched off by
  // policy (OTP_ENABLED=false, see AuthController::register()) — log straight
  // in then. A failed OTP delivery is a 503 with no token.
  const register = (data, ticket) => authenticate('/auth/register', { initial_language: resolveStoredLanguage(), ...data }, ticket)

  async function loginWithGoogle(ticket = beginAuthAttempt()) {
    if (!isAuthAttemptCurrent(ticket)) return { stale: true, ticket }
    const metadata = { ...ticket, epoch: readSession('rvm_auth_epoch') }
    if (!metadata.epoch) throw new Error('OAuth storage unavailable')
    sessionStorage.setItem('rvm_google_attempt', JSON.stringify(metadata))
    if (readSession('rvm_google_attempt') !== JSON.stringify(metadata)) throw new Error('OAuth storage unavailable')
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
      params: { host: window.location.hostname, frontend: window.location.origin, client_ticket: ticket.attemptId },
      identityGeneration: ticket.generation,
      authAttempt: true,
    })
    if (!isAuthAttemptCurrent(ticket)) return { stale: true, ticket }
    if (res.data.url) {
      window.location.href = res.data.url
    }
  }

  // Resuming never creates a new attempt. Only the tab that started OAuth can
  // adopt its callback after a full-page reload, and intervening work revokes it.
  function resumeGoogleAttempt(attemptId, context) {
    if (activeAttempt?.attemptId === attemptId && activeAttempt.routeContext === context && isAuthAttemptCurrent(activeAttempt)) return activeAttempt
    let stored
    try { stored = JSON.parse(readSession('rvm_google_attempt') || 'null') } catch { return null }
    if (!stored || stored.attemptId !== attemptId || !stored.epoch || stored.epoch !== readSession('rvm_auth_epoch')) return null
    if (activeAttempt && !isAuthAttemptCurrent(activeAttempt)) return null
    if (activeAttempt && activeAttempt.attemptId !== attemptId) return null
    identityGuard.bump()
    routeContext.value = context
    activeAttempt = { attemptId, generation: identityGuard.current(), routeContext: context }
    sessionStorage.removeItem('rvm_google_attempt')
    return activeAttempt
  }
  async function exchangeGoogle(code, ticket) {
    if (!isAuthAttemptCurrent(ticket) || googleExchangeStarted === ticket.attemptId) return { data: null, error: null, stale: true, ticket }
    googleExchangeStarted = ticket.attemptId
    try {
      const data = await authenticate('/auth/google/exchange', { code, client_ticket: ticket.attemptId }, ticket)
      return { data: data.stale ? null : data, error: null, stale: data.stale, ticket }
    } catch (error) { return { data: null, error, stale: !isAuthAttemptCurrent(ticket), ticket } }
  }

  async function saveLanguage(code, context = routeContext.value) {
    if (!isLanguage(code)) return { error: new Error('Invalid language') }
    return saveProfileChanges({ preferred_language: code }, context)
  }
  async function saveProfileChanges(data, context = routeContext.value) {
    const generation = identityGuard.current(), owner = user.value?.id
    if (!owner || !token.value || isKioskLanguageRoute(languageRoute()) || context !== routeContext.value) return { stale: true }
    if (languageSave) return { busy: true }
    const operation = { generation, owner, context }
    languageSave = operation
    const current = () => identityGuard.isCurrent(generation) && user.value?.id === owner && context === routeContext.value
    try {
      const res = await api.put('/user/profile', data, { identityGeneration: generation })
      if (!current()) return { stale: true }
      if (!res.data.success || !res.data.user) return { error: new Error('Profile save failed') }
      const changes = {}
      for (const field of ['name','preferred_language','theme_preference','avatar_icon']) {
        if (Object.hasOwn(data, field) && Object.hasOwn(res.data.user, field)) changes[field] = res.data.user[field]
      }
      if (Object.hasOwn(data, 'preferred_language') && !isLanguage(changes.preferred_language)) return { error: new Error('Invalid saved language') }
      saveUser({ ...user.value, ...changes })
      profileRevision += 1
      return { success: true }
    } catch (error) { return current() ? { error } : { stale: true } }
    finally { if (languageSave === operation) languageSave = null }
  }

  // identifier is { phone } or { email } — whichever the account was
  // registered/verifying with (backend sends the OTP via WhatsApp for a
  // phone, email otherwise).
  const sendOtp = (identifier, ticket) => authenticate('/auth/send-otp', identifier, ticket)

  const verifyOtp = (identifier, otp, ticket) => authenticate('/auth/verify-otp', { ...identifier, otp }, ticket)

  async function logout() {
    const previousToken = token.value
    clearAuth()
    const generation = identityGuard.current()
    try {
      await api.post('/auth/logout', {}, { identityGeneration: generation, headers: { Authorization: `Bearer ${previousToken}` } })
    } catch {}
    return { stale: !identityGuard.isCurrent(generation) }
  }
  async function logoutAll() {
    invalidateAuthAttempts()
    const generation = identityGuard.current()
    try {
      await api.post('/auth/logout-all', {}, { identityGeneration: generation })
      if (!identityGuard.isCurrent(generation)) return { stale: true }
      clearAuth()
      return { success: true }
    } catch (error) { return identityGuard.isCurrent(generation) ? { error } : { stale: true } }
  }

  async function fetchMe() {
    try {
      if (token.value) {
        if (languageSave?.generation === identityGuard.current()) return
        api.defaults.headers.common['Authorization'] = `Bearer ${token.value}`
        const ticket = identityGuard.current()
        const revision = profileRevision
        const res = await api.get('/auth/me')
        // Security #10: a kiosk scan, logout or login happened meanwhile; this answer is stale.
        if (!identityGuard.isCurrent(ticket) || revision !== profileRevision) return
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
    routeContext, beginAuthAttempt, isAuthAttemptCurrent, invalidateAuthAttempts, setAuthContext, resumeGoogleAttempt, exchangeGoogle, saveLanguage, saveProfileChanges,
    login, register, loginWithGoogle, sendOtp, verifyOtp, logout, logoutAll, fetchMe, setAuth, clearAuth, suspendForKiosk, rehydrate, updatePoints, passwordChanged,
  }
})
