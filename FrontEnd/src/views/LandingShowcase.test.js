import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createI18n } from 'vue-i18n'
import { createPinia } from 'pinia'
import { messages } from '@/locales'
import api from '@/services/api'
import LandingView from './LandingView.vue'

const { hooks, flags } = vi.hoisted(() => ({ hooks: [], flags: { platform: false } }))
vi.mock('@/services/api', () => ({ default: { get: vi.fn() }, registerClearAuth:vi.fn(),registerPasswordRequired:vi.fn(),registerLanguageResolver:vi.fn() }))
vi.mock('@/utils/featureFlags', () => ({
  get platformMode() { return flags.platform },
  googleLoginEnabled: false, demoDataLabel: false,
}))
vi.mock('@/composables/useLenisScroll', () => ({ getLenis: () => null }))
vi.mock('@/components/platform/PlatformMachinesSection.vue', () => ({ default: { render: () => null } }))
vi.mock('vue-router', () => ({ useRouter: () => ({ push: vi.fn() }), useRoute: () => ({ path: '/', query: {} }),
  RouterLink: { render: () => null } }))
// SSR tests have no browser DOM: run the view's mounted loaders before rendering.
vi.mock('vue', async original => {
  const vue = await original()
  return { ...vue, onMounted: hook => { hooks.push({ view: vue.getCurrentInstance()?.type, hook }); vue.onMounted(hook) } }
})

const real = { items_recycled: 4, carbon_saved_kg: 0.2, machines: 3,
  month: { year: 2026, month: 12, items_recycled: 1, carbon_saved_kg: 0.05,
    carbon_by_material_kg: { plastic: 0.05, aluminum: 0, paper: 0 }, items_by_material: { plastic: 1, aluminum: 0, paper: 0 } } }
const demo = { items_recycled: 120, carbon_saved_kg: 18.4, machines: 2,
  month: { year: 2026, month: 12, items_recycled: 30, carbon_saved_kg: 4.6,
    carbon_by_material_kg: { plastic: 1, aluminum: 3.6, paper: 0 }, items_by_material: { plastic: 20, aluminum: 10, paper: 0 } } }
const platformReal = { carbon_saved_kg: 0.2, machines: { rvm: 3, compactor: 0, composter: 0 },
  month: { carbon_saved_kg: 0.05, carbon_by_machine_kg: { rvm: 0.05, compactor: 0, composter: 0 } } }
const platformDemo = { carbon_saved_kg: 25, machines: { rvm: 2, compactor: 1, composter: 1 },
  month: { carbon_saved_kg: 7, carbon_by_machine_kg: { rvm: 4, compactor: 2, composter: 1 } } }
function showcaseStats(r, d, totals) { return { ...totals, showcase: true, parts: { real: r, demo: d } } }

beforeEach(() => {
  vi.clearAllMocks()
  hooks.length = 0
  flags.platform = false
  const el = { style: { setProperty() {}, removeProperty() {} }, remove() {} }
  vi.stubGlobal('document', { createElement: () => el, head: { appendChild() {} }, documentElement: el, getElementById: () => null })
  vi.stubGlobal('window', { scrollY: 0, addEventListener() {}, removeEventListener() {}, matchMedia: () => ({ matches: true }) })
  vi.stubGlobal('requestAnimationFrame', () => 0)
  vi.stubGlobal('cancelAnimationFrame', () => {})
  vi.stubGlobal('localStorage', { getItem: () => null, setItem() {}, removeItem() {} })
})
afterEach(() => vi.unstubAllGlobals())

async function render(stats, locale = 'en') {
  api.get.mockResolvedValue({ data: { success: true, stats } })
  const app = createSSRApp(LandingView)
  app.use(createPinia())
  app.use(createI18n({ legacy: false, locale, messages }))
  app.provide('theme', { value: 'light' }).provide('toggleTheme', () => {})
  app.directive('reveal', { getSSRProps: () => ({}) })
  app.mixin({ async serverPrefetch() {
    if (this.$.type.__name === LandingView.__name) {
      for (const { view, hook } of hooks) if (view?.__name === LandingView.__name) await hook()
    }
  } })
  return renderToString(app)
}
const tags = html => (html.match(/data-public-demo-tag/g) || []).length

it.each(['en', 'my', 'id'])('anonymous sees every demo part tagged and the simulated notice (%s)', async locale => {
  const totals = { ...structuredClone(real), items_recycled: 124, carbon_saved_kg: 18.6, machines: 5 }
  const html = await render(showcaseStats(real, demo, totals), locale)
  const text = messages[locale].landingShowcase
  expect(html).toContain(text.notice)
  expect(html).toContain(text.noticeText)
  // month CO2, items, lifetime CO2, machines
  expect(tags(html)).toBe(4)
  expect(html).toContain(text.split.replace('{real}', '4').replace('{demo}', '120'))
  expect(html).toContain(text.split.replace('{real}', '3').replace('{demo}', '2'))
  // simulated figures never sit next to "live" wording
  expect(html).not.toContain(messages[locale].landing.liveNote)
  expect(html).not.toContain(messages[locale].landing.liveAll)
  expect(api.get).toHaveBeenCalledExactlyOnceWith('/stats/public')
})

it('platform landing tags each demo machine type and CO2 row', async () => {
  flags.platform = true
  const totals = { carbon_saved_kg: 25.2, machines: { rvm: 5, compactor: 1, composter: 1 },
    month: { carbon_saved_kg: 7.05, carbon_by_machine_kg: { rvm: 4.05, compactor: 2, composter: 1 } } }
  const html = await render(showcaseStats(platformReal, platformDemo, totals))
  expect(api.get).toHaveBeenCalledExactlyOnceWith('/platform/stats')
  expect(html).toContain(messages.en.landingShowcase.notice)
  // month split + 3 CO2 rows + lifetime split + 3 machine types
  expect(tags(html)).toBe(8)
})

it('off shows no demo tags and keeps the live wording', async () => {
  const html = await render(real)
  expect(tags(html)).toBe(0)
  expect(html).not.toContain(messages.en.landingShowcase.notice)
  expect(html).toContain(messages.en.landing.liveAll)
  flags.platform = true
  hooks.length = 0
  const platform = await render(platformReal)
  expect(tags(platform)).toBe(0)
  expect(platform).not.toContain(messages.en.landingShowcase.notice)
})
