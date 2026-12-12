<template>
  <div class="callback-page">
    <div v-if="error" class="error-box">
      <p>{{ error }}</p>
      <RouterLink to="/login">{{ $t('googleCallback.backToLogin') }}</RouterLink>
    </div>
    <div v-else class="loading-box">
      <div class="spinner"></div>
      <p>{{ $t('googleCallback.signingIn') }}</p>
    </div>
  </div>
</template>

<script setup>
import { onMounted, onUnmounted, ref } from 'vue'
import { useRouter, useRoute, RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/store/auth'
const router = useRouter()
const route = useRoute()
const auth = useAuthStore()
const { t } = useI18n()
const error = ref('')
let ticket = null
let alive = true
const current = () => alive && auth.isAuthAttemptCurrent(ticket, route.fullPath)
onUnmounted(() => { if (current()) auth.invalidateAuthAttempts(); alive = false })

onMounted(async () => {
  ticket = auth.resumeGoogleAttempt(route.query.ticket, route.fullPath)
  if (!ticket || route.query.error || typeof route.query.code !== 'string') {
    error.value = t('googleCallback.failed')
    return
  }
  const outcome = await auth.exchangeGoogle(route.query.code, ticket)
  if (!current() || outcome.stale) return
  if (outcome.error || !outcome.data?.success) {
    error.value = t('googleCallback.failed')
    return
  }
  const redirect = sessionStorage.getItem('rvm_post_login_redirect')
  sessionStorage.removeItem('rvm_post_login_redirect')
  router.replace({ path: '/welcome', query: { redirect: redirect || '/dashboard' } })
})
</script>

<style scoped>
.callback-page {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--bg-primary);
}

.loading-box, .error-box {
  text-align: center;
  color: var(--text-primary);
}

.spinner {
  width: 40px;
  height: 40px;
  border: 3px solid var(--border);
  border-top-color: var(--accent-blue);
  border-radius: 50%;
  animation: spin 0.8s linear infinite;
  margin: 0 auto 16px;
}

@keyframes spin { to { transform: rotate(360deg); } }

.error-box p { margin-bottom: 12px; color: var(--accent-red); }
.error-box a { color: var(--accent-blue); text-decoration: none; }
</style>
