<template>
  <main class="cash-out-page">
    <h1>{{ $t('cashOut.title') }}</h1>
    <p v-if="kiosk" role="alert">{{ $t('cashOut.ownAccountOnly') }}</p>
    <template v-else>
      <CashOutForm @changed="loadHistory" @back="router.push('/account')" />
      <section id="cash-out-history" aria-labelledby="cash-out-history-title">
        <h2 id="cash-out-history-title" tabindex="-1">{{ $t('cashOut.history.title') }}</h2>
        <p v-if="historyError" role="alert">{{ historyError }}</p>
        <CashOutHistoryList v-else :items="items" :loading="loading" />
      </section>
    </template>
  </main>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import api, { isKioskMode } from '@/services/api'
import { useAuthStore } from '@/store/auth'
import { markSeen } from '@/utils/cashOutNotice'
import CashOutForm from '@/components/cashout/CashOutForm.vue'
import CashOutHistoryList from '@/components/cashout/CashOutHistoryList.vue'

const auth = useAuthStore()
const router = useRouter()
const { t } = useI18n()
const kiosk = isKioskMode()
const items = ref([])
const loading = ref(true)
const historyError = ref('')
async function loadHistory() {
  if (isKioskMode()) return
  loading.value = true
  historyError.value = ''
  try {
    const { data } = await api.get('/user/redemptions')
    items.value = data.redemptions || []
    markSeen(auth.user?.id, items.value)
  } catch (error) {
    historyError.value = error.response?.data?.message || t('cashOut.errors.generic')
  } finally {
    loading.value = false
  }
}
onMounted(loadHistory)
</script>

<style scoped>
.cash-out-page { max-width: 720px; margin: 0 auto; padding: 20px 16px calc(96px + env(safe-area-inset-bottom)); color: var(--text-primary); }
h1 { margin: 0 0 20px; font-size: 24px; }
h2 { font-size: 19px; }
section { scroll-margin-top: 20px; }
.cash-out-page :deep(.cashout) { padding-bottom: 16px; }
@media (min-width: 768px) { .cash-out-page { padding-bottom: 32px; } }
</style>
