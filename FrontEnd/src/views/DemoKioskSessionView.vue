<template>
  <div class="session-page">
    <!-- Server-authorised demo: durable items, simulated receipts, zero credit. -->
    <!-- RVM Header -->
    <div class="rvm-header">
      <div class="header-controls">
        <button class="ctrl-btn" :aria-label="$t(theme === 'dark' ? 'landing.switchToLight' : 'landing.switchToDark')" @click="toggleTheme()">
          <svg v-if="theme === 'dark'" class="ctrl-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
          <svg v-else class="ctrl-icon" viewBox="0 0 24 24" fill="currentColor"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z"/></svg>
        </button>
        <LanguageSwitch />
      </div>
      <h1 class="rvm-title">{{ machineName || $t('app.name') }}</h1>
      <p class="welcome-text" v-if="auth.user">{{ $t('session.welcomeLabel') }} {{ auth.user.name }}</p>
      <p class="welcome-text" v-else-if="rvm.session?.user_name && !rvm.isGuest">{{ $t('session.welcomeLabel') }} {{ rvm.session.user_name }}</p>
      <p class="welcome-text guest-label" v-else-if="rvm.isGuest">{{ $t('session.guestLabel') }}</p>
      <div class="header-badges">
        <div class="badge points-badge">
          <span class="badge-label">{{ rvm.isGuest ? $t('session.donating') : $t('session.totalPoints') }}</span>
          <span class="badge-value points-animate">{{ rvm.isGuest ? rvm.localSummary.points_earned : displayPoints }}</span>
        </div>
        <div class="badge status-badge">
          <span class="badge-label">{{ $t('session.carbonSavedLabel') }}</span>
          <span class="badge-value badge-carbon">{{ sessionCarbon.toFixed(3) }} kg CO2</span>
        </div>
      </div>
    </div>

    <!-- Progress bar -->
    <div class="progress-bar">
      <div class="progress-fill" :style="{ transform: 'scaleX(' + (progressWidth / 100) + ')' }"></div>
    </div>

    <!-- Main Step Content -->
    <div class="rvm-body">
      <Transition name="step-transition" mode="out-in">

        <!-- K4 BIN CHECK step (simulated, always passes) -->
        <div v-if="rvm.currentStep === 'bin_check'" key="bin_check" class="step-content centered">
          <div class="spinner-lg"></div>
          <h2 class="step-status">{{ $t('session.checkingBin') }}</h2>
          <span class="sim-badge">{{ $t('demoKiosk.simulated') }}</span>
        </div>

        <!-- K5 CHOOSE step (replaces the real kiosk's insert step) -->
        <div v-else-if="rvm.currentStep === 'choose'" key="choose" class="step-content centered">
          <h2 class="step-status">{{ $t('demoKiosk.chooseTitle') }}</h2>
          <p class="step-sub">{{ $t('demoKiosk.chooseHint') }}</p>
          <div class="demo-tiles">
            <button
              v-for="item in DEMO_ITEMS"
              :key="item.id"
              class="demo-tile min-h-kiosk-touch"
              :class="{ 'demo-tile-reject': !item.accepted }"
              :disabled="flowBusy"
              @click="chooseItem(item)"
            >
              <svg class="demo-tile-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" :data-material-icon="item.id" v-html="materialIconSvg(item.id)"></svg>
              <span class="demo-tile-name">{{ itemLabel(item.id) }}</span>
            </button>
          </div>
        </div>

        <!-- K6 CAMERA step (simulated: no camera, a 3-2-1 countdown then a flash) -->
        <div v-else-if="rvm.currentStep === 'camera'" key="camera" class="step-content centered">
          <div class="camera-container">
            <div class="camera-sim">
              <svg class="camera-sim-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" :data-material-icon="chosenId?.toLowerCase()" v-html="materialIconSvg(chosenId)"></svg>
            </div>
            <div class="scan-overlay">
              <div class="scan-corners"></div>
              <div class="scan-line"></div>
            </div>
            <div class="camera-countdown camera-countdown-corner" v-if="cameraCountdown > 0">{{ cameraCountdown }}</div>
            <div class="camera-flash" v-if="cameraFlash"></div>
          </div>
          <h2 class="step-status">{{ $t('session.capturingImage') }}</h2>
          <p class="step-sub" v-if="cameraCountdown > 0">{{ $t('session.autoCaptureIn', { seconds: cameraCountdown }) }}</p>
          <span class="sim-badge">{{ $t('demoKiosk.simCapture') }}</span>
        </div>

        <!-- K7 AI CLASSIFY step (simulated) -->
        <div v-else-if="rvm.currentStep === 'classify'" key="classify" class="step-content centered">
          <div class="ai-spinner">
            <div class="ai-ring"></div>
          </div>
          <h2 class="step-status">{{ $t('session.aiProcessing') }}</h2>
          <p class="step-sub">{{ $t('session.classifying') }}</p>
          <span class="sim-badge">{{ $t('demoKiosk.simAi') }}</span>
          <div class="ai-dots">
            <span></span><span></span><span></span>
          </div>
        </div>

        <!-- K8a VALIDATE step - Valid -->
        <div v-else-if="rvm.currentStep === 'validate_ok'" key="validate_ok" class="step-content centered">
          <div class="result-icon valid">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 10 18 20 6"/></svg>
          </div>
          <h2 class="step-status green">{{ $t('session.itemValid') }}</h2>
          <p class="step-sub">
            {{ $t('session.classified') }}:
            <svg v-if="materialIconSvg(chosenId)" class="mat-inline-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" :data-material-icon="chosenId?.toLowerCase()" v-html="materialIconSvg(chosenId)"></svg>
            <strong>{{ itemLabel(chosenId) }}</strong>
          </p>
          <p class="step-sub" v-if="aiConfidence > 0">
            {{ $t('session.confidence', { percent: (aiConfidence * 100).toFixed(1) }) }}
            <span class="sim-badge inline">{{ $t('demoKiosk.simulated') }}</span>
          </p>
        </div>

        <!-- WEIGH step (points calculation) -->
        <div v-else-if="rvm.currentStep === 'weigh'" key="weigh" class="step-content centered">
          <div class="points-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="width:100%;height:100%">
              <circle cx="12" cy="8" r="5"/>
              <path d="M8.5 12.5 7 21l5-3 5 3-1.5-8.5"/>
            </svg>
          </div>
          <h2 class="step-status">{{ $t('session.weighing') }}</h2>

        </div>

        <div v-else-if="['complete', 'receipt_pending', 'receipt_rejected', 'receipt_limit'].includes(rvm.currentStep)" key="receipt" class="step-content centered">
          <KioskReceiptNotice :outcome="outcome" />
          <p v-if="chosenId" class="step-sub">{{ $t('session.material') }}: {{ itemLabel(chosenId) }}</p>
          <div class="action-buttons">
            <button class="end-btn min-h-kiosk-touch" @click="confirmEndSession">{{ $t('session.endSession') }}</button>
            <button v-if="outcome.kind === 'pending' && rvm.currentItem?.item_id" class="recycle-btn min-h-kiosk-touch" :disabled="flowBusy" @click="checkReceipt">{{ $t(flowBusy ? 'receipt.checking' : 'receipt.check') }}</button>
            <button v-else-if="outcome.kind !== 'pending'" class="recycle-btn min-h-kiosk-touch" @click="recycleAgain">{{ $t('session.recycleAnother') }}</button>
          </div>
        </div>

      </Transition>
    </div>

    <!-- Footer step indicator -->
    <div class="rvm-footer">
      {{ $t('session.currentStep') }}: <strong class="step-label">{{ currentStepLabel }}</strong>
    </div>

    <Transition name="idle-banner">
      <IdleOverlay v-if="showIdleOverlay" :ms-left="idleMsLeft" :total-ms="IDLE_COUNTDOWN_MS" @still-here="pokeIdle" />
    </Transition>
    <SessionEndedScreen v-if="sessionEnded" />
  </div>
</template>

<script setup>
import { ref, computed, inject, watch, onMounted, onBeforeUnmount } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/store/auth'
import { useRvmStore } from '@/store/rvm'
import api, { setKioskToken } from '@/services/api'
import { PhGlobe } from '@phosphor-icons/vue'
import { materialIconSvg } from '@/utils/materialIcons'
import KioskReceiptNotice from '@/components/KioskReceiptNotice.vue'
import { receiptOutcome } from '@/utils/kioskReceipt'
import { kioskBase } from '@/utils/kioskBase'
import { IDLE_COUNTDOWN_MS } from '@/composables/useIdleTimer'
import { useKioskSessionGuard } from '@/composables/useKioskSessionGuard'
import SessionEndedScreen from '@/components/SessionEndedScreen.vue'
import LanguageSwitch from '@/components/LanguageSwitch.vue'
import IdleOverlay from '@/components/IdleOverlay.vue'
import { DEMO_ITEMS, sessionMatchesMachine } from '@/utils/kioskDemo'

const router = useRouter()
const route  = useRoute()
const auth   = useAuthStore()
const rvm    = useRvmStore()

const machineCode = computed(() => route.params.machineCode)
const theme       = inject('theme')
const toggleTheme = inject('toggleTheme')
const { t } = useI18n()

// Screen timings (ms) of the simulated machine.
const BIN_CHECK_MS      = 2000  // K4
const COUNTDOWN_TICK_MS = 1000  // K6, each 3-2-1 step
const FLASH_MS          = 400   // K6, the "photo" flash
const CLASSIFY_MS       = 1500  // K7
const VALID_SCREEN_MS   = 1500  // K8a
const POINTS_SCREEN_MS  = 1500  // "Calculating Points..."

const displayPoints   = ref(rvm.session?.current_points ?? rvm.session?.start_points ?? 0)
const outcome = computed(() => receiptOutcome(rvm.currentTransaction))
const itemWeight      = ref(0)
const itemPoints      = ref(0)
const itemCarbon      = ref(0)
const aiConfidence    = ref(0)
const chosenId        = ref('')
const cameraCountdown = ref(0)
const cameraFlash     = ref(false)
const flowBusy        = ref(false)
let   unmounted       = false

const machineName = computed(() => rvm.machine?.name || rvm.session?.machine?.name || '')

function itemLabel(id) {
  return id ? t(`demoKiosk.items.${id}`) : ''
}

// Carbon saved by the valid items of this session (header badge).
const sessionCarbon = computed(() => rvm.localSummary.transactions
  .filter((txn) => txn.is_valid)
  .reduce((sum, txn) => sum + (txn.carbon_saved || 0), 0))

const progressWidth = computed(() => {
  const stepOrder = ['bin_check', 'choose', 'camera', 'classify', 'validate_ok', 'weigh', 'complete']
  const idx = stepOrder.indexOf(rvm.currentStep)
  return Math.max(5, idx < 0 ? 100 : ((idx + 1) / stepOrder.length) * 100)
})

const currentStepLabel = computed(() => {
  const map = {
    bin_check: t('session.stepBinCheck'), choose: t('session.stepSelection'),
    camera: t('session.stepCamera'), classify: t('session.stepClassify'),
    validate_ok: t('session.stepWeight'), weigh: t('session.stepWeight'),
    complete: t('session.stepComplete'), item_rejected: t('session.stepItemRejected'),
    receipt_pending: t('receipt.check'), receipt_rejected: t('session.stepItemRejected'), receipt_limit: t('session.stepSessionLimit'),
  }
  return map[rvm.currentStep] || rvm.currentStep
})

function delay(ms) {
  return new Promise(resolve => setTimeout(resolve, ms))
}

// ── The session must belong to THIS demo machine ────────────────────────────
// A session resumed from another (real) machine would get the simulated items
// saved there as real data. The id comes from the per-code kiosk lookup,
// never from rvm.machine (the QR page overwrites that one).
let machineVerified = false

async function demoMachineId() {
  try {
    const { data: machine } = await api.get(`/kiosk/machines/${encodeURIComponent(machineCode.value)}`)
    return machine?.machine_code === machineCode.value && machine.is_demo === true && machine.status === 'active'
      ? machine.id : null
  } catch {
    return null
  }
}

// True when the session may be used; otherwise clears it and goes to the QR page.
async function ensureSessionOnThisMachine() {
  if (machineVerified) return true
  const id = await demoMachineId()
  if (sessionMatchesMachine(rvm.session, id)) {
    machineVerified = true
    return true
  }
  if (!unmounted) {
    setKioskToken(null)
    rvm.resetSession()
    router.replace(`${kioskBase(route)}/${machineCode.value}/qr`)
  }
  return false
}

// ── K4: simulated bin check, always passes ──────────────────────────────────
const isAutoFlowRunning = ref(false)

async function autoStartFlow() {
  if (isAutoFlowRunning.value) return
  isAutoFlowRunning.value = true
  await delay(BIN_CHECK_MS)
  if (!unmounted && rvm.currentStep === 'bin_check') rvm.setStep('choose')
  isAutoFlowRunning.value = false
}

watch(() => rvm.currentStep, (step) => {
  if (step === 'bin_check') autoStartFlow()
})

// ── K5 → K6 → K7 → K8a/K8b ──────────────────────────────────────────────────
async function chooseItem(item) {
  if (flowBusy.value || rvm.currentStep !== 'choose' || !item?.id) return
  flowBusy.value = true
  try {
    if (!(await ensureSessionOnThisMachine())) return
    rvm.currentItem = null
    rvm.currentTransaction = null
    // The camera screen shows the picked item; the server echoes it back after classify.
    chosenId.value = item.id
    itemPoints.value = 0
    itemWeight.value = 0
    itemCarbon.value = 0
    aiConfidence.value = 0
    rvm.setStep('camera')
    for (let i = 3; i >= 1; i--) {
      cameraCountdown.value = i
      await delay(COUNTDOWN_TICK_MS)
      if (unmounted) return
    }
    cameraCountdown.value = 0
    await rvm.processStep('capture')
    // Item metadata shares the store's sessionStorage lifecycle, including a
    // reload during the flash before the first classify request.
    rvm.currentItem = { ...rvm.currentItem, demo_material: item.id }
    cameraFlash.value = true
    await delay(FLASH_MS)
    cameraFlash.value = false
    if (unmounted) return
    rvm.setStep('classify')
    const classified = await rvm.processStep('classify', { demo_material: rvm.currentItem.demo_material })
    if (unmounted) return
    chosenId.value = classified.material ?? 'unknown'
    aiConfidence.value = classified.confidence ?? 0
    rvm.setSelectedMaterial(chosenId.value)
    await delay(CLASSIFY_MS)
    if (unmounted) return
    if (classified.accepted !== true) {
      const rejected = await rvm.processStep('reject')
      rvm.currentTransaction = { ...rejected, reason: classified.reason, step: 'rejected' }
      rvm.setStep('receipt_rejected')
      return
    }
    await awardPoints()
  } catch (error) { showPending(error) }
  finally { flowBusy.value = false }
}

function showPending(error = null) {
  if (unmounted) return
  rvm.currentTransaction = { status: 'needs_check', code: error?.response?.data?.code ?? null }
  itemPoints.value = 0
  itemCarbon.value = 0
  rvm.setStep('receipt_pending')
}

function applyReceipt(receipt) {
  if (unmounted) return
  const result = receiptOutcome(receipt)
  if (result.kind === 'pending') { showPending(); return }
  itemPoints.value = result.creditedPoints
  itemWeight.value = receipt.weight_grams ?? 0
  itemCarbon.value = receipt.carbon_saved ?? 0
  if (result.totalPoints !== null) displayPoints.value = result.totalPoints
  rvm.setStep(result.kind === 'limit' ? 'receipt_limit' : result.kind === 'rejected' ? 'receipt_rejected' : 'complete')
}

async function awardPoints() {
  rvm.setStep('validate_ok')
  await delay(VALID_SCREEN_MS)
  if (unmounted) return
  rvm.setStep('weigh')
  if (!rvm.currentItem?.quoteReady) {
    const quote = await rvm.processStep('weigh')
    if (quote?.success !== true || !Number.isFinite(quote.quoted_points)) throw new Error('Quote unavailable')
    rvm.currentItem = { ...rvm.currentItem, quoteReady: true }
  }
  await delay(POINTS_SCREEN_MS)
  if (!unmounted) applyReceipt(await rvm.processStep('complete'))
}

async function checkReceipt() {
  if (flowBusy.value || !rvm.currentItem?.item_id) return
  flowBusy.value = true
  try {
    if (!(await ensureSessionOnThisMachine())) return
    if (!rvm.currentItem?.accepted) {
      const choice = rvm.currentItem.demo_material
      const classified = await rvm.processStep('classify', choice ? { demo_material: choice } : {})
      chosenId.value = classified.material ?? 'unknown'
      if (classified.accepted !== true) {
        const rejected = await rvm.processStep('reject')
        rvm.currentTransaction = { ...rejected, reason: classified.reason, step: 'rejected' }
        rvm.setStep('receipt_rejected')
        return
      }
    }
    if (rvm.currentItem.quoteReady) applyReceipt(await rvm.processStep('complete'))
    else await awardPoints()
  } catch (error) { showPending(error) }
  finally { flowBusy.value = false }
}

function recycleAgain() {
  rvm.resetTransaction()
  chosenId.value     = ''
  itemPoints.value   = 0
  itemCarbon.value   = 0
  aiConfidence.value = 0
  rvm.setStep('choose')
}

// End an idle session, and notice a session that ended elsewhere (phone, another tab).
const { showOverlay: showIdleOverlay, msLeft: idleMsLeft, poke: pokeIdle, sessionEnded, endingSession } = useKioskSessionGuard({
  kind: 'demo',
  step: computed(() => rvm.currentStep),
  gate: computed(() => true),
  isGuest: computed(() => rvm.isGuest),
  sessionCode: computed(() => rvm.session?.session_code),
  endAction: () => confirmEndSession(),
  landingPath: () => `${kioskBase(route)}/${machineCode.value}`,
})

async function confirmEndSession() {
  if (endingSession.value) return
  endingSession.value = true
  const code = rvm.guestMachineCode || machineCode.value
  if (rvm.isGuest) {
    await rvm.endSession()
    router.push(`${kioskBase(route)}/${code}/summary`)
    return
  }
  try {
    const res = await rvm.endSession()
    const finalPoints = res?.session?.current_points ?? res?.session?.end_points ?? displayPoints.value
    if (auth.user) auth.updatePoints(finalPoints, res?.session?.credit_currency ?? rvm.session?.credit_currency ?? 'none')
  } catch {
    // A failed end response carries no authoritative wallet update.
  }
  router.push(`${kioskBase(route)}/${code}/summary`)
}

onBeforeUnmount(() => {
  unmounted = true
})

onMounted(() => {
  if (!rvm.session) rvm.restoreKioskSession(machineCode.value)

  if (!rvm.session) {
    router.replace({ name: 'demo-kiosk-qr', params: { machineCode: machineCode.value } })
    return
  }

  if (rvm.currentStep === 'summary') {
    router.replace({ name: 'demo-kiosk-summary', params: { machineCode: machineCode.value } })
    return
  }

  const startPoints = rvm.session?.start_points ?? rvm.session?.current_points ?? 0
  if (!rvm.localSummary.start_points) rvm.localSummary.start_points = startPoints
  displayPoints.value = rvm.session?.current_points ?? startPoints

  const receipt = rvm.currentTransaction
  chosenId.value = receipt?.material ?? rvm.currentItem?.material ?? rvm.currentItem?.demo_material ?? ''
  if (rvm.currentStep === 'complete') {
    if (receipt) applyReceipt(receipt)
    else showPending()
  }
  if (['camera', 'classify', 'result', 'weigh', 'validate_ok', 'save_failed'].includes(rvm.currentStep)) showPending()

  if (rvm.currentStep === 'bin_check') autoStartFlow()
  ensureSessionOnThisMachine()
})
</script>

<style scoped>
.session-page {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  background: var(--bg-primary);
}

.rvm-header {
  background: var(--grad-header);
  padding: 20px 20px 16px;
  position: relative;
}
.header-controls {
  position: absolute;
  top: 12px;
  right: 12px;
  display: flex;
  align-items: center;
  gap: 6px;
  --lang-size: 32px;
}
.ctrl-btn {
  background: rgba(255,255,255,0.2);
  border: none;
  color: white;
  padding: 4px 10px;
  border-radius: 16px;
  cursor: pointer;
  font-size: 12px;
  display: inline-flex;
  align-items: center;
}
.ctrl-icon { width: 14px; height: 14px; display: block; }
.rvm-title {
  color: white;
  font-size: 22px;
  font-weight: 800;
  text-align: center;
  margin-bottom: 4px;
}
.welcome-text {
  color: rgba(255,255,255,0.85);
  text-align: center;
  font-size: 13px;
  margin-bottom: 12px;
}
.guest-label { color: #4ade80; }
.header-badges {
  display: flex;
  justify-content: space-between;
  gap: 12px;
}
.badge {
  background: rgba(255,255,255,0.22);
  border-radius: 10px;
  padding: 8px 14px;
  flex: 1;
}
.badge-label { display: block; color: rgba(255,255,255,0.8); font-size: 11px; margin-bottom: 3px; }
.badge-value { color: white; font-size: 20px; font-weight: 700; }

.progress-bar {
  height: 4px;
  background: var(--bg-card);
}
.progress-fill {
  height: 100%;
  width: 100%;
  transform-origin: left;
  background: var(--grad-header);
  transition: transform 0.6s ease;
}

.rvm-body {
  flex: 1;
  background: var(--bg-secondary);
  padding: 24px 20px;
  overflow-y: auto;
}

.step-content { min-height: 320px; }
.step-content.centered {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  text-align: center;
}

/* SIMULATED labels (demo only) */
.sim-badge {
  display: inline-block;
  margin-top: 6px;
  padding: 3px 10px;
  border-radius: 6px;
  background: #fef3c7;
  border: 1px solid #f59e0b;
  color: #92400e;
  font-size: 12px;
  font-weight: 800;
  letter-spacing: 0.3px;
}
.sim-badge.inline { margin: 0 0 0 6px; padding: 1px 7px; font-size: 11px; vertical-align: 1px; }

/* K5 item choice (demo only) */
.demo-tiles {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 12px;
  width: 100%;
  max-width: 720px;
  margin-top: 16px;
}
.demo-tile {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 18px 8px;
  border-radius: var(--radius);
  border: 2px solid rgba(78, 158, 245, 0.4);
  background: var(--bg-card);
  color: var(--text-primary);
  font-size: 15px;
  font-weight: 700;
  cursor: pointer;
  transition: background 0.2s, border-color 0.2s, transform 0.15s;
}
.demo-tile:hover:not(:disabled) { border-color: #4e9ef5; transform: translateY(-2px); }
.demo-tile:disabled { opacity: 0.6; cursor: not-allowed; }
.demo-tile-reject { border-color: rgba(239, 68, 68, 0.45); }
.demo-tile-reject:hover:not(:disabled) { border-color: var(--accent-red); }
.demo-tile-icon { width: 44px; height: 44px; }
.demo-tile-name { font-size: 14px; }
@media (max-width: 520px) {
  .demo-tiles { grid-template-columns: 1fr 1fr; }
}

/* Camera */
.camera-container {
  position: relative;
  width: 100%;
  max-width: 340px;
  border-radius: 12px;
  overflow: hidden;
  background: #000;
  margin-bottom: 16px;
  aspect-ratio: 4/3;
}
.camera-sim {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #0b1020;
}
.camera-sim-icon { width: 38%; height: 38%; }
/* the item icon fills the centre, so the 3-2-1 sits in the corner (mockup K6) */
.camera-countdown.camera-countdown-corner { top: auto; left: auto; right: 22px; bottom: 14px; transform: none; font-size: 44px; }
.camera-flash {
  position: absolute;
  inset: 0;
  background: white;
  animation: camera-flash 0.4s ease-out forwards;
  pointer-events: none;
}
@keyframes camera-flash {
  0%   { opacity: 0; }
  20%  { opacity: 1; }
  100% { opacity: 0; }
}
.scan-overlay {
  position: absolute;
  inset: 0;
  pointer-events: none;
}
.scan-corners {
  position: absolute;
  inset: 12px;
  border: 2px solid rgba(78, 158, 245, 0.7);
  border-radius: 8px;
}
.scan-corners::before,
.scan-corners::after {
  content: '';
  position: absolute;
  width: 20px;
  height: 20px;
  border-color: #4e9ef5;
  border-style: solid;
}
.scan-corners::before { top: -2px; left: -2px; border-width: 3px 0 0 3px; border-radius: 4px 0 0 0; }
.scan-corners::after  { bottom: -2px; right: -2px; border-width: 0 3px 3px 0; border-radius: 0 0 4px 0; }
.scan-line {
  position: absolute;
  inset: 12px;
  background-image: linear-gradient(90deg, transparent, #4e9ef5, transparent);
  background-repeat: no-repeat;
  background-size: 100% 2px;
  animation: scan-move 2s ease-in-out infinite;
}
@keyframes scan-move {
  0%   { background-position: 0 0%; }
  50%  { background-position: 0 100%; }
  100% { background-position: 0 0%; }
}
.camera-countdown {
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  font-size: 52px;
  font-weight: 800;
  color: white;
  text-shadow: 0 2px 12px rgba(0,0,0,0.7);
  pointer-events: none;
}

/* Spinner */
.spinner-lg {
  width: 60px; height: 60px;
  border: 4px solid var(--border);
  border-top-color: var(--accent-blue);
  border-radius: 50%;
  animation: spin 1s linear infinite;
  margin-bottom: 20px;
}

@keyframes pulse { 0%,100% { opacity:1; transform:scale(1); } 50% { opacity:0.7; transform:scale(0.95); } }

/* AI Spinner */
.ai-ring {
  width: 70px; height: 70px;
  border: 3px solid transparent;
  border-top-color: #a855f7;
  border-right-color: #4e6ef2;
  border-radius: 50%;
  animation: spin 1s linear infinite;
  margin-bottom: 20px;
}

.ai-dots { display: flex; gap: 8px; margin-top: 12px; }
.ai-dots span {
  width: 8px; height: 8px;
  background: var(--accent-purple);
  border-radius: 50%;
  animation: bounce 1s infinite;
}
.ai-dots span:nth-child(2) { animation-delay: 0.2s; }
.ai-dots span:nth-child(3) { animation-delay: 0.4s; }
@keyframes bounce { 0%,100% { transform:translateY(0); } 50% { transform:translateY(-8px); } }

/* Result icons */
.result-icon {
  width: 80px; height: 80px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 32px;
  font-weight: 700;
  margin-bottom: 16px;
}
.result-icon svg { width: 36px; height: 36px; }
.result-icon.valid   { background: #22c55e; color: white; }

/* Item being returned to the user (rejected item) */
.return-anim {
  position: relative;
  width: 100px;
  height: 90px;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  margin-bottom: 16px;
}
.return-slot {
  width: 70px;
  height: 8px;
  background: var(--border);
  border-radius: 4px;
}
.return-item {
  position: absolute;
  bottom: 8px;
  width: 40px;
  height: 40px;
  color: var(--accent-red);
  animation: returnItemDrop 1.8s ease-in-out infinite;
}
@keyframes returnItemDrop {
  0%   { transform: translateY(-30px); opacity: 0; }
  25%  { transform: translateY(0);     opacity: 1; }
  70%  { transform: translateY(0);     opacity: 1; }
  100% { transform: translateY(24px);  opacity: 0; }
}

.success-pulse { position: relative; }
.success-pulse::after {
  content: '';
  position: absolute;
  inset: 0;
  border-radius: 50%;
  border: 2px solid rgba(34,197,94,0.6);
  animation: success-pulse 2s ease-out 3;
}
@keyframes success-pulse {
  0%   { transform: scale(1); opacity: 1; }
  100% { transform: scale(1.5); opacity: 0; }
}

.step-status { font-size: 20px; font-weight: 700; color: var(--text-primary); margin-bottom: 8px; }
.step-status.green { color: var(--accent-green); }
.step-status.red   { color: var(--accent-red); }
.step-sub { color: var(--text-secondary); font-size: 14px; margin-bottom: 8px; }

.result-box {
  background: var(--bg-card);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 16px 24px;
  margin: 12px 0;
  text-align: center;
  min-width: 240px;
}
.result-box p { color: var(--text-secondary); font-size: 14px; margin: 4px 0; }
.earned-text    { color: var(--accent-green) !important; font-weight: 700; font-size: 16px !important; }
.badge-value.badge-carbon { color: var(--carbon-on-gradient); }
.carbon-text    { color: var(--carbon-accent) !important; font-weight: 700; font-size: 14px !important; }
.carbon-icon    { vertical-align: -2px; margin-right: 2px; }

.points-icon { width: 60px; height: 60px; color: var(--accent-green); margin-bottom: 16px; animation: pulse 1.2s ease-in-out infinite; }

.points-display { margin-top: 12px; text-align: center; opacity: 0; transition: opacity 0.3s ease; }
.points-display.shown { opacity: 1; }
.points-value { display: block; font-size: 40px; font-weight: 800; color: var(--accent-green); }
.points-preview { color: var(--text-secondary); font-size: 16px; font-weight: 600; }

.mat-inline-icon { width: 16px; height: 16px; vertical-align: -3px; margin: 0 2px; }

.action-buttons { display: flex; gap: 12px; margin-top: 16px; flex-wrap: wrap; justify-content: center; }
.action-buttons button:disabled { opacity: 0.6; cursor: not-allowed; }

.end-btn {
  padding: 13px 24px;
  background: var(--danger-button);
  color: white;
  border: none;
  border-radius: var(--radius);
  font-size: 14px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s;
  min-width: 140px;
}
.recycle-btn {
  padding: 13px 24px;
  background: var(--accent-green);
  color: white;
  border: none;
  border-radius: var(--radius);
  font-size: 14px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s;
  min-width: 180px;
}
.btn-icon {
  width: 15px;
  height: 15px;
  vertical-align: -2px;
  margin-right: 4px;
}
.rvm-footer {
  background: var(--bg-card);
  border-top: 1px solid var(--border);
  padding: 12px 20px;
  text-align: center;
  font-size: 13px;
  color: var(--text-muted);
}
.step-label { color: var(--accent-blue); }

/* Step transitions */
.step-transition-enter-active { transition: all 0.35s ease; }
.step-transition-leave-active { transition: all 0.2s ease; }
.step-transition-enter-from   { opacity: 0; transform: translateX(20px); }
.step-transition-leave-to     { opacity: 0; transform: translateX(-20px); }

@keyframes spin { to { transform: rotate(360deg); } }

/* Kiosk-sized screens in either orientation: center each step top-to-bottom
   (same as RvmSessionView.vue). Phones (<700px wide) keep the top-aligned layout. */
@media (min-width: 700px) {
  .rvm-body {
    display: flex;
    flex-direction: column;
    justify-content: safe center;
  }
  .step-content { min-height: 0; flex-shrink: 0; }
}

/* Compact layout for small kiosk touchscreens (e.g. 1024x600) */
@media (max-height: 650px) {
  .rvm-header { padding: 12px 16px 10px; }
  .rvm-title { font-size: 18px; margin-bottom: 2px; }
  .welcome-text { font-size: 12px; margin-bottom: 8px; }
  .badge { padding: 6px 12px; }
  .badge-value { font-size: 17px; }

  .rvm-body { padding: 14px 20px; }
  .step-content { min-height: 220px; }

  .spinner-lg { width: 44px; height: 44px; margin-bottom: 12px; }
  .ai-ring { width: 52px; height: 52px; margin-bottom: 12px; }
  .result-icon { width: 60px; height: 60px; margin-bottom: 10px; }
  .result-icon svg { width: 28px; height: 28px; }
  .points-icon { width: 44px; height: 44px; margin-bottom: 10px; }
  .points-value { font-size: 30px; }
  .camera-container { max-width: 260px; }
  .demo-tile { padding: 12px 6px; }
  .demo-tile-icon { width: 34px; height: 34px; }

  .step-status { font-size: 17px; }
  .result-box { padding: 10px 18px; margin: 8px 0; }

  .rvm-footer { padding: 8px 16px; font-size: 12px; }
}

/* Portrait kiosk panel (1080x1920), same sizes as RvmSessionView.vue. */
@media (orientation: portrait) and (min-width: 700px) {
  .rvm-header { padding: 32px 32px 24px; }
  .rvm-title { font-size: 30px; margin-bottom: 8px; }
  .welcome-text { font-size: 17px; margin-bottom: 18px; }
  .badge { padding: 14px 20px; }
  .badge-label { font-size: 14px; }
  .badge-value { font-size: 26px; }

  .rvm-body { padding: 32px 40px; }

  .step-status { font-size: 28px; }
  .step-sub { font-size: 18px; }
  .sim-badge { font-size: 15px; }

  .demo-tiles { grid-template-columns: 1fr 1fr; gap: 18px; }
  .demo-tile { padding: 28px 12px; font-size: 18px; }
  .demo-tile-icon { width: 64px; height: 64px; }
  .demo-tile-name { font-size: 18px; }

  .camera-container { max-width: 560px; }
  .camera-countdown { font-size: 76px; }
  .camera-countdown.camera-countdown-corner { font-size: 64px; right: 30px; bottom: 20px; }
  .spinner-lg { width: 84px; height: 84px; }
  .ai-ring { width: 96px; height: 96px; }
  .result-icon { width: 110px; height: 110px; }
  .result-icon svg { width: 50px; height: 50px; }
  .points-icon { width: 84px; height: 84px; }
  .points-value { font-size: 56px; }
  .points-preview { font-size: 20px; }
  .return-anim { width: 140px; height: 126px; }
  .return-item { width: 56px; height: 56px; }
  .return-slot { width: 98px; height: 11px; }

  .result-box { padding: 22px 32px; min-width: 340px; }
  .result-box p { font-size: 18px; }
  .earned-text { font-size: 20px !important; }
  .carbon-text { font-size: 18px !important; }

  .end-btn, .recycle-btn { padding: 18px 36px; font-size: 18px; }
  .action-buttons { gap: 18px; margin-top: 24px; }

  .rvm-footer { padding: 18px 32px; font-size: 16px; }
}

/* Receipt recovery remains usable with touch, keyboard and reduced motion. */
.action-buttons { flex-wrap: wrap; gap: 12px; }
.action-buttons button, .ctrl-btn { min-height: 44px; min-width: 44px; }
.action-buttons button:focus-visible, .ctrl-btn:focus-visible { outline: 3px solid var(--text-primary); outline-offset: 4px; }
.action-buttons button:disabled { opacity: .6; cursor: wait; }
.action-buttons button:active { opacity: .8; }
.action-buttons button { color: var(--text-primary); background: var(--bg-card); border: 2px solid currentColor; }
.step-content { max-width: 100%; overflow-wrap: anywhere; }
@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after { animation: none !important; transition: none !important; }
}
</style>
