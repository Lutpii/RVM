import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { readFileSync } from 'node:fs'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { cashRow, flushHistory, historyGlobals, mountHistory } from '@/test-utils/historyHost'
import { messages } from '@/locales'
import Dashboard from './DashboardView.vue'
import Rewards from './RewardsView.vue'
import Activity from './ActivityView.vue'
import Vouchers from './VoucherHistoryView.vue'
import CashHistory from './CashOutHistoryView.vue'
import StationCard from '@/components/platform/StationCard.vue'
import LocationCard from '@/components/platform/LocationCard.vue'
import GpsPrompt from '@/components/GpsPrompt.vue'
import '@/test-utils/materialIcon'

const state = vi.hoisted(() => ({ auth: null, get: vi.fn(), post: vi.fn() }))
vi.mock('@/services/api', () => ({ isKioskMode: () => false, default: { get: (...args) => state.get(...args), post: (...args) => state.post(...args) } }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => state.auth }))
vi.mock('@/utils/featureFlags', () => ({ platformMode: false, demoDataLabel: false }))
vi.mock('leaflet', () => ({ default: { Icon: { Default: { prototype: {}, mergeOptions() {} } } } }))
vi.mock('vue-router', async () => {
  const { defineComponent, h } = await import('vue')
  return { useRoute: () => ({ query: {} }), RouterLink: defineComponent({ props: ['to'], setup: (p, { slots }) => () => h('a', { href: p.to }, slots.default?.()) }) }
})
vi.mock('@/components/cashout/CashOutHomeCard.vue', () => ({ default: { render: () => null } }))
vi.mock('@/components/PointNotices.vue', () => ({ default: { render: () => null } }))
vi.mock('@/components/DemoDataBadge.vue', () => ({ default: { render: () => null } }))
vi.mock('@/utils/voucher', () => ({ voucherQrDataUrl: async () => '', voucherImageDataUrl: vi.fn() }))

// Compile the real children for the repository's browser-free renderer.
GpsPrompt.render = withClientRender(GpsPrompt, readFileSync(new URL('../components/GpsPrompt.vue', import.meta.url), 'utf8')).render
for (const [component, name] of [[StationCard, 'StationCard'], [LocationCard, 'LocationCard']]) {
  component.render = withClientRender(component, readFileSync(new URL(`../components/platform/${name}.vue`, import.meta.url), 'utf8')).render
}
const pending = () => { let resolve; const promise = new Promise(r => { resolve = r }); return { promise, resolve } }
let view, win
const nodes = cls => view.all().filter(n => String(n.props.class || '').split(' ').includes(cls))
const reward = { id: 1, name: 'Coffee voucher', points_cost: 5, stock: 10, is_available: true }
const cases = [
  { name: 'nearby stations', component: Dashboard, file: 'DashboardView', endpoint: '/machines', variant: 'station', count: 2, real: 'station-card', text: 'Library', label: () => messages.en.dashboard.locating,
    response: { data: { machines: [{ id: 1, name: 'Library', machine_code: 'RVM-1', status: 'available', machine_type: 'rvm', location_name: 'Lobby' }] } } },
  { name: 'rewards catalogue', component: Rewards, file: 'RewardsView', endpoint: '/user/reward-items', variant: 'reward', count: 4, real: 'reward-card', text: 'Coffee voucher', label: () => messages.en.kioskLanding.loading,
    response: { data: { reward_items: [reward] } } },
  { name: 'activity', component: Activity, file: 'ActivityView', endpoint: '/user/activity', variant: 'activity', count: 4, real: 'activity-item', text: 'Point correction', label: () => messages.en.activityFeed.loading,
    response: { data: { events: [{ id: 'adjustment-1', kind: 'adjustment', occurred_at: '2026-12-03T00:00:00Z', currency: 'real', points: 3, materials: [], item: { description: 'Point correction' } }], next_cursor: null } } },
  { name: 'my vouchers', component: Vouchers, file: 'VoucherHistoryView', endpoint: '/user/reward-redemptions', variant: 'voucher', count: 4, real: 'voucher-row', text: 'RVM-TEST', label: () => messages.en.rewardHistory.loading,
    response: { data: { redemptions: { data: [{ id: 1, reward_name: 'Coffee', voucher_code: 'RVM-TEST', status: 'valid', created_at: '2026-12-03T00:00:00Z' }], current_page: 1, last_page: 1 } } } },
  { name: 'cash-out history', component: CashHistory, file: 'CashOutHistoryView', endpoint: '/user/redemptions', variant: 'cashout', count: 4, real: 'row', text: 'RM', label: () => messages.en.rewardHistory.loading,
    response: { data: { redemptions: [cashRow()] } } },
]
beforeEach(() => {
  vi.useFakeTimers()
  state.auth = reactive({ user: { id: 1, account_role: 'user' }, token: 'one', isDemo: false, displayBalance: 100, fetchMe: async () => {}, updatePoints() {} })
  state.get.mockReset(); state.post.mockReset()
  win = historyGlobals().win
})
afterEach(() => { view?.unmount(); view = null; vi.useRealTimers(); vi.unstubAllGlobals() })
async function mount(page) {
  if (page.component === Dashboard || page.component === Rewards) {
    view = mountHost(withClientRender(page.component, readFileSync(new URL(`./${page.file}.vue`, import.meta.url), 'utf8')), {
      plugins: [createI18n({ legacy: false, locale: 'en', messages }), { install: app => app.directive('reveal', {}) }],
    })
    await flushHistory()
  } else view = await mountHistory(page.component, page.file, 'en', {})
  return view
}

it.each(cases)('$name: delayed skeleton on first load is replaced by real content', async page => {
  const request = pending()
  state.get.mockImplementation(path => path === page.endpoint ? request.promise : Promise.resolve({ data: {} }))
  await mount(page)
  expect(nodes('skeleton-list')).toHaveLength(1)
  expect(nodes('skeleton-shapes')[0].props.style.visibility).toBe('hidden')
  await vi.advanceTimersByTimeAsync(299)
  expect(nodes('skeleton-shapes')[0].props.style.visibility).toBe('hidden')
  await vi.advanceTimersByTimeAsync(1)
  expect(nodes('skeleton-shapes')[0].props.style.visibility).toBe('visible')
  expect(nodes('skeleton-list')[0].props.class).toContain(page.variant)
  expect(nodes('skeleton-item')).toHaveLength(page.count)
  expect(view.text()).toContain(page.label())
  expect(nodes(page.real)).toHaveLength(0)
  request.resolve(page.response); await flushHistory()
  expect(nodes('skeleton-list')).toHaveLength(0)
  expect(nodes(page.real)).toHaveLength(1)
  expect(view.text()).toContain(page.text)
})

it.each(cases)('$name: near-instant results never show a skeleton', async page => {
  state.get.mockImplementation(path => Promise.resolve(path === page.endpoint ? page.response : { data: {} }))
  await mount(page)
  await vi.advanceTimersByTimeAsync(500)
  expect(nodes('skeleton-list')).toHaveLength(0)
  expect(nodes(page.real)).toHaveLength(1)
})

it.each(cases)('$name: refresh retains existing rows without a skeleton', async page => {
  state.get.mockImplementation(path => Promise.resolve(path === page.endpoint ? page.response : { data: {} }))
  await mount(page)
  const request = pending()
  state.get.mockImplementation(path => path === page.endpoint ? request.promise : Promise.resolve({ data: {} }))
  if (page.component === Dashboard) {
    // Home has no refresh action today; exercise its loading/data boundary.
    view.app._instance.setupState.loadingMachines = true
  } else if (page.component === Rewards) {
    // Redeeming refreshes the catalogue while its previous items still exist.
    nodes('reward-card')[0].props.onClick(); await flushHistory()
    state.post.mockResolvedValue({ data: { total_points: 95 } })
    view.find(n => String(n.props.class).includes('redeem-btn')).props.onClick()
  } else win.dispatchEvent(new Event('focus'))
  await flushHistory(); await vi.advanceTimersByTimeAsync(500)
  expect(nodes('skeleton-list')).toHaveLength(0)
  expect(nodes(page.real)).toHaveLength(1)
  request.resolve(page.response); await flushHistory()
})

