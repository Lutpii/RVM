<script setup>
import { useRouter, RouterLink } from 'vue-router'
import { isKioskMode } from '@/services/api'
import CashOutForm from '@/components/cashout/CashOutForm.vue'
const router = useRouter()
const kiosk = isKioskMode()
</script>
<template>
  <main class="cash-out-page">
    <h1>{{ $t('cashOut.title') }}</h1>
    <p v-if="kiosk" role="alert">{{ $t('cashOut.ownAccountOnly') }}</p>
    <template v-else>
      <RouterLink to="/cash-out/history" class="history-link">{{ $t('cashOut.history.title') }}</RouterLink>
      <CashOutForm @back="router.push('/account')" />
    </template>
  </main>
</template>
<style scoped>
.cash-out-page { max-width:720px; margin:0 auto; padding:20px 16px calc(96px + env(safe-area-inset-bottom)); color:var(--text-primary); }
h1 { margin:0 0 20px; font-size:24px; }
.history-link { display:inline-flex; align-items:center; min-height:44px; margin-bottom:16px; color:var(--text-primary); }
.history-link:focus-visible { outline:2px solid var(--text-primary); outline-offset:2px; }
.cash-out-page :deep(.cashout) { padding-bottom:16px; }
@media (min-width:768px) { .cash-out-page { padding-bottom:32px; } }
</style>
