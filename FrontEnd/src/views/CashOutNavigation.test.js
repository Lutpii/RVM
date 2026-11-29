import { afterEach, expect, it, vi } from 'vitest'
import { createSSRApp, defineComponent, h } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createPinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import { messages } from '@/locales'
import CashOutView from './CashOutView.vue'

// The status component's existing event contract is the input to this page.
vi.mock('@/components/cashout/CashOutForm.vue', () => ({ default: defineComponent({
  emits: ['back', 'changed'],
  setup(_, { emit }) { emit('back'); return () => h('div') },
}) }))
afterEach(() => vi.unstubAllGlobals())
it('takes the status Back to account action to the Account page', async () => {
  vi.stubGlobal('localStorage', { getItem: () => null })
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/account', component: { render: () => null } }] })
  const app = createSSRApp(CashOutView)
  app.use(createPinia()).use(createI18n({ legacy: false, locale: 'en', messages })).use(router)
  await renderToString(app)
  await new Promise(resolve => setTimeout(resolve, 0))
  expect(router.currentRoute.value.path).toBe('/account')
})
