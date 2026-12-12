<!-- FrontEnd/src/views/ActivityView.vue -->
<!-- Recycler activity (U05): date/type chips and entries grouped by day. -->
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

      <!-- Each chip owns its anchored popover; on phones the same dialog is a sheet. -->
      <div class="toolbar">
        <div v-for="chip in chips" :key="chip.id" :class="['filter-chip', { active: chip.active }]">
          <button :ref="el => chipButtons[chip.id] = el" type="button" class="chip-trigger"
                  :data-date-chip="chip.id === 'date' ? '' : undefined" :data-type-chip="chip.id === 'type' ? '' : undefined"
                  aria-haspopup="dialog" :aria-expanded="openFilter === chip.id" :aria-controls="'activity-filter-' + chip.id"
                  @click="toggleFilter(chip.id)">
            <component :is="chip.icon" weight="regular" aria-hidden="true" />
            <span>{{ chip.label }}</span>
            <PhCaretDown weight="bold" aria-hidden="true" />
          </button>
          <button v-if="chip.active" type="button" class="chip-remove"
                  :aria-label="t('activity.filter.remove', { name: chip.label })" @click="resetFilter(chip.id)">
            <PhX weight="bold" aria-hidden="true" />
          </button>
          <template v-if="openFilter === chip.id">
            <div class="filter-scrim" data-filter-scrim aria-hidden="true" @click="closeFilter" />
            <section :id="'activity-filter-' + chip.id" :ref="setDialogElement" class="filter-dialog" role="dialog"
                     :aria-labelledby="'activity-filter-heading-' + chip.id" :aria-modal="phone ? true : undefined">
              <div class="sheet-grab" aria-hidden="true" />
              <h2 :id="'activity-filter-heading-' + chip.id" :ref="setDialogHeading" tabindex="-1">{{ chip.heading }}</h2>
              <template v-if="chip.id === 'date'">
                <button v-for="range in RANGES" :key="range.value" type="button" class="filter-option"
                        :data-range="range.value" :aria-pressed="!pickingDates && filters.range === range.value" @click="setRange(range.value)">
                  <span>{{ t(range.label) }}</span>
                  <PhCheck v-if="!pickingDates && filters.range === range.value" data-selected-check weight="bold" aria-hidden="true" />
                </button>
                <button type="button" class="filter-option" data-pick-dates :aria-pressed="pickingDates || filters.range === 'custom'"
                        :aria-expanded="pickingDates" aria-controls="activity-custom-dates" @click="pickingDates = true">
                  <span>{{ t('activity.filter.pickDates') }}</span>
                  <PhCheck v-if="pickingDates || filters.range === 'custom'" data-selected-check weight="bold" aria-hidden="true" />
                  <PhCaretDown v-else weight="regular" aria-hidden="true" />
                </button>
                <form v-if="pickingDates" id="activity-custom-dates" @submit.prevent="applyDates">
                  <div class="date-fields">
                    <label for="history-from">{{ t('rewardHistory.from') }}
                      <input id="history-from" type="date" :value="draft.from" :aria-invalid="!!draftError" :aria-describedby="dateDescription"
                             @input="draft.from = $event.target.value" />
                    </label>
                    <label for="history-to">{{ t('rewardHistory.to') }}
                      <input id="history-to" type="date" :value="draft.to" :aria-invalid="!!draftError" :aria-describedby="dateDescription"
                             @input="draft.to = $event.target.value" />
                    </label>
                  </div>
                  <p id="activity-date-hint" class="date-hint">{{ t('rewardHistory.mytDates') }}</p>
                  <p v-if="draftError" id="activity-date-error" class="date-error" role="alert">{{ t(draftError) }}</p>
                  <button type="submit" class="done-btn apply-dates" data-apply-dates>{{ t('activity.filter.apply') }}</button>
                </form>
              </template>
              <template v-else>
                <button v-for="kind in kinds" :key="kind.value" type="button" class="filter-option"
                        :data-kind="kind.value" :aria-pressed="filters.kind === kind.value" @click="setKind(kind.value)">
                  <component :is="kind.icon" weight="regular" aria-hidden="true" />
                  <span>{{ t('activityFeed.kinds.' + kind.value) }}</span>
                  <PhCheck v-if="filters.kind === kind.value" data-selected-check weight="bold" aria-hidden="true" />
                </button>
              </template>
            </section>
          </template>
        </div>
      </div>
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
import {cashOutStatusKey} from '@/utils/simulated'
import { ref, reactive, computed, inject, watch, nextTick, onMounted, onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhCalendarBlank, PhCaretDown, PhCaretRight, PhCheck, PhCube, PhGift, PhLeaf, PhPlusMinus, PhRecycle, PhSquaresFour, PhWallet, PhX } from '@phosphor-icons/vue'
import DemoDataBadge from '@/components/DemoDataBadge.vue'
import { intlLocale } from '@/composables/useLanguage'
import { isKioskMode } from '@/services/api'
import { useAuthStore } from '@/store/auth'
import { useActivityRows } from '@/composables/useActivityRows'
import { historyDateError } from '@/composables/useHistoryRows'
import SkeletonList from '@/components/SkeletonList.vue'
import VoucherModal from '@/components/VoucherModal.vue'
import CashOutReceiptSheet from '@/components/cashout/CashOutReceiptSheet.vue'
import ProviderLogo from '@/components/cashout/ProviderLogo.vue'
import { EWALLET_SHORT, rm } from '@/components/cashout/providers'
import { statusMeta } from '@/utils/payout'
import { presentActivityEvents, groupByDay } from '@/utils/activityTimeline'
import SessionDetailModal from '@/components/SessionDetailModal.vue'

const { t, locale } = useI18n()

const RANGES = [
  { value: 'all', label: 'activity.filter.allTime' },
  { value: '7d',  label: 'activity.filter.last7' },
  { value: '30d', label: 'activity.filter.last30' },
  { value: 'month', label: 'activity.filter.thisMonth' },
]

const filters = reactive({ kind: 'all', range: 'all' })
const from = ref(''), to = ref('')
const openFilter = ref(null)
const pickingDates = ref(false)
const draft = reactive({ from: '', to: '' })
const draftError = computed(() => historyDateError(draft.from, draft.to))
const dateDescription = computed(() => 'activity-date-hint' + (draftError.value ? ' activity-date-error' : ''))
const auth = useAuthStore()
const kiosk = computed(() => { void auth.user; return isKioskMode() })
watch([kiosk, () => filters.kind], () => { if (kiosk.value && filters.kind === 'cashout') filters.kind = 'all' }, { immediate:true, flush:'sync' })
const kinds = computed(() => [
  { value: 'all', icon: PhSquaresFour },
  { value: 'recycling', icon: PhRecycle },
  { value: 'redemption', icon: PhGift },
  ...(!kiosk.value ? [{ value: 'cashout', icon: PhWallet }] : []),
  { value: 'adjustment', icon: PhPlusMinus },
])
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
  getParams: () => ({ kind:filters.kind, ...(from.value ? {from:from.value} : {}), ...(to.value ? {to:to.value} : {}) }),
  onInvalidate: () => { voucher.value = null; receipt.value = null; openSessionCode.value = null },
  onLoaded: events => {
    if (receipt.value) receipt.value = events.find(e => e.kind === 'cashout' && e.item.id === receipt.value.id)?.item || null
    if (voucher.value) voucher.value = events.find(e => e.kind === 'redemption' && e.item.id === voucher.value.id)?.item || null
  },
})
const sharedItems = inject('cashOutItems', null)
if (sharedItems) watch(sharedItems, items => { if (items && !kiosk.value) patchCashOuts(items) })
const timeline = computed(() => presentActivityEvents(rows.value))
const filterCount = computed(() => (from.value || to.value ? 1 : 0) + (filters.kind !== 'all' ? 1 : 0))
const groups = computed(() => groupByDay(timeline.value, new Date()))
const rangeLabel = computed(() => {
  if (filters.range !== 'custom') return t(RANGES.find(r => r.value === filters.range).label)
  const format = value => new Date(`${value}T00:00:00Z`).toLocaleDateString(intlLocale(locale.value), {
    timeZone: 'UTC', day: 'numeric', month: 'short',
    ...(from.value && to.value && from.value.slice(0, 4) !== to.value.slice(0, 4) ? { year: 'numeric' } : {}),
  })
  if (!from.value) return `${t('rewardHistory.to')} ${format(to.value)}`
  if (!to.value) return `${t('rewardHistory.from')} ${format(from.value)}`
  return `${format(from.value)} – ${format(to.value)}`
})
function clearDates() { from.value = ''; to.value = ''; filters.range = 'all' }
function clearFilters() { clearDates(); filters.kind = 'all' }
function resetFilter(id) { if (id === 'date') clearDates(); else filters.kind = 'all' }
function setRange(range) {
  if (range === 'all') { clearDates(); closeFilter(); return }
  const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', { timeZone:'Asia/Kuala_Lumpur', year:'numeric',month:'2-digit',day:'2-digit' }).formatToParts(new Date()).map(p=>[p.type,p.value]))
  to.value = `${parts.year}-${parts.month}-${parts.day}`
  const start = new Date(`${to.value}T00:00:00Z`)
  if (range === 'month') start.setUTCDate(1)
  else start.setUTCDate(start.getUTCDate() - (range === '7d' ? 6 : 29))
  from.value = start.toISOString().slice(0,10)
  filters.range = range
  closeFilter()
}

function applyDates() {
  if (draftError.value) return
  from.value = draft.from; to.value = draft.to
  filters.range = from.value || to.value ? 'custom' : 'all'
  closeFilter()
}
function setKind(kind) { filters.kind = kind; closeFilter() }

const chips = computed(() => [
  { id: 'date', label: rangeLabel.value, heading: t('activity.filter.date'), icon: PhCalendarBlank, active: !!(from.value || to.value) },
  { id: 'type', label: t(filters.kind === 'all' ? 'activity.filter.allTypes' : 'activityFeed.kinds.' + filters.kind), heading: t('activity.filter.label'), icon: PhSquaresFour, active: filters.kind !== 'all' },
])

const phone = ref(false)
const chipButtons = {}
let dialogElement, dialogHeading, mediaQuery, previousOverflow
function setDialogElement(el) { dialogElement = el }
function setDialogHeading(el) { dialogHeading = el }
function syncScrollLock() {
  if (!document.body) return
  if (openFilter.value && phone.value) {
    if (previousOverflow === undefined) previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
  } else if (previousOverflow !== undefined) {
    document.body.style.overflow = previousOverflow; previousOverflow = undefined
  }
}
function updatePhone() { phone.value = mediaQuery?.matches ?? window.innerWidth <= 768; syncScrollLock() }
async function toggleFilter(id) {
  if (openFilter.value === id) { closeFilter(); return }
  draft.from = from.value; draft.to = to.value
  pickingDates.value = false
  openFilter.value = id
  syncScrollLock()
  await nextTick()
  if (openFilter.value === id) dialogHeading?.focus()
}
function closeFilter() {
  const id = openFilter.value
  openFilter.value = null
  syncScrollLock()
  // Wait for the dialog to leave the DOM before restoring the trigger.
  nextTick(() => { if (!openFilter.value) chipButtons[id]?.focus() })
}
function onFilterKeydown(event) {
  if (!openFilter.value) return
  if (event.key === 'Escape') { event.preventDefault(); closeFilter(); return }
  if (event.key !== 'Tab' || !phone.value) return
  const controls = [...dialogElement.querySelectorAll('button:not(:disabled), input:not(:disabled), [tabindex="0"]')]
  const first = controls[0], last = controls.at(-1), active = document.activeElement
  if ((event.shiftKey && (active === first || active === dialogHeading)) || (!event.shiftKey && active === last)) {
    event.preventDefault(); (event.shiftKey ? last : first)?.focus()
  }
}
onMounted(() => {
  mediaQuery = window.matchMedia?.('(max-width: 768px)')
  updatePhone()
  mediaQuery?.addEventListener('change', updatePhone)
  document.addEventListener?.('keydown', onFilterKeydown)
})
onBeforeUnmount(() => {
  mediaQuery?.removeEventListener('change', updatePhone)
  document.removeEventListener?.('keydown', onFilterKeydown)
  if (previousOverflow !== undefined && document.body) document.body.style.overflow = previousOverflow
})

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
button:focus-visible, input:focus-visible, .filter-dialog h2:focus-visible { outline:2px solid var(--text-primary); outline-offset:2px; }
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

/* Filter colors are derived from the same tokens in light and dark themes. */
.toolbar {
  --filter-active-text: color-mix(in srgb, var(--accent-blue) 65%, var(--text-primary));
  --filter-action-bg: color-mix(in srgb, var(--accent-blue) 90%, black);
  --filter-scrim: rgb(0 0 0 / .45);
  display: flex; flex-wrap:wrap; align-items: center; gap: 8px; margin-bottom: 12px;
}
:global([data-theme="dark"] .activity-page .toolbar) { --filter-scrim: rgb(0 0 0 / .65); }
.filter-chip { position: relative; display: inline-flex; align-items: center; max-width: 100%; border: 1px solid var(--border); border-radius: 999px; color: var(--text-primary); background: var(--bg-card); }
.filter-chip.active { border-color: var(--accent-blue); background: color-mix(in srgb, var(--accent-blue) 10%, var(--bg-card)); color: var(--filter-active-text); }
.chip-trigger, .chip-remove { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; border: 0; border-radius: 999px; background: transparent; color: inherit; cursor: pointer; }
.chip-trigger { gap: 5px; padding: 0 10px; font-size: 13px; font-weight: 600; min-width: 0; }
.filter-chip.active .chip-trigger { gap: 3px; padding-inline: 4px; }
.chip-trigger span { overflow-wrap: break-word; }
.chip-trigger :deep(svg) { width: 16px; height: 16px; flex-shrink: 0; }
.chip-trigger :deep(svg:last-child) { width: 12px; height: 12px; }
.chip-remove { width: 44px; flex-shrink: 0; }
.chip-remove :deep(svg) { width: 22px; height: 22px; padding: 4px; border-radius: 50%; background: color-mix(in srgb, var(--accent-blue) 18%, var(--bg-card)); }
.chip-trigger:hover, .chip-remove:hover { background: var(--bg-hover); }
.filter-scrim { position: fixed; inset: 0; z-index: 1100; background: transparent; }
.filter-dialog { position: absolute; top: calc(100% + 8px); left: 0; z-index: 1101; width: 320px; max-width: calc(100vw - 32px); max-height: min(640px, 80dvh); overflow-y: auto; overscroll-behavior: contain; padding: 16px; border: 1px solid var(--border); border-radius: var(--radius); color: var(--text-primary); background: var(--bg-card); box-shadow: var(--shadow); }
.filter-dialog h2 { margin: 0 0 8px; font-size: 16px; font-weight: 700; }
.sheet-grab { display: none; }
.filter-option { display: flex; align-items: center; gap: 10px; width: 100%; min-height: 48px; padding: 10px 4px; border: 0; border-bottom: 1px solid var(--border); color: var(--text-primary); background: transparent; font: inherit; font-size: 14px; text-align: left; cursor: pointer; }
.filter-option span { flex: 1; min-width: 0; overflow-wrap: break-word; }
.filter-option :deep(svg) { width: 18px; height: 18px; flex-shrink: 0; }
.filter-option[aria-pressed="true"] { font-weight: 700; background: color-mix(in srgb, var(--accent-blue) 10%, var(--bg-card)); color: var(--filter-active-text); }
.filter-option:hover { background: var(--bg-hover); }
.date-fields { display: flex; gap: 10px; margin-top: 12px; }
.date-fields label { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4px; font-size: 13px; }
.date-fields input { width: 100%; min-width: 0; min-height: 44px; padding: 8px; border: 1px solid var(--border); border-radius: 10px; background: var(--bg-card); color: var(--text-primary); font: inherit; color-scheme: dark; }
:global([data-theme="light"] .activity-page .date-fields input) { color-scheme: light; }
.date-hint { margin: 6px 0 10px; color: var(--text-secondary); font-size: 12px; }
.date-error { margin: 8px 0; color: var(--text-primary); font-size: 14px; }
.apply-dates { width: 100%; }
.done-btn {
  min-height: 44px; padding: 0 18px; border-radius: 999px; border: none;
  background: var(--accent-blue); color: var(--text-on-accent); font-size: 13px; font-weight: 600; cursor: pointer;
}
.done-btn.apply-dates { background: var(--filter-action-bg); }
@media (max-width: 768px) {
  .filter-scrim { background: var(--filter-scrim); }
  .filter-dialog { position: fixed; inset: auto 0 0; width: 100%; max-width: none; max-height: calc(100dvh - 24px); padding: 10px 16px calc(20px + env(safe-area-inset-bottom)); border-radius: 20px 20px 0 0; }
  .sheet-grab { display: block; width: 40px; height: 4px; margin: 0 auto 16px; border-radius: 999px; background: var(--border); }
}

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
