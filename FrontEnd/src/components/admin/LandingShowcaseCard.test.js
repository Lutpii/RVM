import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Card from './LandingShowcaseCard.vue'

const api = vi.hoisted(() => ({ get: vi.fn(), put: vi.fn() }))
vi.mock('@/services/api', () => ({ default: api }))
const component = withClientRender(Card, readFileSync(new URL('./LandingShowcaseCard.vue', import.meta.url), 'utf8'))
let view
const settle = async () => { for (let i = 0; i < 6; i++) { await Promise.resolve(); await nextTick() } }
const toggle = () => view.find(n => n.type === 'button' && n.props.role === 'switch')
async function mount(locale = 'en') {
  view = mountHost(component, { plugins: [createI18n({ legacy: false, locale, messages })] })
  await settle()
}
beforeEach(() => {
  vi.resetAllMocks()
  api.get.mockResolvedValue({ data: { success: true, showcase: { enabled: false, changed_at: null, changed_by_name: null } } })
  api.put.mockImplementation(async (_, payload) => ({ data: { success: true,
    showcase: { enabled: payload.enabled, changed_at: '2026-12-08T03:00:00+00:00', changed_by_name: 'Admin' } } }))
})
afterEach(() => { view?.unmount(); view = null })

it.each(['en', 'my', 'id'])('switches the showcase on and off with an announced result (%s)', async locale => {
  await mount(locale)
  const text = messages[locale].landingShowcase
  expect(toggle().props['aria-checked']).toBe(false)
  expect(view.text()).toContain(text.neverChanged)
  await toggle().props.onClick(); await settle()
  expect(api.put).toHaveBeenCalledWith('/admin/landing-showcase', { enabled: true })
  expect(toggle().props['aria-checked']).toBe(true)
  expect(view.text()).toContain(text.savedOn)
  expect(view.text()).toContain('Admin')
  await toggle().props.onClick(); await settle()
  expect(api.put).toHaveBeenLastCalledWith('/admin/landing-showcase', { enabled: false })
  expect(view.text()).toContain(text.savedOff)
})

it('a failed save keeps the old state and says so', async () => {
  await mount()
  api.put.mockRejectedValue(new Error('offline'))
  await toggle().props.onClick(); await settle()
  expect(toggle().props['aria-checked']).toBe(false)
  expect(view.text()).toContain(messages.en.landingShowcase.saveFailed)
})

it('a failed load offers a retry instead of a switch', async () => {
  api.get.mockRejectedValue(new Error('offline'))
  await mount()
  expect(toggle()).toBeUndefined()
  expect(view.text()).toContain(messages.en.landingShowcase.loadFailed)
})
