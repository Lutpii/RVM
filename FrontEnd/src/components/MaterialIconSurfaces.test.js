import { afterEach, expect, it, vi } from 'vitest'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createI18n } from 'vue-i18n'
import { messages } from '@/locales'
import MachineRow from './admin/machines/MachineRow.vue'
import MachineDetailPanel from './admin/machines/MachineDetailPanel.vue'
import LocationCard from './platform/LocationCard.vue'
import CarbonSourcesNote from './platform/CarbonSourcesNote.vue'
import PlatformMachineDashboard from './admin/platform/PlatformMachineDashboard.vue'
import { MATERIAL_COLORS } from '@/utils/materialColors'

const charts = vi.hoisted(() => ({ donut: null }))
vi.mock('vue-chartjs', () => ({
  Bar: { render: () => null },
  Doughnut: { props: ['data', 'options'], setup(props) { charts.donut = props.data; return () => null } },
}))
vi.mock('@/services/api', () => ({ default: { get: async () => ({ data: {} }) } }))
afterEach(() => vi.unstubAllGlobals())
const row = { type: 'rvm', status: 'online', machine: { id: 1, machine_code: 'TEST', aluminum_level: 80 }, fullestBin: { material: 'aluminum', level: 80 } }
async function render(component, props, prepare) {
  vi.stubGlobal('window', { location: { origin: 'http://localhost' } })
  vi.stubGlobal('document', { body: { style: {} }, addEventListener() {} })
  const app = createSSRApp(component, props)
  app.use(createI18n({ legacy: false, locale: 'en', messages }))
  if (prepare) app.mixin({ created() { if (this.$.type.__name === component.__name) prepare(this.$.setupState) } })
  return renderToString(app)
}
it('machine row shows the fullest material icon beside its text', async () => {
  expect(await render(MachineRow, { row })).toContain('data-material-icon="aluminum"')
})
it('machine detail bins show the shared icons', async () => {
  const html = await render(MachineDetailPanel, { row, open: true })
  for (const material of ['aluminum', 'plastic', 'paper']) expect(html).toContain(`data-material-icon="${material}"`)
})
it('platform bin labels show material icons and leave generic fill alone', async () => {
  const html = await render(LocationCard, { expanded: true, location: { location: 'Test', machines: [
    { id: 1, machine_type: 'rvm', bins: { aluminum: 10, plastic: 20 } },
    { id: 2, machine_type: 'composter', fill_level: 10 },
  ] } })
  for (const material of ['aluminum', 'plastic']) expect(html).toContain(`data-material-icon="${material}"`)
  expect(html).not.toContain('data-material-icon="fill"')
})
it('a full RVM shows one Full pill, not the status and capacity pills twice', async () => {
  const machine = { id: 1, machine_type: 'rvm', status: 'active', last_heartbeat_at: new Date().toISOString(), bins: { aluminum: 100, plastic: 20, paper: 10 } }
  const html = await render(LocationCard, { expanded: false, location: { location: 'Test', machines: [machine] } })
  expect(html.match(/status-pill"/g)).toHaveLength(1)
  expect(html).toContain('>Full<')
})
it('carbon source materials include a food waste icon', async () => {
  const html = await render(CarbonSourcesNote, {}, state => { state.sources = { food_waste: { kg_co2e_per_kg: 0.44, reference: 'Test' }, paper: { reference: 'Test' } } })
  for (const material of ['food_waste', 'paper']) expect(html).toContain(`data-material-icon="${material}"`)
})
it('compactor material chart uses the same material palette as the RVM charts', async () => {
  charts.donut = null
  await render(PlatformMachineDashboard, { type: 'compactor', fields: [], scope: 'all' }, state => {
    state.machines = []
    state.recent = [{ plastic_count: 2, aluminum_count: 1, non_target_count: 1 }]
  })
  expect(charts.donut.datasets[0].backgroundColor.slice(0, 2)).toEqual([MATERIAL_COLORS.plastic, MATERIAL_COLORS.aluminum])
})
it('composter food total uses the food waste material icon', async () => {
  const html = await render(PlatformMachineDashboard, { type: 'composter', fields: [], scope: 'all' }, state => { state.machines = [] })
  expect(html).toContain('data-material-icon="food_waste"')
})
