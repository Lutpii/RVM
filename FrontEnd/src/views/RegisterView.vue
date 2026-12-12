<template>
  <div class="auth-page">
    <RouterLink to="/" class="page-back" :aria-label="$t('notFound.homeBtn')">←</RouterLink>
    <div class="auth-card">
      <div class="auth-header">
        <h1>{{ $t('app.name') }}</h1>
        <p>{{ $t('auth.registerTitle') }}</p>
      </div>

      <div class="auth-body">
        <!-- Google + OR: only a "how do you want to sign up" choice — once
             showOtp is true the account already exists and this step is just
             confirming the code just sent, so neither belongs on screen anymore. -->
        <!-- Google sign-up — disabled unless VITE_GOOGLE_LOGIN=true (see utils/featureFlags.js) -->
        <template v-if="!showOtp">
          <button class="google-btn" @click="handleGoogle" :disabled="!googleLoginEnabled || loading">
            <svg width="18" height="18" viewBox="0 0 18 18"><path fill="#4285F4" d="M17.64 9.2c0-.637-.057-1.251-.164-1.84H9v3.481h4.844c-.209 1.125-.843 2.078-1.796 2.717v2.258h2.908c1.702-1.567 2.684-3.874 2.684-6.615z"/><path fill="#34A853" d="M9 18c2.43 0 4.467-.806 5.956-2.18l-2.908-2.259c-.806.54-1.837.86-3.048.86-2.344 0-4.328-1.584-5.036-3.711H.957v2.332C2.438 15.983 5.482 18 9 18z"/><path fill="#FBBC05" d="M3.964 10.71c-.18-.54-.282-1.117-.282-1.71s.102-1.17.282-1.71V4.958H.957C.347 6.173 0 7.548 0 9s.348 2.827.957 4.042l3.007-2.332z"/><path fill="#EA4335" d="M9 3.58c1.321 0 2.508.454 3.44 1.345l2.582-2.58C13.463.891 11.426 0 9 0 5.482 0 2.438 2.017.957 4.958L3.964 7.29C4.672 5.163 6.656 3.58 9 3.58z"/></svg>
            {{ $t('auth.googleBtn') }}
          </button>

          <div class="separator"><span>{{ $t('auth.orSeparator') }}</span></div>
        </template>

        <form v-if="!showOtp" @submit.prevent="handleRegister" class="auth-form">
          <div class="form-group">
            <label>{{ $t('auth.name') }}</label>
            <input v-model="form.name" type="text" :placeholder="$t('auth.name')" autocomplete="name" required />
          </div>

          <div class="form-group">
            <label for="register-email">{{ $t('auth.email') }}</label>
            <input id="register-email" v-model="form.email" type="email" :placeholder="$t('auth.email')" autocomplete="email" :aria-invalid="!!emailError" :aria-describedby="emailError ? 'register-email-error' : undefined" />
            <div v-if="emailError" id="register-email-error" class="email-error" role="alert">
              <p>{{ emailError }}</p><RouterLink v-if="emailSignIn !== 'google' || !googleLoginEnabled" to="/login" class="email-sign-in">{{ $t('auth.loginBtn') }}</RouterLink>
              <button v-if="emailSignIn === 'google'" type="button" class="email-sign-in" :disabled="!googleLoginEnabled || loading" @click="handleGoogle">{{ $t('auth.signInGoogle') }}</button>
            </div>
          </div>

          <!-- Phone (WhatsApp OTP) temporarily hidden
          <div class="form-group">
            <label>{{ $t('auth.phone') }} <span class="optional">(for WhatsApp OTP)</span></label>
            <input v-model="form.phone" type="tel" placeholder="e.g. 0812345678" autocomplete="tel" />
          </div>
          -->

          <div class="form-group">
            <label for="register-password">{{ $t('auth.password') }}</label>
            <PasswordInput id="register-password" v-model="form.password" :label="$t('auth.password')" :placeholder="$t('auth.password')" autocomplete="new-password" required minlength="8" />
            <span class="field-hint">{{ $t('auth.passwordHint') }}</span>
          </div>

          <div class="form-group">
            <label for="register-password-confirmation">{{ $t('auth.confirmPassword') }}</label>
            <PasswordInput id="register-password-confirmation" v-model="form.password_confirmation" :label="$t('auth.confirmPassword')" :placeholder="$t('auth.confirmPassword')" autocomplete="new-password" required />
          </div>

          <!-- Password strength -->
          <div class="password-strength" v-if="form.password">
            <div class="strength-bar">
              <div :class="['strength-fill', strengthClass]" :style="{ width: strengthWidth }"></div>
            </div>
            <span :class="['strength-label', strengthClass]">{{ strengthLabel }}</span>
          </div>

          <div v-if="error" class="error-msg">{{ error }}</div>
          <div v-if="success" class="success-msg">{{ success }}</div>

          <button type="submit" class="submit-btn" :disabled="loading">
            <span v-if="loading" class="spinner"></span>
            {{ loading ? '...' : $t('auth.registerBtn') }}
          </button>
        </form>

        <!-- OTP verification step -->
        <div v-if="showOtp" class="otp-section">
          <h3 class="otp-heading">{{ $t('auth.verifyWhatsapp') }}</h3>
          <div v-if="error" class="error-msg">{{ error }}</div>
          <div v-if="success" class="success-msg">{{ success }}</div>
          <div class="form-group">
            <label>{{ $t('auth.otpLabel') }}</label>
            <input v-model="otpCode" type="text" maxlength="6" :placeholder="$t('auth.otpPlaceholder')" class="otp-input" />
          </div>
          <button class="submit-btn whatsapp-btn" @click="handleVerifyOtp" :disabled="loading">
            <span v-if="loading" class="spinner"></span>
            {{ loading ? '...' : $t('auth.verifyOtp') }}
          </button>
          <button type="button" class="resend-btn" @click="handleResendOtp" :disabled="loading || resendCooldown > 0">
            {{ resendCooldown > 0 ? $t('auth.resendOtpIn', { seconds: resendCooldown }) : $t('auth.resendOtp') }}
          </button>
        </div>

        <p v-if="!showOtp" class="switch-link">
          {{ $t('auth.hasAccount') }}
          <RouterLink to="/login">{{ $t('auth.loginBtn') }}</RouterLink>
        </p>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { useRouter, useRoute, RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/store/auth'
import { useAuthForm } from '@/composables/useAuthForm'
import { googleLoginEnabled } from '@/utils/featureFlags'
import PasswordInput from '@/components/PasswordInput.vue'

const router      = useRouter()
const route       = useRoute()
const auth        = useAuthStore()
const { t } = useI18n()
const { begin, current } = useAuthForm(route)

const form    = ref({ name: '', email: '', phone: '', password: '', password_confirmation: '' })
const loading = ref(false)
const error   = ref('')
const emailError = ref('')
const emailSignIn = ref('')
watch(() => form.value.email, () => { emailError.value = ''; emailSignIn.value = '' })
const success = ref('')
const showOtp = ref(false)
const otpCode = ref('')
const resendCooldown = ref(0)
let resendTimer = null

// Matches the backend's own resend rate limit window (RateLimiter::hit($sendKey,
// 600) in AuthController::sendOtp) — 10 minutes would be a long, unexplained
// wait to show, so this is just enough to stop accidental double-taps rather
// than mirror the server's actual cap.
const RESEND_COOLDOWN_SECONDS = 30

function startResendCooldown() {
  clearInterval(resendTimer)
  resendCooldown.value = RESEND_COOLDOWN_SECONDS
  resendTimer = setInterval(() => {
    resendCooldown.value -= 1
    if (resendCooldown.value <= 0) clearInterval(resendTimer)
  }, 1000)
}

// Draft persistence so an accidental refresh doesn't lose what the user typed.
// Password is intentionally excluded — never park plaintext passwords in browser storage.
const DRAFT_KEY = 'rvm_register_draft'

function clearDraft() {
  sessionStorage.removeItem(DRAFT_KEY)
}

watch(() => [form.value.name, form.value.email, form.value.phone], ([name, email, phone]) => {
  sessionStorage.setItem(DRAFT_KEY, JSON.stringify({ name, email, phone }))
})

const passwordStrength = computed(() => {
  const p = form.value.password
  if (!p) return 0
  let score = 0
  if (p.length >= 6)  score++
  if (p.length >= 10) score++
  if (/[A-Z]/.test(p)) score++
  if (/[0-9]/.test(p)) score++
  if (/[^A-Za-z0-9]/.test(p)) score++
  return score
})

const strengthClass = computed(() => {
  const s = passwordStrength.value
  if (s <= 1) return 'weak'
  if (s <= 3) return 'medium'
  return 'strong'
})

const strengthWidth = computed(() => {
  return (passwordStrength.value / 5 * 100) + '%'
})

const strengthLabel = computed(() => {
  const map = { weak: t('auth.strengthWeak'), medium: t('auth.strengthMedium'), strong: t('auth.strengthStrong') }
  return map[strengthClass.value]
})

async function handleRegister() {
  const ticket = begin()
  emailError.value = ''
  emailSignIn.value = ''
  error.value   = ''
  success.value = ''

  if (!form.value.email && !form.value.phone) {
    error.value = t('auth.emailOrPhoneRequired')
    return
  }

  if (form.value.password !== form.value.password_confirmation) {
    error.value = t('auth.passwordMismatch')
    return
  }

  loading.value = true
  try {
    const res = await auth.register({
      name:                  form.value.name,
      email:                 form.value.email || undefined,
      phone:                 form.value.phone || undefined,
      password:              form.value.password,
      password_confirmation: form.value.password_confirmation,
    }, ticket)

    if (!current(ticket)) return
    if (res.success && res.token) {
      // OTP is switched off by policy (OTP_ENABLED=false): already logged in,
      // so go straight in instead of showing the OTP step.
      clearDraft()
      router.push({ path: '/welcome', query: { redirect: route.query.redirect || '/dashboard' } })
    } else if (res.success) {
      // At least one of phone/email is always present (checked above) — OTP is
      // always sent by the backend now, via WhatsApp for a phone or email otherwise.
      showOtp.value  = true
      success.value  = t('auth.accountCreatedVerify')
      startResendCooldown()
    } else {
      error.value = res.message || t('auth.registrationFailed')
    }
  } catch (e) {
    if (!current(ticket)) return
    if (e.response?.data?.code === 'email_already_registered') {
      emailError.value = t('auth.emailAlreadyRegistered')
      emailSignIn.value = e.response.data.sign_in_method
      return
    }
    const errs = e.response?.data?.errors
    if (errs) {
      error.value = Object.values(errs).flat().join(' ')
    } else {
      error.value = e.response?.data?.message || t('auth.registrationFailed')
    }
  } finally {
    if (current(ticket)) loading.value = false
  }
}

// Matches the backend's own priority in generateAndSendOtp(): phone (WhatsApp)
// if given, email otherwise.
function otpIdentifier() {
  return form.value.phone ? { phone: form.value.phone } : { email: form.value.email }
}

async function handleGoogle() {
  const ticket = begin()
  loading.value = true
  error.value = ''
  try { await auth.loginWithGoogle(ticket) }
  catch { if (current(ticket)) error.value = t('googleCallback.failed') }
  finally { if (current(ticket)) loading.value = false }
}

async function handleVerifyOtp() {
  const ticket = begin()
  loading.value = true
  error.value   = ''
  try {
    const res = await auth.verifyOtp(otpIdentifier(), otpCode.value, ticket)
    if (!current(ticket)) return
    if (res.success) {
      clearDraft()
      router.push({ path: '/welcome', query: { redirect: route.query.redirect || '/dashboard' } })
    } else {
      error.value = res.message
    }
  } catch (e) {
    if (!current(ticket)) return
    error.value = e.response?.data?.message || t('auth.otpInvalid')
  } finally {
    if (current(ticket)) loading.value = false
  }
}

async function handleResendOtp() {
  const ticket = begin()
  loading.value = true
  error.value   = ''
  success.value = ''
  try {
    const res = await auth.sendOtp(otpIdentifier(), ticket)
    if (!current(ticket)) return
    if (res.success) {
      success.value = t('auth.otpResent')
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

onMounted(() => {
  // Restore whatever was typed before an accidental refresh (name/email/phone only).
  // Nothing here re-shows the OTP step on its own — register() on the backend
  // is idempotent for an unverified email/phone (re-sends a fresh OTP instead
  // of rejecting it), so simply re-submitting the form after a refresh already
  // recovers the flow without needing any client-side "resume" state to track.
  const draftRaw = sessionStorage.getItem(DRAFT_KEY)
  if (draftRaw) {
    try {
      const draft = JSON.parse(draftRaw)
      form.value.name  = draft.name  || form.value.name
      form.value.email = draft.email || form.value.email
      form.value.phone = draft.phone || form.value.phone
    } catch { /* ignore corrupt draft */ }
  }
})

onUnmounted(() => clearInterval(resendTimer))
</script>

<style scoped>
.email-error { color:var(--accent-red); font-size:14px; } .email-error p { margin:4px 0; } .email-sign-in { display:inline-flex; align-items:center; min-height:44px; padding:0 8px; margin-right:8px; border:1px solid var(--border); border-radius:8px; color:var(--text-primary); background:var(--bg-card); cursor:pointer; }
.email-sign-in:focus-visible { outline:2px solid var(--text-primary); outline-offset:2px; }
.auth-page {
  min-height: 100vh;
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--bg-primary);
  padding: 20px;
  box-sizing: border-box;
  overflow-x: hidden;
}
.auth-card {
  width: 100%;
  max-width: 420px;
  background: var(--bg-secondary);
  border-radius: 16px;
  overflow: hidden;
  box-shadow: var(--shadow);
  box-sizing: border-box;
}
.auth-header {
  background: var(--grad-header);
  padding: 24px 20px 20px;
  position: relative;
  text-align: center;
}
.auth-header h1 { color: white; font-size: 20px; font-weight: 700; margin-bottom: 6px; }
.auth-header p  { color: rgba(255,255,255,0.85); font-size: 14px; }
.auth-body { padding: 24px 20px; box-sizing: border-box; }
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
  width: 100%; padding: 12px; background: var(--bg-card);
  border: 1px solid var(--border); border-radius: var(--radius);
  color: var(--text-primary); font-size: 15px; font-weight: 500;
  cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 10px; transition: background 0.2s;
}
.google-btn:not(:disabled):hover { background: var(--bg-hover); }
.google-btn:disabled { opacity: 0.5; cursor: not-allowed; }
.separator { text-align: center; position: relative; margin: 16px 0; color: var(--text-muted); font-size: 12px; }
.separator::before, .separator::after { content: ''; position: absolute; top: 50%; width: 42%; height: 1px; background: var(--border); }
.separator::before { left: 0; } .separator::after { right: 0; }
.form-group { margin-bottom: 14px; }
.form-group label { display: block; font-size: 13px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 500; }
.optional { color: var(--text-muted); font-size: 12px; font-weight: 400; }
.form-group input {
  width: 100%; padding: 11px 14px; background: var(--bg-card);
  border: 1px solid var(--border); border-radius: 8px;
  color: var(--text-primary); font-size: 15px; outline: none; transition: border-color 0.2s;
  box-sizing: border-box;
}
.form-group input:focus { border-color: var(--accent-blue); }
.password-strength { margin-bottom: 12px; }
.strength-bar { height: 4px; background: var(--border); border-radius: 2px; margin-bottom: 4px; }
.strength-fill { height: 100%; border-radius: 2px; transition: width 0.3s, background 0.3s; }
.strength-fill.weak   { background: var(--accent-red); }
.strength-fill.medium { background: var(--accent-yellow); }
.strength-fill.strong { background: var(--accent-green); }
.strength-label { font-size: 12px; }
.strength-label.weak   { color: var(--accent-red); }
.strength-label.medium { color: var(--accent-yellow); }
.strength-label.strong { color: var(--accent-green); }
.field-hint { display: block; font-size: 12px; color: var(--text-muted); margin-top: 4px; }
.error-msg   { background: rgba(239,68,68,0.1); color: var(--accent-red); padding: 8px 12px; border-radius: 6px; font-size: 13px; margin-bottom: 12px; border: 1px solid rgba(239,68,68,0.2); }
.success-msg { background: rgba(34,197,94,0.1); color: var(--accent-green); padding: 8px 12px; border-radius: 6px; font-size: 13px; margin-bottom: 12px; border: 1px solid rgba(34,197,94,0.2); }
.submit-btn {
  width: 100%; padding: 13px; background: var(--accent-blue); color: white;
  border: none; border-radius: 8px; font-size: 15px; font-weight: 600;
  cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; transition: opacity 0.2s;
}
.submit-btn:disabled { opacity: 0.6; cursor: not-allowed; }
.whatsapp-btn { background: #25D366; margin-top: 8px; }
.resend-btn {
  width: 100%; padding: 10px; margin-top: 8px;
  background: transparent; border: none;
  color: var(--accent-blue); font-size: 13px; font-weight: 500;
  cursor: pointer; text-decoration: underline;
}
.resend-btn:disabled { opacity: 0.5; cursor: not-allowed; }
.otp-section { margin-top: 16px; }
.otp-heading { text-align: center; font-size: 15px; font-weight: 700; color: var(--text-primary); margin-bottom: 8px; }
.otp-info { color: var(--accent-green); font-size: 13px; margin-bottom: 12px; text-align: center; }
.otp-input { text-align: center !important; font-size: 24px !important; letter-spacing: 8px; font-weight: 700; }
.switch-link { text-align: center; margin-top: 16px; font-size: 14px; color: var(--text-secondary); }
.switch-link a { color: var(--accent-blue); text-decoration: none; font-weight: 500; }
.spinner { width: 16px; height: 16px; border: 2px solid rgba(255,255,255,0.3); border-top-color: white; border-radius: 50%; animation: spin 0.7s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }

/* ── Responsive ── */
@media (max-width: 480px) {
  .auth-page { min-height: 100dvh; padding: 20px 16px; align-items: flex-start; box-sizing: border-box; }
  .auth-card { max-width: 380px; margin-block: auto; border-radius: 16px; }
  .auth-header { padding: 22px 20px 16px; }
  .auth-header h1 { font-size: 20px; }
  .auth-body { padding: 20px; }
  .otp-input { font-size: 18px !important; letter-spacing: 4px; }
}

@media (max-width: 360px) {
  .auth-page { padding: 16px 12px; }
  .auth-body { padding: 18px; }
  .auth-header h1 { font-size: 18px; }
}
</style>
