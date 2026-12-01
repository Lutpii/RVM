<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhCheckCircle, PhWarningCircle, PhHourglass, PhFlask, PhHand } from '@phosphor-icons/vue'

const props = defineProps({ outcome: { type: Object, required: true } })
const { t } = useI18n()
const icons = { saved: PhCheckCircle, rejected: PhWarningCircle, pending: PhHourglass, simulated: PhFlask, limit: PhHand }
const reasonKeys = ['not_recognised', 'ai_unavailable', 'not_supported', 'session_limit_reached']
const message = computed(() => props.outcome.demoAward ? t('demoRole.awardSaved') : t(`receipt.${reasonKeys.includes(props.outcome.reason) ? props.outcome.reason : props.outcome.kind}`))
</script>

<template>
  <div class="receipt-notice" :class="`receipt-${outcome.kind}`" :role="outcome.kind === 'rejected' ? 'alert' : 'status'" aria-atomic="true">
    <component :is="icons[outcome.kind]" class="receipt-icon" aria-hidden="true" />
    <h2>{{ message }}</h2>
    <p v-if="outcome.kind === 'simulated' && !outcome.demoAward" class="receipt-amount">{{ outcome.simulatedPoints }} — {{ $t('receipt.simulated') }}</p>
    <p v-if="outcome.kind !== 'pending'">{{ $t(outcome.demoAward ? 'demoRole.points' : 'session.pointsEarned') }}: {{ outcome.creditedPoints }}</p>
  </div>
</template>

<style scoped>
.receipt-notice { color: var(--text-primary); background: var(--bg-card); border: 2px solid currentColor; border-radius: 20px; padding: 24px; width: min(100%, 36rem); overflow-wrap: anywhere; text-align: center; }
.receipt-icon { width: 48px; height: 48px; margin: 0 auto 16px; }
.receipt-notice h2 { font-size: clamp(1.2rem, 4vw, 1.8rem); line-height: 1.5; }
.receipt-notice p { margin-top: 16px; font-size: 1.125rem; line-height: 1.5; }
.receipt-amount { font-weight: 700; }
.receipt-simulated { border-style: dashed; }
</style>
