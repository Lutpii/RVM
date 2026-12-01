import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { messages } from '@/locales'
import { useRvmStore } from '@/store/rvm'
import api from '@/services/api'
import KioskLandingView from './KioskLandingView.vue'
import ScanView from './ScanView.vue'

const { hooks, push, route } = vi.hoisted(() => ({ hooks: [], push: vi.fn(),
  route: { path: '/demo-kiosk/RVM-A', params: { machineCode: 'RVM-A' }, query: {} } }))
vi.mock('@/services/api', () => ({ default: { get: vi.fn(), post: vi.fn() }, setKioskToken: vi.fn() }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => ({ user: null }) }))
vi.mock('vue-router', () => ({ useRoute: () => route, useRouter: () => ({ push }),
  RouterLink: { render: () => null } }))
// This repo uses SSR tests without a browser DOM. Run only the route's real
// mounted loader before rendering, exercising its API response and visible UI.
vi.mock('vue', async original => {
  const vue = await original()
  return { ...vue, onMounted: hook => { hooks.push({ view: vue.getCurrentInstance()?.type, hook }); vue.onMounted(hook) } }
})

beforeEach(() => {
  vi.clearAllMocks()
  hooks.length = 0
  route.path = '/demo-kiosk/RVM-A'
  route.query = {}
  vi.stubGlobal('localStorage', { getItem: () => null, setItem: vi.fn(), removeItem: vi.fn() })
  vi.stubGlobal('sessionStorage', { getItem: () => null, setItem: vi.fn(), removeItem: vi.fn() })
  vi.stubGlobal('window', { isSecureContext: false })
  vi.stubGlobal('navigator', {})
})
afterEach(() => vi.unstubAllGlobals())

async function boot(View, locale = 'en', afterBoot) {
  const pinia = createPinia()
  setActivePinia(pinia)
  const rvm = useRvmStore()
  const app = createSSRApp(View)
  const i18n = createI18n({ legacy: false, locale, messages })
  app.use(pinia).use(i18n)
  app.mixin({ async serverPrefetch() {
    if (this.$.type.__name === View.__name) {
      for (const { view, hook } of hooks) if (view?.__name === View.__name) await hook()
      afterBoot?.(i18n)
    }
  } })
  return { html: await renderToString(app), rvm }
}

it('kiosk landing boots from the per-code lookup', async () => {
  api.get.mockImplementation(async path => {
    if (path !== '/kiosk/machines/RVM-A') throw new Error('Discovery must not boot a kiosk')
    return { data: { id: 1, machine_code: 'RVM-A', is_demo: true, status: 'active' } }
  })
  const { html } = await boot(KioskLandingView)
  expect(html).toContain('RVM-A')
  expect(html).toContain(messages.en.dashboard.startRecycling)
  expect(html).not.toContain(messages.en.demoKiosk.notDemoMachine)
  expect(api.get).toHaveBeenCalledExactlyOnceWith('/kiosk/machines/RVM-A')
})

it('a failed kiosk lookup keeps the demo landing closed', async () => {
  api.get.mockRejectedValue(new Error('unavailable'))
  const { html } = await boot(KioskLandingView)
  expect(html).toContain(messages.en.demoKiosk.notDemoMachine)
  expect(html).not.toContain(messages.en.dashboard.startRecycling)
})

it('kiosk status follows a language change after lookup', async () => {
  api.get.mockResolvedValue({ data: { id: 1, machine_code: 'RVM-A', is_demo: true, status: 'active' } })
  const { html } = await boot(KioskLandingView, 'en', i18n => { i18n.global.locale.value = 'my' })
  expect(html).toContain('Tersedia')
  expect(html).not.toContain('Available')
})

it.each(['en', 'my', 'id'])('scan continuation shows only the kiosk message (%s)', async locale => {
  route.path = '/scan'
  route.query = { token: 'ABC123' }
  api.post.mockImplementation(async path => {
    if (!['/qr/scan', '/sessions/start'].includes(path)) throw new Error('Unexpected write')
    return { data: { continuation: 'kiosk' } }
  })
  api.get.mockResolvedValue({ data: { machines: [{ id: 9, name: 'Secret booth' }] } })
  const { html, rvm } = await boot(ScanView, locale)
  expect(messages[locale].scan.kioskContinuation).toBeTypeOf('string')
  expect(html).toContain(messages[locale].scan.kioskContinuation)
  expect(html).toContain('role="status"')
  expect(html).not.toContain('Secret booth')
  expect(html).not.toContain('token-input')
  expect(html).not.toContain(messages[locale].scan.invalidQr)
  expect(api.post.mock.calls).toEqual([
    ['/qr/scan', { token: 'ABC123' }], ['/sessions/start', { qr_token: 'ABC123' }],
  ])
  expect(api.get).not.toHaveBeenCalled()
  expect(rvm.machine).toBeNull()
  expect(rvm.session).toBeNull()
  expect(push).not.toHaveBeenCalled()
})

it('failed continuation admission keeps the scan form with the server error', async () => {
  route.path = '/scan'
  route.query = { token: 'ABC123' }
  api.post.mockResolvedValueOnce({ data: { continuation: 'kiosk' } })
    .mockRejectedValueOnce({ response: { data: { code: 'session_already_active', message: 'End your active session first.' } } })
  api.get.mockResolvedValue({ data: { machines: [] } })
  const { html } = await boot(ScanView)
  expect(html).toContain('End your active session first.')
  expect(html).not.toContain('Secret booth')
  expect(push).not.toHaveBeenCalled()
})
