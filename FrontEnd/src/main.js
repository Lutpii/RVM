import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import App from './App.vue'
import router from './router'
import { messages } from './locales'
import { effectiveLanguage, htmlLang } from './utils/languagePreference'
import scrollReveal from './directives/scrollReveal'
import swipe from './directives/swipe'
import tap from './directives/tap'
import './assets/main.css'
import api, { hasMachineKey } from './services/api'
import { startHeartbeat } from './services/heartbeat'
import { getHardwareState } from './services/compactor'

import { isMaintenance } from './utils/maintenance'
import MaintenanceView from './views/MaintenanceView.vue'

// Maintenance: every link shows one static page; the real app (router, auth,
// API calls, kiosk heartbeat) is never started. Switch in utils/maintenance.js.
if (isMaintenance()) {
  createApp(MaintenanceView).mount('#app')
} else {
  startApp()
}

function startApp() {
const pinia = createPinia()

// An old or unknown stored value (e.g. 'ms') starts in English instead of
// showing raw message keys.
const startRoute = router.resolve(window.location.hash.slice(1) || '/')
let startUser = null
try { if (localStorage.getItem('rvm_token')) startUser = JSON.parse(localStorage.getItem('rvm_user') || 'null') } catch { /* invalid cache */ }
const startLanguage = effectiveLanguage({ route: startRoute, user: startUser })
document.documentElement.lang = htmlLang(startLanguage)

const i18n = createI18n({
  legacy: false,
  locale: startLanguage,
  fallbackLocale: 'en',
  messages,
})

const app = createApp(App)
app.use(pinia)
app.use(router)
app.use(i18n)
app.directive('reveal', scrollReveal)
app.directive('swipe', swipe)
app.directive('tap', tap)
app.mount('#app')

// Kiosk builds (VITE_MACHINE_KEY set) report a heartbeat + fault state every
// minute for as long as the kiosk app is open, whichever screen it is on.
if (hasMachineKey) {
  startHeartbeat({ post: (url, body) => api.post(url, body), getState: () => getHardwareState() })
}
}
