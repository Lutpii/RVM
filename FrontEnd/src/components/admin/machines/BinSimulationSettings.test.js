import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Settings from './BinSimulationSettings.vue'

const api = vi.hoisted(() => ({ get: vi.fn(), put: vi.fn() }))
vi.mock('@/services/api', () => ({ default: api }))
const component = withClientRender(Settings, readFileSync(new URL('./BinSimulationSettings.vue', import.meta.url), 'utf8'))
let view
const settle = async () => { for (let i = 0; i < 6; i++) { await Promise.resolve(); await nextTick() } }
const defaults = { aluminum: 0.25, plastic: 0.5, paper: 0.75 }
const field = key => view.find(n => n.type === 'input' && n.props.name === key)
const save = () => view.find(n => n.type === 'button' && n.props.type === 'submit')
const edit = async (key, value) => { field(key).props.onInput({ target: { value } }); await settle() }
async function mount(locale = 'en') {
  view = mountHost(component, { plugins: [createI18n({ legacy: false, locale, messages })] })
  await settle()
}
beforeEach(() => {
  vi.resetAllMocks()
  api.get.mockResolvedValue({ data: { success: true, settings: defaults } })
  api.put.mockImplementation(async (_, payload) => ({ data: { success: true, settings: payload } }))
})
afterEach(() => { view?.unmount(); view = null })

it.each(['en', 'my', 'id'])('loads estimated percent per item and saves all materials (%s)', async locale => {
  await mount(locale)
  expect(field('aluminum')?.props.value).toBe(0.25)
  expect(field('plastic').props.step).toBe('0.01')
  expect(view.text()).toContain(messages[locale].binSimulation.estimated)
  expect(view.text()).toContain(messages[locale].binSimulation.unit)
  expect(save().props.disabled).toBe(true)
  await edit('plastic', '1.25')
  expect(save().props.disabled).toBe(false)
  await view.find(n => n.type === 'form').props.onSubmit({ preventDefault() {} }); await settle()
  expect(field('plastic').props.value).toBe(1.25)
  expect(api.put).toHaveBeenCalledWith('/admin/bin-simulation', { aluminum: 0.25, plastic: 1.25, paper: 0.75 })
  expect(view.text()).toContain(messages[locale].binSimulation.saved)
})

it.each(['', '0', '-1', '100.01', '0.001', 'abc'])('blocks invalid or missing paper value %s', async value => {
  await mount(); await edit('paper', value)
  expect(save().props.disabled).toBe(true)
  expect(view.text()).toContain(messages.en.binSimulation.invalid)
})

it('keeps draft and shows an accessible server error until a retry succeeds', async () => {
  await mount(); await edit('aluminum', '0.6')
  api.put.mockRejectedValueOnce(new Error('offline'))
  await view.find(n => n.type === 'form').props.onSubmit({ preventDefault() {} }); await settle()
  expect(view.find(n => n.props.role === 'alert')?.text).toContain(messages.en.binSimulation.saveFailed)
  expect(field('aluminum').props.value).toBe('0.6')
  expect(save().props.disabled).toBe(false)
})

it('load failure offers retry without an editable fabricated default', async () => {
  api.get.mockRejectedValueOnce(new Error('offline'))
  await mount()
  expect(view.text()).toContain(messages.en.binSimulation.loadFailed)
  expect(field('paper')).toBeUndefined()
  await view.find(n => n.type === 'button').props.onClick(); await settle()
  expect(field('paper').props.value).toBe(0.75)
})
