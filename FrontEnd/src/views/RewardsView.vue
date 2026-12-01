<!-- FrontEnd/src/views/RewardsView.vue -->
<template>
  <div class="rewards-page">
    <p v-if="rewardsSimulated" class="demo-note">{{ $t('demoRole.rewardsNote') }}</p>
    <h1 class="page-title">{{ $t('rewards.title') }}</h1>
    <RouterLink v-if="!isKioskMode()" to="/cash-out" class="cash-out-card">
      <PhWallet :size="26" aria-hidden="true" />
      <span><strong>{{ $t('rewards.cashOutTitle') }}</strong><small v-if="cashValue !== null">{{ cashSimulated ? `${$t('demoRole.simulatedRm')} ${cashValue}` : $t('rewards.cashOutValue', { rm: cashValue }) }}</small></span>
      <PhCaretRight :size="20" aria-hidden="true" />
    </RouterLink>

    <p v-if="!loading && loadError" class="load-error-notice">{{ $t('rewards.loadError') }}</p>

    <div v-if="categories.length > 1" class="category-chips">
      <button
        v-for="cat in categories" :key="cat"
        :class="['chip', { active: activeCategory === cat }]"
        :aria-pressed="activeCategory === cat"
        @click="activeCategory = cat"
      >{{ cat === '__all__' ? $t('rewards.allCategory') : categoryLabel(cat) }}</button>
    </div>

    <div v-if="loading" class="loading-placeholder"><div class="spinner-sm"></div></div>
    <div v-else-if="!filteredItems.length" class="empty-state"><p>{{ $t('rewards.empty') }}</p></div>
    <div v-else class="reward-grid">
      <button type="button"
        v-for="(item, index) in filteredItems" :key="item.id"
        class="reward-card" v-reveal="index"
        @click="detailItem = item; redeemError = ''"
      >
        <img v-if="item.image_url" :src="item.image_url" class="reward-image" alt="" />
        <div v-else class="reward-image reward-image-placeholder">
          <PhGift weight="regular" aria-hidden="true" />
        </div>
        <div class="reward-body">
          <span v-if="item.category" class="reward-category">{{ rewardItemCategoryLabel(item, locale, t) }}</span>
          <strong class="reward-name">{{ rewardText(item, 'name', locale) }}</strong>
          <p v-if="item.description" class="reward-desc">{{ rewardText(item, 'description', locale) }}</p>
          <div class="reward-meta">
            <span class="reward-points">{{ $t('rewards.pointsCost', { points: item.points_cost }) }}</span>
            <span v-if="isSimulated(item)" class="reward-stock">{{ $t('demoRole.rewardStock') }}</span>
            <span v-else-if="item.stock !== null" class="reward-stock">{{ $t('rewards.stockLeft', { count: item.stock }) }}</span>
            <span v-else class="reward-stock">{{ $t('rewards.unlimitedStock') }}</span>
          </div>
        </div>
      </button>
    </div>

    <div v-if="detailItem" class="modal-overlay" @click.self="detailItem = null">
      <div ref="detailRoot" class="detail-modal" role="dialog" aria-modal="true" aria-labelledby="reward-detail-title" tabindex="-1" @keydown="onDetailKey" @keydown.esc="detailItem = null">
        <img v-if="detailItem.image_url" :src="detailItem.image_url" class="detail-image" alt="" />
        <div v-else class="detail-image reward-image-placeholder">
          <PhGift weight="regular" aria-hidden="true" />
        </div>
        <div class="detail-body">
          <p v-if="rewardsSimulated" class="demo-note">{{ $t('demoRole.rewardsNote') }}</p>
          <span v-if="detailItem.category" class="reward-category">{{ rewardItemCategoryLabel(detailItem, locale, t) }}</span>
          <h3 id="reward-detail-title" class="detail-name">{{ rewardText(detailItem, 'name', locale) }}</h3>
          <p v-if="detailItem.description" class="detail-desc">{{ rewardText(detailItem, 'description', locale) }}</p>
          <div class="reward-meta">
            <span class="reward-points">{{ $t('rewards.pointsCost', { points: detailItem.points_cost }) }}</span>
            <span v-if="isSimulated(detailItem)" class="reward-stock">{{ $t('demoRole.rewardStock') }}</span>
            <span v-else-if="detailItem.stock !== null" class="reward-stock">{{ $t('rewards.stockLeft', { count: detailItem.stock }) }}</span>
            <span v-else class="reward-stock">{{ $t('rewards.unlimitedStock') }}</span>
          </div>
          <p v-if="redeemError" class="redeem-error">{{ redeemError }}</p>
          <div class="confirm-actions">
            <button ref="cancelDetail" class="cancel-btn" :disabled="redeemingId === detailItem.id" @click="detailItem = null">{{ $t('rewards.confirmCancel') }}</button>
            <button
              class="redeem-btn"
              :disabled="!detailItem.is_available || auth.displayBalance < detailItem.points_cost || redeemingId === detailItem.id"
              @click="redeem(detailItem)"
            >
              {{ redeemingId === detailItem.id ? $t('rewards.redeeming') : (auth.displayBalance < detailItem.points_cost ? $t('rewards.insufficientPoints') : $t('rewards.redeemBtn')) }}
            </button>
          </div>
        </div>
      </div>
    </div>

    <section v-if="vouchers.length" class="my-vouchers">
      <h2 class="section-title">{{ $t('rewards.myVouchers') }}</h2>
      <button
        v-for="v in vouchers" :key="v.id"
        class="voucher-row" @click="activeVoucher = v; voucherFresh = false"
      >
        <PhTicket weight="regular" class="voucher-icon" aria-hidden="true" />
        <span class="voucher-info">
          <strong>{{ rewardText(v, 'reward_name', locale) }}</strong>
          <span class="voucher-sub">{{ v.voucher_code }}</span>
          <span v-if="isSimulated(v)" class="voucher-sub">{{ $t('demoRole.voucherBand') }}</span>
        </span>
        <span :class="['voucher-status', voucherStatus(v).state]">
          <component :is="voucherStatus(v).state === 'valid' ? PhCheckCircle : PhXCircle" :size="16" aria-hidden="true" />
          {{ $t(voucherStatus(v, isSimulated(v) ? 'voucher' : 'rewards').labelKey) }}
        </span>
      </button>
    </section>

    <VoucherModal v-if="activeVoucher" :voucher="activeVoucher" :fresh="voucherFresh" @close="activeVoucher = null" />
  </div>
</template>

<script setup>
import { voucherStatus } from '@/utils/voucherStatus'
import {isSimulated,cashOutCurrency} from '@/utils/simulated'
import { ref, computed, onMounted, inject } from 'vue'
import { useModalFocus } from '@/composables/useModalFocus'
import { PhGift, PhTicket, PhWallet, PhCaretRight, PhCheckCircle, PhXCircle } from '@phosphor-icons/vue'
import { useI18n } from 'vue-i18n'
import api, { isKioskMode } from '@/services/api'
import { RouterLink } from 'vue-router'
import { rm } from '@/components/cashout/providers'
import { useAuthStore } from '@/store/auth'
import VoucherModal from '@/components/VoucherModal.vue'
import { rewardItemCategoryLabel } from '@/utils/rewardCategory'
import { rewardText } from '@/utils/rewardText'

const { t, locale } = useI18n()
const auth = useAuthStore()
const showToast = inject('showToast', null)
const items = ref([])
const loading = ref(true)
const loadError = ref(false)
const activeCategory = ref('__all__')
const detailItem = ref(null)
const redeemingId = ref(null)
const redeemError = ref('')
const vouchers = ref([])
const activeVoucher = ref(null)
const voucherFresh = ref(false)

const detailRoot = ref(null)
const cancelDetail = ref(null)
const onDetailKey = useModalFocus(detailRoot, () => !!detailItem.value, () => cancelDetail.value)
const rewardsSimulated = ref(false)
const cashSimulated = ref(false)
const cashSettings = ref(null)
const cashValue = computed(() => {
  const settings = cashSettings.value
  if (!settings) return null
  return rm(Math.floor(Number(auth.displayBalance) / settings.points_per_unit) * Math.round(settings.rm_per_unit * 100))
})
async function loadCashSettings() {
  if (isKioskMode()) return
  try {
    const { data } = await api.get('/user/cash-out/config')
    cashSettings.value = data.settings
    cashSimulated.value = data.simulated === true
  } catch { /* The entry remains usable when the balance preview is unavailable. */ }
}

const categories = computed(() => {
  const set = new Set(items.value.map(i => i.category).filter(Boolean))
  return set.size ? ['__all__', ...set] : []
})

// A chip is labelled from the first card in that category, so it uses the
// same translation the cards show.
function categoryLabel(category) {
  const item = items.value.find(i => i.category === category)
  return rewardItemCategoryLabel(item ?? { category }, locale.value, t)
}

const filteredItems = computed(() => {
  if (activeCategory.value === '__all__') return items.value
  return items.value.filter(i => i.category === activeCategory.value)
})

async function fetchItems() {
  loading.value = true
  loadError.value = false
  try {
    const res = await api.get('/user/reward-items')
    items.value = res.data.reward_items || []
    rewardsSimulated.value = res.data.simulated === true
  } catch {
    items.value = []
    loadError.value = true
  } finally {
    loading.value = false
  }
}

// Cash redemptions share the table but have no voucher_code — nothing to show.
async function fetchVouchers() {
  try {
    const res = await api.get('/user/reward-redemptions')
    vouchers.value = (res.data.redemptions?.data || []).filter(r => r.voucher_code)
  } catch {
    vouchers.value = []
  }
}

async function redeem(item) {
  redeemingId.value = item.id
  redeemError.value = ''
  try {
    const res = await api.post(`/user/reward-items/${item.id}/redeem`)
    const currency = cashOutCurrency(res.data.redemption || { simulated: cashSimulated.value })
    auth.updatePoints(currency === 'demo' ? res.data.demo_total_points : res.data.total_points, currency)
    detailItem.value = null
    showToast?.(t(isSimulated(res.data.redemption) ? 'demoRole.voucherBand' : 'rewards.redeemSuccess'))
    if (res.data.redemption?.voucher_code) {
      voucherFresh.value = true
      activeVoucher.value = res.data.redemption
    }
    await Promise.all([fetchItems(), fetchVouchers(), loadCashSettings()])
  } catch (err) {
    redeemError.value = err.response?.data?.message || t('rewards.redeemFailed')
  } finally {
    redeemingId.value = null
  }
}

onMounted(() => Promise.all([fetchItems(), fetchVouchers(), loadCashSettings()]))
</script>

<style scoped>
.demo-note { font-size:14px; color:var(--text-primary); padding:12px; border:1px solid currentColor; overflow-wrap:anywhere; }

.cash-out-card { display: flex; align-items: center; gap: 12px; min-height: 64px; padding: 16px; margin-bottom: 20px; border: 1px solid var(--border); border-radius: 12px; background: var(--bg-card); color: #166534; text-decoration: none; }
.cash-out-card span { display: flex; flex: 1; flex-direction: column; gap: 4px; }
.cash-out-card small { color: var(--text-secondary); font-size: 14px; }
.cash-out-card:focus-visible { outline: 2px solid #15803d; outline-offset: 3px; }
[data-theme="dark"] .cash-out-card { color: #86efac; }

.rewards-page { padding: 20px 16px 32px; max-width: 720px; margin: 0 auto; }
.page-title { font-size: 20px; font-weight: 700; color: var(--text-primary); margin-bottom: 16px; }

.category-chips {
  display: flex; gap: 8px; overflow-x: auto; margin-bottom: 16px; padding-bottom: 4px;
  scrollbar-width: none; -ms-overflow-style: none;
}
.category-chips::-webkit-scrollbar { display: none; }
.chip {
  flex-shrink: 0; padding: 6px 14px; border-radius: 16px; font-size: 13px;
  background: var(--bg-card); border: 1px solid var(--border); color: var(--text-secondary); cursor: pointer;
}
.chip.active { background: var(--accent-blue); color: white; border-color: var(--accent-blue); }

.load-error-notice {
  font-size: 12px; color: var(--accent-yellow);
  background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius);
  padding: 8px 12px; margin-bottom: 12px;
}

.loading-placeholder { display: flex; justify-content: center; padding: 24px; }
.spinner-sm { width: 20px; height: 20px; border: 2px solid var(--border); border-top-color: var(--accent-blue); border-radius: 50%; animation: spin 0.7s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }
.empty-state {
  text-align: center; padding: 24px; color: var(--text-muted); font-size: 14px;
  background: var(--bg-card); border-radius: var(--radius); border: 1px solid var(--border);
}

.reward-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 12px; }
.reward-card {
  background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden;
  display: flex; flex-direction: column; cursor: pointer; padding:0; text-align:left; font:inherit;
}
/* Admin uploads are cropped to 4:3, so every card shows the same shape. */
.reward-image { display: block; width: 100%; aspect-ratio: 4 / 3; object-fit: cover; }
.reward-image-placeholder { display: flex; align-items: center; justify-content: center; color: var(--accent-blue); background: var(--bg-hover); }
.reward-image-placeholder :deep(svg) { width: 32px; height: 32px; }
.reward-body { padding: 10px; display: flex; flex-direction: column; gap: 4px; flex: 1; }
.reward-category { font-size: 12px; color: var(--accent-blue); text-transform: uppercase; font-weight: 700; }
.reward-name { font-size: 13px; color: var(--text-primary); }
.reward-desc { font-size: 12px; color: var(--text-muted); margin: 0; }
.reward-meta { display: flex; justify-content: space-between; font-size: 12px; color: var(--text-secondary); margin-top: 4px; }
.reward-points { font-weight: 700; color: var(--accent-green); }

.redeem-btn {
  padding: 8px 14px; border: none; border-radius: 8px; font-size: 12px; font-weight: 700;
  background: var(--accent-blue); color: white; cursor: pointer;
}
.redeem-btn:disabled { opacity: 0.5; cursor: not-allowed; }

.modal-overlay {
  position: fixed; inset: 0; background: rgba(0,0,0,0.5);
  display: flex; align-items: center; justify-content: center; z-index: 200; padding: 16px;
}
.detail-modal {
  background: var(--bg-card); border-radius: var(--radius); overflow: hidden; max-width: 420px; width: 100%;
  max-height: calc(100dvh - 32px); overflow-y: auto; /* the taller 4:3 photo must not push the buttons off a short screen */
}
.detail-image { display: block; width: 100%; aspect-ratio: 4 / 3; object-fit: cover; }
.detail-body { padding: 20px; display: flex; flex-direction: column; gap: 6px; }
.detail-name { font-size: 17px; color: var(--text-primary); }
.detail-desc { font-size: 13px; color: var(--text-secondary); margin: 0; }
.redeem-error { color: var(--accent-red); font-weight: 600; font-size: 13px; margin: 4px 0 0; }
.confirm-actions { display: flex; gap: 8px; justify-content: flex-end; margin-top: 12px; }
.cancel-btn {
  padding: 8px 14px; border-radius: 8px; font-size: 13px; background: var(--bg-hover);
  color: var(--text-primary); border: 1px solid var(--border); cursor: pointer;
}

.my-vouchers { margin-top: 28px; display: flex; flex-direction: column; gap: 8px; }
.section-title { font-size: 16px; font-weight: 700; color: var(--text-primary); margin-bottom: 4px; }
.voucher-row {
  display: flex; align-items: center; gap: 12px; width: 100%; padding: 12px; text-align: left;
  background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius); cursor: pointer;
}
.voucher-icon { width: 22px; height: 22px; flex-shrink: 0; color: var(--accent-blue); }
.voucher-info { display: flex; flex-direction: column; gap: 2px; flex: 1; min-width: 0; }
.voucher-info strong { font-size: 13px; color: var(--text-primary); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.voucher-sub { font-size: 12px; color: var(--text-muted); font-family: ui-monospace, Menlo, monospace; }
.voucher-status { display:inline-flex; align-items:center; gap:4px; white-space:normal; overflow-wrap:anywhere; max-width:50%; font-size: 12px; font-weight: 700; padding: 3px 8px; border-radius: 999px; flex-shrink: 0; }
.voucher-status.valid { color: var(--accent-green); border: 1px solid var(--accent-green); }
.voucher-status.used { color: var(--text-muted); border: 1px solid var(--border); }
@media (min-width: 769px) {
  .rewards-page {
    max-width: var(--recycler-desktop-content-width);
    padding-inline: var(--recycler-desktop-gutter);
  }
}
.chip, .redeem-btn, .cancel-btn { min-height:44px; min-width:44px; }
.reward-card:focus-visible, .chip:focus-visible, .cancel-btn:focus-visible, .redeem-btn:focus-visible { outline:2px solid var(--text-primary); outline-offset:3px; }
.reward-meta { flex-wrap:wrap; gap:8px; }
@media(prefers-reduced-motion:reduce) { .spinner-sm { animation:none; } }
.voucher-status svg { flex-shrink:0; }
.voucher-status.unavailable { color:var(--text-primary); border:1px solid var(--border); background:var(--bg-hover); }
</style>
