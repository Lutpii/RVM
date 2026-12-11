import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Dashboard from './DashboardView.vue'
import StationCard from '@/components/platform/StationCard.vue'
import LocationCard from '@/components/platform/LocationCard.vue'
import Balance from '@/components/platform/PointsCo2Card.vue'
import GpsPrompt from '@/components/GpsPrompt.vue'
import '@/test-utils/materialIcon'

const mocks = vi.hoisted(() => ({ platform: false, get: vi.fn(), map: vi.fn(), remove: vi.fn() }))
vi.mock('@/utils/featureFlags', () => ({ get platformMode() { return mocks.platform }, demoDataLabel: false }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => ({ isDemo: false, displayBalance: 0, user: {}, fetchMe: async () => {} }) }))
vi.mock('@/services/api', () => ({ default: { get: mocks.get } }))
vi.mock('leaflet', () => ({ default: { Icon: { Default: { prototype: {}, mergeOptions() {} } }, map: mocks.map, tileLayer: () => ({ addTo() {} }), marker: () => ({ addTo() {} }) } }))
vi.mock('@/components/cashout/CashOutHomeCard.vue', () => ({ default: { render: () => null } }))
vi.mock('@/components/platform/CarbonSourcesNote.vue', () => ({ default: { render: () => null } }))
vi.mock('vue-router', () => ({ RouterLink: { render: () => null } }))
for (const [component, path] of [[GpsPrompt, '../components/GpsPrompt.vue'], [StationCard, '../components/platform/StationCard.vue'], [LocationCard, '../components/platform/LocationCard.vue'], [Balance, '../components/platform/PointsCo2Card.vue']]) {
  component.render = withClientRender(component, readFileSync(new URL(path, import.meta.url), 'utf8')).render
}
const dashboard = withClientRender(Dashboard, readFileSync(new URL('./DashboardView.vue', import.meta.url), 'utf8'))
let view, permission, changed, success, fail, locate, storage
const settle = async () => { for (let i = 0; i < 8; i++) { await Promise.resolve(); await nextTick() } }
const nodes = cls => view.all().filter(n => n.props.class?.split?.(' ').includes(cls))
const order = () => nodes('station-card').map(n => n.props['data-station-id'])
const original = ['location:1', 'location:2', 'location:3']
const click = async cls => { const button = nodes(cls)[0]; expect(button, cls).toBeTruthy(); button.props.onClick(); await settle() }
const rows = [
  { id: 'location:1', name: 'Far', latitude: 0, longitude: 2 },
  { id: 'location:2', name: 'Pinless', latitude: null, longitude: null },
  { id: 'location:3', name: 'Near', latitude: 0, longitude: 0 },
].map((s, i) => ({ ...s, machines: [{ id: i + 1, name: `Machine ${i}`, machine_code: `RVM-${i}`, status: i === 2 ? 'offline' : 'available', machine_type: 'rvm', bins: {} }] }))
beforeEach(() => {
  vi.clearAllMocks()
  mocks.map.mockImplementation(() => ({ setView() { return this }, remove: mocks.remove, invalidateSize() {} }))
  permission = { state: 'prompt', addEventListener: vi.fn((_, cb) => { changed = cb }), removeEventListener: vi.fn() }
  locate = vi.fn((ok, bad) => { success = ok; fail = bad })
  vi.stubGlobal('navigator', { permissions: { query: vi.fn(async () => permission) }, geolocation: { getCurrentPosition: locate } })
  storage = { setItem: vi.fn(), getItem: vi.fn(), removeItem: vi.fn() }
  vi.stubGlobal('localStorage', storage); vi.stubGlobal('sessionStorage', storage)
})
afterEach(() => { view?.unmount(); view = null; vi.unstubAllGlobals() })
async function mount(platform, locale = 'en') {
  mocks.platform = platform
  mocks.get.mockResolvedValue({ data: platform ? { schema_version: 2, stations: rows } : { machines: rows.map((s, i) => ({ ...s.machines[0], location_id: i + 1, station: { ...s, id: i + 1 } })) } })
  view = mountHost(dashboard, { plugins: [createI18n({ legacy: false, locale, messages }), { install: app => app.directive('reveal', {}) }] })
  await settle()
}
for (const platform of [false, true]) describe(`Home platform=${platform}`, () => {
  it('no_prompt_on_mount', async () => {
    await mount(platform)
    expect(locate).not.toHaveBeenCalled()
    expect(order()).toEqual(original)
    expect(nodes('gps-request')).toHaveLength(1)
    expect(nodes('distance-chip')).toHaveLength(0)
  })
  it('gps_denied_keeps_order_retry', async () => {
    await mount(platform); await click('gps-request')
    fail({ code: 1 }); await settle()
    expect(order()).toEqual(original)
    expect(view.text()).toContain(messages.en.gps.denied)
    expect(nodes('gps-request')[0].props.disabled).toBe(false)
    await click('gps-request')
    expect(locate).toHaveBeenCalledTimes(2)
  })
  it('gps_blocked_keeps_order_and_shows_steps', async () => {
    permission.state = 'denied'
    await mount(platform); await click('gps-request')
    expect(order()).toEqual(original)
    expect(locate).not.toHaveBeenCalled()
    expect(view.text()).toContain(messages.en.gps.blocked)
    for (const browser of ['Chrome', 'Edge', 'iPhone', 'Safari']) expect(view.text()).toContain(browser)
    expect(nodes('gps-help')).toHaveLength(1)
    expect(nodes('gps-request')).toHaveLength(1)
  })
  it('retry_after_dismiss', async () => {
    permission.state = 'denied'
    await mount(platform); await click('gps-request'); await click('gps-dismiss')
    expect(nodes('gps-help')).toHaveLength(0)
    expect(nodes('gps-request')).toHaveLength(1)
    await click('gps-request')
    expect(nodes('gps-help')).toHaveLength(1)
  })
  it('permission_change_retry', async () => {
    permission.state = 'denied'
    await mount(platform); await click('gps-request')
    permission.state = 'granted'; changed(); await settle()
    expect(locate).toHaveBeenCalledTimes(1)
    success({ coords: { latitude: 0, longitude: 0 } }); await settle()
    expect(order()).toEqual(['location:3', 'location:1', 'location:2'])
    expect(nodes('distance-chip').map(n => n.text)).toEqual(['0.0 km', '222.4 km'])
    expect(nodes('nearest-chip')).toHaveLength(1)
    // Availability is independent of distance: an offline station can be nearest.
    expect(view.text()).toContain(messages.en.platform.status.offline)
    await click('location-toggle')
    expect(nodes('directions-btn')[0].props.href).toBe('https://maps.google.com/?q=0,0')
    expect(mocks.get.mock.calls).toEqual(platform ? [['/platform/locations', { params: { schema: 'stations_v2' } }]] : [['/machines']])
    expect(storage.setItem).not.toHaveBeenCalled()
    permission.state = 'denied'; changed(); await settle()
    expect(order()).toEqual(original)
    expect(nodes('distance-chip')).toHaveLength(0)
  })
  it('unavailable_keeps_order', async () => {
    await mount(platform); await click('gps-request')
    fail({ code: 2 }); await settle()
    expect(order()).toEqual(original)
    expect(view.text()).toContain(messages.en.gps.unavailable)
    expect(nodes('gps-request')[0].props.disabled).toBe(false)
  })
  it('browser without geolocation keeps retry and help', async () => {
    navigator.geolocation = undefined
    await mount(platform); await click('gps-request')
    expect(order()).toEqual(original)
    expect(view.text()).toContain(messages.en.gps.unavailable)
    await click('gps-help-toggle')
    expect(nodes('gps-help')).toHaveLength(1)
  })
  it('sorting an expanded station across desktop columns refreshes its map', async () => {
    vi.stubGlobal('window', { matchMedia: () => ({ matches: true, addEventListener() {}, removeEventListener() {} }) })
    await mount(platform); await click('location-toggle')
    expect(mocks.map).toHaveBeenCalledTimes(1)
    await click('gps-request')
    success({ coords: { latitude: 0, longitude: 0 } }); await settle()
    expect(nodes('machine-detail')).toHaveLength(1)
    expect(nodes('directions-btn').map(n => n.props.href)).toContain('https://maps.google.com/?q=0,2')
    expect(mocks.remove).toHaveBeenCalledTimes(1)
    expect(mocks.map).toHaveBeenCalledTimes(2)
  })
  it.each(['en', 'my', 'id'])('localized retry/help (%s)', async locale => {
    permission.state = 'denied'
    await mount(platform, locale); await click('gps-request')
    expect(view.text()).toContain(messages[locale].gps.blocked)
    expect(view.text()).not.toContain('gps.')
  })
})
