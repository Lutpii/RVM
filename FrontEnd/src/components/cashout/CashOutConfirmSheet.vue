<template>
  <Teleport to="body">
    <div v-if="open" class="overlay" @click.self="!busy && $emit('edit')">
      <div ref="sheet" class="sheet" role="dialog" aria-modal="true" aria-labelledby="co-confirm-title" @keydown="onKey" tabindex="-1">
        <div class="grab" aria-hidden="true"></div>
        <div class="stepper" aria-hidden="true"><i class="on"></i><i class="on"></i></div>
        <p class="step">{{ $t('cashOut.stepOf', { n: 2 }) }}</p>
        <h3 id="co-confirm-title" class="title">{{ $t('cashOut.confirm.title') }}</h3>

        <div class="dest">
          <ProviderLogo :type="destination.type" :provider="destination.provider" :bank-code="destination.bank_code" :size="32" />
          <div class="dest-account">{{ destination.account }}</div>
          <div class="dest-provider">{{ destination.label }}</div>
        </div>

        <dl class="rows">
          <div class="row"><dt>{{ $t('cashOut.confirm.amount') }}</dt><dd class="money">{{ simulated ? $t('demoRole.simulatedRm') : 'RM' }} {{ rm(amountSen) }}</dd></div>
          <div class="row"><dt>{{ $t('cashOut.confirm.pointsUsed') }}</dt><dd>{{ points.toLocaleString('en-MY') }} {{ simulated ? $t('demoRole.points') : 'pts' }}</dd></div>
          <div class="row"><dt>{{ $t('cashOut.confirm.pointsLeft') }}</dt><dd>{{ Math.max(0, balance - points).toLocaleString('en-MY') }} {{ simulated ? $t('demoRole.points') : 'pts' }}</dd></div>
        </dl>

        <p id="co-no-money" class="warn">
          <PhWarning :size="18" weight="bold" aria-hidden="true" />
          <span>{{ simulated ? $t('demoRole.noMoney') : destination.type === 'bank' ? $t('cashOut.confirm.warningBank') : $t('cashOut.confirm.warning') }}</span>
        </p>
        <p v-if="slow" class="warn" role="status" aria-live="polite">{{ $t('cashOut.slowHint') }}</p>
        <p v-if="message" class="msg" role="alert">{{ message }}</p>

        <div class="actions">
          <button ref="editBtn" type="button" class="secondary" :disabled="busy" @click="$emit('edit')">{{ $t('cashOut.confirm.edit') }}</button>
          <button type="button" class="primary" :aria-describedby="simulated ? 'co-no-money' : undefined" :disabled="busy" @click="$emit('confirm')">
            <span v-if="busy" class="spinner" aria-hidden="true"></span>
            {{ busy ? $t('cashOut.confirm.busy') : $t(simulated ? 'demoRole.sendRequest' : 'cashOut.confirm.confirm') }}
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { ref, watch, nextTick, onBeforeUnmount } from 'vue'
import { PhWarning } from '@phosphor-icons/vue'
import { rm } from './providers'
import ProviderLogo from './ProviderLogo.vue'

const props = defineProps({
  simulated: Boolean,
  open: { type: Boolean, default: false },
  destination: { type: Object, required: true }, // { type, label, account, provider }
  amountSen: { type: Number, required: true },
  points: { type: Number, required: true },
  balance: { type: Number, required: true },
  slow: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
  message: { type: String, default: '' },
})
const emit = defineEmits(['confirm', 'edit'])

const editBtn = ref(null)
const sheet = ref(null)
let returnFocus = null
function restoreFocus() {
  returnFocus?.focus?.()
  returnFocus = null
}
function onKey(event) {
  if (event.key === 'Escape' && !props.busy) { event.preventDefault(); emit('edit') }
  if (event.key !== 'Tab') return
  const buttons = [...(sheet.value?.querySelectorAll('button:not(:disabled)') || [])]
  const first = buttons[0], last = buttons.at(-1)
  if (!first) { event.preventDefault(); sheet.value?.focus(); return }
  if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus() }
  else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus() }
}
watch(() => props.open, async open => {
  if (!open) { restoreFocus(); return }
  returnFocus = globalThis.document?.activeElement
  await nextTick()
  if (props.open) editBtn.value?.focus()
}, { immediate: true })
onBeforeUnmount(restoreFocus)
</script>

<style scoped>
.rows .row { gap:8px; flex-wrap:wrap; }
.row dd { overflow-wrap:anywhere; }
.overlay { position: fixed; inset: 0; z-index: 1200; background: rgba(15, 23, 42, 0.45); display: flex; align-items: flex-end; justify-content: center; }
.sheet { width: min(480px, 100%); max-height: 92vh; overflow-y: auto; background: var(--bg-card); color: var(--text-primary); border-radius: 18px 18px 0 0; padding: 12px 18px max(18px, env(safe-area-inset-bottom)); box-shadow: 0 -6px 24px rgba(15, 23, 42, 0.18); animation: up 0.22s ease-out; }
@media (min-width: 640px) { .overlay { align-items: center; } .sheet { border-radius: 14px; } }
@media (prefers-reduced-motion: reduce) { .sheet { animation: none; } }
@keyframes up { from { transform: translateY(24px); opacity: 0.6; } to { transform: none; opacity: 1; } }
.grab { width: 40px; height: 4px; border-radius: 9px; background: var(--border); margin: 0 auto 12px; }
.stepper { display: flex; gap: 6px; } .stepper i { flex: 1; height: 4px; border-radius: 9px; background: var(--border); } .stepper i.on { background: #16a34a; }
.step { margin: 6px 0 0; font-size: 13px; color: var(--text-muted); }
.title { margin: 4px 0 12px; font-family: 'Plus Jakarta Sans', sans-serif; font-size: 18px; }
.dest { text-align: center; margin-bottom: 10px; }
.dest-logo { height: 32px; max-width: 80px; object-fit: contain; }
.dest-bank { color: var(--text-secondary); }
.dest-account { font-size: 22px; font-weight: 800; letter-spacing: 0.02em; margin-top: 4px; }
.dest-provider { font-size: 14px; color: var(--text-secondary); }
.rows { margin: 0 0 10px; }
.row { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid var(--border); font-size: 15px; }
.row dt { color: var(--text-secondary); } .row dd { margin: 0; font-weight: 700; }
.money { color: #16a34a; }
.warn { display: flex; gap: 8px; align-items: flex-start; margin: 0 0 10px; padding: 10px 12px; border-radius: 10px; background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.35); color: var(--text-primary); font-size: 14px; }
.warn svg { color: #b45309; flex: none; margin-top: 1px; }
.msg { margin: 0 0 10px; padding: 10px 12px; border-radius: 10px; background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.3); color: var(--accent-red); font-size: 14px; }
.actions { display: flex; gap: 8px; }
.secondary, .primary { min-height: 48px; border-radius: 10px; font-size: 15px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 8px; }
.secondary { flex: 1; border: 1px solid var(--border); background: var(--bg-card); color: var(--text-primary); }
.primary { flex: 2; border: none; background: #15803d; color: #fff; }
.primary:disabled, .secondary:disabled { opacity: 0.6; cursor: not-allowed; }
.primary:focus-visible, .secondary:focus-visible { outline: 2px solid #16a34a; outline-offset: 2px; }
.spinner { width: 16px; height: 16px; border: 2px solid rgba(255,255,255,0.5); border-top-color: #fff; border-radius: 50%; animation: spin 0.7s linear infinite; }
@media (prefers-reduced-motion: reduce) { .spinner { animation: none; } }
@keyframes spin { to { transform: rotate(360deg); } }
</style>
