import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { h, nextTick, reactive, ref } from 'vue'
import { createI18n, useI18n } from 'vue-i18n'
import { PhCaretDown, PhCube, PhLeaf, PhMapPin, PhRecycle } from '@phosphor-icons/vue'
import MaterialIcon from '@/components/MaterialIcon.vue'
import { pillTone, statusPill } from '@/utils/platform/machineStatus'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Dashboard from './DashboardView.vue'
import StationCard from '@/components/platform/StationCard.vue'
import LocationCard from '@/components/platform/LocationCard.vue'
import Balance from '@/components/platform/PointsCo2Card.vue'
import '@/test-utils/materialIcon'
import { normalizeDiscovery } from '@/utils/discoveryStations'

const mocks = vi.hoisted(() => ({ platform: false, demo: false, get: vi.fn(), map: vi.fn(), remove: vi.fn(), setView: vi.fn() }))
vi.mock('@/utils/featureFlags', () => ({ get platformMode() { return mocks.platform }, demoDataLabel: true }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => ({ get isDemo() { return mocks.demo }, displayBalance: 18, user: {}, fetchMe: async () => {} }) }))
vi.mock('@/services/api', () => ({ default: { get: mocks.get } }))
vi.mock('leaflet', () => ({ default: {
  Icon: { Default: { prototype: {}, mergeOptions() {} } }, map: mocks.map,
  tileLayer: () => ({ addTo() {} }), marker: () => ({ addTo() {} }),
} }))
vi.mock('@/components/cashout/CashOutHomeCard.vue', () => ({ default: { render: () => null } }))
vi.mock('@/components/platform/CarbonSourcesNote.vue', () => ({ default: { render: () => null } }))
vi.mock('vue-router', () => ({ RouterLink: { render: () => null } }))

for (const [component, path] of [[StationCard, '../components/platform/StationCard.vue'], [LocationCard, '../components/platform/LocationCard.vue'], [Balance, '../components/platform/PointsCo2Card.vue']]) {
  component.render = withClientRender(component, readFileSync(new URL(path, import.meta.url), 'utf8')).render
}
const dashboard = withClientRender(Dashboard, readFileSync(new URL('./DashboardView.vue', import.meta.url), 'utf8'))
const plugins = locale => [createI18n({ legacy: false, locale, messages }), { install: app => app.directive('reveal', {}) }]
const machine = (id, extra = {}) => ({ id, machine_code: `RVM-${id}`, name: `Machine ${id}`, location_name: `Spot ${id}`, machine_type: 'rvm', status: 'available', bins: { aluminum: 20, plastic: 30, paper: 90 }, is_demo: false, ...extra })
const station = (id, machines, extra = {}) => ({ id: `location:${id}`, name: 'Same station name', spot: `Station spot ${id}`, latitude: 0, longitude: 103, machines, ...extra })
const v2 = () => ({ success: true, schema_version: 2, stations: [station(7, [machine(3), machine(1)]), station(8, [machine(2, { machine_type: 'compactor', bins: undefined, fill_level: 83 })])] })
const legacyMachines = () => ({ success: true, machines: [
  { ...machine(3), location_id: 7, station: { id: 7, name: 'Same station name', spot: 'Station spot 7', latitude: 0, longitude: 103 }, latitude: 55, longitude: 66 },
  { ...machine(2), location_id: 8, station: { id: 8, name: 'Same station name', spot: 'Station spot 8', latitude: 2, longitude: 104 } },
  { ...machine(1), location_id: 7, station: { id: 7, name: 'Same station name', spot: 'Station spot 7', latitude: 0, longitude: 103 } },
] })
// Frozen Task-6 v1 envelope: names own cards; numeric place prefixes own locations.
const oldDiscovery = () => ({ success: true, stations: [
  { id: 'Legacy B', name: 'Legacy B', places: [{ id: '8:Legacy B', location: 'Library', latitude: 4.54, longitude: 104.43, machines: [machine(2)] }] },
  { id: 'Legacy A', name: 'Legacy A', places: [
    { id: '7:Legacy A', location: 'Lobby', latitude: 1.25, longitude: 101.25, machines: [machine(3), machine(4)] },
    { id: '8:Legacy A', location: 'Library', latitude: 4.54, longitude: 104.43, machines: [machine(1)] },
  ] },
] })
let view
const nodes = cls => view.all().filter(n => n.props.class?.split?.(' ').includes(cls))
async function settle() { for (let i = 0; i < 5; i++) { await Promise.resolve(); await nextTick() } }
async function mount(payload, platform = false, locale = 'en') {
  mocks.platform = platform
  mocks.get.mockResolvedValue({ data: payload })
  view = mountHost(dashboard, { plugins: plugins(locale) })
  await settle()
  return view
}
async function toggle(index = 0) {
  nodes('location-toggle')[index].props.onClick()
  await settle()
}
beforeEach(() => {
  vi.clearAllMocks()
  mocks.demo = false
  mocks.map.mockReturnValue({ setView: mocks.setView.mockReturnThis(), remove: mocks.remove, invalidateSize() {} })
})
afterEach(() => { view?.unmount(); view = null; vi.useRealTimers(); vi.unstubAllGlobals() })

it('legacy_home_groups_stations', async () => {
  await mount(legacyMachines())
  expect(mocks.get).toHaveBeenCalledWith('/machines')
  expect(nodes('station-card')).toHaveLength(2)
  expect(nodes('station-card').map(n => n.props['data-station-id'])).toEqual(['location:7', 'location:8'])
  expect(nodes('location-card').map(n => n.props['data-machine-id'])).toEqual([3, 1, 2])
  await toggle()
  expect(nodes('machine-detail')).toHaveLength(1)
  expect(view.text()).toContain('90%')
  expect(mocks.setView).toHaveBeenCalledWith([0, 103], 16)
  expect(nodes('directions-btn')[0].props.href).toBe('https://maps.google.com/?q=0,103')
  await toggle()
  expect(nodes('machine-detail')).toHaveLength(0)
  expect(mocks.remove).toHaveBeenCalledOnce()
})

it('platform_home_uses_machines_not_places', async () => {
  await mount(v2(), true)
  expect(mocks.get).toHaveBeenCalledWith('/platform/locations', { params: { schema: 'stations_v2' } })
  expect(nodes('station-card')).toHaveLength(2)
  expect(nodes('location-card').map(n => n.props['data-machine-id'])).toEqual([3, 1, 2])
  await toggle(2)
  expect(view.text()).toContain('83%')
  expect(nodes('machine-detail')).toHaveLength(1)
  await toggle(0)
  expect(nodes('machine-detail')).toHaveLength(1)
  expect(nodes('location-toggle').map(n => n.props['aria-expanded'])).toEqual([true, false, false])
})

it.each(['en', 'my', 'id'])('title_spot_rows_render (%s)', async locale => {
  await mount(v2(), true, locale)
  expect(view.text()).toContain('Station spot 7')
  expect(view.text()).toContain('Machine 3')
  expect(view.text()).toContain('Spot 3')
  expect(view.text()).not.toContain('RVM-3') // machine codes are hidden on the user Home
  expect(view.text()).toContain(messages[locale].platform.machine.rvm)
  expect(view.text()).toContain(messages[locale].platform.machine.compactor)
  expect(view.text()).toContain(messages[locale].platform.status.available)
  expect(view.text()).not.toContain('platform.machineCount')
})

it.each([false, true])('unmapped_unpinned_hide_directions (%s)', async platform => {
  const rows = [
    station(7, [machine(1, { latitude: 1, longitude: 2 })], { latitude: null, longitude: null }),
    { ...station(9, [machine(2, { latitude: 3, longitude: 4 })]), id: 'unassigned:2', latitude: null, longitude: null },
  ]
  const payload = platform ? { schema_version: 2, stations: rows } : { machines: [
    { ...machine(1), location_id: 7, station: { id: 7, name: 'Pinless', latitude: null, longitude: null }, latitude: 1, longitude: 2 },
    { ...machine(2), location_id: null, station: null, latitude: 3, longitude: 4 },
  ] }
  await mount(payload, platform)
  for (let i = 0; i < 2; i++) {
    await toggle(i)
    expect(nodes('directions-btn')).toHaveLength(0)
    expect(view.text()).toContain(messages.en.dashboard.locationNotSet)
  }
  expect(mocks.map).not.toHaveBeenCalled()
})

it.each([false, true])('new_client_old_server_discovery_mounts (%s)', async platform => {
  const payload = platform ? oldDiscovery() : { success: true, machines: [
    { id: 2, machine_code: 'OLD-2', name: 'Legacy RVM', location_name: 'Lobby', status: 'active', latitude: 1, longitude: 2, aluminum_level: 25, plastic_level: 50, paper_level: 75 },
    { id: 1, machine_code: 'OLD-1', name: 'Legacy RVM', location_name: 'Lobby', status: 'active', latitude: 1, longitude: 2, aluminum_level: 10, plastic_level: 20, paper_level: 30 },
  ] }
  await mount(payload, platform)
  expect(nodes('station-card').map(n => n.props['data-station-id'])).toEqual(platform ? ['location:8', 'location:7'] : ['unassigned:2', 'unassigned:1'])
  expect(nodes('location-card').map(n => n.props['data-machine-id'])).toEqual(platform ? [2, 1, 3, 4] : [2, 1])
  await toggle()
  expect(nodes('machine-detail')).toHaveLength(1)
  if (!platform) expect(view.text()).toContain('75%')
  expect(nodes('directions-btn')).toHaveLength(0)
  expect(mocks.map).not.toHaveBeenCalled()
  expect(nodes('simulation-chip')).toHaveLength(0)
  await toggle()
  expect(nodes('machine-detail')).toHaveLength(0)
})

it.each([false, true])('audience rows/actions preserve only server-visible machines (%s)', async platform => {
  mocks.demo = true
  const visible = [machine(4), machine(5, { is_demo: true })]
  await mount(platform ? { schema_version: 2, stations: [station(7, visible)] } : { machines: visible.map(m => ({ ...m, location_id: 7, station: { id: 7, name: 'Shared' } })) }, platform)
  expect(nodes('location-card').map(n => n.props['data-machine-id'])).toEqual([4, 5])
  expect(view.text()).not.toContain('RVM-6')
  expect(nodes('simulation-chip')).toHaveLength(1)
  await toggle(1)
  expect(nodes('machine-detail')).toHaveLength(1)
  expect(nodes('simulation-chip')).toHaveLength(2)
})

it('v1 identity validates numeric prefixes and never merges equal display names', async () => {
  const places = ['7:A', '8:A', 'oops:A', '9junk:A', '-1:A', '1.5:A', '9e2:A', '9007199254740992:A'].map((id, i) => ({ id, location: 'Same', latitude: 1, longitude: 2, machines: [machine(i + 1)] }))
  await mount({ stations: [{ id: 'Name', name: 'Name', places }] }, true)
  expect(nodes('station-card')).toHaveLength(8)
  const ids = nodes('station-card').map(n => n.props['data-station-id'])
  expect(ids.slice(0, 2)).toEqual(['location:7', 'location:8'])
  expect(new Set(ids).size).toBe(8)
  await toggle(2)
  expect(nodes('directions-btn')).toHaveLength(0)
})

it('legacy heartbeat state still ages while Home stays open', async () => {
  vi.useFakeTimers()
  vi.setSystemTime(new Date('2026-12-03T04:00:00Z'))
  await mount({ machines: [machine(1, { status: 'active', bins: { plastic: 10 }, last_seen_at: '2026-12-03T03:57:10Z' })] })
  expect(nodes('status-pill')[0].text).toBe(messages.en.platform.status.available)
  await vi.advanceTimersByTimeAsync(30000)
  await settle()
  expect(nodes('status-pill')[0].text).toBe(messages.en.platform.status.offline)
})

it('normalizer reports schema versions and preserves server arrays without mutation', () => {
  const payload = v2()
  const original = structuredClone(payload)
  expect(normalizeDiscovery(payload)).toMatchObject({ schemaVersion: 2, stations: [{ id: 'location:7', latitude: 0, longitude: 103 }, { id: 'location:8' }] })
  expect(payload).toEqual(original)
  expect(normalizeDiscovery(oldDiscovery()).schemaVersion).toBe(1)
  expect(normalizeDiscovery(legacyMachines()).schemaVersion).toBe(1)
  expect(normalizeDiscovery()).toEqual({ schemaVersion: 1, stations: [] })
})

it.each([false, true])('empty and failed discovery retain translated feedback (%s)', async platform => {
  await mount(platform ? { schema_version: 2, stations: [] } : { machines: [] }, platform)
  expect(view.text()).toContain(messages.en.platform.locationsEmpty)
  view.unmount()
  mocks.get.mockRejectedValue(new Error('Unavailable'))
  view = mountHost(dashboard, { plugins: plugins('en') })
  await settle()
  expect(view.text()).toContain(messages.en.platform.locationsError)
  expect(nodes('station-card')).toHaveLength(0)
})

it('desktop columns keep stations intact and switch back to one column', async () => {
  const change = vi.fn()
  const remove = vi.fn()
  vi.stubGlobal('window', { matchMedia: () => ({ matches: true, addEventListener: change, removeEventListener: remove }) })
  await mount(v2(), true)
  expect(nodes('platform-column')).toHaveLength(2)
  expect(nodes('station-card')).toHaveLength(2)
  const onChange = change.mock.calls[0][1]
  onChange({ matches: false })
  await settle()
  expect(nodes('platform-column')).toHaveLength(1)
  expect(nodes('location-card').map(n => n.props['data-machine-id'])).toEqual([3, 1, 2])
  view.unmount(); view = null
  expect(remove).toHaveBeenCalledWith('change', onChange)
})

it.each([false, true])('station pins alone control navigation and validate complete coordinates (%s)', async platform => {
  const source = station(7, [machine(1)], { latitude: '0', longitude: '0' })
  await mount(platform ? { schema_version: 2, stations: [source] } : { machines: [{ ...machine(1), location_id: 7, station: { ...source, id: 7 } }] }, platform)
  await toggle()
  expect(nodes('directions-btn')[0].props.href).toBe('https://maps.google.com/?q=0,0')
  expect(nodes('directions-btn')[0].props.rel).toBe('noopener noreferrer')
  expect(mocks.setView).toHaveBeenCalledWith([0, 0], 16)
  for (const [latitude, longitude] of [[null, 103], [0, null], [91, 103], [0, 181], ['', 103], ['bad', 103]]) {
    expect(normalizeDiscovery({ schema_version: 2, stations: [{ ...source, latitude, longitude }] }).stations[0]).toMatchObject({ latitude: null, longitude: null })
  }
})

it('renaming a station retains its card, disclosure button and expansion', async () => {
  const row = reactive(station(7, [machine(1)]))
  const expandedId = ref(null)
  view = mountHost({ render: () => h(StationCard, { key: row.id, station: row, expandedId: expandedId.value,
    onToggle: machine => { expandedId.value = machine.id; row.name = 'Renamed station' },
  }) }, { plugins: plugins('en') })
  const article = nodes('station-card')[0]
  const button = nodes('location-toggle')[0]
  await toggle()
  expect(nodes('station-card')[0]).toBe(article)
  expect(nodes('location-toggle')[0]).toBe(button)
  expect(button.props['aria-expanded']).toBe(true)
  expect(view.text()).toContain('Renamed station')
})

// Frozen pre-Task-7 templates: keep these places readers independent of production edits.
const oldStationSource = `<template>
  <!-- One card per station name ("RVM UMPSA Gambang"); each place it has
       (Main Lobby, Library, ...) is a section inside that opens on tap. -->
  <article class="station-card">
    <header class="station-head">
      <h4 class="station-name">{{ station.name }}</h4>
      <span class="station-count">{{ t('platform.placeCount', { n: station.places.length }, station.places.length) }}</span>
    </header>
    <LocationCard v-for="place in station.places" :key="place.id" :location="place"
      :expanded="expandedId === place.id" @toggle="$emit('toggle', place)">
      <slot :place="place" />
    </LocationCard>
  </article>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import LocationCard from './LocationCard.vue'

defineProps({ station: { type: Object, required: true }, expandedId: { type: String, default: null } })
defineEmits(['toggle'])
const { t } = useI18n()
</script>`
const oldLocationSource = `<template>
  <!-- One place of a station (inside StationCard): its machines, and on tap
       their bars plus the map slot. -->
  <section class="location-card">
    <button class="location-toggle" type="button" :aria-expanded="expanded" @click="$emit('toggle')">
      <span class="location-heading">
        <span class="place-name"><PhMapPin :size="15" weight="bold" aria-hidden="true" /> {{ location.location }}</span>
        <PhCaretDown :class="{ turned: expanded }" :size="16" weight="bold" aria-hidden="true" />
      </span>
      <span v-for="machine in location.machines" :key="machine.id" class="location-machine">
        <span class="machine-name">
          <component :is="icons[machine.machine_type]" :size="17" weight="regular" aria-hidden="true" />
          {{ t('platform.machine.' + machine.machine_type) }}
          <span v-if="machine.is_demo" class="simulation-chip">{{ t('platform.simulated') }}</span>
        </span>
        <span class="status-pill" :class="'tone-' + pillTone(statusPill(machine))">{{ t('platform.status.' + statusPill(machine)) }}</span>
      </span>
    </button>

    <div v-if="expanded" class="location-details">
      <section v-for="machine in location.machines" :key="machine.id" class="machine-detail">
        <strong>{{ t('platform.machine.' + machine.machine_type) }}</strong>
        <span v-if="machine.is_demo" class="simulation-chip">{{ t('platform.simulated') }}</span>
        <div v-for="(level, bin) in machine.bins || { fill: machine.fill_level }" :key="bin" class="bin-level">
          <label :for="'level-' + machine.id + '-' + bin"><MaterialIcon :material="bin" size="sm" /> {{ t(bin === 'fill' ? 'platform.fillLevel' : 'session.' + bin) }}</label>
          <progress :id="'level-' + machine.id + '-' + bin" :value="level" max="100" :class="'tone-' + levelTone(level)" />
          <span>{{ level }}%</span>
        </div>
      </section>
      <slot />
    </div>
  </section>
</template>

<script setup>
import MaterialIcon from '@/components/MaterialIcon.vue'
import { PhCaretDown, PhCube, PhLeaf, PhMapPin, PhRecycle } from '@phosphor-icons/vue'
import { useI18n } from 'vue-i18n'
import { pillTone, statusPill } from '@/utils/platform/machineStatus'

defineProps({ location: { type: Object, required: true }, expanded: Boolean })
defineEmits(['toggle'])
const { t } = useI18n()
const icons = { rvm: PhRecycle, compactor: PhCube, composter: PhLeaf }
const levelTone = level => level >= 90 ? 'bad' : level >= 80 ? 'warn' : 'ok'
</script>`

it('old_client_new_server_places_reader_mounts', async () => {
  const frozenLocation = withClientRender({ props: ['location', 'expanded'], emits: ['toggle'], setup: () => ({
    t: useI18n().t, MaterialIcon, PhCaretDown, PhMapPin, pillTone, statusPill,
    icons: { rvm: PhRecycle, compactor: PhCube, composter: PhLeaf },
    levelTone: level => level >= 90 ? 'bad' : level >= 80 ? 'warn' : 'ok',
  }) }, oldLocationSource)
  const frozenStation = withClientRender({ props: ['station', 'expandedId'], emits: ['toggle'],
    setup: () => ({ t: useI18n().t, LocationCard: frozenLocation }),
  }, oldStationSource)
  const payload = oldDiscovery()
  const expandedId = ref(null)
  // Frozen Home's places flattening and place-ID toggle/slot contract.
  const places = payload.stations.flatMap(s => s.places)
  view = mountHost({ render: () => h('main', payload.stations.map(station => h(frozenStation, {
    station, key: station.id, expandedId: expandedId.value,
    onToggle: place => { expandedId.value = expandedId.value === place.id ? null : place.id },
  }, { default: ({ place }) => h('a', { href: `https://maps.google.com/?q=${place.latitude},${place.longitude}` }, 'Directions') }))) }, { plugins: plugins('en') })
  expect(places.map(p => p.id)).toEqual(['8:Legacy B', '7:Legacy A', '8:Legacy A'])
  expect(nodes('station-count').map(n => n.text)).toEqual(['1 location', '2 locations'])
  await toggle(1)
  expect(nodes('machine-detail')).toHaveLength(2)
  expect(view.all().filter(n => n.type === 'progress')).toHaveLength(6)
  expect(view.find(n => n.type === 'a').props.href).toBe('https://maps.google.com/?q=1.25,101.25')
  await toggle(1)
  expect(nodes('machine-detail')).toHaveLength(0)
})
