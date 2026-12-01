<template>
  <div class="kiosk-landing" data-theme="light">
    <div class="kiosk-bg"></div>

    <div class="kiosk-lang">
      <LanguageSwitch tone="light" />
    </div>

    <div class="kiosk-content">
      <div class="rvm-logo-float">
        <PhRecycle class="rvm-logo" weight="regular" />
      </div>
      <h1 class="rvm-title">{{ $t('app.name') }}</h1>
      <p class="rvm-subtitle">{{ $t('kioskLanding.subtitle') }}</p>

      <div class="machine-badge" role="status" aria-atomic="true">
        <span class="machine-dot" aria-hidden="true"></span>
        <span>{{ machineCode }} &nbsp;·&nbsp; {{ checked ? machineStatus : $t('kioskLanding.loading') }}</span>
      </div>

      <p v-if="notDemo && checked" class="not-demo-msg">{{ $t('demoKiosk.notDemoMachine') }}</p>
      <button v-else-if="!notDemo" class="start-btn min-h-kiosk-touch" :disabled="!checked || !available" @click="goToQr">
        <PhPlay class="start-icon" weight="fill" />
        {{ $t('dashboard.startRecycling') }}
      </button>

      <!-- <p class="hint-text">{{ $t('kioskLanding.hint') }}</p> -->
    </div>

    <div class="kiosk-footer">
      <BrandFooter class="brand-logo" />
      <span>DSME Engineering</span>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'
import { PhRecycle, PhPlay } from '@phosphor-icons/vue'
import BrandFooter from '@/components/BrandFooter.vue'
import LanguageSwitch from '@/components/LanguageSwitch.vue'
import { kioskBase, isDemoKioskPath } from '@/utils/kioskBase'

const router = useRouter()
const route  = useRoute()
const { t } = useI18n()

const machineCode     = route.params.machineCode || 'RVM-001'
const machineState    = ref('inactive')
const available       = computed(() => machineState.value === 'active')
const machineStatus   = computed(() => t(available.value ? 'platform.status.available'
  : machineState.value === 'maintenance' ? 'platform.status.maintenance' : 'platform.status.offline'))
const base            = kioskBase(route)
const isDemoRoute      = isDemoKioskPath(route)
// Only demo routes care about is_demo; real /kiosk/ routes ignore it.
// Fail closed on demo routes: blocked until is_demo === true is confirmed.
const notDemo          = ref(isDemoRoute)
const checked          = ref(false)

onMounted(async () => {
  try {
    const { data: machine } = await api.get(`/kiosk/machines/${encodeURIComponent(machineCode)}`)
    if (machine?.machine_code === machineCode) {
      machineState.value = machine.status
      if (isDemoRoute && machine.is_demo === true) notDemo.value = false
    }
  } catch {
    machineState.value = 'inactive'
  }
  checked.value = true
})

function goToQr() {
  if (!checked.value || !available.value || notDemo.value) return
  router.push(`${base}/${machineCode}/qr`)
}
</script>

<style scoped>
.not-demo-msg { max-width: 560px; text-align: center; font-weight: 600; color: #b45309; margin: 16px 0; }
.kiosk-landing {
  min-height: 100vh;
  min-height: 100dvh;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  background: var(--bg-primary);
  color: var(--text-primary);
  position: relative;
  overflow: hidden;
}

.kiosk-lang {
  position: absolute;
  top: 20px;
  right: 20px;
  z-index: 2;
}

.kiosk-bg {
  position: absolute;
  inset: 0;
  background: radial-gradient(ellipse at 50% 0%, rgba(78,110,242,0.14) 0%, transparent 65%),
              radial-gradient(ellipse at 80% 100%, rgba(34,197,94,0.12) 0%, transparent 50%);
}

.kiosk-content {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 20px;
  padding: 40px;
  text-align: center;
}

.rvm-logo-float {
  display: flex;
  align-items: center;
  justify-content: center;
  line-height: 0;
  animation: float 4s cubic-bezier(0.45, 0, 0.55, 1) infinite;
}

.rvm-logo {
  font-size: 96px;
  color: var(--accent-green);
  filter: drop-shadow(0 0 40px rgba(34,197,94,0.5));
  animation: pop 0.6s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
@keyframes pop {
  from { transform: scale(0.5); opacity: 0; }
  to   { transform: scale(1); opacity: 1; }
}

@keyframes float {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-10px); }
}

.rvm-title {
  font-size: 52px;
  font-weight: 800;
  color: var(--text-primary);
  letter-spacing: -1px;
  margin: 0;
}

.rvm-subtitle {
  font-size: 22px;
  color: var(--text-secondary);
  margin: 0;
}

.machine-badge {
  display: flex;
  align-items: center;
  gap: 8px;
  /* Light kiosk surface (data-theme="light" on the view root, above) —
     dark-alpha here matches the light background, not an oversight. */
  background: rgba(0,0,0,0.04);
  border: 1px solid rgba(0,0,0,0.08);
  border-radius: 999px;
  padding: 8px 20px;
  color: var(--text-secondary);
  font-size: 16px;
}

.machine-dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: var(--accent-green);
  box-shadow: 0 0 8px var(--accent-green);
  /* Static, not blinking — an infinitely-looping animation on a screen
     that can idle indefinitely violates the Pi motion budget (spec §6).
     The badge text next to it already conveys live status; the color
     alone still reads as "online". */
}

.start-btn {
  margin-top: 20px;
  padding: 22px 64px;
  background: linear-gradient(135deg, var(--accent-blue), var(--accent-green));
  color: white;
  border: none;
  border-radius: 16px;
  font-size: 28px;
  font-weight: 700;
  cursor: pointer;
  display: flex;
  align-items: center;
  gap: 14px;
  box-shadow: 0 8px 40px rgba(78,110,242,0.4);
  transition: transform 0.2s;
}
.start-btn:hover {
  transform: translateY(-3px) scale(1.02);
}
.start-btn:focus-visible { outline: 3px solid var(--accent-green); outline-offset: 4px; }
.start-btn:disabled { opacity: 0.6; cursor: wait; transform: none; }

.start-icon {
  font-size: 24px;
}

.hint-text {
  color: var(--text-muted);
  font-size: 15px;
  margin: 0;
}

.kiosk-footer {
  position: absolute;
  bottom: max(24px, env(safe-area-inset-bottom));
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  color: var(--text-muted);
  font-size: 13px;
}

.brand-logo {
  /* See LandingView.vue's landing-brand-logo comment — trimmed logo, so this
     is much smaller than the old 96px to keep the same actual visual size. */
  --brand-logo-height: 54px;
}

/* Compact layout for small kiosk touchscreens (e.g. 1024x600) */
@media (max-height: 650px) {
  .kiosk-content { gap: 12px; padding: 20px; }
  .rvm-logo { font-size: 76px; }
  .rvm-title { font-size: 34px; }
  .rvm-subtitle { font-size: 16px; }
  .machine-badge { padding: 6px 16px; font-size: 13px; }
  .start-btn { margin-top: 8px; padding: 14px 40px; font-size: 20px; gap: 10px; }
  .start-icon { font-size: 18px; }
  .hint-text { font-size: 12px; }

  /* Logo height deliberately NOT overridden here — this breakpoint always
     matches the real kiosk's fixed 1024x600 screen (600 < 650), so shrinking
     it here would mean the physical kiosk never shows the same 54px as
     everywhere else (LandingView etc.), only ever this smaller one. */
  .kiosk-footer { bottom: max(10px, env(safe-area-inset-bottom)); gap: 3px; font-size: 11px; }
}

/* Portrait kiosk panel (confirmed on the physical kiosk: 1080x1920, a
   9:16 monitor rotated at the display-server level, not something this
   CSS needs to rotate itself) - height-based `max-height` above never
   fires here (1920 is tall, not short), so without this the "base" rule
   set above would apply, leaving ~280px of unused margin on each side
   of a 96px logo/52px title sized for a landscape desktop monitor. This
   view is kiosk-only (never opened on a phone - see router.js), so
   `orientation: portrait` unambiguously means this panel, not a phone
   in portrait. .kiosk-content stays centered via .kiosk-landing's own
   align-items/justify-content:center (unchanged) - only sizes grow here. */
@media (orientation: portrait) and (min-width: 700px) {
  .kiosk-content { gap: 32px; padding: 60px; }
  .rvm-logo { font-size: 140px; }
  .rvm-title { font-size: 72px; }
  .rvm-subtitle { font-size: 30px; }
  .machine-badge { padding: 12px 28px; font-size: 20px; }
  .start-btn { margin-top: 28px; padding: 30px 80px; font-size: 34px; gap: 18px; }
  .start-icon { font-size: 30px; }
  .brand-logo { --brand-logo-height: 64px; }
}

@media (prefers-reduced-motion: reduce) {
  .rvm-logo-float,
  .rvm-logo { animation: none; }
}
</style>
