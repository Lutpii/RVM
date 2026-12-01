<template>
  <div class="status">
    <div class="head">
      <span :class="['icon', meta.tone]" aria-hidden="true"><component :is="icons[meta.icon]" :size="28" weight="bold" /></span>
      <h3 class="title">{{ isSimulated(redemption) ? $t('demoRole.demoRequest') : redemption.status === 'pending' ? $t('cashOut.received.title') : $t(meta.labelKey) }}</h3>
      <div class="amount">{{ isSimulated(redemption) ? $t('demoRole.simulatedRm') : 'RM' }} {{ rm(redemption.amount_sen) }}</div>
      <div class="dest">{{ providerLabel }} · {{ redemption.destination?.masked }}</div>
    </div>

    <p v-if="isSimulated(redemption)" role="status">{{ $t(cashOutStatusKey(redemption)) }}</p>
    <ol v-else class="tracker">
      <li class="done">
        <strong>{{ $t('cashOut.tracker.received') }}</strong>
        <small>{{ $t('cashOut.tracker.receivedAt', { date: when(redemption.created_at), points: redemption.points_spent }) }}</small>
      </li>
      <template v-if="redemption.status === 'rejected' || redemption.status === 'failed'">
        <li class="bad">
          <strong>{{ $t(meta.labelKey) }}</strong>
          <small>{{ reasonText }} · {{ $t('cashOut.tracker.returned', { points: redemption.points_spent }) }}</small>
        </li>
      </template>
      <template v-else>
        <li :class="redemption.status === 'paid' ? 'done' : 'now'">
          <strong>{{ $t('cashOut.tracker.transferring') }}</strong>
          <small>{{ $t('cashOut.tracker.within') }}</small>
        </li>
        <li :class="redemption.status === 'paid' ? 'done' : ''">
          <strong>{{ $t('cashOut.tracker.paid') }}</strong>
          <small v-if="redemption.status === 'paid'">{{ $t('cashOut.tracker.paidAt', { date: when(redemption.paid_at), ref: redemption.payout_reference }) }}</small>
          <small v-else>{{ $t('cashOut.tracker.email') }}</small>
        </li>
      </template>
    </ol>

    <p v-if="!isSimulated(redemption) && redemption.status === 'pending'" class="note">{{ $t('cashOut.received.note') }}</p>
    <button type="button" class="secondary" @click="$emit('back')">{{ $t('cashOut.backHome') }}</button>
  </div>
</template>

<script setup>
import {isSimulated,cashOutStatusKey} from '@/utils/simulated'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhArrowsLeftRight, PhCheckCircle, PhHourglassMedium, PhWarningCircle, PhXCircle } from '@phosphor-icons/vue'
import { statusMeta } from '@/utils/payout'
import { EWALLET_SHORT, rm } from './providers'

const props = defineProps({ redemption: { type: Object, required: true } })
defineEmits(['back'])
const { t, te, locale } = useI18n()

const icons = { PhArrowsLeftRight, PhCheckCircle, PhHourglassMedium, PhWarningCircle, PhXCircle }
const meta = computed(() => statusMeta(props.redemption.status))
const providerLabel = computed(() => EWALLET_SHORT[props.redemption.destination?.provider] || props.redemption.destination?.provider)
const reasonText = computed(() => {
  const r = props.redemption.reject_reason
  return r && te(`cashOut.reasons.${r}`) ? t(`cashOut.reasons.${r}`) : (r || '')
})

function when(value) {
  if (!value) return ''
  const tag = { en: 'en-MY', my: 'ms-MY', id: 'id-ID' }[locale.value] || 'en-MY'
  return new Intl.DateTimeFormat(tag, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).format(new Date(value))
}
</script>

<style scoped>
.status { display: flex; flex-direction: column; gap: 12px; }
.head { text-align: center; }
.icon { width: 56px; height: 56px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 6px; }
.icon.amber { background: rgba(245, 158, 11, 0.15); color: #b45309; }
.icon.blue { background: rgba(59, 130, 246, 0.15); color: #1d4ed8; }
.icon.green { background: rgba(22, 163, 74, 0.15); color: #15803d; }
.icon.red { background: rgba(239, 68, 68, 0.15); color: #b91c1c; }
.title { margin: 0; font-family: 'Plus Jakarta Sans', sans-serif; font-size: 18px; color: var(--text-primary); }
.amount { font-size: 28px; font-weight: 800; color: #16a34a; }
.dest { font-size: 14px; color: var(--text-secondary); }
.tracker { list-style: none; margin: 0; padding: 14px 14px 2px 40px; background: var(--bg-card); border: 1px solid var(--border); border-radius: 10px; }
.tracker li { position: relative; padding-bottom: 14px; color: var(--text-primary); font-size: 15px; }
.tracker li strong { display: block; font-weight: 600; }
.tracker li small { display: block; font-size: 13px; color: var(--text-muted); }
.tracker li::before { content: ''; position: absolute; left: -26px; top: 3px; width: 12px; height: 12px; border-radius: 50%; background: var(--bg-card); border: 2px solid var(--border); }
.tracker li::after { content: ''; position: absolute; left: -20px; top: 19px; width: 2px; height: calc(100% - 16px); background: var(--border); }
.tracker li:last-child::after { display: none; }
.tracker li.done::before { background: #16a34a; border-color: #16a34a; }
.tracker li.done::after { background: #16a34a; }
.tracker li.now::before { border-color: #d97706; }
.tracker li.bad::before { background: #dc2626; border-color: #dc2626; }
.note { margin: 0; padding: 10px 12px; border-radius: 10px; background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.35); color: var(--text-primary); font-size: 14px; }
.secondary { min-height: 48px; border: 1px solid var(--border); border-radius: 10px; background: var(--bg-card); color: var(--text-primary); font-size: 15px; font-weight: 700; cursor: pointer; }
.secondary:focus-visible { outline: 2px solid #16a34a; outline-offset: 2px; }
</style>
