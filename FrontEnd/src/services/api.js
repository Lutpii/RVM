import axios from 'axios'
import { oneIdentityHeaders, createIdentityGuard } from '@/utils/authIdentity'
import { platformMode } from '@/utils/featureFlags'
import { effectiveLanguage } from '@/utils/languagePreference'

const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || '/api',
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
  },
  timeout: 30000,
})

// Kiosk builds only: the machine's API key (php artisan rvm:machine-key <code>)
// identifies this machine on /hardware/* calls and counts as a heartbeat.
// Empty in normal web builds, so phones/laptops never send it.
const MACHINE_KEY = import.meta.env.VITE_MACHINE_KEY || ''
if (MACHINE_KEY) api.defaults.headers.common['X-Machine-Key'] = MACHINE_KEY
export const hasMachineKey = MACHINE_KEY !== ''

// Registered by auth store so the interceptor can clear Pinia state on 401
let _clearAuthFn = null
export function registerClearAuth(fn) { _clearAuthFn = fn }
let _passwordRequiredFn = null
export function registerPasswordRequired(fn) { _passwordRequiredFn = fn }
let _languageResolver = () => effectiveLanguage()
export function registerLanguageResolver(fn) { _languageResolver = fn }

// Sends the user's chosen UI language on every request so the backend can
// localize response messages (login/OTP/session errors, step messages,
// etc.) — read fresh per-request rather than cached, since the user can
// switch language mid-session via UserSettingsView without a page reload.
api.interceptors.request.use((config) => {
  config.identityGeneration ??= identityGuard.current()
  if (!identityGuard.isCurrent(config.identityGeneration)) throw new axios.CanceledError('Obsolete identity')
  config.headers['X-App-Locale'] = _languageResolver()
  // Security #10: never send the kiosk grant and this browser's own login together.
  oneIdentityHeaders(config.headers, _kioskMode)
  return config
}, error => { throw error }, { synchronous: true })

// Platform builds (VITE_PLATFORM_MODE=true) ask every endpoint for platform data
// (compactor/composter CO2 and history) in one place, so login, /auth/me, the
// account summary and activity can never disagree. OFF builds never send it.
if (platformMode) api.defaults.headers.common['X-Platform'] = '1'

const KIOSK_TOKEN_STORAGE_KEY = 'rvm_kiosk_token'

// Changes whenever the identity changes; see utils/authIdentity.js (security #10).
export const identityGuard = createIdentityGuard()

function readStoredKioskToken() {
  if (typeof sessionStorage === 'undefined') return null
  try {
    return sessionStorage.getItem(KIOSK_TOKEN_STORAGE_KEY)
  } catch {
    return null
  }
}

const storedKioskToken = readStoredKioskToken()
let _kioskMode = !!storedKioskToken
export function isKioskMode() { return _kioskMode }
if (storedKioskToken) {
  api.defaults.headers.common['X-Kiosk-Token'] = storedKioskToken
}

export function setKioskToken(token) {
  identityGuard.bump()
  _kioskMode = !!token
  if (token) {
    api.defaults.headers.common['X-Kiosk-Token'] = token
    try { sessionStorage.setItem(KIOSK_TOKEN_STORAGE_KEY, token) } catch { /* unavailable */ }
  } else {
    delete api.defaults.headers.common['X-Kiosk-Token']
    try { sessionStorage.removeItem(KIOSK_TOKEN_STORAGE_KEY) } catch { /* unavailable */ }
  }
}

// Response interceptor — skip login redirect when kiosk token is active
api.interceptors.response.use(
  (response) => response,
  (error) => {
    // Responses belong to the identity that sent the request, even after login/logout.
    if (error.config && !identityGuard.isCurrent(error.config.identityGeneration)) return Promise.reject(error)
    // Credential/OTP refusals belong to the current form. They must not clear
    // its ticket as though an existing protected session had expired.
    if (error.config?.authAttempt) return Promise.reject(error)
    // A suspended account (A08) is signed out the same way as an expired one,
    // but lands on the login page with an explanation.
    if (error.response?.status === 423 && error.response?.data?.code === 'password_change_required' && !_kioskMode && identityGuard.isCurrent(error.config?.identityGeneration)) {
      _passwordRequiredFn?.()
      window.location.hash = '/account?view=password'
    }
    const suspended = error.response?.status === 403 && error.response?.data?.account_suspended === true
    if ((error.response?.status === 401 || suspended) && !_kioskMode) {
      if (_clearAuthFn) {
        _clearAuthFn()
      } else {
        localStorage.removeItem('rvm_token')
        localStorage.removeItem('rvm_user')
      }
      window.location.hash = suspended ? '/login?error=account_suspended' : '/login'
    }
    return Promise.reject(error)
  }
)

// Optional cash-out background reads must not trigger the foreground logout interceptor.
// Clone current defaults per read; keep identity normalization and locale headers.
export function readCashOutUpdate(path = '/user/redemptions') {
  if (!['/user/redemptions', '/auth/me', '/user/cash-out/config'].includes(path) || _kioskMode) return Promise.reject(new Error('Cash-out read unavailable'))
  const client = axios.create(api.defaults)
  client.interceptors.request.use(config => {
    config.headers['X-App-Locale'] = _languageResolver()
    oneIdentityHeaders(config.headers, false)
    return config
  })
  return client.get(path)
}

export default api
