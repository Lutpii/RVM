<script setup>
import { computed, inject, shallowRef, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { isKioskMode } from '@/services/api'
import { useAuthStore } from '@/store/auth'
import { useHistoryRows, historyDateError } from '@/composables/useHistoryRows'
import { markSeen } from '@/utils/cashOutNotice'
import HistoryDateFilters from '@/components/HistoryDateFilters.vue'
import CashOutHistoryList from '@/components/cashout/CashOutHistoryList.vue'
import CashOutReceiptSheet from '@/components/cashout/CashOutReceiptSheet.vue'
const { t } = useI18n()
const auth = useAuthStore(), route = useRoute()
const from = shallowRef(typeof route.query.from === 'string' ? route.query.from : '')
const to = shallowRef(typeof route.query.to === 'string' ? route.query.to : '')
const receipt = shallowRef(null)
const kiosk = computed(() => { void auth.user; return isKioskMode() })
const dateError = computed(() => historyDateError(from.value, to.value))
const { rows, loading, error, reload, refresh } = useHistoryRows({ endpoint:'/user/redemptions', dateError,
  getParams: () => ({ ...(from.value ? {from:from.value} : {}), ...(to.value ? {to:to.value} : {}) }),
  onInvalidate: () => { receipt.value = null },
  onLoaded: items => {
    markSeen(auth.user?.id, items)
    if (receipt.value) receipt.value = items.find(row => row.id === receipt.value.id) || null
  },
})
// The app polls payout status. Treat its unfiltered snapshot as an invalidation
// signal only, so an update never bypasses the active dates or account guards.
const sharedItems = inject('cashOutItems', null)
if (sharedItems) watch(sharedItems, items => { if (items && !kiosk.value) refresh() })
function clearFilters() { from.value = ''; to.value = '' }
</script>
<template>
  <main class="history-page">
    <RouterLink to="/cash-out" class="history-link">{{ t('cashOut.title') }}</RouterLink>
    <h1 class="history-title">{{ t('cashOut.history.title') }}</h1>
    <p v-if="kiosk" role="alert">{{ t('cashOut.ownAccountOnly') }}</p>
    <template v-else>
      <HistoryDateFilters v-model:from="from" v-model:to="to" :error="dateError" @clear="clearFilters" />
      <div v-if="error" role="alert"><p>{{ error === 'rewardHistory.loadError' ? t(error) : error }}</p><button type="button" class="history-button" data-history-retry @click="reload()">{{ t('rewardHistory.retry') }}</button></div>
      <CashOutHistoryList v-else-if="!dateError" :items="rows" :loading="loading" @open="receipt = $event" />
      <CashOutReceiptSheet v-if="receipt" :item="receipt" @close="receipt = null" />
    </template>
  </main>
</template>
<style scoped>
.history-page { max-width:720px; margin:0 auto; padding:20px 16px calc(96px + env(safe-area-inset-bottom)); color:var(--text-primary); }
.history-title { font-size:24px; margin:16px 0; }
.history-link, .history-button { display:inline-flex; align-items:center; min-height:44px; color:var(--text-primary); }
.history-button { border:1px solid var(--border); border-radius:8px; padding:8px 14px; background:var(--bg-card); font:inherit; cursor:pointer; }
.history-link:focus-visible, .history-button:focus-visible { outline:2px solid var(--text-primary); outline-offset:2px; }
</style>
