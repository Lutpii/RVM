<!-- FrontEnd/src/views/ActivityView.vue -->
<!-- Recycler activity (U05): tabs, one Filter button for date + material,
     entries grouped by day, a session's items folded into the session row. -->
<template>
  <main class="activity-page" :aria-busy="loading ? 'true' : 'false'">
    <div class="title-row">
      <h1 class="page-title">{{ $t('activity.title') }}</h1>
      <DemoDataBadge />
    </div>

    <div v-if="error" role="alert" class="load-error-notice">
      <p>{{ error === 'activityFeed.loadError' ? t(error) : error }}</p>
      <button type="button" class="done-btn" data-activity-retry @click="retry()">{{ t('rewardHistory.retry') }}</button>
    </div>

      <!-- Tabs + Filter button -->
      <div class="toolbar">
        <div class="tabs" role="tablist" :aria-label="$t('activity.filter.label')">
          <button v-for="tab in TABS" :key="tab" type="button" role="tab"
                  :class="['tab', { active: filters.tab === tab }]" :aria-selected="filters.tab === tab"
                  @click="filters.tab = tab">{{ $t('activity.tabs.' + tab) }}</button>
        </div>
        <button type="button" :class="['filter-btn', { active: filterCount > 0 || panelOpen }]"
                :aria-expanded="panelOpen" aria-controls="activity-filter-panel" @click="panelOpen = !panelOpen">
          <PhFunnelSimple weight="regular" aria-hidden="true" />
          <span>{{ $t('activity.filter.button') }}</span>
          <span v-if="filterCount" class="filter-count">{{ filterCount }}</span>
        </button>
      </div>

      <!-- Filter panel -->
      <div v-if="panelOpen" id="activity-filter-panel" class="filter-panel" @keydown.esc="panelOpen = false">
        <HistoryDateFilters v-model:from="from" v-model:to="to" :error="dateError" @clear="clearFilters" />
        <label class="kind-field" for="activity-kind">{{ t('activity.filter.label') }}
          <select id="activity-kind" :value="filters.tab" @change="filters.tab = $event.target.value">
            <option v-for="kind in kinds" :key="kind" :value="kind">{{ t('activityFeed.kinds.' + kind) }}</option>
          </select>
        </label>
        <fieldset class="filter-group">
          <legend>{{ $t('activity.filter.date') }}</legend>
          <div class="option-row">
            <button v-for="r in RANGES" :key="r.value" type="button" :class="['option', { active: filters.range === r.value }]"
                    :aria-pressed="filters.range === r.value" @click="setRange(r.value)">{{ $t(r.label) }}</button>
          </div>
        </fieldset>
        <fieldset class="filter-group">
          <legend>{{ $t('activity.filter.material') }}</legend>
          <div class="option-row">
            <button v-for="m in MATERIALS" :key="m" type="button" :class="['option', { active: filters.material === m }]"
                    :aria-pressed="filters.material === m" @click="filters.material = m">
              <MaterialIcon :material="m" size="sm" />
              {{ m === 'all' ? $t('activity.filter.allMaterials') : $t('session.' + m) }}
            </button>
          </div>
        </fieldset>
        <div class="panel-actions">
          <button type="button" class="link-btn" :disabled="!filterCount && filters.tab === 'all'" @click="clearFilters">{{ $t('activity.filter.clear') }}</button>
          <button type="button" class="done-btn" @click="panelOpen = false">{{ $t('activity.filter.done') }}</button>
        </div>
      </div>

      <!-- Active filters, each removable -->
      <div v-if="filterCount && !panelOpen" class="active-filters">
        <button v-if="!TABS.includes(filters.tab)" type="button" class="active-chip" @click="filters.tab = 'all'"
                :aria-label="t('activity.filter.remove', { name:t('activityFeed.kinds.' + filters.tab) })">
          {{ t('activityFeed.kinds.' + filters.tab) }} <PhX weight="bold" aria-hidden="true" />
        </button>
        <button v-if="from || to" type="button" class="active-chip" @click="clearDates()"
                :aria-label="$t('activity.filter.remove', { name: rangeLabel })">
          {{ rangeLabel }} <PhX weight="bold" aria-hidden="true" />
        </button>
        <button v-if="filters.material !== 'all'" type="button" class="active-chip" @click="filters.material = 'all'"
                :aria-label="$t('activity.filter.remove', { name: $t('session.' + filters.material) })">
          <MaterialIcon :material="filters.material" size="sm" /> {{ $t('session.' + filters.material) }} <PhX weight="bold" aria-hidden="true" />
        </button>
        <button type="button" class="link-btn" @click="clearFilters">{{ $t('activity.filter.clear') }}</button>
      </div>

      <p v-if="!panelOpen && dateError" role="alert">{{ t(dateError) }}</p>
      <SkeletonList v-if="loading && !rows.length" variant="activity" :count="4" :label="t('activityFeed.loading')" />
      <div v-if="!loading && !error && !dateError && groups.length === 0" class="empty-state">
        <p>{{ $t('activity.noMatch') }}</p>
        <button v-if="filterCount" type="button" class="done-btn" @click="clearFilters">{{ $t('activity.filter.clear') }}</button>
      </div>

      <section v-for="group in groups" :key="group.key" class="day-group">
        <h2 class="day-label">{{ dayLabel(group) }}</h2>
        <div class="activity-list">
          <component :is="(entry.kind === 'session' || entry.kind === 'cashout' || (entry.kind === 'redemption' && !!entry.item?.voucher_code)) ? 'button' : 'div'" v-for="entry in group.entries" :key="entry.id"
                     :type="(entry.kind === 'session' || entry.kind === 'cashout' || (entry.kind === 'redemption' && !!entry.item?.voucher_code)) ? 'button' : undefined"
                     :class="['activity-item', { clickable: (entry.kind === 'session' || entry.kind === 'cashout' || (entry.kind === 'redemption' && !!entry.item?.voucher_code)) }]"
                     @click="openEntry(entry)">
            <div :class="['activity-icon', 'icon-' + entry.kind]" aria-hidden="true">
              <ProviderLogo v-if="entry.kind === 'cashout'" :type="entry.destinationType" :provider="entry.provider" :size="24" />
              <PhRecycle v-else-if="entry.kind === 'session' || entry.kind === 'item'" weight="regular" />
              <PhGift v-else-if="entry.kind === 'redemption'" weight="regular" />
              <PhCube v-else-if="entry.kind === 'compactor'" weight="regular" />
              <PhLeaf v-else-if="entry.kind === 'composter'" weight="regular" />
              <PhPlusMinus v-else weight="regular" />
            </div>
            <div class="activity-info">
              <span class="activity-title">{{ titleOf(entry) }} <span v-if="entry.simulated" class="demo-chip platform-activity">{{ $t('platform.simulated') }}</span><span v-else-if="entry.isDemo" class="demo-chip">{{ $t('activity.demoChip') }}</span></span>
              <span v-if="entry.kind === 'cashout'" :class="['cashout-badge', statusMeta(entry.status).tone]">{{ t(cashOutStatusKey(entry.item) || statusMeta(entry.status).labelKey) }}</span>
              <span class="activity-sub">{{ subtitleOf(entry) }}</span>
            </div>
            <span :class="['activity-pts', pointsClass(entry.pointsChange)]">{{ formatPoints(entry.pointsChange) }}</span>
            <PhCaretRight v-if="entry.kind === 'session'" class="row-caret" weight="regular" aria-hidden="true" />
            <span v-if="entry.kind === 'session'" class="sr-only">{{ $t('activity.detail.viewDetails') }}</span>
          </component>
        </div>
      </section>
      <button v-if="nextCursor && !error && !dateError" type="button" class="done-btn more-button" data-activity-more :disabled="loading" :aria-busy="loading" @click="more()">{{ loading ? t('activityFeed.loading') : t('activityFeed.more') }}</button>

    <VoucherModal v-if="voucher" :voucher="voucher" :fresh="false" @close="voucher = null" />
    <CashOutReceiptSheet v-if="receipt && !kiosk" :item="receipt" @close="receipt = null" />
    <Teleport to=".app-root">
      <SessionDetailModal v-if="openSessionCode" :session-code="openSessionCode" :is-demo="openSessionDemo" @close="openSessionCode = null" />
    </Teleport>
  </main>
</template>

<script setup>
import { publicPointReason } from '@/utils/pointIntegers'
import MaterialIcon from '@/components/MaterialIcon.vue'
import {cashOutStatusKey} from '@/utils/simulated'
import { ref, reactive, computed, inject, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { PhCaretRight, PhCube, PhFunnelSimple, PhGift, PhLeaf, PhPlusMinus, PhRecycle, PhX } from '@phosphor-icons/vue'
import DemoDataBadge from '@/components/DemoDataBadge.vue'
import { intlLocale } from '@/composables/useLanguage'
import { isKioskMode } from '@/services/api'
import { useAuthStore } from '@/store/auth'
import { useActivityRows } from '@/composables/useActivityRows'
import { historyDateError } from '@/composables/useHistoryRows'
import HistoryDateFilters from '@/components/HistoryDateFilters.vue'
import SkeletonList from '@/components/SkeletonList.vue'
import VoucherModal from '@/components/VoucherModal.vue'
import CashOutReceiptSheet from '@/components/cashout/CashOutReceiptSheet.vue'
import ProviderLogo from '@/components/cashout/ProviderLogo.vue'
import { EWALLET_SHORT, rm } from '@/components/cashout/providers'
import { statusMeta } from '@/utils/payout'
import { presentActivityEvents, groupByDay } from '@/utils/activityTimeline'
import SessionDetailModal from '@/components/SessionDetailModal.vue'

const { t, locale } = useI18n()

const TABS = ['all', 'recycling', 'rewards']
const RANGES = [
  { value: 'all', label: 'activity.filter.allTime' },
  { value: '7d',  label: 'activity.filter.last7' },
  { value: '30d', label: 'activity.filter.last30' },
]
// Glass is not accepted, so it is not offered as a filter.
const MATERIALS = ['all', 'plastic', 'aluminum', 'paper']

const panelOpen = ref(false)
const filters   = reactive({ tab: 'all', range: 'all', material: 'all' })
const from = ref(''), to = ref('')
watch([from, to], () => { filters.range = 'all' }, { flush:'sync' })
const auth = useAuthStore()
const kiosk = computed(() => { void auth.user; return isKioskMode() })
watch([kiosk, () => filters.tab], () => { if (kiosk.value && filters.tab === 'cashout') filters.tab = 'all' }, { immediate:true, flush:'sync' })
const kinds = computed(() => ['all','recycling','rewards','adjustment',...(!kiosk.value ? ['cashout'] : []),'redemption'])
const voucher = ref(null)
const receipt = ref(null)
function openEntry(entry) {
  if (entry.kind === 'cashout' && !kiosk.value) receipt.value = entry.item
  else if (entry.kind === 'redemption' && entry.item?.voucher_code) voucher.value = entry.item
  else if (entry.kind === 'session') openSession(entry)
}
const openSessionCode = ref(null)
const openSessionDemo = ref(false)

const dateError = computed(() => historyDateError(from.value, to.value))
const { rows, loading, error, nextCursor, more, retry, patchCashOuts } = useActivityRows({ dateError,
  getParams: () => ({ kind:filters.tab, material:filters.material, ...(from.value ? {from:from.value} : {}), ...(to.value ? {to:to.value} : {}) }),
  onInvalidate: () => { voucher.value = null; receipt.value = null; openSessionCode.value = null },
  onLoaded: events => {
    if (receipt.value) receipt.value = events.find(e => e.kind === 'cashout' && e.item.id === receipt.value.id)?.item || null
    if (voucher.value) voucher.value = events.find(e => e.kind === 'redemption' && e.item.id === voucher.value.id)?.item || null
  },
})
const sharedItems = inject('cashOutItems', null)
if (sharedItems) watch(sharedItems, items => { if (items && !kiosk.value) patchCashOuts(items) })
const timeline = computed(() => presentActivityEvents(rows.value))
const filterCount = computed(() => (from.value || to.value ? 1 : 0) + (filters.material !== 'all' ? 1 : 0) + (!TABS.includes(filters.tab) ? 1 : 0))
const groups = computed(() => groupByDay(timeline.value, new Date()))
const rangeLabel = computed(() => filters.range === 'all' ? [from.value, to.value].filter(Boolean).join(' – ') : t(RANGES.find(r => r.value === filters.range)?.label))
function clearDates() { from.value = ''; to.value = ''; filters.range = 'all' }
function clearFilters() { clearDates(); filters.material = 'all'; filters.tab = 'all' }
function setRange(range) {
  if (range === 'all') { clearDates(); return }
  const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', { timeZone:'Asia/Kuala_Lumpur', year:'numeric',month:'2-digit',day:'2-digit' }).formatToParts(new Date()).map(p=>[p.type,p.value]))
  to.value = `${parts.year}-${parts.month}-${parts.day}`
  const start = new Date(`${to.value}T00:00:00Z`); start.setUTCDate(start.getUTCDate() - (range === '7d' ? 6 : 29))
  from.value = start.toISOString().slice(0,10)
  filters.range = range
}

function openSession(entry) {
  if (!entry.sessionCode) return
  openSessionDemo.value = entry.isDemo === true
  openSessionCode.value = entry.sessionCode
}

const dateLocale = computed(() => intlLocale(locale.value))
function dayLabel(group) {
  if (group.kind === 'today') return t('activity.today')
  if (group.kind === 'yesterday') return t('activity.yesterday')
  if (group.kind === 'unknown') return t('activity.unknownDate')
  return group.date.toLocaleDateString(dateLocale.value, { timeZone:'UTC', day: 'numeric', month: 'short', year: 'numeric' })
}
function clock(ts) {
  const d = new Date(ts)
  return Number.isNaN(d.getTime()) ? '' : d.toLocaleTimeString(dateLocale.value, { timeZone:'Asia/Kuala_Lumpur', hour: '2-digit', minute: '2-digit' })
}
function materialList(materials) {
  return materials.map((m) => t('session.' + m).toLowerCase()).join(', ')
}
function titleOf(e) {
  const reason = publicPointReason(e.publicReason,t)
  if (e.kind === 'adjustment' && reason) return reason
  if (e.kind === 'session') return e.machineName ? t('activity.recycledAt', { machine: e.machineName }) : t('activity.recycledSession')
  if (e.kind === 'cashout' && e.simulated) return `${t('demoRole.simulatedRm')} ${rm(e.amountSen)}`
  if (e.kind === 'cashout') return t('activity.cashOut', { rm: rm(e.amountSen), provider: EWALLET_SHORT[e.provider] || e.provider || '' })
  if (e.kind === 'redemption') return t('activity.redemption', { name: e.title })
  return e.title
}
function subtitleOf(e) {
  const parts = []
  if (e.kind === 'session') {
    parts.push(t('activity.itemsCount', { n: e.itemCount }, e.itemCount))
    if (e.materials.length) parts.push(materialList(e.materials))
  }
  parts.push(clock(e.timestamp))
  return parts.filter(Boolean).join(' · ')
}
function formatPoints(n) {
  if (n == null) return ''
  return n > 0 ? `+${n}` : String(n)
}
function pointsClass(n) {
  if (n > 0) return 'pts-green'
  if (n < 0) return 'pts-red'
  return 'pts-zero'
}

</script>

<style scoped>
.kind-field { display:flex; flex-direction:column; gap:6px; color:var(--text-primary); }
.kind-field select { min-height:44px; max-width:100%; padding:8px 12px; border:1px solid var(--border); border-radius:8px; color:var(--text-primary); background:var(--bg-card); font:inherit; }
button:focus-visible, select:focus-visible { outline:2px solid var(--text-primary); outline-offset:2px; }
button:disabled { opacity:.6; cursor:default; }
.more-button { margin:12px 0; }

.cashout-badge { font-size:12px; font-weight:700; color:var(--text-primary); padding:3px 7px; border:1px solid var(--border); border-radius:8px; align-self:flex-start; }
.activity-page { padding: 20px 16px calc(96px + env(safe-area-inset-bottom)); max-width: 640px; margin: 0 auto; }
.page-title { font-size: 20px; font-weight: 700; color: var(--text-primary); margin-bottom: 16px; }
.loading-placeholder { display: flex; justify-content: center; padding: 24px; }
.load-error-notice {
  font-size: 12px; color: var(--accent-yellow);
  background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius);
  padding: 8px 12px; margin-bottom: 12px;
}
.empty-state {
  display: flex; flex-direction: column; align-items: center; gap: 12px;
  text-align: center; padding: 24px; color: var(--text-muted); font-size: 14px;
  background: var(--bg-card); border-radius: var(--radius); border: 1px solid var(--border);
}
.empty-state p { margin: 0; }
.empty-icon { width: 36px; height: 36px; color: var(--accent-blue); }
.empty-title { color: var(--text-primary); font-size: 15px; font-weight: 700; }
.start-link { display: inline-flex; align-items: center; min-height: 44px; padding: 0 24px; font-size: 14px; text-decoration: none; }
.title-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
.title-row .page-title { margin-bottom: 0; }

/* toolbar */
.toolbar { display: flex; flex-wrap:wrap; align-items: center; gap: 8px; margin-bottom: 12px; }
.tabs { flex: 1 1 260px; display: flex; gap: 4px; padding: 4px; background: var(--bg-card); border: 1px solid var(--border); border-radius: 999px; min-width: 0; }
.tab {
  flex: 1 1 auto; min-height: 44px; padding: 0 8px; border: none; border-radius: 999px; background: transparent;
  color: var(--text-secondary); font-size: 13px; font-weight: 600; cursor: pointer; min-width: 0; overflow-wrap: break-word; line-height: 1.25;
}
.tab.active { background: var(--accent-blue); color: #fff; }
/* Tamil words are long and must not break mid-word on a 360px phone. */
.tab:lang(ta) { font-size: 12px; padding: 0 6px; }
.filter-btn {
  display: inline-flex; align-items: center; gap: 6px; min-height: 44px; padding: 0 14px; flex-shrink: 0;
  border: 1px solid var(--border); border-radius: 999px; background: var(--bg-card); color: var(--text-primary);
  font-size: 13px; font-weight: 600; cursor: pointer;
}
.filter-btn :deep(svg) { width: 16px; height: 16px; }
.filter-btn.active { border-color: var(--accent-blue); color: var(--accent-blue); }
.filter-count {
  min-width: 18px; height: 18px; padding: 0 5px; border-radius: 999px; background: var(--accent-blue); color: #fff;
  font-size: 12px; line-height: 18px; text-align: center;
}

/* filter panel */
.filter-panel {
  background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius);
  padding: 14px; margin-bottom: 12px; display: flex; flex-direction: column; gap: 14px;
}
.filter-group { border: none; margin: 0; padding: 0; }
.filter-group legend { font-size: 12px; font-weight: 600; color: var(--text-muted); margin-bottom: 8px; padding: 0; }
.option-row { display: flex; flex-wrap: wrap; gap: 8px; }
.option {
  min-height: 44px; padding: 0 14px; border-radius: 999px; border: 1px solid var(--border);
  background: transparent; color: var(--text-secondary); font-size: 13px; cursor: pointer;
}
.option.active { background: var(--accent-blue); border-color: var(--accent-blue); color: #fff; }
.panel-actions { display: flex; justify-content: space-between; align-items: center; }
.done-btn {
  min-height: 44px; padding: 0 18px; border-radius: 999px; border: none;
  background: var(--accent-blue); color: #fff; font-size: 13px; font-weight: 600; cursor: pointer;
}
.link-btn { min-height:44px; background: none; border: none; padding: 8px 4px; color: var(--accent-blue); font-size: 13px; font-weight: 600; cursor: pointer; }
.link-btn:disabled { color: var(--text-muted); cursor: default; }

/* active filters */
.active-filters { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 12px; }
.active-chip {
  display: inline-flex; align-items: center; gap: 6px; min-height: 44px; padding: 0 10px 0 12px;
  border-radius: 999px; border: 1px solid var(--accent-blue); background: transparent; color: var(--accent-blue);
  font-size: 12px; font-weight: 600; cursor: pointer;
}
.active-chip :deep(svg) { width: 12px; height: 12px; }

/* list */
.day-group { margin-bottom: 16px; }
.day-label { font-size: 12px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--text-muted); margin: 0 0 8px 4px; }
.activity-list { background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; }
.activity-item { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-bottom: 1px solid var(--border); min-height: 56px; }
.activity-item:last-child { border-bottom: none; }
button.activity-item { width: 100%; border-left: none; border-right: none; border-top: none; background: transparent; text-align: left; font: inherit; color: inherit; }
button.activity-item:last-child { border-bottom: none; }
.activity-item.clickable { cursor: pointer; }
.activity-item.clickable:hover { background: var(--bg-hover, rgba(0,0,0,0.03)); }
.activity-icon { width: 32px; height: 32px; flex-shrink: 0; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: var(--bg-secondary, rgba(0,0,0,0.04)); }
.activity-icon :deep(svg) { width: 18px; height: 18px; }
.icon-session, .icon-item { color: var(--accent-green); }
.icon-redemption { color: var(--accent-blue); }
.icon-adjustment { color: var(--text-secondary); }
.icon-compactor { color: #b45309; }
.icon-composter { color: var(--accent-green); }
.activity-info { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.demo-chip { display: inline-block; margin-left: 6px; padding: 1px 8px; border-radius: 999px; background: #FEF3C7; color: #92400E; border: 1px solid #FCD34D; font-size: 12px; font-weight: 700; line-height: 1.5; vertical-align: middle; }
.activity-title { font-size: 14px; font-weight: 600; color: var(--text-primary); overflow-wrap: anywhere; }
.activity-sub { font-size: 12px; color: var(--text-muted); }
.activity-pts { font-size: 15px; font-weight: 700; flex-shrink: 0; }
.pts-green { color: var(--accent-green); }
.pts-red { color: var(--accent-red); }
.pts-zero { color: var(--text-muted); }
.row-caret { width: 16px; height: 16px; flex-shrink: 0; color: var(--text-muted); }
.sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; border: 0; }
.spinner-sm { width: 20px; height: 20px; border: 2px solid var(--border); border-top-color: var(--accent-blue); border-radius: 50%; animation: spin 0.7s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) { .spinner-sm { animation-duration: 2s; } }
@media (min-width: 769px) {
  .cashout-badge { font-size:12px; font-weight:700; color:var(--text-primary); padding:3px 7px; border:1px solid var(--border); border-radius:8px; align-self:flex-start; }
.activity-page {
    max-width: var(--recycler-desktop-content-width);
    padding-inline: var(--recycler-desktop-gutter);
  }
}
</style>
