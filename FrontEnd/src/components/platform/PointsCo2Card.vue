<script setup>
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { intlLocale } from '@/composables/useLanguage'
import { rm } from '@/components/cashout/providers'
import CarbonSourcesNote from './CarbonSourcesNote.vue'

const props = defineProps({
  simulated: Boolean,
  points: { type: [Number, String], default: 0 },
  carbon: { type: Number, default: 0 },
  labelKey: { type: String, default: 'dashboard.platform.totalPoints' },
  config: { type: Object, default: null },
  maxSen: { type: Number, default: null },
  showCashOut: Boolean,
  unseen: Boolean,
})
const { t, locale } = useI18n()
// Use Rewards' config and fractional balance preview, rather than the whole-unit payout.
const cashValue = computed(() => props.config?.settings
  ? ((Number(props.points) || 0) / props.config.settings.points_per_unit * props.config.settings.rm_per_unit).toFixed(2)
  : null)
const cashOutLabel = computed(() => props.config?.simulated
  ? `${t('demoRole.simulatedRm')} ${rm(props.maxSen || 0)}`
  : t('rewards.cashOutAction'))

function number(value, digits) {
  if (digits === 0 && typeof value === 'string' && /^\d+$/.test(value)) value = BigInt(value)
  return new Intl.NumberFormat(intlLocale(locale.value), {
    minimumFractionDigits: digits, maximumFractionDigits: digits,
  }).format(value)
}
</script>

<template>
  <section class="platform-balance">
    <div class="balance-top">
      <div class="balance-main">
        <div class="balance-label">{{ t(simulated ? 'demoRole.points' : labelKey) }}</div>
        <strong class="balance-points">{{ number(points, 0) }}</strong>
        <div class="balance-value"><span v-if="cashValue !== null">≈ {{ simulated || config?.simulated ? t('demoRole.simulatedRm') : 'RM' }} {{ cashValue }}</span></div>
      </div>
      <div class="balance-carbon">
        <span :aria-label="`${t('settings.carbonSaved')}: ${number(carbon, 2)} kg`">{{ number(carbon, 2) }} kg CO₂</span>
        <CarbonSourcesNote />
      </div>
    </div>
    <div class="balance-actions" :class="{ 'balance-actions-single': !showCashOut }">
      <RouterLink v-if="showCashOut" to="/cash-out" class="wallet-action wallet-cash-out">
        {{ cashOutLabel }}
        <span v-if="unseen" class="unseen-dot" :aria-label="t('cashOut.notice.unseen')"></span>
      </RouterLink>
      <RouterLink to="/rewards" class="wallet-action wallet-rewards">{{ t('dashboard.redeemRewards') }}</RouterLink>
    </div>
  </section>
</template>

<style scoped>
.platform-balance { --wallet-bg: #16734e; padding: 17px 16px 16px; border-radius: var(--radius); background: var(--wallet-bg); color: var(--text-on-accent); }
[data-theme="dark"] .platform-balance { --wallet-bg: #14543e; }
.balance-top { display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: 8px 12px; }
.balance-main { flex: 1; min-width: 0; }
.balance-label { font-size: .875rem; font-weight: 650; }
.balance-points { display: block; margin: 3px 0 6px; font-size: clamp(1.8rem, 5vw, 2.6rem); line-height: 1.1; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.balance-value { min-height: 1.5em; font-size: .875rem; line-height: 1.5; font-variant-numeric: tabular-nums; }
.balance-carbon { display: inline-flex; align-items: center; flex: none; gap: 2px; max-width: 100%; min-height: 44px; padding-inline: 10px 2px; border-radius: 999px; background: color-mix(in srgb, var(--text-on-accent) 12%, transparent); font-size: .75rem; }
.balance-carbon > span { overflow-wrap: anywhere; }
.balance-actions { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; margin-top: 12px; }
.balance-actions-single { grid-template-columns: minmax(0, 1fr); }
.wallet-action { display: flex; align-items: center; justify-content: center; gap: 6px; min-height: 44px; min-width: 0; padding: 8px 12px; border: 1px solid currentColor; border-radius: 999px; font-size: .875rem; font-weight: 700; line-height: 1.4; text-align: center; text-decoration: none; overflow-wrap: anywhere; }
.wallet-cash-out { background: var(--text-on-accent); color: var(--wallet-bg); border-color: var(--text-on-accent); }
.wallet-rewards { background: transparent; color: var(--text-on-accent); }
.wallet-action:hover { text-decoration: underline; }
.wallet-action:focus-visible { outline: 3px solid var(--text-on-accent); outline-offset: 3px; }
.unseen-dot { width: 8px; height: 8px; flex: none; border-radius: 50%; background: var(--danger-button); }
</style>
