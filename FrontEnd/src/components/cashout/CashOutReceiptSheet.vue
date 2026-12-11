<script setup>
import {isSimulated,cashOutStatusKey} from '@/utils/simulated'
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhX, PhCopy, PhCheckCircle } from '@phosphor-icons/vue'
import ProviderLogo from './ProviderLogo.vue'
import { EWALLET_SHORT, rm } from './providers'
import { receiptSteps } from '@/utils/cashOutReceipt'
const props = defineProps({ item: { type: Object, required: true } })
const emit = defineEmits(['close'])
const { t, te, locale } = useI18n()
const steps = computed(() => receiptSteps(props.item))
const copied = ref(false)
const closeBtn = ref(null)
const sheet = ref(null)
let returnFocus = null
let copyTimer
const provider = computed(() => EWALLET_SHORT[props.item.destination?.provider] || props.item.destination?.provider || '')
const reason = computed(() => te(`cashOut.reasons.${props.item.reject_reason}`) ? t(`cashOut.reasons.${props.item.reject_reason}`) : props.item.reject_reason)
function when(value) {
  if (!value || Number.isNaN(new Date(value).getTime())) return ''
  return new Intl.DateTimeFormat({en:'en-MY',my:'ms-MY',id:'id-ID'}[locale.value] || 'en-MY', {timeZone:'Asia/Kuala_Lumpur',dateStyle:'medium',timeStyle:'short'}).format(new Date(value))
}
async function copyReference() {
  try {
    await navigator.clipboard.writeText(String(props.item.payout_reference))
    copied.value = true; clearTimeout(copyTimer); copyTimer = setTimeout(() => { copied.value = false }, 2000)
  } catch { /* Reference stays selectable if clipboard permission is unavailable. */ }
}
function onKey(event) {
  if (event.key === 'Escape') { event.preventDefault(); emit('close') }
  if (event.key !== 'Tab') return
  const buttons = [...sheet.value.querySelectorAll('button:not(:disabled), [href], [tabindex="0"]')]
  const first = buttons[0], last = buttons[buttons.length - 1]
  if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus() }
  else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus() }
}
onMounted(async () => { returnFocus = document.activeElement; await nextTick(); closeBtn.value?.focus() })
onBeforeUnmount(() => { clearTimeout(copyTimer); returnFocus?.focus?.() })
</script>
<template>
  <Teleport to="body">
    <div class="receipt-overlay" @click.self="emit('close')">
      <section ref="sheet" class="receipt-sheet" role="dialog" aria-modal="true" aria-labelledby="receipt-title" @keydown="onKey">
        <header><h2 id="receipt-title">{{ t('cashOut.receipt.title') }}</h2><button ref="closeBtn" type="button" :aria-label="t('cashOut.receipt.close')" @click="emit('close')"><PhX :size="20" aria-hidden="true" /></button></header>
        <p v-if="isSimulated(item)" role="status">{{ t(cashOutStatusKey(item)) }}</p>
        <ol v-else class="steps">
          <li v-for="step in steps" :key="step.key" :class="step.state" :aria-current="step.state === 'current' ? 'step' : undefined">
            <PhCheckCircle v-if="step.state === 'done'" :size="20" aria-hidden="true" /><span v-else class="step-dot" aria-hidden="true"></span>
            <span>{{ t(step.key === 'requested' ? 'cashOut.receipt.requested' : `cashOut.status.${step.key}`) }}<small>{{ when(step.at) }}</small><small v-if="step.state === 'skipped'">{{ t('cashOut.receipt.skipped') }}</small></span>
          </li>
        </ol>
        <dl>
          <div><dt>{{ t('cashOut.receipt.amount') }}</dt><dd><strong>{{ isSimulated(item) ? t('demoRole.simulatedRm') : 'RM' }} {{ rm(item.amount_sen) }}</strong></dd></div>
          <div><dt>{{ t('cashOut.receipt.points') }}</dt><dd>{{ item.points_spent }}</dd></div>
          <div><dt>{{ t('cashOut.receipt.destination') }}</dt><dd class="destination"><ProviderLogo :type="item.destination?.type" :provider="item.destination?.provider" :bank-code="item.destination?.bank_code" /><span>{{ provider }}<small>{{ item.destination?.masked }}</small></span></dd></div>
          <div v-if="item.payout_reference"><dt>{{ t('cashOut.receipt.reference') }}</dt><dd class="reference"><span>{{ item.payout_reference }}</span><button type="button" @click="copyReference"><PhCopy :size="18" aria-hidden="true" />{{ t(copied ? 'cashOut.receipt.copied' : 'cashOut.receipt.copy') }}</button><span class="sr-only" role="status" aria-live="polite">{{ copied ? t('cashOut.receipt.copied') : '' }}</span></dd></div>
          <div><dt>{{ t('cashOut.receipt.requestedAt') }}</dt><dd>{{ when(item.created_at) }}</dd></div>
          <div v-if="item.paid_at"><dt>{{ t(isSimulated(item) ? 'demoRole.completed' : 'cashOut.receipt.paidAt') }}</dt><dd>{{ when(item.paid_at) }}</dd></div>
          <div v-if="item.reject_reason"><dt>{{ t('cashOut.receipt.reason') }}</dt><dd>{{ reason }}</dd></div>
        </dl>
        <p v-if="!isSimulated(item) && ['pending','processing'].includes(item.status) && item.due_at">{{ t('cashOut.receipt.dueBy', { date: when(item.due_at) }) }}</p>
        <p v-if="item.refunded_at">{{ t('cashOut.history.returned', { points: item.points_spent }) }}</p>
      </section>
    </div>
  </Teleport>
</template>
<style scoped>
.receipt-overlay { position: fixed; inset: 0; z-index: 1200; background: rgba(15,23,42,.45); display:flex; align-items:flex-end; justify-content:center; }
.receipt-sheet { box-sizing:border-box; width:min(520px,100%); max-height:92dvh; overflow:auto; background:var(--bg-card); color:var(--text-primary); border-radius:18px 18px 0 0; padding:16px 18px max(20px,env(safe-area-inset-bottom)); }
header { display:flex; align-items:center; justify-content:space-between; gap:8px; } h2 { font-size:20px; margin:0; }
button { min-width:44px; min-height:44px; display:inline-flex; align-items:center; justify-content:center; gap:6px; border:1px solid var(--border); border-radius:8px; background:var(--bg-card); color:var(--text-primary); cursor:pointer; }
button:focus-visible { outline:2px solid var(--text-primary); outline-offset:2px; }
.steps { list-style:none; display:flex; flex-direction:column; gap:16px; margin:20px 0; padding:0; } .steps li { display:flex; align-items:center; gap:10px; } small { display:block; color:var(--text-secondary); font-size:13px; margin-top:3px; }
.step-dot { width:18px; height:18px; border:2px solid var(--text-secondary); border-radius:50%; box-sizing:border-box; } .current { font-weight:700; } .skipped { color:var(--text-secondary); }
dl { margin:0; } dl > div { display:flex; justify-content:space-between; gap:16px; padding:12px 0; border-top:1px solid var(--border); } dt { color:var(--text-secondary); } dd { margin:0; text-align:right; overflow-wrap:anywhere; min-width:0; } strong { font-size:22px; } .destination,.reference { display:flex; align-items:center; gap:8px; flex-wrap:wrap; justify-content:flex-end; } .reference > span { user-select:text; }
@media (min-width:640px) { .receipt-overlay { align-items:center; } .receipt-sheet { border-radius:16px; } }
</style>
