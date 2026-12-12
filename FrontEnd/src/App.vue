<template>
  <div :class="['app-root', theme]" :data-theme="theme">
    <AppNav v-if="showAppNav" />
    <KioskDemoBanner v-if="showKioskDemo" />
    <DemoAccountBanner />
    <main :class="['app-content', { 'app-content-with-nav': showAppNav }]">
      <RouterView v-slot="{ Component }">
        <Transition name="page" mode="out-in">
          <component :is="Component" />
        </Transition>
      </RouterView>
    </main>

    <SessionFloat v-if="!auth.mustChangePassword" />
    <PointNotices kind="add" />

    <Transition name="toast-fade">
      <ToastNotice v-if="toastState.show" :message="toastState.message" :type="toastState.type" @close="hideToast" />
    </Transition>
  </div>
</template>

<script setup>
import { ref, computed, provide, onMounted, onUnmounted, watch } from 'vue'
import { RouterView, useRoute } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import api, { readCashOutUpdate, isKioskMode, identityGuard } from '@/services/api'
import {isSimulated} from '@/utils/simulated'
import { createCashOutWatch } from '@/utils/cashOutWatch'
import { isKioskFlowRoute } from '@/utils/kioskFlow'
import { EWALLET_SHORT, rm } from '@/components/cashout/providers'
import { useI18n } from 'vue-i18n'
import AppNav from '@/components/AppNav.vue'
import KioskDemoBanner from '@/components/KioskDemoBanner.vue'
import DemoAccountBanner from '@/components/DemoAccountBanner.vue'
import SessionFloat from '@/components/SessionFloat.vue'
import ToastNotice from '@/components/ToastNotice.vue'
import PointNotices from '@/components/PointNotices.vue'
import { usePointNotices } from '@/composables/usePointNotices'
import { createToast } from '@/utils/toast'
import { useLenisScroll } from '@/composables/useLenisScroll'
import { useIdleLogout } from '@/composables/useIdleLogout'
import { useLanguage } from '@/composables/useLanguage'

// Light unless this browser picked dark via the toggle (a first visit, e.g.
// a shared link opened on a phone, should not land on the dark theme).
const theme = ref(localStorage.getItem('rvm_theme') || 'light')
const auth  = useAuthStore()
const route = useRoute()
useLanguage({ sync: true })
provide('pointNotices',usePointNotices(auth,()=>isKioskFlowRoute(route)))
useLenisScroll()
const showAppNav = computed(() => route.meta.showAppNav === true && !auth.mustChangePassword)
const showKioskDemo = computed(() => route.path.startsWith('/demo-kiosk/'))

const { toastState, showToast, hideToast } = createToast()
onUnmounted(hideToast)

useIdleLogout(showToast)

const { t, te } = useI18n()
const cashOutItems = ref(null)
const cashOutRevision = ref(0)
let cashOutWatcher = null
provide('cashOutItems', cashOutItems)
provide('cashOutRevision', cashOutRevision)
provide('cashOutCreated', item => {
  if (!cashOutWatcher || isKioskMode()) return
  cashOutWatcher.update([item])
  cashOutWatcher.check()
})
watch([() => auth.isLoggedIn, () => auth.user?.id, () => isKioskFlowRoute(route), () => auth.mustChangePassword], ([loggedIn, userId, kioskRoute, forced], _, onCleanup) => {
  cashOutWatcher?.stop(); cashOutWatcher = null; cashOutItems.value = null
  if (!loggedIn || kioskRoute || isKioskMode() || forced) return
  let current = true
  const ticket = identityGuard.current()
  const watcher = createCashOutWatch({
    userId,
    fetchItems: async () => {
      const {data} = await readCashOutUpdate()
      if (!current || !identityGuard.isCurrent(ticket)) throw new Error('Identity changed')
      return data.redemptions || []
    },
    onItems: items => { if (current && identityGuard.isCurrent(ticket)) cashOutItems.value = items },
    onResult: (item, key) => {
      if (!identityGuard.isCurrent(ticket)) return
      const reason = item.reject_reason && te(`cashOut.reasons.${item.reject_reason}`) ? t(`cashOut.reasons.${item.reject_reason}`) : (item.reject_reason || '')
      const title = t(isSimulated(item) ? 'demoRole.demoRequest' : item.status === 'paid' ? 'cashOut.notice.paidTitle' : 'cashOut.notice.returnedTitle')
      showToast(`${title}: ${t(key, {rm:rm(item.amount_sen),provider:EWALLET_SHORT[item.destination?.provider] || item.destination?.provider || '',masked:item.destination?.masked || '',ref:item.payout_reference || '',points:item.points_spent,reason})}`)
    },
    onReconcile: () => {
      if (!current || !identityGuard.isCurrent(ticket)) return
      cashOutRevision.value++
      readCashOutUpdate('/auth/me').then(({data}) => {
        if (current && identityGuard.isCurrent(ticket) && data.user) {
          const currency = (data.user.account_role ?? data.user.role) === 'demo' ? 'demo' : 'real'
          auth.updatePoints(currency === 'demo' ? data.user.demo_total_points : data.user.total_points, currency)
        }
      }).catch(() => {})
    },
  })
  cashOutWatcher = watcher
  const visible = () => watcher.visibilityChanged()
  document.addEventListener('visibilitychange', visible)
  onCleanup(() => { current = false; watcher.stop(); document.removeEventListener('visibilitychange', visible) })
  // The watcher retries unresolved discovery and rejects reads older than a creation seed.
  watcher.start()
}, { immediate: true })
onUnmounted(() => cashOutWatcher?.stop())

function toggleTheme() {
  theme.value = theme.value === 'dark' ? 'light' : 'dark'
  localStorage.setItem('rvm_theme', theme.value)

  // Persist to the account (not just this browser) so it can follow the
  // user anywhere theme is applied from their identity, e.g. the RVM kiosk.
  if (auth.isLoggedIn) {
    api.put('/user/profile', { theme_preference: theme.value }).then((res) => {
      if (res.data.success && auth.user) {
        const updated = { ...auth.user, theme_preference: theme.value }
        auth.user = updated
        localStorage.setItem('rvm_user', JSON.stringify(updated))
      }
    }).catch(() => {
      // Local toggle already applied (this browser looks right either way),
      // but a silent failure here means the kiosk sync (which reads
      // theme_preference from the account, not this browser) would still
      // show the old theme with no clue why — worth surfacing.
      showToast('Failed to save theme to your account — it may not follow you to the kiosk.', 'error')
    })
  }
}

// For applying a specific theme rather than flipping the current one — e.g.
// the kiosk syncing to whichever user just scanned in. Setting the DOM
// attribute directly (the old approach in KioskQrView/WelcomeView/
// GoodbyeView) never worked: App.vue's own :data-theme="theme" binding on
// .app-root sits deeper in the DOM and matches the same CSS selector, so it
// always won over anything set on document.documentElement outside Vue's
// reactivity. Going through this ref instead is what actually renders.
function setTheme(value) {
  theme.value = value === 'light' ? 'light' : 'dark'
  localStorage.setItem('rvm_theme', theme.value)
}

provide('theme', theme)
provide('toggleTheme', toggleTheme)
provide('setTheme', setTheme)
provide('showToast', showToast)
provide('color', 'currentColor')
provide('weight', 'regular')

watch(theme, (val) => {
  document.documentElement.setAttribute('data-theme', val)
})

onMounted(() => {
  document.documentElement.setAttribute('data-theme', theme.value)
})
</script>

<style>
:root {
  --bg-primary:    #0d1117;
  --bg-secondary:  #161b22;
  --bg-card:       #1c2333;
  --bg-hover:      #21262d;
  --text-primary:  #e6edf3;
  --text-secondary:#8b949e;
  --text-muted:    #6e7681;
  --accent-blue:   #4e6ef2;
  --text-on-accent: white;
  --accent-purple: #a855f7;
  --accent-green:  #22c55e;
  --carbon-accent: #5eead4;
  --carbon-on-gradient: #99f6e4;
  --accent-red:    #ef4444;
  --danger-button: #dc2626;
  --danger-button-hover: #b91c1c;
  --accent-yellow: #f59e0b;
  --grad-header:   linear-gradient(135deg, #4e6ef2 0%, #a855f7 100%);
  --border:        #30363d;
  --shadow:        0 4px 24px rgba(0,0,0,0.4);
  --recycler-desktop-card-width: 960px;
  --recycler-desktop-gutter: 24px;
  --recycler-desktop-content-width: calc(var(--recycler-desktop-card-width) + 2 * var(--recycler-desktop-gutter));
  --radius:        12px;
}

[data-theme="light"] {
  --carbon-accent: #0f766e;
  --bg-primary:    #f0f4f8;
  --bg-secondary:  #ffffff;
  --bg-card:       #ffffff;
  --bg-hover:      #f6f8fa;
  --text-primary:  #1a202c;
  --text-secondary:#4a5568;
  --text-muted:    #5f6b7a;
  --border:        #e2e8f0;
  --shadow:        0 4px 24px rgba(0,0,0,0.1);
}

/* Kiosk-exclusive views (KioskLandingView, and KioskQrView in a later
   phase) opt in by setting data-theme="kiosk" directly on their own root
   element — not via `theme`/setTheme() or document.documentElement (see
   the trap documented above, ~line 60: App.vue's own :data-theme="theme"
   binding on .app-root always wins over anything set higher up the DOM).
   A direct match on a deeper element beats an inherited value regardless
   of the ancestor's own specificity, so this sidesteps that trap entirely.
   Pinned as a complete dark palette (not just --bg-primary) so this stays
   self-contained and can't be undercut by whatever theme .app-root
   currently has — GoodbyeView.vue's kiosk-reset path forces the app-wide
   theme to 'light' on every session end, which would otherwise leak into
   any --text-* or --bg-* variable this block left unpinned. */
[data-theme="kiosk"] {
  --carbon-accent: #5eead4;
  --bg-primary:    #000000;
  --bg-secondary:  #161b22;
  --bg-card:       #1c2333;
  --bg-hover:      #21262d;
  --text-primary:  #e6edf3;
  --text-secondary:#8b949e;
  --text-muted:    #6e7681;
  --border:        #30363d;
  --shadow:        0 4px 24px rgba(0,0,0,0.4);
}

* { box-sizing: border-box; margin: 0; padding: 0; }

body {
  font-family: 'Syne', 'DM Sans', sans-serif;
  background: var(--bg-primary);
  color: var(--text-primary);
  min-height: 100vh;
  min-height: 100dvh;
  transition: background 0.3s, color 0.3s;
}

svg[data-material-icon="plastic"] { color: #3b82f6; }
svg[data-material-icon="aluminum"] { color: #8b5cf6; }
svg[data-material-icon="paper"] { color: #a16207; }
svg[data-material-icon="glass"] { color: #14b8a6; }

.app-root {
  min-height: 100vh;
  min-height: 100dvh;
}

/* min-height (not height) so a page with more content than one screen still
   grows normally — box-sizing:border-box (global, above) keeps the 76px nav
   clearance inside that 100vh instead of adding on top of it, which used to
   force a scrollbar even on a page with only a couple of short cards. */
.app-content-with-nav { padding-bottom: 76px; min-height: 100vh; min-height: 100dvh; }
@media (min-width: 769px) {
  .app-content-with-nav { padding-bottom: 0; }
}

/* Scrollbar */
::-webkit-scrollbar { width: 6px; }
::-webkit-scrollbar-track { background: var(--bg-secondary); }
::-webkit-scrollbar-thumb { background: var(--border); border-radius: 3px; }

/* Global transitions */
.fade-enter-active, .fade-leave-active { transition: opacity 0.3s ease; }
.fade-enter-from, .fade-leave-to { opacity: 0; }
.slide-up-enter-active { transition: all 0.4s cubic-bezier(0.34,1.56,0.64,1); }
.slide-up-enter-from { opacity: 0; transform: translateY(30px); }

/* Toast (app-wide — theme sync failures etc.) */
.toast {
  position: fixed; bottom: calc(84px + env(safe-area-inset-bottom)); left: 50%; transform: translateX(-50%);
  display: flex; align-items: center; gap: 10px;
  background: linear-gradient(rgba(22,163,74,.10), rgba(22,163,74,.10)), var(--bg-card);
  border: 1px solid #15803d;
  color: #14532d; padding: 8px 8px 8px 16px;
  border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,.12);
  font-size: 14px; z-index: 1100; width: max-content; max-width: min(92vw, 440px);
}
.toast.error { background: linear-gradient(rgba(220,38,38,.10), rgba(220,38,38,.10)), var(--bg-card); border-color: #b91c1c; color: #7f1d1d; }
.toast-icon { flex-shrink: 0; }
.toast-message { overflow-wrap: anywhere; min-width: 0; }
.toast-close { display: inline-flex; align-items: center; justify-content: center; flex: none; width: 44px; height: 44px; border: 0; border-radius: 8px; background: transparent; color: inherit; cursor: pointer; }
.toast-close:focus-visible { outline: 2px solid currentColor; outline-offset: 1px; }
[data-theme="dark"] .toast { color: #bbf7d0; border-color: #4ade80; }
[data-theme="dark"] .toast.error { color: #fecaca; border-color: #f87171; }
@media (min-width: 769px) { .toast { bottom: 24px; } }
.toast-fade-enter-active, .toast-fade-leave-active { transition: opacity 0.2s, transform 0.2s; }
.toast-fade-enter-from, .toast-fade-leave-to { opacity: 0; transform: translate(-50%, 8px); }
@media (prefers-reduced-motion: reduce) {
  .toast-fade-enter-active, .toast-fade-leave-active { transition: none; }
}
</style>
