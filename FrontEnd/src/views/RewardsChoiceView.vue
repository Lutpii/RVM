<script setup>
import { computed, shallowRef, watch, onScopeDispose } from 'vue'
import { RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { PhTicket, PhWallet, PhCaretRight } from '@phosphor-icons/vue'
import { useAuthStore } from '@/store/auth'
import api, { isKioskMode } from '@/services/api'
import { rm } from '@/components/cashout/providers'
const { t } = useI18n(), auth = useAuthStore()
const settings = shallowRef(null), simulated = shallowRef(false)
let generation = 0
const kiosk = computed(() => { void auth.user; return isKioskMode() })
const cashValue = computed(() => settings.value ? rm(Math.floor(Number(auth.displayBalance) / settings.value.points_per_unit) * Math.round(settings.value.rm_per_unit * 100)) : null)
watch(() => [auth.user?.id, auth.token, auth.isDemo], async () => {
  const mine = ++generation
  settings.value = null
  if (kiosk.value) return
  try {
    const { data } = await api.get('/user/cash-out/config')
    if (mine === generation) { settings.value = data.settings; simulated.value = data.simulated === true }
  } catch { /* The cash-out link remains usable without the preview. */ }
}, { immediate:true, flush:'sync' })
onScopeDispose(() => { ++generation })
</script>
<template>
  <main class="rewards-choice">
    <h1>{{ t('rewards.title') }}</h1>
    <RouterLink to="/rewards/vouchers" class="choice-card"><PhTicket :size="28" aria-hidden="true" /><span><strong>{{ t('rewardHistory.vouchers') }}</strong><small>{{ t('rewardHistory.voucherHint') }}</small></span><PhCaretRight :size="20" aria-hidden="true" /></RouterLink>
    <RouterLink v-if="!kiosk" to="/cash-out" class="choice-card"><PhWallet :size="28" aria-hidden="true" /><span><strong>{{ t('rewards.cashOutTitle') }}</strong><small>{{ t('rewardHistory.cashHint') }}</small><small v-if="cashValue !== null">{{ simulated ? `${t('demoRole.simulatedRm')} ${cashValue}` : t('rewards.cashOutValue', {rm:cashValue}) }}</small></span><PhCaretRight :size="20" aria-hidden="true" /></RouterLink>
  </main>
</template>
<style scoped>
.rewards-choice { max-width:720px; margin:auto; padding:20px 16px calc(96px + env(safe-area-inset-bottom)); color:var(--text-primary); }
.choice-card { display:flex; align-items:center; gap:14px; min-height:44px; margin:16px 0; padding:20px 16px; background:var(--bg-card); border:1px solid var(--border); border-radius:12px; color:var(--text-primary); text-decoration:none; }
.choice-card span { display:flex; flex:1; min-width:0; flex-direction:column; gap:6px; overflow-wrap:anywhere; }
.choice-card small { color:var(--text-secondary); font-size:14px; line-height:1.5; }
.choice-card svg { flex-shrink:0; }
.choice-card:focus-visible { outline:2px solid var(--text-primary); outline-offset:3px; }
</style>
