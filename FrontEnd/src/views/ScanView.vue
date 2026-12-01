<template>
  <div class="scan-page">
    <div class="scan-header">
      <RouterLink to="/dashboard" class="back-btn" :aria-label="$t('nav.dashboard')">
        <PhArrowLeft weight="bold" aria-hidden="true" />
      </RouterLink>
      <h2>{{ $t('scan.title') }}</h2>
      <p v-if="!kioskContinuation">{{ $t('scan.subtitle') }}</p>
    </div>

    <div v-if="kioskContinuation" class="kiosk-continuation">
      <PhLink class="continuation-icon" weight="regular" aria-hidden="true" />
      <p role="status" aria-atomic="true">{{ $t('scan.kioskContinuation') }}</p>
    </div>
    <div v-else class="scan-body">
      <div class="manual-section">

        <!-- Camera scanner -->
        <div class="camera-section">
          <div class="qr-frame" :class="{ 'camera-active': cameraActive }">
            <div class="corner tl"></div>
            <div class="corner tr"></div>
            <div class="corner bl"></div>
            <div class="corner br"></div>

            <!-- Live camera feed -->
            <video
              v-show="cameraActive"
              ref="videoRef"
              class="camera-feed"
              autoplay
              playsinline
              muted
            ></video>

            <!-- Hidden canvas for frame capture -->
            <canvas ref="canvasRef" class="hidden-canvas"></canvas>

            <!-- Scan line overlay (only when camera active) -->
            <div v-if="cameraActive" class="scan-line"></div>

            <!-- QR icon placeholder (when no camera) -->
            <div v-if="!cameraActive" class="qr-placeholder">
              <svg viewBox="0 0 80 80" width="60" height="60">
                <rect x="5" y="5" width="30" height="30" fill="none" stroke="var(--accent-blue)" stroke-width="3"/>
                <rect x="10" y="10" width="20" height="20" fill="var(--accent-blue)" opacity="0.3"/>
                <rect x="45" y="5" width="30" height="30" fill="none" stroke="var(--accent-blue)" stroke-width="3"/>
                <rect x="50" y="10" width="20" height="20" fill="var(--accent-blue)" opacity="0.3"/>
                <rect x="5" y="45" width="30" height="30" fill="none" stroke="var(--accent-blue)" stroke-width="3"/>
                <rect x="10" y="50" width="20" height="20" fill="var(--accent-blue)" opacity="0.3"/>
                <rect x="45" y="45" width="8" height="8" fill="var(--accent-blue)"/>
                <rect x="57" y="45" width="8" height="8" fill="var(--accent-blue)"/>
                <rect x="45" y="57" width="8" height="8" fill="var(--accent-blue)"/>
                <rect x="57" y="57" width="8" height="8" fill="var(--accent-blue)"/>
              </svg>
            </div>

            <!-- Detected flash overlay -->
            <div v-if="qrDetected" class="detected-flash"></div>
          </div>

          <div class="camera-status" v-if="cameraActive">
            <span class="pulse-dot"></span> {{ $t('scan.cameraActiveStatus') }}
          </div>
          <div class="camera-status error" v-if="cameraError">
            <PhWarning class="status-icon" weight="regular" aria-hidden="true" />
            {{ cameraError }}
          </div>

          <!-- Every camera error offers a way forward: try again, or type the code -->
          <div v-if="cameraError && !cameraActive" class="recovery-row">
            <button v-if="cameraSupported" type="button" class="camera-btn" @click="startCamera" :disabled="loading">
              <PhArrowClockwise class="button-icon" weight="regular" aria-hidden="true" />
              {{ $t('scan.tryAgain') }}
            </button>
            <button type="button" class="camera-btn" @click="focusCodeInput">
              <PhKeyboard class="button-icon" weight="regular" aria-hidden="true" />
              {{ $t('scan.useCodeInstead') }}
            </button>
          </div>

          <button
            v-else-if="cameraSupported"
            class="camera-btn"
            @click="toggleCamera"
            :disabled="loading"
          >
            <PhCamera v-if="!cameraActive" class="button-icon" weight="regular" aria-hidden="true" />
            <PhX v-else class="button-icon" weight="regular" aria-hidden="true" />
            {{ cameraActive ? $t('scan.closeCamera') : $t('scan.openCamera') }}
          </button>
          <p v-else-if="!cameraError" class="insecure-note">
            <PhCamera class="note-icon" weight="regular" aria-hidden="true" />
            {{ $t('scan.cameraUnavailable') }}
          </p>
        </div>

        <div class="divider-text manual-title">{{ $t('scan.orManual') }}</div>
        <p class="scan-hint">{{ $t('scan.manualHint') }}</p>

        <div class="token-input-wrap">
          <input
            ref="tokenInputRef"
            v-model="token"
            type="text"
            :aria-label="$t('scan.tokenPlaceholder')"
            :placeholder="$t('scan.tokenPlaceholder')"
            class="token-input"
            @keyup.enter="handleScan"
          />
        </div>

        <div v-if="elsewhere" class="elsewhere-panel" role="alert">
          <strong>{{ $t('scan.elsewhereTitle', { machine: elsewhere.machineName }) }}</strong>
          <p>{{ $t('scan.elsewhereText') }}</p>
          <button type="button" class="camera-btn" @click="viewElsewhere">{{ $t('scan.viewSession') }}</button>
        </div>
        <div v-if="error" class="error-msg">{{ error }}</div>
        <div v-if="success" class="success-msg">{{ success }}</div>

        <button class="scan-btn" @click="handleScan" :disabled="loading || !token">
          <span v-if="loading" class="spinner"></span>
          <PhLink v-else class="button-icon" weight="regular" aria-hidden="true" />
          {{ loading ? $t('scan.connecting') : $t('scan.connectBtn') }}
        </button>

        <div v-if="machinesLoadError" class="error-msg">{{ $t('scan.machinesLoadError') }}</div>

        <!-- Machine list shortcut
        <div class="divider-text">— OR —</div>

        <p class="shortcut-label">{{ $t('scan.shortcutLabel') }}</p>
        <div v-if="loadingMachines" class="loading-row"><div class="spinner-sm"></div> {{ $t('scan.loadingMachines') }}</div>
        <div v-else class="machine-shortcuts">
          <button
            v-for="machine in activeMachines"
            :key="machine.id"
            class="machine-shortcut"
            @click="connectDemo(machine)"
            :disabled="loading"
          >
            <span class="shortcut-dot dot-green"></span>
            <div class="shortcut-info">
              <strong>{{ machine.name }}</strong>
              <span>{{ machine.location_name }}</span>
            </div>
            <span>→</span>
          </button>
        </div> -->
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { useRouter, useRoute, RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/store/auth'
import { useRvmStore }  from '@/store/rvm'
import { PhArrowLeft, PhArrowClockwise, PhCamera, PhKeyboard, PhLink, PhWarning, PhX } from '@phosphor-icons/vue'
import api from '@/services/api'
import jsQR from 'jsqr'
import { extractQrToken } from '@/utils/qrToken'
import { scanOutcome } from '@/utils/scanResult'
import { useActiveSessionStore } from '@/store/activeSession'

const router = useRouter()
const route  = useRoute()
const auth   = useAuthStore()
const rvm    = useRvmStore()
const { t }  = useI18n()
const activeStore = useActiveSessionStore()
const elsewhere = ref(null)

// Session ended from the sheet: let the user scan again.
watch(() => activeStore.session, (v) => { if (!v) elsewhere.value = null })

// The global SessionFloat renders the sheet when sheetOpen is set.
async function viewElsewhere() {
  await activeStore.refresh()
  activeStore.sheetOpen = true
}

const token           = ref('')
const loading         = ref(false)
const error           = ref('')
const success         = ref('')
const kioskContinuation = ref(false)
const machines        = ref([])
const loadingMachines = ref(true)
const machinesLoadError = ref(false)

const tokenInputRef = ref(null)
function focusCodeInput() {
  tokenInputRef.value?.focus()
  tokenInputRef.value?.scrollIntoView({ behavior: 'smooth', block: 'center' })
}

// Camera state
const videoRef     = ref(null)
const canvasRef    = ref(null)
const cameraActive = ref(false)
const cameraError  = ref('')
const qrDetected   = ref(false)
let stream         = null
let scanInterval   = null

// Camera is only available in secure contexts (HTTPS / localhost)
const cameraSupported = computed(() =>
  window.isSecureContext && !!navigator.mediaDevices?.getUserMedia
)

const activeMachines = computed(() => machines.value.filter(m => m.status === 'active'))

async function toggleCamera() {
  if (cameraActive.value) {
    stopCamera()
  } else {
    await startCamera()
  }
}

async function startCamera() {
  cameraError.value = ''

  // Camera API requires HTTPS or localhost (secure context)
  if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
    cameraError.value = t('scan.httpsRequired')
    return
  }

  try {
    stream = await navigator.mediaDevices.getUserMedia({
      video: { facingMode: { ideal: 'environment' }, width: { ideal: 640 }, height: { ideal: 640 } },
    })
    videoRef.value.srcObject = stream
    cameraActive.value = true
    scanInterval = setInterval(scanFrame, 200)
  } catch (e) {
    if (e.name === 'NotAllowedError') {
      cameraError.value = t('scan.permissionDenied')
    } else if (e.name === 'NotFoundError') {
      cameraError.value = t('scan.noCameraFound')
    } else if (e.name === 'NotReadableError' || e.message?.toLowerCase().includes('in use')) {
      cameraError.value = t('scan.cameraInUse')
    } else {
      cameraError.value = t('scan.cameraAccessError', { message: e.message })
    }
  }
}

function stopCamera() {
  clearInterval(scanInterval)
  scanInterval = null
  if (stream) {
    stream.getTracks().forEach(t => t.stop())
    stream = null
  }
  if (videoRef.value) videoRef.value.srcObject = null
  cameraActive.value = false
}

function scanFrame() {
  const video = videoRef.value
  const canvas = canvasRef.value
  if (!video || !canvas || video.readyState < 2) return

  const size = Math.min(video.videoWidth, video.videoHeight)
  canvas.width  = size
  canvas.height = size

  const ctx = canvas.getContext('2d')
  const offsetX = (video.videoWidth  - size) / 2
  const offsetY = (video.videoHeight - size) / 2
  ctx.drawImage(video, offsetX, offsetY, size, size, 0, 0, size, size)

  const imageData = ctx.getImageData(0, 0, size, size)
  const code = jsQR(imageData.data, imageData.width, imageData.height, {
    inversionAttempts: 'dontInvert',
  })

  if (code && code.data) {
    onQrDetected(code.data)
  }
}

function onQrDetected(data) {
  stopCamera()
  qrDetected.value = true
  setTimeout(() => { qrDetected.value = false }, 1000)

  token.value = extractQrToken(data)
  handleScan()
}

async function handleScan() {
  if (loading.value || kioskContinuation.value) return
  const raw = token.value.trim()
  if (!raw) return
  token.value = extractQrToken(raw)
  if (!token.value) return
  loading.value = true
  error.value   = ''
  success.value = ''
  elsewhere.value = null
  try {
    const res = await api.post('/qr/scan', { token: token.value.trim() })
    const onKiosk = res.data.continuation === 'kiosk'
    if (res.data.success || onKiosk) {
      if (!onKiosk) {
        success.value = t('scan.connected')
        rvm.setMachine(res.data.machine)
      }

      try {
        const sessionRes = await api.post('/sessions/start', {
          ...(!onKiosk ? { machine_id: res.data.machine_id } : {}),
          qr_token:   token.value.trim(),
        })
        if (sessionRes.data.continuation === 'kiosk') {
          stopCamera()
          rvm.resetSession()
          success.value = ''
          kioskContinuation.value = true
          return
        }
        if (onKiosk) {
          error.value = t('scan.failedStartSession')
          return
        }
        if (sessionRes.data.success) {
          setTimeout(() => router.push({ name: 'session-connected' }), 800)
        }
      } catch (sessionErr) {
        const errData = sessionErr.response?.data
        const out = scanOutcome(errData)
        if (out.kind === 'elsewhere') {
          success.value = ''
          elsewhere.value = out
          return
        }
        if (errData?.session_code) {
          setTimeout(() => router.push({ name: 'session-connected' }), 800)
          return
        }
        success.value = ''
        error.value = errData?.message || t('scan.failedStartSession')
      }
    } else {
      error.value = res.data.message || t('scan.invalidQr')
    }
  } catch (e) {
    const out = scanOutcome(e.response?.data)
    if (out.kind === 'elsewhere') elsewhere.value = out
    else error.value = out.message || t('scan.failedConnect')
  } finally {
    loading.value = false
  }
}

async function connectDemo(machine) {
  loading.value = true
  error.value   = ''
  elsewhere.value = null
  try {
    const sessionRes = await api.post('/sessions/start', {
      machine_id: machine.id,
      qr_token:   'DEMO_' + Date.now(),
    })

    if (sessionRes.data.success) {
      rvm.setMachine(machine)
      rvm.setSession(sessionRes.data.session)
      rvm.setStep('bin_check')
      router.push('/session')
    } else {
      error.value = sessionRes.data.message
    }
  } catch (e) {
    const errData = e.response?.data
    const out = scanOutcome(errData)
    if (out.kind === 'elsewhere') {
      elsewhere.value = out
      return
    }
    if (errData?.session_code) {
      try {
        const showRes = await api.get(`/sessions/${errData.session_code}`)
        if (showRes.data.success) {
          rvm.setMachine(showRes.data.session.machine || machine)
          rvm.setSession(showRes.data.session)
          rvm.setStep('bin_check')
          router.push('/session')
          return
        }
      } catch { /* fall through */ }
    }
    rvm.setMachine(machine)
    rvm.setSession({
      session_code:   'DEMO-' + Math.random().toString(36).substr(2, 8).toUpperCase(),
      user_name:      auth.user?.name,
      current_points: auth.user?.total_points || 0,
      start_points:   auth.user?.total_points || 0,
      points_earned:  0,
      total_items:    0,
      machine:        machine,
    })
    rvm.setStep('bin_check')
    router.push('/session')
  } finally {
    loading.value = false
  }
}

onMounted(async () => {
  if (route.query.token) {
    token.value = route.query.token
    await handleScan()
    if (kioskContinuation.value) return
  }

  try {
    const res = await api.get('/machines')
    machines.value = res.data.machines || []
  } catch {
    machinesLoadError.value = true
  } finally {
    loadingMachines.value = false
  }
})

onUnmounted(() => {
  stopCamera()
})
</script>

<style scoped>
.kiosk-continuation {
  max-width: 100%;
  margin: 24px auto;
  padding: 24px;
  color: var(--text-primary);
  font-size: 16px;
  line-height: 1.5;
  text-align: center;
}
.continuation-icon { width: 32px; height: 32px; margin-bottom: 16px; color: var(--accent-green); }
.scan-page { min-height: 100vh; background: var(--bg-primary); display: flex; flex-direction: column; }
.scan-header { background: var(--grad-header); padding: 20px 20px 24px; text-align: center; position: relative; }
.back-btn {
  position: absolute; left: 16px; top: 16px;
  width: 40px; height: 40px;
  display: flex; align-items: center; justify-content: center;
  background: rgba(0,0,0,0.2);
  border-radius: 50%;
  color: white; font-size: 18px;
  text-decoration: none;
  transition: background 0.2s;
}
.back-btn:hover, .back-btn:focus-visible { background: rgba(0,0,0,0.32); }
.scan-header h2 { color: white; font-size: 20px; font-weight: 700; margin-bottom: 4px; }
.scan-header p  { color: rgba(255,255,255,0.8); font-size: 13px; }
.scan-body { flex: 1; padding: 24px 16px; }
.manual-section { max-width: 400px; margin: 0 auto; }

/* Camera section */
.camera-section { display: flex; flex-direction: column; align-items: center; margin-bottom: 8px; }

.qr-frame {
  width: 240px; height: 240px;
  position: relative;
  display: flex; align-items: center; justify-content: center;
  background: var(--bg-card);
  border-radius: 12px;
  overflow: hidden;
  transition: width 0.3s, height 0.3s;
}
.qr-frame.camera-active {
  width: 100%;
  max-width: 380px;
  height: 320px;
}

.corner {
  position: absolute; z-index: 10;
  width: 24px; height: 24px;
  border-color: var(--accent-blue);
  border-style: solid;
  border-width: 0;
  pointer-events: none;
}
.corner.tl { top: 8px; left: 8px; border-top-width: 3px; border-left-width: 3px; }
.corner.tr { top: 8px; right: 8px; border-top-width: 3px; border-right-width: 3px; }
.corner.bl { bottom: 8px; left: 8px; border-bottom-width: 3px; border-left-width: 3px; }
.corner.br { bottom: 8px; right: 8px; border-bottom-width: 3px; border-right-width: 3px; }

.scan-line {
  position: absolute; z-index: 10;
  left: 12px; right: 12px;
  height: 2px;
  background: var(--accent-blue);
  opacity: 0.8;
  animation: scan 2s ease-in-out infinite;
  box-shadow: 0 0 8px var(--accent-blue);
}
@keyframes scan {
  0%, 100% { top: 20px; }
  50%       { top: calc(100% - 20px); }
}

.camera-feed {
  position: absolute; inset: 0;
  width: 100%; height: 100%;
  object-fit: cover;
  border-radius: 12px;
}
.hidden-canvas { display: none; }

.detected-flash {
  position: absolute; inset: 0;
  background: rgba(34, 197, 94, 0.35);
  border-radius: 12px;
  animation: flash 0.6s ease-out forwards;
  z-index: 20;
}
@keyframes flash {
  0%   { opacity: 1; }
  100% { opacity: 0; }
}

.camera-status {
  display: flex; align-items: center; gap: 6px;
  font-size: 12px; color: var(--text-secondary);
  margin: 8px 0 4px;
}
.camera-status.error { color: var(--accent-red); }
.status-icon { width: 16px; height: 16px; flex-shrink: 0; }

.pulse-dot {
  width: 8px; height: 8px; border-radius: 50%;
  background: var(--accent-green);
  animation: pulse 1.2s ease-in-out infinite;
}
@keyframes pulse {
  0%, 100% { opacity: 1; transform: scale(1); }
  50%       { opacity: 0.5; transform: scale(0.7); }
}

.camera-btn {
  margin-top: 10px; padding: 10px 28px;
  background: transparent;
  border: 1.5px solid var(--accent-blue);
  border-radius: var(--radius);
  color: var(--accent-blue);
  font-size: 14px; font-weight: 600; cursor: pointer;
  display: inline-flex; align-items: center; gap: 8px;
  transition: background 0.2s, color 0.2s;
}
.camera-btn:hover { background: var(--accent-blue); color: white; }
.camera-btn:disabled { opacity: 0.5; cursor: not-allowed; }
.button-icon, .note-icon { width: 18px; height: 18px; flex-shrink: 0; }
.insecure-note { font-size: 12px; color: var(--text-muted); text-align: center; margin-top: 10px; display: flex; align-items: center; gap: 6px; }

.scan-hint { text-align: center; color: var(--text-secondary); font-size: 13px; margin-bottom: 16px; }
.token-input-wrap { margin-bottom: 12px; }
.token-input {
  width: 100%; padding: 13px 16px;
  background: var(--bg-card); border: 1px solid var(--border);
  border-radius: var(--radius); color: var(--text-primary);
  font-size: 14px; outline: none; font-family: monospace;
  transition: border-color 0.2s;
}
.token-input:focus { border-color: var(--accent-blue); }
.elsewhere-panel { background: var(--bg-card); border-left: 4px solid var(--accent-red); border-radius: 12px; padding: 12px 14px; margin-bottom: 12px; font-size: 14px; color: var(--text-primary); }
.elsewhere-panel p { margin: 4px 0 10px; color: var(--text-secondary); font-size: 13px; }
.error-msg   { background: rgba(239,68,68,0.1); color: var(--accent-red); padding: 8px 12px; border-radius: 6px; font-size: 13px; margin-bottom: 12px; }
.success-msg { background: rgba(34,197,94,0.1); color: var(--accent-green); padding: 8px 12px; border-radius: 6px; font-size: 13px; margin-bottom: 12px; }
.scan-btn {
  width: 100%; padding: 14px;
  background: var(--accent-blue); color: white;
  border: none; border-radius: var(--radius);
  font-size: 15px; font-weight: 600; cursor: pointer;
  display: flex; align-items: center; justify-content: center; gap: 8px;
  transition: opacity 0.2s;
}
.scan-btn:disabled { opacity: 0.5; cursor: not-allowed; }
.divider-text { text-align: center; color: var(--text-muted); font-size: 12px; margin: 20px 0 16px; }
.divider-text.manual-title { color: var(--text-primary); font-size: 14px; font-weight: 700; margin: 24px 0 4px; }
.recovery-row { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; }
.recovery-row .camera-btn { display: inline-flex; align-items: center; gap: 6px; min-height: 44px; padding: 8px 16px; }
.shortcut-label { font-size: 13px; color: var(--text-secondary); margin-bottom: 12px; text-align: center; }
.loading-row { display: flex; align-items: center; gap: 8px; color: var(--text-muted); font-size: 13px; justify-content: center; padding: 12px; }
.machine-shortcuts { display: flex; flex-direction: column; gap: 10px; }
.machine-shortcut {
  display: flex; align-items: center; gap: 12px;
  padding: 14px; background: var(--bg-card);
  border: 1px solid var(--border); border-radius: var(--radius);
  cursor: pointer; transition: all 0.2s; text-align: left; width: 100%;
  color: var(--text-primary);
}
.machine-shortcut:hover { border-color: var(--accent-blue); background: var(--bg-hover); }
.machine-shortcut:disabled { opacity: 0.5; cursor: not-allowed; }
.shortcut-dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
.shortcut-info { flex: 1; display: flex; flex-direction: column; }
.shortcut-info strong { font-size: 14px; font-weight: 600; }
.shortcut-info span   { font-size: 12px; color: var(--text-muted); }
.spinner { width: 16px; height: 16px; border: 2px solid rgba(255,255,255,0.3); border-top-color: white; border-radius: 50%; animation: spin 0.7s linear infinite; }
.spinner-sm { width: 16px; height: 16px; border: 2px solid var(--border); border-top-color: var(--accent-blue); border-radius: 50%; animation: spin 0.7s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }
</style>
