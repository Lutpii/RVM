<template>
  <div class="auth-page">
    <RouterLink to="/" class="page-back" :aria-label="$t('notFound.homeBtn')">←</RouterLink>
    <div class="auth-card">
      <!-- Header -->
      <div class="auth-header">
        <h1>{{ $t('app.name') }}</h1>
        <p>{{ $t('auth.loginTitle') }}</p>
      </div>

      <div class="auth-body">
        <!-- Google Login — disabled unless VITE_GOOGLE_LOGIN=true (see utils/featureFlags.js) -->
        <button class="google-btn" @click="handleGoogle" :disabled="!googleLoginEnabled || loading">
          <svg width="18" height="18" viewBox="0 0 18 18">
            <path fill="#4285F4"
              d="M17.64 9.2c0-.637-.057-1.251-.164-1.84H9v3.481h4.844c-.209 1.125-.843 2.078-1.796 2.717v2.258h2.908c1.702-1.567 2.684-3.874 2.684-6.615z" />
            <path fill="#34A853"
              d="M9 18c2.43 0 4.467-.806 5.956-2.18l-2.908-2.259c-.806.54-1.837.86-3.048.86-2.344 0-4.328-1.584-5.036-3.711H.957v2.332C2.438 15.983 5.482 18 9 18z" />
            <path fill="#FBBC05"
              d="M3.964 10.71c-.18-.54-.282-1.117-.282-1.71s.102-1.17.282-1.71V4.958H.957C.347 6.173 0 7.548 0 9s.348 2.827.957 4.042l3.007-2.332z" />
            <path fill="#EA4335"
              d="M9 3.58c1.321 0 2.508.454 3.44 1.345l2.582-2.58C13.463.891 11.426 0 9 0 5.482 0 2.438 2.017.957 4.958L3.964 7.29C4.672 5.163 6.656 3.58 9 3.58z" />
          </svg>
          {{ $t('auth.googleBtn') }}
        </button>

        <div class="separator"><span>{{ $t('auth.orSeparator') }}</span></div>

        <!-- Tab switcher — WhatsApp option temporarily hidden, Email-only for now
        <div class="tab-group">
          <button :class="['tab', { active: loginMethod === 'email' }]" @click="loginMethod = 'email'">{{ $t('auth.email') }}</button>
          <button :class="['tab', { active: loginMethod === 'phone' }]" @click="loginMethod = 'phone'">WhatsApp</button>
        </div>
        -->

        <!-- Email Login -->
        <form v-if="loginMethod === 'email' && !showOtp" @submit.prevent="handleEmailLogin" class="auth-form">
          <div class="form-group">
            <label>{{ $t('auth.email') }}</label>
            <input v-model="form.email" type="email" :placeholder="$t('auth.email')" autocomplete="username" required />
          </div>
          <div class="form-group">
            <label for="login-password">{{ $t('auth.password') }}</label>
            <PasswordInput id="login-password" v-model="form.password" :label="$t('auth.password')" :placeholder="$t('auth.password')" autocomplete="current-password" required />
          </div>
          <div v-if="error" class="error-msg" role="alert">{{ error }}</div>
          <button type="submit" class="submit-btn" :disabled="loading">
            <span v-if="loading" class="spinner"></span>
            {{ loading ? '...' : $t('auth.loginBtn') }}
          </button>
        </form>

        <!-- Account exists but isn't verified yet — mandatory OTP step,
             reached from a login attempt instead of straight after register. -->
        <div v-if="loginMethod === 'email' && showOtp" class="otp-section">
          <h3 class="otp-heading">{{ $t('auth.verifyWhatsapp') }}</h3>
          <p class="otp-info">{{ $t('auth.verifyToContinue') }}</p>
          <div v-if="error" class="error-msg" role="alert">{{ error }}</div>
          <div class="form-group">
            <label>{{ $t('auth.otpLabel') }}</label>
            <input v-model="otpCode" type="text" maxlength="6" :placeholder="$t('auth.otpPlaceholder')" class="otp-input" />
          </div>
          <button class="submit-btn whatsapp-btn" @click="handleVerifyLoginOtp" :disabled="loading">
            <span v-if="loading" class="spinner"></span>
            {{ loading ? '...' : $t('auth.verifyOtp') }}
          </button>
          <button type="button" class="resend-btn" @click="handleResendLoginOtp" :disabled="loading || resendCooldown > 0">
            {{ resendCooldown > 0 ? $t('auth.resendOtpIn', { seconds: resendCooldown }) : $t('auth.resendOtp') }}
          </button>
        </div>

        <!-- WhatsApp OTP Login — temporarily hidden
        <div v-else class="auth-form">
          <div v-if="!otpSent">
            <div class="form-group">
              <label>{{ $t('auth.phone') }}</label>
              <input v-model="form.phone" type="tel" :placeholder="$t('auth.phonePlaceholder')" autocomplete="tel" />
            </div>
            <div v-if="error" class="error-msg" role="alert">{{ error }}</div>
            <button class="submit-btn whatsapp-btn" @click="handleSendOtp" :disabled="loading">
              <span v-if="loading" class="spinner"></span>
              {{ loading ? '...' : $t('auth.sendOtp') }}
            </button>
          </div>
          <div v-else>
            <p class="otp-info">{{ $t('auth.otpSent') }}</p>
            <div class="form-group">
              <label>{{ $t('auth.otpLabel') }}</label>
              <input v-model="form.otp" type="text" maxlength="6" :placeholder="$t('auth.otpPlaceholder')" class="otp-input" autocomplete="one-time-code" />
            </div>
            <div v-if="error" class="error-msg" role="alert">{{ error }}</div>
            <button class="submit-btn" @click="handleVerifyOtp" :disabled="loading">
              <span v-if="loading" class="spinner"></span>
              {{ loading ? '...' : $t('auth.verifyOtp') }}
            </button>
            <button class="resend-btn" @click="otpSent = false">{{ $t('auth.resendOtp') }}</button>
          </div>
        </div>
        -->

        <!-- Register link -->
        <p class="switch-link">
          {{ $t('auth.noAccount') }}
          <RouterLink :to="{ name: 'register', query: route.query.redirect ? { redirect: route.query.redirect } : {} }">{{ $t('auth.registerBtn') }}</RouterLink>
        </p>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onUnmounted } from 'vue'
import { useRouter, useRoute, RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { loginQueryErrorKey } from '@/utils/loginQueryError'
import { useAuthStore } from '@/store/auth'
import { useAuthForm } from '@/composables/useAuthForm'
import { googleLoginEnabled } from '@/utils/featureFlags'
import PasswordInput from '@/components/PasswordInput.vue'

const router = useRouter()
const route = useRoute()
const auth = useAuthStore()
const { t } = useI18n()
const { begin, current } = useAuthForm(route)

const loginMethod = ref('email')
const form = ref({ email: '', password: '', phone: '', otp: '' })
const loading = ref(false)
const error = ref('')
// Sent here by api.js or the Google callback: suspended account (A08), Google email in use (#7).
const queryErrorKey = loginQueryErrorKey(route.query.error)
if (queryErrorKey) error.value = t(queryErrorKey)
const otpSent = ref(false)

// Mandatory-OTP step, only reached when login() responds needs_verification —
// a correct password on an unverified account (see AuthController::login()).
const showOtp = ref(false)
const otpCode = ref('')
const resendCooldown = ref(0)
let resendTimer = null

const RESEND_COOLDOWN_SECONDS = 30

function startResendCooldown() {
  clearInterval(resendTimer)
  resendCooldown.value = RESEND_COOLDOWN_SECONDS
  resendTimer = setInterval(() => {
    resendCooldown.value -= 1
    if (resendCooldown.value <= 0) clearInterval(resendTimer)
  }, 1000)
}

async function handleEmailLogin() {
  const ticket = begin()
  loading.value = true
  error.value = ''
  try {
    const res = await auth.login({ email: form.value.email, password: form.value.password }, ticket)
    if (!current(ticket)) return
    if (res.success) {
      router.push({ path: '/welcome', query: { redirect: route.query.redirect || '/dashboard' } })
    } else if (res.needs_verification) {
      showOtp.value = true
      startResendCooldown()
    } else {
      error.value = res.message || t('auth.loginFailed')
    }
  } catch (e) {
    if (!current(ticket)) return
    error.value = e.response?.data?.message || t('auth.loginFailed')
  } finally {
    if (current(ticket)) loading.value = false
  }
}

async function handleVerifyLoginOtp() {
  const ticket = begin()
  loading.value = true
  error.value = ''
  try {
    const res = await auth.verifyOtp({ email: form.value.email }, otpCode.value, ticket)
    if (!current(ticket)) return
    if (res.success) {
      router.push({ path: '/welcome', query: { redirect: route.query.redirect || '/dashboard' } })
    } else {
      error.value = res.message || t('auth.otpInvalid')
    }
  } catch (e) {
    if (!current(ticket)) return
    error.value = e.response?.data?.message || t('auth.otpInvalid')
  } finally {
    if (current(ticket)) loading.value = false
  }
}

async function handleResendLoginOtp() {
  const ticket = begin()
  loading.value = true
  error.value = ''
  try {
    const res = await auth.sendOtp({ email: form.value.email }, ticket)
    if (!current(ticket)) return
    if (res.success) {
      startResendCooldown()
    } else {
      error.value = res.message || t('auth.otpResendFailed')
    }
  } catch (e) {
    if (!current(ticket)) return
    error.value = e.response?.data?.message || t('auth.otpResendFailed')
  } finally {
    if (current(ticket)) loading.value = false
  }
}

async function handleGoogle() {
  const ticket = begin()
  if (route.query.redirect) {
    sessionStorage.setItem('rvm_post_login_redirect', route.query.redirect)
  }
  loading.value = true
  error.value = ''
  try { await auth.loginWithGoogle(ticket) }
  catch { if (current(ticket)) error.value = t('googleCallback.failed') }
  finally { if (current(ticket)) loading.value = false }
}

async function handleSendOtp() {
  const ticket = begin()
  if (!form.value.phone) { error.value = t('auth.phoneRequired'); return }
  loading.value = true
  error.value = ''
  try {
    const res = await auth.sendOtp({ phone: form.value.phone }, ticket)
    if (!current(ticket)) return
    if (res.success) { otpSent.value = true }
    else { error.value = res.message }
  } catch (e) {
    if (!current(ticket)) return
    error.value = e.response?.data?.message || t('auth.otpFailedSend')
  } finally {
    if (current(ticket)) loading.value = false
  }
}

async function handleVerifyOtp() {
  const ticket = begin()
  loading.value = true
  error.value = ''
  try {
    const res = await auth.verifyOtp({ phone: form.value.phone }, form.value.otp, ticket)
    if (!current(ticket)) return
    if (res.success) { router.push({ path: '/welcome', query: { redirect: route.query.redirect || '/dashboard' } }) }
    else { error.value = res.message }
  } catch (e) {
    if (!current(ticket)) return
    error.value = e.response?.data?.message || t('auth.otpInvalid')
  } finally {
    if (current(ticket)) loading.value = false
  }
}

onUnmounted(() => clearInterval(resendTimer))
</script>

<style scoped>
.auth-page {
  min-height: 100vh;
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--bg-primary);
  padding: 20px;
}

.auth-card {
  width: 100%;
  max-width: 420px;
  background: var(--bg-secondary);
  border-radius: 16px;
  overflow: hidden;
  box-shadow: var(--shadow);
}

.auth-header {
  background: var(--grad-header);
  padding: 24px 20px 20px;
  position: relative;
  text-align: center;
}

.auth-header h1 {
  color: white;
  font-size: 20px;
  font-weight: 700;
  margin-bottom: 6px;
}

.auth-header p {
  color: rgba(255, 255, 255, 0.85);
  font-size: 14px;
}

.auth-body {
  padding: 24px 20px;
}

.page-back {
  position: fixed;
  top: max(16px, env(safe-area-inset-top));
  left: max(16px, env(safe-area-inset-left));
  z-index: 10;
  width: 44px; height: 44px;
  display: inline-flex; align-items: center; justify-content: center;
  color: var(--text-primary); background: var(--bg-card);
  border: 1px solid var(--border); border-radius: 12px;
  box-shadow: var(--shadow); text-decoration: none; font-size: 20px;
}
.page-back:hover { color: var(--accent-blue); border-color: var(--accent-blue); }

.google-btn {
  width: 100%;
  padding: 12px;
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  color: var(--text-primary);
  font-size: 15px;
  font-weight: 500;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  transition: background 0.2s;
}

.google-btn:not(:disabled):hover {
  background: var(--bg-hover);
}

.google-btn:disabled { opacity: 0.5; cursor: not-allowed; }

.separator {
  text-align: center;
  position: relative;
  margin: 16px 0;
  color: var(--text-muted);
  font-size: 12px;
}

.separator::before,
.separator::after {
  content: '';
  position: absolute;
  top: 50%;
  width: 42%;
  height: 1px;
  background: var(--border);
}

.separator::before {
  left: 0;
}

.separator::after {
  right: 0;
}

.tab-group {
  display: flex;
  background: var(--bg-card);
  border-radius: 8px;
  padding: 3px;
  margin-bottom: 16px;
}

.tab {
  flex: 1;
  padding: 8px;
  border: none;
  background: transparent;
  color: var(--text-secondary);
  border-radius: 6px;
  cursor: pointer;
  font-size: 14px;
  transition: all 0.2s;
}

.tab.active {
  background: var(--accent-blue);
  color: white;
  font-weight: 600;
}

.form-group {
  margin-bottom: 14px;
}

.form-group label {
  display: block;
  font-size: 13px;
  color: var(--text-secondary);
  margin-bottom: 6px;
  font-weight: 500;
}

.form-group input {
  width: 100%;
  padding: 11px 14px;
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: 8px;
  color: var(--text-primary);
  font-size: 15px;
  outline: none;
  transition: border-color 0.2s;
}

.form-group input:focus {
  border-color: var(--accent-blue);
}

.error-msg {
  background: rgba(239, 68, 68, 0.1);
  color: var(--accent-red);
  padding: 8px 12px;
  border-radius: 6px;
  font-size: 13px;
  margin-bottom: 12px;
  border: 1px solid rgba(239, 68, 68, 0.2);
}

.submit-btn {
  width: 100%;
  padding: 13px;
  background: var(--accent-blue);
  color: white;
  border: none;
  border-radius: 8px;
  font-size: 15px;
  font-weight: 600;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  transition: opacity 0.2s;
}

.submit-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.submit-btn:not(:disabled):hover {
  opacity: 0.9;
}

.whatsapp-btn {
  background: #25D366;
}

.otp-section { margin-top: 16px; }
.otp-heading { text-align: center; font-size: 15px; font-weight: 700; color: var(--text-primary); margin-bottom: 8px; }

.otp-info {
  color: var(--accent-green);
  font-size: 13px;
  margin-bottom: 14px;
  text-align: center;
}

.otp-input {
  text-align: center;
  font-size: 24px !important;
  letter-spacing: 8px;
  font-weight: 700;
}

.resend-btn {
  width: 100%;
  padding: 10px;
  background: none;
  border: 1px solid var(--border);
  border-radius: 8px;
  color: var(--text-secondary);
  cursor: pointer;
  margin-top: 8px;
  font-size: 13px;
}

.switch-link {
  text-align: center;
  margin-top: 16px;
  font-size: 14px;
  color: var(--text-secondary);
}

.switch-link a {
  color: var(--accent-blue);
  text-decoration: none;
  font-weight: 500;
}

.spinner {
  width: 16px;
  height: 16px;
  border: 2px solid rgba(255, 255, 255, 0.3);
  border-top-color: white;
  border-radius: 50%;
  animation: spin 0.7s linear infinite;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

/* ── Responsive ── */
@media (max-width: 480px) {
  .auth-page { min-height: 100dvh; padding: 20px 16px; align-items: flex-start; box-sizing: border-box; }
  .auth-card { max-width: 380px; margin-block: auto; border-radius: 16px; }
  .auth-header { padding: 22px 20px 16px; }
  .auth-header h1 { font-size: 20px; }
  .auth-body { padding: 20px; }
  .otp-inputs input { width: 36px; height: 44px; font-size: 20px; }
}

@media (max-width: 360px) {
  .auth-page { padding: 16px 12px; }
  .auth-body { padding: 18px; }
  .auth-header h1 { font-size: 18px; }
  .otp-inputs input { width: 32px; height: 40px; font-size: 18px; }
}
</style>
