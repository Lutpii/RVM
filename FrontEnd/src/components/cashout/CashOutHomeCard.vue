<template>
  <div class="cash-out-home">
    <slot :config="config" :maxSen="maxSen" :showCashOut="!kiosk" :unseen="!!notice" />
    <div v-if="!kiosk && notice" class="result-notice" role="status">
      <ProviderLogo :type="notice.destination?.type" :provider="notice.destination?.provider" />
      <p><strong>{{ isSimulated(notice) ? $t('demoRole.demoRequest') : notice.status === 'paid' ? $t('cashOut.notice.paidTitle') : $t('cashOut.notice.returnedTitle') }}</strong><span>{{ noticeText }}</span></p>
      <button type="button" class="dismiss" :aria-label="$t('cashOut.notice.dismiss')" @click="dismiss">
        <PhX :size="20" aria-hidden="true" />
      </button>
    </div>
  </div>
</template>

<script setup>
import {cashOutCurrency,cashOutStatusKey,isSimulated} from '@/utils/simulated'
import { ref, computed, onMounted, inject, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhX } from '@phosphor-icons/vue'
import api, { isKioskMode, readCashOutUpdate } from '@/services/api'
import { useAuthStore } from '@/store/auth'
import { maxCashOutSen } from '@/utils/payout'
import { dismissResult, latestUnseenResult, loadSeen } from '@/utils/cashOutNotice'
import ProviderLogo from './ProviderLogo.vue'
import { EWALLET_SHORT, rm } from './providers'

const auth = useAuthStore()
const { t, te } = useI18n()
const kiosk = isKioskMode()
const config = ref(null)
const maxSen = computed(() => maxCashOutSen(config.value?.settings, Number((config.value?.simulated ? auth.user?.demo_total_points : auth.user?.total_points) || 0), config.value?.remaining_today_sen))
const items = ref([])
const notice = computed(() => latestUnseenResult(items.value.filter(r => loadSeen(auth.user?.id,undefined,cashOutCurrency(r))[r.id] !== r.status), {}))
const noticeText = computed(() => {
  const item = notice.value
  if (!item) return ''
  if (isSimulated(item)) return t(cashOutStatusKey(item))
  const reason = item.reject_reason && te(`cashOut.reasons.${item.reject_reason}`) ? t(`cashOut.reasons.${item.reject_reason}`) : (item.reject_reason || '')
  return item.status === 'paid'
    ? t('cashOut.notice.paid', { rm: rm(item.amount_sen), provider: EWALLET_SHORT[item.destination?.provider] || item.destination?.provider || '', masked: (item.destination?.masked || '').replace(/ /g, ' ').replace(/-/g, '‑'), ref: item.payout_reference || '' })
    : t('cashOut.notice.returned', { rm: rm(item.amount_sen), points: Number(item.points_spent || 0).toLocaleString('en-MY'), reason })
})
const sharedCashOutItems = inject('cashOutItems', null)
const cashOutRevision = inject('cashOutRevision', null)
if (sharedCashOutItems) watch(sharedCashOutItems, rows => { if (rows && !kiosk) items.value = rows })
if (cashOutRevision) watch(cashOutRevision, async () => {
  if (isKioskMode()) return
  try { config.value = (await readCashOutUpdate('/user/cash-out/config')).data } catch { /* Keep last valid preview. */ }
})
function dismiss() {
  items.value = dismissResult(auth.user?.id, items.value, notice.value)
}
onMounted(async () => {
  if (isKioskMode()) return
  try { config.value = (await api.get('/user/cash-out/config')).data } catch { /* Optional value preview. */ }
  try {
    const { data } = await api.get('/user/redemptions')
    items.value = data.redemptions || []
  } catch { /* Optional notice: a failed read must not interrupt Home. */ }
})
</script>

<style scoped>
.result-notice { display: flex; align-items: center; gap: 10px; padding: 10px; margin-top: 12px; border: 1px solid var(--border); border-radius: var(--radius); background: var(--bg-card); color: var(--text-primary); }
.result-notice p { flex: 1; margin: 0; font-size: 14px; overflow-wrap: break-word; }
.result-notice strong { display: block; font-size: 15px; }
.result-notice span { color: var(--text-secondary); }
.dismiss { display: inline-flex; align-items: center; justify-content: center; flex: none; width: 44px; height: 44px; padding: 0; border: 0; border-radius: 8px; background: transparent; color: var(--text-secondary); cursor: pointer; }
.dismiss:focus-visible { outline: 2px solid var(--accent-blue); outline-offset: 3px; }
</style>
