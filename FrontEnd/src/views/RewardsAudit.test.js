import { afterEach, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Rewards from './RewardsView.vue'

const state = vi.hoisted(() => ({ simulated: true, kiosk: false }))
vi.mock('@/services/api', () => ({ isKioskMode: () => state.kiosk, default: { get: async path => {
  if (path.includes('config')) throw new Error('unavailable preview')
  return { data: path.endsWith('reward-items') ? { simulated: state.simulated, reward_items: [
    { id: 1, name: 'Coffee', category: 'drink', points_cost: 10, stock: 8, simulated: state.simulated, is_available: true },
    { id: 2, name: 'Bag', category: 'gift', points_cost: 20, stock: null, simulated: state.simulated, is_available: true },
  ] } : {} }
} } }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => ({ displayBalance: 100 }) }))
vi.mock('vue-router', () => ({ RouterLink: { render: () => null } }))
let w
afterEach(() => { w?.unmount(); vi.unstubAllGlobals(); state.simulated = true; state.kiosk = false })
const tick = async () => { for (let i = 0; i < 8; i++) await nextTick() }
async function mount(locale = 'en') {
  vi.stubGlobal('document', { activeElement: null })
  w = mountHost(withClientRender(Rewards, readFileSync(new URL('./RewardsView.vue', import.meta.url), 'utf8')), {
    plugins: [createI18n({ legacy: false, locale, messages }), { install: app => app.directive('reveal', {}) }],
    onFocus: node => { document.activeElement = node },
  }); await tick(); return w
}
it.each(['en', 'my', 'id'])('catalog classification explains demo stock even without config (%s)', async locale => {
  state.kiosk = true; await mount(locale)
  expect(w.text()).toContain(messages[locale].demoRole.rewardsNote)
  expect(w.text()).toContain(messages[locale].demoRole.rewardStock)
  expect(w.text()).not.toContain(messages[locale].rewards.unlimitedStock)
  const card = w.find(n => n.type === 'button' && n.props.class === 'reward-card')
  expect(card).toBeTruthy()
  await card.props.onClick({ currentTarget: card }); await tick()
  const dialog = w.find(n => n.props.role === 'dialog')
  expect(dialog.props['aria-modal']).toBe('true')
  expect(w.find(n => n.props.id === dialog.props['aria-labelledby']).text).toBe('Coffee')
})
it('real reward catalog hides the unlimited label and keeps demo wording out', async () => {
  state.simulated = false; await mount()
  expect(w.text()).not.toContain(messages.en.rewards.unlimitedStock)
  expect(w.text()).not.toMatch(/demo|simulated/i)
})
it('reward dialog contains Tab, closes on Escape, and restores the selected card', async () => {
  await mount()
  const card = w.find(n => n.type === 'button' && n.props.class === 'reward-card')
  expect(card).toBeTruthy(); document.activeElement = card
  await card.props.onClick({ currentTarget: card }); await tick()
  const dialog = w.find(n => n.props.role === 'dialog')
  expect(document.activeElement?.props.class).toBe('cancel-btn')
  const controls = w.all().filter(n => n.type === 'button' && dialog.contains(n))
  dialog.querySelectorAll = () => controls
  document.activeElement = controls.at(-1)
  const event = { key: 'Tab', preventDefault: vi.fn() }
  for (const handler of [dialog.props.onKeydown].flat()) handler(event)
  expect(event.preventDefault).toHaveBeenCalled(); expect(document.activeElement).toBe(controls[0])
  for (const handler of [dialog.props.onKeydown].flat()) handler({ key: 'Escape', preventDefault() {} })
  await tick(); expect(w.find(n => n.props.role === 'dialog')).toBeUndefined()
  expect(document.activeElement).toBe(card)
})
it('category filters expose their current selection', async () => {
  await mount(); const chip = w.find(n => n.type === 'button' && String(n.props.class).includes('chip active'))
  expect(chip.props['aria-pressed']).toBe(true)
})
