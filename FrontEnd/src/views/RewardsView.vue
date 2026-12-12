<!-- FrontEnd/src/views/RewardsView.vue -->
<template>
  <div class="rewards-page">
    <p v-if="rewardsSimulated" class="demo-note">{{ $t('demoRole.rewardsNote') }}</p>
    <h1 class="page-title">{{ $t('rewards.title') }}</h1>
    <section class="balance-card" aria-labelledby="rewards-balance-label">
      <span class="balance-badge" aria-hidden="true"><PhCoins :size="22" weight="bold" /></span>
      <div class="balance-main">
        <span id="rewards-balance-label" class="balance-label">{{ $t('rewards.balanceLabel') }}</span>
        <strong class="balance-points" data-rewards-balance>{{ $t('rewards.pointsCost', { points: balanceText }) }}</strong>
        <small v-if="cashValue !== null" class="balance-value">≈ {{ cashPreviewSimulated ? $t('demoRole.simulatedRm') : 'RM' }} {{ cashValue }}</small>
      </div>
      <div class="balance-actions">
        <RouterLink v-if="!kiosk" to="/cash-out" class="balance-btn"><PhWallet :size="20" aria-hidden="true" />{{ $t('rewards.cashOutAction') }}</RouterLink>
        <RouterLink to="/rewards/vouchers/history" class="balance-btn"><PhTicket :size="20" aria-hidden="true" />{{ $t('settings.myVouchers') }}</RouterLink>
      </div>
    </section>

    <p v-if="!loading && loadError" class="load-error-notice">{{ $t('rewards.loadError') }}</p>

    <div v-if="categories.length > 1" class="category-chips">
      <button
        v-for="cat in categories" :key="cat"
        :class="['chip', { active: activeCategory === cat }]"
        :aria-pressed="activeCategory === cat"
        @click="activeCategory = cat"
      >{{ cat === '__all__' ? $t('rewards.allCategory') : categoryLabel(cat) }}</button>
    </div>

    <SkeletonList v-if="loading && !items.length" variant="reward" :count="4" :label="$t('kioskLanding.loading')" />
    <div v-else-if="!filteredItems.length" class="empty-state"><p>{{ $t('rewards.empty') }}</p></div>
    <div v-else class="reward-grid">
      <button type="button"
        v-for="(item, index) in filteredItems" :key="item.id"
        class="reward-card" v-reveal="index"
        @click="detailItem = item; redeemError = ''"
      >
        <div :class="['reward-band', `reward-band-${categoryAppearance(item)}`]">
          <img v-if="item.image_url" :src="item.image_url" class="reward-image" alt="" />
          <component v-else :is="categoryIcons[categoryAppearance(item)]" class="reward-category-icon" :size="38" weight="regular" aria-hidden="true" />
          <span v-if="isSimulated(item)" class="reward-stock">{{ $t('demoRole.rewardStock') }}</span>
          <span v-else-if="item.stock !== null" class="reward-stock">{{ $t('rewards.stockLeft', { count: item.stock }) }}</span>
        </div>
        <div class="reward-body">
          <span class="reward-category">{{ rewardItemCategoryLabel(item, locale, t) }}</span>
          <strong class="reward-name">{{ rewardText(item, 'name', locale) }}</strong>
          <span class="reward-points">{{ $t('rewards.pointsCost', { points: item.points_cost }) }}</span>
          <div class="reward-progress" role="progressbar" :aria-valuenow="pointsProgress(item)" :aria-valuemin="0" :aria-valuemax="100" :aria-label="$t('rewards.progressLabel', { name: rewardText(item, 'name', locale) })">
            <span :style="{ width: `${pointsProgress(item)}%` }" />
          </div>
          <span v-if="auth.displayBalance < item.points_cost" class="reward-short" data-reward-short>{{ $t('rewards.pointsShort', { points: (item.points_cost - auth.displayBalance).toLocaleString() }) }}</span>
          <span v-else-if="item.is_available !== false && item.stock !== 0" class="reward-cta" data-reward-cta>{{ $t('rewards.redeemBtn') }}</span>
          <span v-else class="reward-unavailable">{{ $t('demoRole.voucherUnavailable') }}</span>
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
          </div>
          <p class="validity-note"><PhClock :size="18" aria-hidden="true" /><span>{{ $t('rewards.validityForfeiture') }}</span></p>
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

    <VoucherModal v-if="activeVoucher" :voucher="activeVoucher" :fresh="voucherFresh" @close="activeVoucher = null" />
  </div>
</template>

<script setup>
import {isSimulated,cashOutCurrency} from '@/utils/simulated'
import { ref, computed, onMounted, inject, watch, onScopeDispose } from 'vue'
import { useModalFocus } from '@/composables/useModalFocus'
import { PhGift, PhTicket, PhWallet, PhClock, PhCoins, PhCoffee, PhShoppingBag, PhBookOpen } from '@phosphor-icons/vue'
import { useI18n } from 'vue-i18n'
import api, { isKioskMode } from '@/services/api'
import { RouterLink } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import VoucherModal from '@/components/VoucherModal.vue'
import SkeletonList from '@/components/SkeletonList.vue'
import { rewardCategoryKey, rewardItemCategoryIdentity, rewardItemCategoryLabel } from '@/utils/rewardCategory'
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
const activeVoucher = ref(null)
const voucherFresh = ref(false)

const detailRoot = ref(null)
const cancelDetail = ref(null)
const onDetailKey = useModalFocus(detailRoot, () => !!detailItem.value, () => cancelDetail.value)
const rewardsSimulated = ref(false)
const cashSimulated = ref(false)
const cashSettings = ref(null)
const cashPreviewSimulated = ref(false)
const kiosk = computed(() => { void auth.user; return isKioskMode() })
const balanceText = computed(() => Number(auth.displayBalance || 0).toLocaleString(locale.value === 'en' ? 'en-MY' : 'ms-MY'))
// Same "≈ RM" value as Account; the cash-out form shows the whole-unit amount it pays.
const cashValue = computed(() => cashSettings.value ? ((Number(auth.displayBalance) || 0) / cashSettings.value.points_per_unit * cashSettings.value.rm_per_unit).toFixed(2) : null)
let cashGeneration = 0
watch(() => [auth.user?.id, auth.token, auth.isDemo], async () => {
  const mine = ++cashGeneration
  cashSettings.value = null
  if (kiosk.value) return
  try {
    const { data } = await api.get('/user/cash-out/config')
    if (mine === cashGeneration) { cashSettings.value = data.settings; cashPreviewSimulated.value = data.simulated === true }
  } catch { /* The cash-out button stays usable without the preview. */ }
}, { immediate: true, flush: 'sync' })
onScopeDispose(() => { ++cashGeneration })
const categories = computed(() => {
  const set = new Set(items.value.map(rewardItemCategoryIdentity).filter(Boolean))
  return set.size ? ['__all__', ...set] : []
})

// A chip is labelled from the first card in that category, so it uses the
// same translation the cards show.
function categoryLabel(category) {
  const item = items.value.find(i => rewardItemCategoryIdentity(i) === category)
  return rewardItemCategoryLabel(item, locale.value, t)
}

const filteredItems = computed(() => {
  if (activeCategory.value === '__all__') return items.value
  return items.value.filter(i => rewardItemCategoryIdentity(i) === activeCategory.value)
})

const categoryIcons = { food: PhCoffee, shopping: PhShoppingBag, education: PhBookOpen, other: PhGift }
// Identity remains the source of grouping; shared names take priority over legacy labels.
const categoryAppearances = computed(() => {
  const appearances = new Map()
  for (const item of items.value) {
    const identity = rewardItemCategoryIdentity(item)
    if (appearances.has(identity)) continue
    const raw = item.reward_category?.name_en || item.reward_category?.name || item.category
    const name = String(raw || '').trim().toLowerCase()
    const known = rewardCategoryKey(raw)
    let appearance = 'other'
    if (['food', 'drink'].includes(known) || ['food', 'drink', 'makanan', 'minuman'].includes(name)) appearance = 'food'
    else if (['shopping', 'merch'].includes(known) || ['shopping', 'belanja'].includes(name)) appearance = 'shopping'
    else if (['education', 'pendidikan'].includes(name)) appearance = 'education'
    appearances.set(identity, appearance)
  }
  return appearances
})
function categoryAppearance(item) {
  return categoryAppearances.value.get(rewardItemCategoryIdentity(item)) || 'other'
}
function pointsProgress(item) {
  const cost = Number(item.points_cost)
  return cost > 0 ? Math.min(Math.max(Number(auth.displayBalance) || 0, 0) / cost, 1) * 100 : 100
}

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
    await fetchItems()
  } catch (err) {
    redeemError.value = err.response?.data?.message || t('rewards.redeemFailed')
  } finally {
    redeemingId.value = null
  }
}

onMounted(fetchItems)
</script>

<style scoped>
.demo-note { font-size:14px; color:var(--text-primary); padding:12px; border:1px solid currentColor; overflow-wrap:anywhere; }

.balance-card { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; padding: 12px 16px; margin-bottom: 16px; border: 1px solid var(--border); border-radius: var(--radius); background: var(--bg-card); color: var(--text-primary); }
.balance-badge { display: inline-flex; align-items: center; justify-content: center; width: 40px; height: 40px; flex: none; border-radius: 50%; background: var(--reward-badge-bg); color: var(--reward-green); }
.balance-main { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.balance-label { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
.balance-points { font-size: 20px; font-weight: 700; line-height: 1.2; font-variant-numeric: tabular-nums; }
.balance-value { font-size: 12px; color: var(--reward-muted); }
.balance-actions { display: flex; gap: 8px; margin-left: auto; }
.balance-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 44px; padding: 10px 16px; border-radius: 999px; border: 1px solid var(--border); color: var(--text-primary); font-size: 14px; font-weight: 600; text-decoration: none; }
.balance-btn:hover { background: var(--bg-hover); }
.balance-btn svg { flex: none; }
.balance-btn:focus-visible { outline: 2px solid var(--accent-blue); outline-offset: 3px; }

.rewards-page {
  --reward-food-bg: #432718; --reward-food-icon: #fdba74;
  --reward-shopping-bg: #172b48; --reward-shopping-icon: #93c5fd;
  --reward-education-bg: #30214b; --reward-education-icon: #c4b5fd;
  --reward-other-bg: var(--bg-hover); --reward-other-icon: var(--text-primary);
  --reward-green: var(--accent-green); --reward-badge-bg: #143323;
  /* Existing accent blue with white text falls below AA at this text size. */
  --reward-primary-bg: #435fd0;
  --reward-muted: var(--text-secondary);
  padding: 20px 16px 32px; max-width: 720px; margin: 0 auto;
}
[data-theme="light"] .rewards-page {
  --reward-food-bg: #fff7ed; --reward-food-icon: #9a3412;
  --reward-shopping-bg: #eff6ff; --reward-shopping-icon: #1d4ed8;
  --reward-education-bg: #f5f3ff; --reward-education-icon: #6d28d9;
  --reward-green: #15803d; --reward-badge-bg: #dcfce7;
  --reward-muted: var(--text-muted);
}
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

.empty-state {
  text-align: center; padding: 24px; color: var(--text-muted); font-size: 14px;
  background: var(--bg-card); border-radius: var(--radius); border: 1px solid var(--border);
}

.reward-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 12px; }
.reward-card {
  background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden;
  display: flex; flex-direction: column; cursor: pointer; padding:0; text-align:left; font:inherit; min-width:0;
}
.reward-card:hover { border-color: var(--accent-blue); }
.reward-band { height: 92px; flex: none; position: relative; display: flex; align-items: center; justify-content: center; background: var(--reward-other-bg); color: var(--reward-other-icon); }
.reward-band-food { background: var(--reward-food-bg); color: var(--reward-food-icon); }
.reward-band-shopping { background: var(--reward-shopping-bg); color: var(--reward-shopping-icon); }
.reward-band-education { background: var(--reward-education-bg); color: var(--reward-education-icon); }
.reward-image { display: block; width: 100%; height: 100%; object-fit: cover; }
.reward-band .reward-stock { position: absolute; top: 8px; right: 8px; max-width: calc(100% - 16px); padding: 3px 8px; border-radius: 999px; background: var(--bg-card); color: var(--text-primary); font-size: 12px; line-height: 1.4; overflow-wrap: anywhere; }
.reward-image-placeholder { display: flex; align-items: center; justify-content: center; color: var(--accent-blue); background: var(--bg-hover); }
.reward-image-placeholder :deep(svg) { width: 32px; height: 32px; }
.reward-body { padding: 12px 14px 14px; display: flex; flex-direction: column; gap: 6px; flex: 1; }
.reward-category { font-size: 12px; color: var(--accent-blue); text-transform: uppercase; font-weight: 700; }
.reward-body .reward-category { min-height: 18px; line-height: 18px; color: var(--reward-muted); letter-spacing: .04em; overflow-wrap: anywhere; }
.reward-name { font-size: 15px; line-height: 1.3; min-height: 39px; color: var(--text-primary); display: -webkit-box; -webkit-line-clamp: 2; line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; }
.reward-body .reward-points { margin-top: auto; font-size: 15px; line-height: 22.5px; color: var(--reward-green); }
.reward-progress { height: 6px; flex: none; background: var(--bg-hover); border-radius: 999px; overflow: hidden; }
.reward-progress > span { display: block; height: 100%; background: var(--reward-green); border-radius: inherit; }
.reward-cta, .reward-short, .reward-unavailable { display: flex; align-items: center; justify-content: center; min-height: 44px; width: 100%; padding: 8px 10px; margin-top: 6px; border-radius: 999px; font-size: 14px; line-height: 20px; font-weight: 700; text-align: center; overflow-wrap: anywhere; }
.reward-cta { background: var(--reward-primary-bg); color: var(--text-on-accent); }
/* Long Tamil labels: shrink and break only between words, never mid-word. */
.reward-cta:lang(ta), .reward-short:lang(ta), .reward-unavailable:lang(ta) { font-size: 12px; line-height: 16px; padding: 6px 8px; overflow-wrap: normal; }
.reward-short, .reward-unavailable { background: var(--bg-hover); color: var(--reward-muted); }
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

@media (min-width: 769px) {
  .rewards-page {
    max-width: var(--recycler-desktop-content-width);
    padding-inline: var(--recycler-desktop-gutter);
  }
}
@media (max-width: 768px) {
  .balance-actions { width: 100%; margin-left: 0; }
  .balance-btn { flex: 1; min-width: 0; padding-inline: 8px; }
  .reward-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .reward-band { height: 64px; }
  .reward-category-icon { width: 28px; height: 28px; }
}
.chip, .redeem-btn, .cancel-btn { min-height:44px; min-width:44px; }
.reward-card:focus-visible, .chip:focus-visible, .cancel-btn:focus-visible, .redeem-btn:focus-visible { outline:2px solid var(--text-primary); outline-offset:3px; }
.reward-meta { flex-wrap:wrap; gap:8px; }
.validity-note { display: flex; gap: 8px; align-items: flex-start; font-size: 13px; line-height: 1.45; color: var(--text-primary);
  background: var(--bg-hover); border: 1px solid var(--border); border-radius: 8px; padding: 10px 12px; margin: 12px 0 0; }
.validity-note svg { flex-shrink: 0; margin-top: 1px; color: var(--accent-blue); }
</style>
