<script setup>
import { computed, shallowRef, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { PhTicket, PhCheckCircle, PhXCircle } from '@phosphor-icons/vue'
import { useAuthStore } from '@/store/auth'
import { isSimulated } from '@/utils/simulated'
import { rewardText } from '@/utils/rewardText'
import { voucherStatus, voucherValidityText, voucherDeadlineMs } from '@/utils/voucherStatus'
import { useVoucherValidity } from '@/composables/useVoucherValidity'
import { useHistoryRows, historyDateError } from '@/composables/useHistoryRows'
import HistoryDateFilters from '@/components/HistoryDateFilters.vue'
import VoucherModal from '@/components/VoucherModal.vue'
import SkeletonList from '@/components/SkeletonList.vue'
const { t, locale } = useI18n()
const auth = useAuthStore(), route = useRoute()
const from = shallowRef(typeof route.query.from === 'string' ? route.query.from : '')
const to = shallowRef(typeof route.query.to === 'string' ? route.query.to : '')
const status = shallowRef(typeof route.query.status === 'string' ? route.query.status : 'all')
const page = shallowRef(Math.max(1, Number.parseInt(route.query.page, 10) || 1))
const activeVoucher = shallowRef(null)
const dateError = computed(() => historyDateError(from.value, to.value))
watch([from, to, status], () => { page.value = 1 }, { flush:'sync' })
const { rows, loading, error, lastPage, reload, refresh } = useHistoryRows({ endpoint:'/user/reward-redemptions', dateError, paginated:true,
  allowKiosk:true, refreshOnReturn:false, onInvalidate: () => { activeVoucher.value = null }, getParams: () => ({ ...(from.value ? {from:from.value} : {}), ...(to.value ? {to:to.value} : {}),
    ...(status.value !== 'all' ? {status:status.value} : {}), page:page.value }),
})
const { nowMs } = useVoucherValidity(() => rows.value, refresh)
const rowStatus = row => voucherStatus(row, isSimulated(row) ? 'voucher' : 'rewards', nowMs.value)
// Deadline changes reorder the loaded page immediately; refetch fills the canonical
// page from all rows, since another page can contain the next active voucher.
const vouchers = computed(() => rows.value.filter(row => row.voucher_code).sort((a,b) =>
  Number(rowStatus(b).state === 'valid') - Number(rowStatus(a).state === 'valid')
  || (Date.parse(b.created_at) || 0) - (Date.parse(a.created_at) || 0) || Number(b.id) - Number(a.id)))
const statusOptions = computed(() => auth.isDemo ? ['all','simulated','simulated_used','simulated_expired'] : ['all','valid','used','expired'])
watch(statusOptions, values => { if (!values.includes(status.value)) status.value = 'all' }, { flush:'sync' })
watch(nowMs, (now, before) => {
  if (rows.value.some(row => { const deadline = voucherDeadlineMs(row); return deadline !== null && before < deadline && now >= deadline })) refresh()
})
function clearFilters() { from.value = ''; to.value = ''; status.value = 'all'; page.value = 1 }
</script>
<template>
  <main class="history-page">
    <RouterLink to="/rewards" class="history-link">{{ t('rewardHistory.browseVouchers') }}</RouterLink>
    <h1 class="history-title">{{ t('settings.myVouchers') }}</h1>
    <p v-if="auth.isDemo" class="demo-note">{{ t('demoRole.rewardsNote') }}</p>
    <HistoryDateFilters v-model:from="from" v-model:to="to" :error="dateError" @clear="clearFilters">
      <label class="status-field" for="history-status">{{ t('rewardHistory.status') }}<select id="history-status" v-model="status"><option v-for="value in statusOptions" :key="value" :value="value">{{ t(`rewardHistory.statuses.${value}`) }}</option></select></label>
    </HistoryDateFilters>
    <p class="date-note">{{ t('rewardHistory.activeFirst') }}</p>
    <div v-if="error" role="alert"><p>{{ error === 'rewardHistory.loadError' ? t(error) : error }}</p><button type="button" class="history-button" data-history-retry @click="reload()">{{ t('rewardHistory.retry') }}</button></div>
    <SkeletonList v-else-if="loading && !rows.length" variant="voucher" :count="4" :label="t('rewardHistory.loading')" />
    <template v-else-if="!dateError">
      <p v-if="!vouchers.length" role="status">{{ t('rewardHistory.emptyVouchers') }}</p>
      <button v-for="v in vouchers" :key="v.id" type="button" class="voucher-row" @click="activeVoucher = v">
        <PhTicket :size="24" aria-hidden="true" />
        <span class="voucher-info"><strong>{{ rewardText(v, 'reward_name', locale) }}</strong><span>{{ v.voucher_code }}</span>
          <span v-if="isSimulated(v)">{{ t('demoRole.voucherBand') }}</span><span>{{ voucherValidityText(v, t, locale) }}</span></span>
        <span :class="['voucher-status', rowStatus(v).state]"><component :is="rowStatus(v).state === 'valid' ? PhCheckCircle : PhXCircle" :size="16" aria-hidden="true" />{{ t(rowStatus(v).labelKey) }}</span>
      </button>
      <nav class="pagination" :aria-label="t('rewardHistory.pagination')">
        <button type="button" class="history-button" :disabled="page <= 1" @click="page--">{{ t('rewardHistory.previous') }}</button>
        <span>{{ t('rewardHistory.page', { n:page }) }}</span>
        <button type="button" class="history-button" data-history-next :disabled="page >= lastPage" @click="page++">{{ t('rewardHistory.next') }}</button>
      </nav>
    </template>
    <VoucherModal v-if="activeVoucher" :voucher="activeVoucher" :fresh="false" @close="activeVoucher = null" />
  </main>
</template>
<style scoped>
.history-page { max-width:720px; margin:0 auto; padding:20px 16px calc(96px + env(safe-area-inset-bottom)); color:var(--text-primary); }
.history-title { font-size:24px; margin:16px 0; }
.history-link, .history-button { display:inline-flex; align-items:center; min-height:44px; color:var(--text-primary); }
.history-button, .status-field select { border:1px solid var(--border); border-radius:8px; padding:8px 12px; background:var(--bg-card); color:var(--text-primary); font:inherit; min-height:44px; cursor:pointer; }
.status-field { display:flex; flex-direction:column; gap:6px; flex:1 1 160px; min-width:0; }
.history-link:focus-visible, .history-button:focus-visible, .voucher-row:focus-visible, select:focus-visible { outline:2px solid var(--text-primary); outline-offset:2px; }
.date-note { color:var(--text-secondary); font-size:14px; }
.voucher-row { display:flex; align-items:center; gap:12px; width:100%; min-height:44px; padding:14px; border:1px solid var(--border); border-radius:10px; background:var(--bg-card); color:var(--text-primary); text-align:left; font:inherit; cursor:pointer; margin-bottom:10px; }
.voucher-info { display:flex; flex-direction:column; gap:4px; flex:1; min-width:0; overflow-wrap:anywhere; }
.voucher-info span { font-size:13px; color:var(--text-secondary); }
.voucher-status { display:inline-flex; align-items:center; gap:4px; max-width:42%; border:1px solid var(--border); border-radius:16px; padding:4px 8px; font-size:12px; overflow-wrap:anywhere; }
.voucher-status.valid { color:var(--accent-green); border-color:var(--accent-green); }
.voucher-status svg, .voucher-row > svg { flex-shrink:0; }
.pagination { display:flex; align-items:center; justify-content:space-between; gap:8px; margin-top:20px; }
.history-button:disabled { opacity:.5; cursor:default; }
</style>
