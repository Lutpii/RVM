<template>
  <div :class="['summary-page', { 'demo-summary': isDemo }]">
    <div class="summary-header">
      <h1>{{ $t('app.name') }}</h1>
      <p v-if="auth.user">{{ $t('summary.welcomeLabel') }} {{ auth.user.name }}</p>
      <div class="header-badges">
        <div class="badge">
          <span class="badge-label">{{ $t('session.totalPoints') }}</span>
          <span class="badge-value">{{ finalPoints ?? '—' }}</span>
        </div>
        <div class="badge">
          <span class="badge-label">{{ $t('session.carbonSavedLabel') }}</span>
          <span class="badge-value badge-carbon">{{ (summary?.carbon_saved || 0).toFixed(3) }} kg CO2</span>
        </div>
      </div>
    </div>

    <div class="progress-bar">
      <div class="progress-fill" style="width:100%"></div>
    </div>

    <div class="summary-body">
      <!-- Trophy animation — same recycle icon as the kiosk landing screen -->
      <div class="trophy-wrap">
        <PhRecycle class="trophy" weight="regular" />
        <div class="confetti" v-for="i in 12" :key="i" :style="confettiStyle(i)"></div>
      </div>

      <h2 class="summary-title">{{ rvm.isGuest ? $t('summary.guestThankYou') : $t('summary.title') }}</h2>

      <div v-if="rvm.isGuest" class="donation-banner">
        <svg class="donation-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
          <path d="M12 22c0-6 4-8 8-9-1 6-3 9-8 9Z"/>
          <path d="M12 22c0-7-3-10-8-11 0 7 3 11 8 11Z"/>
        </svg>
        <div class="donation-text">
          <strong>{{ $t('summary.pointsDonatedCount', { points: earnedPoints }) }}</strong>
          <span>{{ $t('summary.guestContribution') }}</span>
        </div>
      </div>

      <div class="summary-card" v-if="summary">
        <div class="summary-row">
          <span class="row-label">{{ $t('summary.user') }}</span>
          <span class="row-value">{{ summary.user_name }}</span>
        </div>
        <div class="summary-row">
          <span class="row-label">{{ $t('summary.sessionId') }}</span>
          <span class="row-value mono">{{ summary.session_code }}</span>
        </div>
        <div class="summary-row">
          <span class="row-label">{{ $t('summary.totalItems') }}</span>
          <span class="row-value">{{ isDemo ? demoCounts.total : (summary.total_items || 0) }}</span>
        </div>
        <div v-if="isDemo" class="summary-row">
          <span class="row-label">{{ $t('summary.acceptedRejected') }}</span>
          <span class="row-value">{{ demoCounts.accepted }} / {{ demoCounts.rejected }}</span>
        </div>
        <template v-if="!rvm.isGuest">
          <div class="summary-row">
            <span class="row-label">{{ $t('summary.startPoints') }}</span>
            <span class="row-value">{{ summary.start_points }}</span>
          </div>
          <div class="summary-row">
            <span class="row-label">{{ $t('summary.endPoints') }}</span>
            <span class="row-value">{{ summary.end_points ?? '—' }}</span>
          </div>
        </template>
        <div class="summary-row highlight">
          <span class="row-label">{{ rvm.isGuest ? $t('summary.pointsDonatedLabel') : $t('summary.pointsEarned') }}</span>
          <span class="row-value earned">+{{ earnedPoints }}</span>
        </div>
        <div v-if="hasSimulatedReceipt" class="simulation-receipt" role="status" aria-atomic="true">
          <PhFlask aria-hidden="true" />
          <span>{{ simulatedPoints }} — {{ $t('receipt.simulated') }}</span>
        </div>
        <div v-if="hasDemoAward" class="simulation-receipt" role="status" aria-atomic="true">
          <PhFlask aria-hidden="true" />
          <span>{{ $t('demoRole.awardSaved') }}</span>
        </div>
        <div class="summary-row highlight">
          <span class="row-label"><PhGlobe class="carbon-icon" weight="regular" /> {{ $t('summary.carbonSaved') }}</span>
          <span class="row-value earned row-carbon">{{ (summary.carbon_saved || 0).toFixed(3) }} kg CO2</span>
        </div>
      </div>

      <!-- Loading state -->
      <div v-else class="summary-loading">
        <div class="spinner-lg"></div>
        <p>{{ $t('summary.loading') }}</p>
      </div>

      <!-- Transactions breakdown -->
      <div v-if="summary?.transactions?.length" class="transactions-wrap">
        <h3 class="breakdown-title">{{ $t('summary.itemsRecycled') }}</h3>
        <div class="txn-list">
          <div v-for="(t, i) in summary.transactions" :key="i" class="txn-row">
            <svg v-if="materialIconSvg(t.material)" class="txn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" :data-material-icon="t.material?.toLowerCase()" v-html="materialIconSvg(t.material)"></svg>
            <svg v-else class="txn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
              <path d="M3 12a9 9 0 0 1 15-6.7L21 8"/>
              <path d="M21 3v5h-5"/>
              <path d="M21 12a9 9 0 0 1-15 6.7L3 16"/>
              <path d="M3 21v-5h5"/>
            </svg>
            <div class="txn-info">
              <span class="txn-mat">{{ t.material }}</span>
            </div>
            <span :class="['txn-pts', 'pts-' + transactionPoints(t).tone]">
              {{ transactionPoints(t).label }}
            </span>
          </div>
        </div>
      </div>

      <!-- Demo: sticky bar so End Session and the countdown stay on screen. Real kiosk: no wrapper box. -->
      <div :class="isDemo ? 'demo-action-bar' : 'plain-actions'">
        <p v-if="countdown !== null" class="auto-return">{{ $t('summary.backToStart', { n: countdown }) }}</p>
        <button class="end-btn min-h-kiosk-touch" @click="goHome">
          {{ $t('summary.endSessionBtn') }}
        </button>
      </div>
    </div>

    <div class="rvm-footer">
      {{ $t('session.currentStep') }}: <strong class="step-label">{{ $t('session.stepComplete') }}</strong>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/store/auth'
import { useRvmStore } from '@/store/rvm'
import { setKioskToken } from '@/services/api'
import { PhRecycle, PhGlobe, PhFlask } from '@phosphor-icons/vue'
import { materialIconSvg } from '@/utils/materialIcons'
import { transactionPoints } from '@/utils/transactionPoints'
import { kioskBase, isDemoKioskPath } from '@/utils/kioskBase'
import { shouldAutoReturn, startCountdown } from '@/composables/useAutoReturn'
import { itemCounts } from '@/utils/kioskDemo'

const router = useRouter()
const route  = useRoute()
const auth = useAuthStore()
const rvm = useRvmStore()
const { t } = useI18n()

const summary = ref(null)
const isDemo = computed(() => isDemoKioskPath(route))
const demoCounts = computed(() => itemCounts(summary.value?.transactions))
const finalPoints = computed(() => summary.value?.end_points ?? null)
const earnedPoints = computed(() => summary.value?.points_earned ?? 0)
const simulatedReceipts = computed(() => rvm.localSummary.transactions.filter(t => t.code === 'item_simulated' && t.credit_currency === 'none'))
const hasDemoAward = computed(() => rvm.localSummary.transactions.some(t => t.code === 'item_simulated' && t.credit_currency === 'demo'))
const hasSimulatedReceipt = computed(() => simulatedReceipts.value.length > 0)
const simulatedPoints = computed(() => simulatedReceipts.value.reduce((sum, t) => sum + (t.simulated_points ?? 0), 0))


watch(summary, (val) => {
  if (val?.end_points != null) auth.updatePoints(val.end_points, val.credit_currency ?? rvm.session?.credit_currency ?? 'real')
})

// Demo kiosk only (K10): return to start after 10 s, same as pressing the button.
const countdown = ref(null)
let stopCountdown = null
function clearCountdown() {
  if (stopCountdown) { stopCountdown(); stopCountdown = null }
}
watch(summary, (val) => {
  if (!val || stopCountdown || !shouldAutoReturn(route)) return
  stopCountdown = startCountdown(10, (n) => { countdown.value = n }, () => { stopCountdown = null; goHome() })
})
onUnmounted(clearCountdown)

function confettiStyle(i) {
  const colors = ['#4e6ef2', '#a855f7', '#22c55e', '#f59e0b', '#ef4444', '#06b6d4']
  return {
    left: (Math.random() * 100) + '%',
    animationDelay: (i * 0.15) + 's',
    background: colors[i % colors.length],
    animationDuration: (0.8 + Math.random() * 0.8) + 's',
  }
}

async function goHome() {
  clearCountdown()
  const machineCode  = rvm.guestMachineCode || route.params.machineCode
  const isKiosk      = (route.path.startsWith('/kiosk/') || isDemoKioskPath(route))
  const displayName  = summary.value?.user_name || auth.user?.name || t('summary.guestName')
  // Carry the theme this session was actually shown in through to the
  // goodbye splash — GoodbyeView.vue resets to light afterward for whoever
  // arrives next.
  const currentTheme = document.documentElement.getAttribute('data-theme') || 'light'
  setKioskToken(null)
  rvm.resetSession()
  if (isKiosk && machineCode) {
    // The kiosk was never really "logged in" — it only ever held a transient
    // kiosk_token for the scanned user (see KioskAuthMiddleware). Calling
    // auth.logout() here would delete this BROWSER's own real login, if it
    // happens to have one — e.g. a phone used to view the kiosk QR screen
    // once and to scan+log in another time, sharing this one localStorage.
    router.push({ path: '/thank-you', query: { redirect: `${kioskBase(route)}/${machineCode}`, name: displayName, theme: currentTheme } })
  } else {
    await auth.logout()
    router.push({ path: '/thank-you', query: { redirect: '/', name: displayName, theme: currentTheme } })
  }
}

function computeFromTransactions(txns) {
  const total_items = txns.filter(t => t.is_valid).length
  const points_earned = txns.reduce((sum, t) =>
    sum + (t.is_valid ? (t.points_earned || 0) : -(t.points_deducted || 0)), 0)
  const carbon_saved = txns.reduce((sum, t) =>
    sum + (t.is_valid ? (t.carbon_saved || 0) : 0), 0)
  return { total_items, points_earned, carbon_saved }
}

onMounted(async () => {
  const isKiosk = (route.path.startsWith('/kiosk/') || isDemoKioskPath(route))
  if (isKiosk && !rvm.session) {
    rvm.restoreKioskSession(route.params.machineCode)
  }

  if (isKiosk && !rvm.session) {
    router.replace({ name: isDemoKioskPath(route) ? 'demo-kiosk-qr' : 'kiosk-qr', params: { machineCode: route.params.machineCode } })
    return
  }

  const local = rvm.localSummary
  // Only a server balance may fill a missing summary response, including 0.
  const lastServerBalance = rvm.session?.current_points ?? rvm.session?.end_points ?? null

  // Guest mode: build summary from local data, no API call
  if (rvm.isGuest) {
    const transactions = local.transactions
    const { total_items, points_earned, carbon_saved } = computeFromTransactions(transactions)
    summary.value = {
      user_name:    t('summary.guestName'),
      session_code: rvm.session?.session_code || ('GUEST-' + Date.now().toString(36).toUpperCase()),
      start_points: 0,
      end_points:   0,
      points_earned,
      carbon_saved,
      total_items,
      transactions,
    }
    return
  }

  if (rvm.session?.session_code) {
    try {
      const data = await rvm.getSummary()
      const apiSummary = data?.summary
      const transactions = apiSummary?.transactions ?? local.transactions
      const { total_items, points_earned, carbon_saved } = computeFromTransactions(transactions)
      summary.value = {
        credit_currency: apiSummary?.credit_currency ?? rvm.session?.credit_currency,
        user_name:    apiSummary?.user_name || auth.user?.name || t('summary.defaultUserName'),
        session_code: apiSummary?.session_code || rvm.session?.session_code,
        start_points: apiSummary?.start_points ?? local.start_points,
        end_points:   apiSummary?.end_points ?? lastServerBalance,
        points_earned: apiSummary?.points_earned ?? points_earned,
        carbon_saved,
        total_items: apiSummary?.total_items ?? total_items,
        transactions,
      }
    } catch {
      const transactions = local.transactions
      const { total_items, points_earned, carbon_saved } = computeFromTransactions(transactions)
      summary.value = {
        user_name:    auth.user?.name || t('summary.defaultUserName'),
        session_code: rvm.session?.session_code,
        start_points: rvm.session?.start_points ?? local.start_points,
        end_points:   lastServerBalance,
        points_earned,
        carbon_saved,
        total_items,
        transactions,
      }
    }
  } else {
    const transactions = local.transactions
    const { total_items, points_earned, carbon_saved } = computeFromTransactions(transactions)
    summary.value = {
      user_name:    auth.user?.name || t('summary.defaultUserName'),
      session_code: 'LOCAL-' + Date.now().toString(36).toUpperCase(),
      start_points: local.start_points,
      end_points:   lastServerBalance,
      points_earned,
      carbon_saved,
      total_items,
      transactions,
    }
  }
})
</script>

<style scoped>
.simulation-receipt { display: flex; align-items: center; gap: 12px; padding: 16px; border: 2px dashed currentColor; color: var(--text-primary); background: var(--bg-card); overflow-wrap: anywhere; line-height: 1.5; }
.simulation-receipt svg { width: 24px; height: 24px; flex-shrink: 0; }
.summary-page {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  background: var(--bg-primary);
}

.summary-header {
  background: var(--grad-header);
  padding: 20px 20px 16px;
  text-align: center;
}

.summary-header h1 {
  color: white;
  font-size: 20px;
  font-weight: 800;
  margin-bottom: 4px;
}

.summary-header p {
  color: rgba(255, 255, 255, 0.85);
  font-size: 13px;
  margin-bottom: 12px;
}

.header-badges {
  display: flex;
  gap: 12px;
}

.badge {
  background: rgba(255, 255, 255, 0.22);
  border-radius: 10px;
  padding: 8px 14px;
  flex: 1;
}

.badge-label {
  display: block;
  color: rgba(255, 255, 255, 0.8);
  font-size: 11px;
  margin-bottom: 3px;
}

.badge-value {
  color: white;
  font-size: 18px;
  font-weight: 700;
}

.progress-bar {
  height: 4px;
  background: var(--bg-card);
}

.progress-fill {
  height: 100%;
  background: var(--grad-header);
}

.summary-body {
  flex: 1;
  padding: 24px 20px;
  display: flex;
  flex-direction: column;
  align-items: center;
  overflow-y: auto;
}

/* Trophy */
.trophy-wrap {
  position: relative;
  margin-bottom: 16px;
  width: 100px;
  height: 100px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.trophy {
  font-size: 64px;
  color: var(--accent-green);
  line-height: 1;
  animation: trophy-bounce 1s cubic-bezier(0.34, 1.56, 0.64, 1) forwards;
}

@keyframes trophy-bounce {
  from {
    transform: scale(0) rotate(-20deg);
    opacity: 0;
  }

  to {
    transform: scale(1) rotate(0deg);
    opacity: 1;
  }
}

.confetti {
  position: absolute;
  width: 8px;
  height: 8px;
  border-radius: 2px;
  animation: confetti-fall linear forwards;
  opacity: 0;
}

@keyframes confetti-fall {
  0% {
    transform: translateY(-40px) rotate(0deg);
    opacity: 1;
  }

  100% {
    transform: translateY(60px) rotate(360deg);
    opacity: 0;
  }
}

.summary-title {
  font-size: 22px;
  font-weight: 800;
  color: var(--accent-green);
  margin-bottom: 20px;
  text-align: center;
}

.donation-banner {
  display: flex;
  align-items: center;
  gap: 14px;
  background: rgba(34,197,94,0.1);
  border: 1px solid rgba(34,197,94,0.3);
  border-radius: 12px;
  padding: 14px 18px;
  width: 100%;
  max-width: 380px;
  margin-bottom: 16px;
}
.donation-icon { width: 32px; height: 32px; color: var(--accent-green); flex-shrink: 0; }
.donation-text {
  display: flex;
  flex-direction: column;
  gap: 3px;
}
.donation-text strong {
  color: var(--accent-green);
  font-size: 16px;
}
.donation-text span {
  color: var(--text-secondary);
  font-size: 13px;
}

.summary-card {
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 4px 0;
  width: 100%;
  max-width: 380px;
  margin-bottom: 16px;
}

.summary-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 12px 18px;
  border-bottom: 1px solid var(--border);
}

.summary-row:last-child {
  border-bottom: none;
}

.summary-row.highlight {
  background: rgba(34, 197, 94, 0.05);
}

.row-label {
  color: var(--text-secondary);
  font-size: 14px;
}

.badge-value.badge-carbon { color: var(--carbon-on-gradient); }
.row-value.earned.row-carbon, .carbon-icon { color: var(--carbon-accent); }
.carbon-icon {
  vertical-align: -2px;
  margin-right: 2px;
}

.row-value {
  color: var(--text-primary);
  font-size: 14px;
  font-weight: 600;
}

.row-value.mono {
  font-family: monospace;
  font-size: 12px;
}

.row-value.earned {
  color: var(--accent-green);
  font-size: 20px;
  font-weight: 800;
}

.summary-loading {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 12px;
  padding: 40px;
  color: var(--text-muted);
}

/* Transactions */
.transactions-wrap {
  width: 100%;
  max-width: 380px;
  margin-bottom: 20px;
}

.breakdown-title {
  font-size: 14px;
  font-weight: 600;
  color: var(--text-secondary);
  margin-bottom: 10px;
}

/* Caps the list instead of letting it push .end-btn further down the page
   with every extra item - scrolls internally past ~4 rows so the rest of
   the summary (and the button) stays put regardless of how many items
   were recycled this session. */
.txn-list {
  max-height: 216px;
  overflow-y: auto;
  overscroll-behavior: contain;
  padding-right: 4px;
}

.txn-row {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 14px;
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: 8px;
  margin-bottom: 8px;
}

.txn-icon {
  width: 20px;
  height: 20px;
  color: var(--text-secondary);
  flex-shrink: 0;
}

.txn-info {
  flex: 1;
  display: flex;
  flex-direction: column;
}

.txn-mat {
  font-size: 13px;
  font-weight: 600;
  color: var(--text-primary);
  text-transform: capitalize;
}

.txn-pts {
  font-size: 14px;
  font-weight: 700;
}

.pts-green {
  color: var(--accent-green);
}

.pts-red {
  color: var(--accent-red);
}

.pts-zero {
  color: var(--text-muted);
}

.end-btn {
  width: 100%;
  max-width: 380px;
  padding: 15px;
  background: var(--accent-blue);
  color: white;
  border: none;
  border-radius: var(--radius);
  font-size: 16px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.2s;
  margin-bottom: 20px;
}

.demo-action-bar .auto-return {
  margin: 0 0 8px;
  font-size: 14px;
  color: var(--text-muted);
  text-align: center;
}

/* Demo: page is exactly one screen; the body scrolls and the bar stays put. */
.demo-summary { height: 100vh; min-height: 0; }
.demo-summary .summary-body { min-height: 0; padding-bottom: 0; }
.demo-summary .trophy-wrap { width: 70px; height: 70px; margin-bottom: 6px; }
.demo-summary .trophy { font-size: 44px; }
.demo-summary .summary-title { font-size: 20px; margin-bottom: 10px; }
.demo-summary .summary-row { padding: 8px 16px; }

/* Real kiosk: the wrapper adds no box, so the button lays out as before. */
.plain-actions { display: contents; }

/* Demo kiosk: stays at the bottom of the screen while the rest scrolls. */
.demo-action-bar {
  position: sticky;
  bottom: 0;
  z-index: 5;
  width: 100%;
  margin-top: auto;
  padding: 10px 0 12px;
  display: flex;
  flex-direction: column;
  align-items: center;
  background: var(--bg-primary);
  border-top: 1px solid var(--border);
}
.demo-action-bar .end-btn { margin-bottom: 0; }

.end-btn:hover {
  opacity: 0.9;
  transform: translateY(-1px);
}

.rvm-footer {
  background: var(--bg-card);
  border-top: 1px solid var(--border);
  padding: 12px 20px;
  text-align: center;
  font-size: 13px;
  color: var(--text-muted);
}

.step-label {
  color: var(--accent-blue);
}

.spinner-lg {
  width: 48px;
  height: 48px;
  border: 3px solid var(--border);
  border-top-color: var(--accent-blue);
  border-radius: 50%;
  animation: spin 0.8s linear infinite;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

/* Kiosk-sized screens in either orientation — see RvmSessionView.vue's
   matching block. .summary-body already centers horizontally
   (align-items:center); this centers it top-to-bottom too, falling back to
   top alignment (`safe`) when a long summary is taller than the body.
   Phones (<700px wide) keep the top-aligned layout. */
@media (min-width: 700px) {
  .summary-body { justify-content: safe center; }
}

/* Compact layout for small kiosk touchscreens (e.g. 1024x600) */
@media (max-height: 650px) {
  .summary-header { padding: 12px 16px 10px; }
  .summary-header h1 { font-size: 17px; }
  .summary-header p { font-size: 12px; margin-bottom: 8px; }
  .badge-value { font-size: 16px; }

  .summary-body { padding: 14px 20px; }
  .trophy-wrap { width: 70px; height: 70px; margin-bottom: 8px; }
  .trophy { font-size: 44px; }
  .summary-title { font-size: 18px; margin-bottom: 12px; }

  .donation-banner { padding: 10px 14px; margin-bottom: 10px; }
  .summary-card { margin-bottom: 10px; }
  .summary-row { padding: 8px 16px; }
  .row-value.earned { font-size: 17px; }

  .end-btn { padding: 12px; margin-bottom: 12px; }

  .rvm-footer { padding: 8px 16px; font-size: 12px; }
}

/* Portrait kiosk panel — see RvmSessionView.vue's matching comment (this
   view shares the same phone+kiosk split and guard). Vertical centering is
   in the min-width:700px block above, shared with landscape screens. */
@media (orientation: portrait) and (min-width: 700px) {
  .summary-header { padding: 32px 32px 24px; }
  .summary-header h1 { font-size: 28px; }
  .summary-header p { font-size: 17px; margin-bottom: 18px; }
  .badge { padding: 14px 20px; }
  .badge-label { font-size: 14px; }
  .badge-value { font-size: 24px; }

  .summary-body { padding: 32px 40px; }

  .trophy-wrap { width: 140px; height: 140px; margin-bottom: 24px; }
  .trophy { font-size: 90px; }
  .summary-title { font-size: 32px; margin-bottom: 28px; }

  .donation-banner, .summary-card, .transactions-wrap, .end-btn { max-width: 560px; }
  .donation-banner { padding: 20px 26px; gap: 18px; }
  .donation-icon { width: 44px; height: 44px; }
  .donation-text strong { font-size: 20px; }
  .donation-text span { font-size: 16px; }

  .summary-row { padding: 16px 24px; }
  .row-label { font-size: 17px; }
  .row-value { font-size: 17px; }
  .row-value.earned { font-size: 26px; }

  .breakdown-title { font-size: 17px; }
  .txn-list { max-height: 340px; }
  .txn-row { padding: 14px 18px; }
  .txn-icon { width: 26px; height: 26px; }
  .txn-mat { font-size: 16px; }
  .txn-pts { font-size: 17px; }

  .end-btn { padding: 20px; font-size: 20px; }

  .rvm-footer { padding: 18px 32px; font-size: 16px; }
}
</style>
