<template>
  <div>
    <div v-if="loading" class="loading" aria-busy="true"><span class="spinner" aria-hidden="true"></span></div>
    <div v-else-if="!items.length" class="empty">
      <PhReceipt :size="32" aria-hidden="true" />
      <strong>{{ $t('cashOut.history.empty') }}</strong>
      <span>{{ $t('cashOut.history.emptyHint') }}</span>
    </div>
    <ul v-else class="list">
      <li v-for="r in items" :key="r.id">
        <button type="button" class="row" @click="$emit('open', r)">
        <ProviderLogo :type="r.destination?.type" :provider="r.destination?.provider" :bank-code="r.destination?.bank_code" />
        <div class="info">
          <span class="line1">{{ isSimulated(r) ? $t('demoRole.simulatedRm') : 'RM' }} {{ rm(r.amount_sen) }} · {{ EWALLET_SHORT[r.destination?.provider] || r.destination?.provider }}</span>
          <span class="line2">{{ detail(r) }}</span>
          <span v-if="isSimulated(r)" class="line2">{{ $t(cashOutStatusKey(r)) }}</span>
        </div>
        <span :class="['badge', statusMeta(r.status).tone]">
          <component :is="icons[statusMeta(r.status).icon]" :size="14" weight="bold" aria-hidden="true" />
          <span class="badge-label">{{ $t(badgeKey(r)) }}</span>
        </span>
        </button>
      </li>
    </ul>
  </div>
</template>

<script setup>
import {isSimulated,cashOutStatusKey} from '@/utils/simulated'
import { useI18n } from 'vue-i18n'
import { PhArrowsLeftRight, PhCheckCircle, PhHourglassMedium, PhReceipt, PhWarningCircle, PhXCircle } from '@phosphor-icons/vue'
import { statusMeta } from '@/utils/payout'
import { EWALLET_SHORT, rm } from './providers'
import ProviderLogo from './ProviderLogo.vue'

defineProps({
  items: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
})
defineEmits(['open'])
const { t, te, locale } = useI18n()
const icons = { PhArrowsLeftRight, PhCheckCircle, PhHourglassMedium, PhWarningCircle, PhXCircle }

function badgeKey(row) {
  if (isSimulated(row)) {
    if (row.status === 'paid') return 'demoRole.requestCompletedLabel'
    if (['pending','processing'].includes(row.status)) return 'demoRole.requestProcessingLabel'
  }
  return statusMeta(row.status).labelKey
}

function date(value) {
  if (!value) return ''
  const tag = { en: 'en-MY', my: 'ms-MY', id: 'id-ID' }[locale.value] || 'en-MY'
  return new Intl.DateTimeFormat(tag, { timeZone: 'Asia/Kuala_Lumpur', day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(value))
}

function detail(r) {
  if (r.provenance === 'legacy') return `${date(r.created_at)} · ${t('cashOut.history.legacy')}`
  if (r.status === 'paid' && r.payout_reference) return `${date(r.paid_at || r.created_at)} · ${t('cashOut.history.ref', { ref: r.payout_reference })}`
  if (r.status === 'rejected' || r.status === 'failed') {
    const reason = r.reject_reason && te(`cashOut.reasons.${r.reject_reason}`) ? t(`cashOut.reasons.${r.reject_reason}`) : (r.reject_reason || '')
    return [reason, t('cashOut.history.returned', { points: r.points_spent })].filter(Boolean).join(' · ')
  }
  return `${date(r.created_at)} · ${(r.destination?.masked || '').replace(/ /g, ' ')}`
}
</script>

<style scoped>
.info { min-width:0; }
.line1 { overflow-wrap:anywhere; white-space:normal; }
.loading { display: flex; justify-content: center; padding: 24px; }
.spinner { width: 22px; height: 22px; border: 2px solid var(--border); border-top-color: #16a34a; border-radius: 50%; animation: spin 0.7s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) { .spinner { animation: none; } }
.empty { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 28px 16px; text-align: center; color: var(--text-muted); background: var(--bg-card); border: 1px dashed var(--border); border-radius: 10px; }
.empty strong { color: var(--text-primary); font-size: 15px; }
.empty span { font-size: 14px; }
.list { list-style: none; margin: 0; padding: 0; background: var(--bg-card); border: 1px solid var(--border); border-radius: 10px; }
.row { width:100%; min-height:44px; border:0; background:transparent; text-align:left; font-family:inherit; cursor:pointer; color:var(--text-primary); display: flex; align-items: center; gap: 10px; padding: 12px 14px; }
.list > li + li { border-top: 1px solid var(--border); }
.row:focus-visible { outline:2px solid var(--text-primary); outline-offset:-2px; }
.logo { width: 38px; height: 26px; object-fit: contain; flex: none; }
.logo.bank { display: inline-flex; align-items: center; justify-content: center; border-radius: 6px; background: var(--bg-hover); color: var(--text-secondary); }
.info { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.line1 { font-size: 15px; font-weight: 600; color: var(--text-primary); }
.line2 { font-size: 13px; color: var(--text-secondary); overflow-wrap: anywhere; }
.badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 9px; border-radius: 999px; font-size: 12px; font-weight: 700; white-space: normal; min-width: 0; max-width: 50%; box-sizing: border-box; }
.badge svg { flex: none; }
.badge-label { min-width: 0; overflow-wrap: anywhere; }
.badge.amber { background: rgba(245, 158, 11, 0.16); color: #92400e; }
.badge.blue { background: rgba(59, 130, 246, 0.16); color: #1e40af; }
.badge.green { background: rgba(22, 163, 74, 0.16); color: #166534; }
.badge.red { background: rgba(239, 68, 68, 0.16); color: #991b1b; }
[data-theme="dark"] .badge.amber { color: #fbbf24; }
[data-theme="dark"] .badge.blue { color: #93c5fd; }
[data-theme="dark"] .badge.green { color: #4ade80; }
[data-theme="dark"] .badge.red { color: #fca5a5; }
</style>
