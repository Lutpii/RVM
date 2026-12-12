import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { h, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Dashboard from './DashboardView.vue'
import PointsCo2Card from '@/components/platform/PointsCo2Card.vue'
import CashOutHomeCard from '@/components/cashout/CashOutHomeCard.vue'
import CarbonSourcesNote from '@/components/platform/CarbonSourcesNote.vue'

const state = vi.hoisted(() => ({ platform: true, kiosk: false, auth: null, get: vi.fn(), config: null, rows: [] }))
vi.mock('@/utils/featureFlags', () => ({ get platformMode() { return state.platform }, demoDataLabel: false }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => state.auth }))
vi.mock('@/services/api', () => ({ default: { get: (...args) => state.get(...args) }, isKioskMode: () => state.kiosk, readCashOutUpdate: vi.fn() }))
vi.mock('leaflet', () => ({ default: { Icon: { Default: { prototype: {}, mergeOptions() {} } } } }))
vi.mock('@/components/PointNotices.vue', () => ({ default: { render: () => null } }))
vi.mock('@/components/GpsPrompt.vue', () => ({ default: { render: () => null } }))
vi.mock('@/components/cashout/ProviderLogo.vue', () => ({ default: { render: () => null } }))
vi.mock('vue-router', () => ({ RouterLink: { props: ['to'], setup: (props, { slots }) => () => h('a', { href: props.to }, slots.default?.()) } }))

for (const [component, path] of [
  [PointsCo2Card, '../components/platform/PointsCo2Card.vue'],
  [CashOutHomeCard, '../components/cashout/CashOutHomeCard.vue'],
  [CarbonSourcesNote, '../components/platform/CarbonSourcesNote.vue'],
]) component.render = withClientRender(component, readFileSync(new URL(path, import.meta.url), 'utf8')).render
const dashboard = withClientRender(Dashboard, readFileSync(new URL('./DashboardView.vue', import.meta.url), 'utf8'))
let view
const settle = async () => { await new Promise(resolve => setImmediate(resolve)); await nextTick() }
const hasClass = (node, name) => node.props.class?.split?.(' ').includes(name)
const nodes = name => view.all().filter(node => hasClass(node, name))
const text = node => [node.text, ...node.children.map(text)].join(' ')
const links = () => view.all().filter(node => node.type === 'a' && ['/cash-out', '/rewards'].includes(node.props.href))
async function mount(locale = 'en') {
  view = mountHost(dashboard, { plugins: [
    createI18n({ legacy: false, locale, fallbackLocale: false, messages }),
    { install: app => app.directive('reveal', {}) },
  ] })
  await settle()
}
beforeEach(() => {
  state.platform = true; state.kiosk = false; state.rows = []
  state.auth = { isDemo: false, displayBalance: 1234, user: { id: 7, total_points: 1234, total_carbon_saved: 0.85 }, fetchMe: async () => {} }
  // Deliberately different from the mockup rate; Home must read the shared config.
  state.config = { settings: { points_per_unit: 250, rm_per_unit: 0.75, min_points: 500 }, remaining_today_sen: 10000 }
  state.get.mockReset().mockImplementation(async path => ({ data: path.endsWith('/config') ? state.config : path === '/user/redemptions' ? { redemptions: state.rows } : {} }))
  const values = new Map()
  vi.stubGlobal('localStorage', { getItem: key => values.get(key) ?? null, setItem: (key, value) => values.set(key, value) })
})
afterEach(() => { view?.unmount(); view = null; vi.unstubAllGlobals() })

it.each([true, false])('shows one wallet with config RM, CO2 pill and both routes (platform=%s)', async platform => {
  state.platform = platform
  await mount()
  const wallet = nodes('platform-balance')[0]
  expect(wallet).toBeDefined()
  expect(text(wallet)).toContain('1,234')
  expect(text(wallet)).toContain('≈ RM 3.70')
  expect(text(nodes('balance-carbon')[0])).toContain('0.85 kg CO₂')
  expect(nodes('balance-carbon')[0].children.some(node => hasClass(node, 'carbon-sources'))).toBe(true)
  expect(view.find(node => node.props['aria-label'] === messages.en.platform.sources.title)).toBeDefined()
  expect(links().map(node => node.props.href)).toEqual(['/cash-out', '/rewards'])
  expect(text(links()[0])).toContain('Cash out')
  expect(text(links()[1])).toContain('Redeem rewards')
  for (const link of links()) expect(wallet.contains(link)).toBe(true)
  expect(nodes('cash-out-link')).toHaveLength(0)
  expect(nodes('stat-card')).toHaveLength(0)
})

it.each([true, false])('hides cash-out in kiosk and gives rewards the whole action row (platform=%s)', async platform => {
  state.platform = platform; state.kiosk = true
  await mount()
  expect(links().map(node => node.props.href)).toEqual(['/rewards'])
  expect(nodes('balance-actions-single')).toHaveLength(1)
  expect(state.get.mock.calls.some(([path]) => path.startsWith('/user/cash-out') || path === '/user/redemptions')).toBe(false)
})

it.each(['en', 'my', 'id', 'zh-Hans', 'ta'])('uses translated wallet actions and demo wording (%s)', async locale => {
  state.auth.isDemo = true
  state.auth.user.demo_total_points = 1234
  state.config.simulated = true
  await mount(locale)
  expect(text(nodes('platform-balance')[0])).toContain(messages[locale].demoRole.points)
  expect(text(nodes('balance-value')[0])).toContain(`≈ ${messages[locale].demoRole.simulatedRm} 3.70`)
  // Preserve the old link's simulated, whole-unit cash-out preview wording.
  expect(text(links()[0])).toContain(`${messages[locale].demoRole.simulatedRm} 3.00`)
  expect(text(links()[1])).toContain(messages[locale].dashboard.redeemRewards)
  expect(messages[locale].dashboard.redeemRewards).toBeTruthy()
})

it.each(['paid', 'rejected', 'failed'])('keeps the unseen %s result directly below the wallet, dismisses and remembers it', async status => {
  state.rows = [{ id: 9, status, provenance: 'live', amount_sen: 300, points_spent: 1000, destination: { provider: 'GrabPay', masked: '1234' } }]
  await mount()
  const wallet = nodes('platform-balance')[0]
  const notice = nodes('result-notice')[0]
  expect(notice).toBeDefined()
  expect(notice.props.role).toBe('status')
  expect(text(notice)).toContain(status === 'paid' ? messages.en.cashOut.notice.paidTitle : messages.en.cashOut.notice.returnedTitle)
  const siblings = wallet.parent.children.filter(node => node.type !== '#text' && node.type !== '#comment')
  expect(siblings[siblings.indexOf(wallet) + 1] === notice).toBe(true)
  expect(view.find(node => node.props['aria-label'] === messages.en.cashOut.notice.unseen)).toBeDefined()
  view.find(node => node.props['aria-label'] === messages.en.cashOut.notice.dismiss).props.onClick()
  await nextTick()
  expect(nodes('result-notice')).toHaveLength(0)
  expect(view.find(node => node.props['aria-label'] === messages.en.cashOut.notice.unseen)).toBeUndefined()
  view.unmount(); view = null
  await mount()
  expect(nodes('result-notice')).toHaveLength(0)
})

it('keeps wallet actions usable when the optional cash config fails', async () => {
  state.get.mockImplementation(async path => { if (path.endsWith('/config')) throw new Error('offline'); return { data: {} } })
  await mount()
  expect(links().map(node => node.props.href)).toEqual(['/cash-out', '/rewards'])
  expect(nodes('balance-value')).toHaveLength(1)
  expect(view.text()).not.toMatch(/NaN|Infinity/)
})
