<template>
  <div class="cashout-tab">
    <div class="summary">
      <div class="sum"><small>{{ $t('adminUi.cashOut.summary.waiting') }}</small>
        <b>{{ $t('adminUi.cashOut.summary.waitingValue', { count: summary.waiting_count, rm: rm(summary.waiting_sen) }) }}</b></div>
      <div class="sum"><small>{{ $t('adminUi.cashOut.summary.paidMonth') }}</small>
        <b>{{ $t('adminUi.cashOut.summary.waitingValue', { count: summary.paid_month_count, rm: rm(summary.paid_month_sen) }) }}</b></div>
      <div class="sum"><small>{{ $t('adminUi.cashOut.summary.overdue') }}</small>
        <b :class="{ late: summary.overdue_count > 0 }">{{ summary.overdue_count }}</b></div>
    </div>

    <div class="tabs" role="tablist" :aria-label="$t('adminUi.cashOut.title')">
      <button v-for="s in STATUSES" :key="s" type="button" role="tab" :aria-selected="status === s"
        :class="['tab', { on: status === s }]" @click="setStatus(s)">
        {{ $t('adminUi.cashOut.tabs.' + s) }}<span v-if="s === 'awaiting' && summary.waiting_count" class="count">{{ summary.waiting_count }}</span>
      </button>
    </div>

    <div v-if="loading" class="loading" aria-busy="true"><span class="spinner" aria-hidden="true"></span></div>
    <p v-else-if="error" class="msg" role="alert">{{ error }}</p>
    <div v-else-if="!rows.length" class="empty">
      <PhCheckCircle v-if="status === 'awaiting'" :size="34" weight="bold" class="empty-icon" aria-hidden="true" />
      <b>{{ status === 'awaiting' ? $t('adminUi.cashOut.empty.title') : $t('adminUi.cashOut.emptyOther') }}</b>
      <span v-if="status === 'awaiting'">{{ $t('adminUi.cashOut.empty.text') }}</span>
    </div>

    <template v-else>
      <table class="table">
        <thead><tr>
          <th scope="col">{{ $t('adminUi.cashOut.cols.user') }}</th><th scope="col">{{ $t('adminUi.cashOut.cols.sendTo') }}</th>
          <th scope="col">{{ $t('adminUi.cashOut.cols.amount') }}</th><th scope="col">{{ $t('adminUi.cashOut.cols.waiting') }}</th>
          <th scope="col">{{ $t('adminUi.cashOut.cols.status') }}</th><th scope="col"><span class="sr-only">{{ $t('adminUi.cashOut.open') }}</span></th>
        </tr></thead>
        <tbody>
          <tr v-for="row in rows" :key="row.id">
            <td><div class="review-user">{{ row.user?.name }}<HighEarningTag :row="row" /></div></td>
            <td><span class="prov"><ProviderLogo :type="row.destination.type" :provider="row.destination.provider" :bank-code="row.destination.bank_code" :size="20" /> {{ name(row) }}</span></td>
            <td class="money">RM {{ rm(row.amount_sen) }}</td>
            <td><span v-if="row.overdue && isOpen(row)" class="tag late"><PhWarning :size="13" weight="bold" aria-hidden="true" /> {{ $t('adminUi.cashOut.overdue', { time: waitingLabel(row.created_at) }) }}</span>
              <span v-else>{{ waitingLabel(row.created_at) }}</span></td>
            <td><StatusTag :row="row" /></td>
            <td><button type="button" class="open" @click="openDetail(row.id)">{{ $t('adminUi.cashOut.open') }}</button></td>
          </tr>
        </tbody>
      </table>

      <ul class="cards">
        <li v-for="row in rows" :key="'c' + row.id">
          <button type="button" class="card" @click="openDetail(row.id)">
            <span class="card-top"><b>{{ row.user?.name }}</b><b class="money">RM {{ rm(row.amount_sen) }}</b></span>
            <HighEarningTag :row="row" />
            <span class="prov"><ProviderLogo :type="row.destination.type" :provider="row.destination.provider" :bank-code="row.destination.bank_code" :size="20" /> {{ name(row) }}</span>
            <span class="card-bottom">
              <span v-if="row.overdue && isOpen(row)" class="tag late"><PhWarning :size="13" weight="bold" aria-hidden="true" /> {{ $t('adminUi.cashOut.overdue', { time: waitingLabel(row.created_at) }) }}</span>
              <span v-else class="muted">{{ waitingLabel(row.created_at) }}</span>
              <StatusTag :row="row" />
            </span>
          </button>
        </li>
      </ul>

      <AdminPagination v-if="lastPage > 1" :current-page="page" :last-page="lastPage" :per-page="perPage" :total="total"
        @change-page="(p) => { page = p; fetchRows() }" @change-per-page="(n) => { perPage = n; page = 1; fetchRows() }" />
    </template>

    <CashOutSettingsCard class="settings" />

    <CashOutDetailSheet v-if="detailId" :key="detailId" :id="detailId" @close="closeDetail" @changed="fetchRows" />
  </div>
</template>

<script setup>
import { ref, computed, h, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { PhArrowsLeftRight, PhCheckCircle, PhHourglassMedium, PhWarning, PhWarningCircle, PhXCircle } from '@phosphor-icons/vue'
import api from '@/services/api'
import { statusMeta, waitingLabel } from '@/utils/payout'
import { buildAdminQuery, parseAdminQuery } from '@/utils/admin/adminTabState'
import { overflowPage } from '@/utils/admin/paginationLabel'
import { highEarningLabel } from '@/utils/admin/highEarning'
import AdminPagination from '@/components/admin/AdminPagination.vue'
import ProviderLogo from '@/components/cashout/ProviderLogo.vue'
import { EWALLET_SHORT, rm } from '@/components/cashout/providers'
import CashOutDetailSheet from './CashOutDetailSheet.vue'
import CashOutSettingsCard from './CashOutSettingsCard.vue'

const emit = defineEmits(['pending'])
const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const STATUSES = ['awaiting', 'in_transfer', 'needs_check', 'paid', 'rejected', 'failed']
const status = ref('awaiting')
const rows = ref([])
const summary = ref({ waiting_count: 0, waiting_sen: 0, paid_month_count: 0, paid_month_sen: 0, overdue_count: 0 })
const loading = ref(true)
const error = ref('')
const page = ref(1)
const perPage = ref(20)
const lastPage = ref(1)
const total = ref(0)
const detailId = computed(() => parseAdminQuery(route.query, ['cashout']).cashOutId)

const icons = { PhArrowsLeftRight, PhCheckCircle, PhHourglassMedium, PhWarningCircle, PhXCircle }
// Small render-function tag so the table and the cards share one status badge.
const StatusTag = (props) => {
  const row = props.row
  const meta = statusMeta(row.status)
  const flagged = row.status === 'processing' && row.needs_reconciliation
  const label = flagged ? t('adminUi.cashOut.needsCheckTag')
    : row.status === 'processing' && row.claimed_by ? t('adminUi.cashOut.inTransferBy', { name: row.claimed_by.name }) : t(meta.labelKey)
  return h('span', { class: ['tag', flagged ? 'red' : meta.tone] }, [h(icons[flagged ? 'PhWarningCircle' : meta.icon], { size: 13, weight: 'bold', 'aria-hidden': 'true' }), ' ', label])
}
StatusTag.props = ['row']

const HighEarningTag = (props) => {
  const label = highEarningLabel(props.row, t)
  return label ? h('span', { class: 'earning-tag' }, [
    h(PhWarning, { size: 16, weight: 'bold', 'aria-hidden': 'true' }), label,
  ]) : null
}
HighEarningTag.props = ['row']

const name = (row) => EWALLET_SHORT[row.destination.provider] || row.destination.provider
const isOpen = (row) => ['pending', 'processing'].includes(row.status)

async function fetchRows() {
  error.value = ''
  try {
    const res = await api.get('/admin/cash-outs', { params: { status: status.value, page: page.value, per_page: perPage.value } })
    const p = res.data.cash_outs
    const back = overflowPage({ page: page.value, lastPage: p.last_page, rowCount: p.data.length })
    if (back !== null) { page.value = back; return fetchRows() } // X43: never "all caught up" on an emptied later page
    rows.value = p.data
    lastPage.value = p.last_page
    total.value = p.total
    summary.value = res.data.summary
    emit('pending', res.data.summary.waiting_count)
  } catch (e) {
    error.value = e.response?.data?.message || t('adminUi.cashOut.loadError')
  } finally {
    loading.value = false
  }
}

function setStatus(s) {
  status.value = s
  page.value = 1
  loading.value = true
  fetchRows()
}

function openDetail(id) {
  router.replace({ query: buildAdminQuery({ tab: 'cashout', detectionView: 'pending', cashOutId: id }) })
}
function closeDetail() {
  router.replace({ query: buildAdminQuery({ tab: 'cashout', detectionView: 'pending' }) })
  fetchRows()
}

watch(detailId, (id, old) => { if (!id && old) fetchRows() })
onMounted(fetchRows)
</script>

<style scoped>
.cashout-tab { display: flex; flex-direction: column; gap: 14px; }
.review-user { display: flex; flex-direction: column; align-items: flex-start; gap: 6px; }
:deep(.earning-tag) { display: inline-flex; align-items: center; gap: 6px; max-width: 100%; padding: 4px 8px; border: 1px solid currentColor; border-radius: 8px; background: var(--bg-card); color: var(--text-primary); font-size: 13px; font-weight: 600; white-space: normal; overflow-wrap: anywhere; }
:deep(.earning-tag svg) { flex-shrink: 0; }
.summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; }
.sum { display: flex; flex-direction: column; gap: 2px; padding: 12px 14px; background: var(--bg-card); border: 1px solid var(--border); border-radius: 10px; }
.sum small { font-size: 13px; color: var(--text-secondary); } .sum b { font-size: 18px; color: var(--text-primary); } .sum b.late { color: #dc2626; }
.tabs { display: flex; flex-wrap: wrap; gap: 8px; }
.tab { min-height: 40px; padding: 0 14px; border: 1px solid var(--border); border-radius: 999px; background: var(--bg-card); color: var(--text-secondary); font-size: 14px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }
.tab.on { background: #16a34a; border-color: #16a34a; color: #fff; }
.count { background: rgba(255, 255, 255, 0.25); border-radius: 999px; padding: 0 7px; font-size: 12px; }
.tab:not(.on) .count { background: #b45309; color: #fff; }
.loading { display: flex; justify-content: center; padding: 30px; }
.spinner { width: 24px; height: 24px; border: 2px solid var(--border); border-top-color: #16a34a; border-radius: 50%; animation: spin 0.7s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }
.msg { margin: 0; padding: 10px 12px; border-radius: 10px; background: rgba(239, 68, 68, 0.1); color: var(--accent-red); font-size: 14px; }
.empty { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 30px 16px; text-align: center; background: var(--bg-card); border: 1px dashed var(--border); border-radius: 12px; color: var(--text-muted); font-size: 14px; }
.empty b { color: var(--text-primary); font-size: 16px; } .empty-icon { color: #16a34a; }
.table { width: 100%; border-collapse: collapse; background: var(--bg-card); border: 1px solid var(--border); border-radius: 10px; overflow: hidden; font-size: 14px; }
.table th { text-align: left; padding: 10px; font-size: 13px; color: var(--text-secondary); background: var(--bg-hover); }
.table td { padding: 10px; border-top: 1px solid var(--border); color: var(--text-primary); vertical-align: middle; }
.prov { display: inline-flex; align-items: center; gap: 8px; }
.money { font-weight: 700; color: #16a34a; }
.open { min-height: 40px; padding: 0 14px; border: none; border-radius: 8px; background: #16a34a; color: #fff; font-size: 14px; font-weight: 700; cursor: pointer; }
.cards { display: none; list-style: none; margin: 0; padding: 0; flex-direction: column; gap: 8px; }
.card { width: 100%; display: flex; flex-direction: column; gap: 8px; padding: 12px; border: 1px solid var(--border); border-radius: 12px; background: var(--bg-card); color: var(--text-primary); text-align: left; cursor: pointer; font-size: 14px; }
.card-top, .card-bottom { display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; }
.muted { color: var(--text-muted); font-size: 13px; }
:deep(.tag) { display: inline-flex; align-items: center; gap: 4px; padding: 3px 9px; border-radius: 999px; font-size: 12px; font-weight: 700; white-space: nowrap; }
:deep(.tag.amber) { background: rgba(245, 158, 11, 0.16); color: #92400e; }
:deep(.tag.blue) { background: rgba(59, 130, 246, 0.16); color: #1e40af; }
:deep(.tag.green) { background: rgba(22, 163, 74, 0.16); color: #166534; }
:deep(.tag.red), .tag.late { background: rgba(239, 68, 68, 0.14); color: #b91c1c; }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
.tab:focus-visible, .open:focus-visible, .card:focus-visible { outline: 2px solid #16a34a; outline-offset: 2px; }
@media (max-width: 767px) { .table { display: none; } .cards { display: flex; } }
.tab, .open { min-height: 44px; }
@media (prefers-reduced-motion: reduce) { .spinner { animation: none; } }
</style>
