import { afterEach, expect, it, vi } from 'vitest'
import { createSSRApp, ref } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createPinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import { messages } from '@/locales'
import { createToast } from '@/utils/toast'
import AdminView from './AdminView.vue'

afterEach(() => { vi.unstubAllGlobals(); vi.useRealTimers() })
it('sends ordinary admin messages through the app toast provider', async () => {
  vi.useFakeTimers()
  vi.stubGlobal('localStorage', { getItem: key => key === 'rvm_user' ? JSON.stringify({ id: 1, name: 'Admin', role: 'admin' }) : null })
  vi.stubGlobal('window', { location: { origin: 'https://example.test' } })
  const toast = createToast()
  let triggered = false
  const app = createSSRApp(AdminView)
  app.provide('showToast', toast.showToast)
  app.provide('theme', ref('light'))
  app.provide('toggleTheme', () => {})
  app.directive('tap', {})
  app.directive('swipe', {})
  app.use(createPinia()).use(createI18n({ legacy: false, locale: 'en', messages }))
  app.use(createRouter({ history: createMemoryHistory(), routes: [{ path: '/dashboard', component: { render: () => null } }] }))
  app.mixin({ created() {
    if (this.$.type.__name === 'AdminView') {
      triggered = true
      expect(this.$.setupState.showToast).toBeTypeOf('function')
      this.$.setupState.showToast('Admin failure', 'error')
    }
  } })
  await renderToString(app)
  expect(triggered).toBe(true)
  expect(toast.toastState.value).toEqual({ show: true, message: 'Admin failure', type: 'error' })
  toast.hideToast()
})
