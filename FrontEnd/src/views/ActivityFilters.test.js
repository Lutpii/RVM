import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { flushHistory, historyGlobals, nodeText, setHistoryField } from '@/test-utils/historyHost'
import { messages } from '@/locales'
import Activity from './ActivityView.vue'
import '@/test-utils/materialIcon'

const state = vi.hoisted(() => ({ auth: null, kiosk: false, get: vi.fn() }))
vi.mock('@/services/api', () => ({ isKioskMode: () => state.kiosk, default: { get: (...args) => state.get(...args) } }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => state.auth }))
vi.mock('@/components/DemoDataBadge.vue', async () => ({ default: (await import('vue')).defineComponent({ render: () => null }) }))

let w, win, doc, media
const button = attr => w.find(n => n.type === 'button' && n.props[attr] !== undefined)
const chip = which => button(`data-${which}-chip`)
const option = (attr, value) => w.find(n => n.type === 'button' && n.props[attr] === value)
const dialog = () => w.find(n => n.props.role === 'dialog')
const params = () => state.get.mock.calls.at(-1)[1].params
async function click(n) {
  expect(n).toBeTruthy()
  // The browser submits the parent form when its Apply button is activated.
  if (n.props.type === 'submit') n.parent.props.onSubmit(new Event('submit', { cancelable: true }))
  else n.props.onClick(new Event('click', { cancelable: true }))
  await flushHistory()
}
async function open(which) { await click(chip(which)) }
async function preset(value) { await open('date'); await click(option('data-range', value)) }
async function kind(value) { await open('type'); await click(option('data-kind', value)) }
async function custom(from, to) {
  await open('date'); await click(button('data-pick-dates'))
  await setHistoryField(w, 'history-from', from); await setHistoryField(w, 'history-to', to)
}
async function mount(locale = 'en') {
  w = mountHost(withClientRender(Activity, readFileSync(new URL('./ActivityView.vue', import.meta.url), 'utf8')), {
    plugins: [createI18n({ legacy: false, locale, fallbackLocale: false, messages })],
    onFocus: node => { doc.activeElement = node },
  })
  await flushHistory()
}
beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] })
  // UTC still says 11 Dec; MYT is already 12 Dec. This catches local/UTC boundaries.
  vi.setSystemTime(new Date('2026-12-11T16:30:00Z'))
  state.kiosk = false; state.auth = reactive({ user: { id: 1, account_role: 'user' }, token: 'one', isDemo: false })
  state.get.mockReset().mockResolvedValue({ data: { success: true, events: [], next_cursor: null } })
  ;({ win, doc } = historyGlobals())
  media = new EventTarget(); media.matches = true
  win.matchMedia = () => media
  doc.body = { style: { overflow: 'auto' } }
})
afterEach(() => { w?.unmount(); w = null; vi.useRealTimers(); vi.unstubAllGlobals() })

it('defaults to exactly two chips and sends no material', async () => {
  await mount()
  expect(nodeText(chip('date'))).toContain('All time'); expect(nodeText(chip('type'))).toContain('All types')
  expect(w.all().filter(n => n.props['aria-haspopup'] === 'dialog')).toHaveLength(2)
  expect(chip('date').props['aria-expanded']).toBe(false)
  expect(params()).toEqual({ kind: 'all' })
  expect(w.find(n => n.props.role === 'tablist' || n.props.role === 'tab' || n.type === 'select')).toBeUndefined()
  expect(w.find(n => n.props['data-material-icon'])).toBeUndefined()
})

it.each([
  ['7d', 'Last 7 days', '2026-12-06', '2026-12-12'],
  ['30d', 'Last 30 days', '2026-11-13', '2026-12-12'],
  ['month', 'This month', '2026-12-01', '2026-12-12'],
])('the %s preset applies MYT bounds immediately and closes', async (value, label, from, to) => {
  await mount(); await preset(value)
  expect(params()).toEqual({ kind: 'all', from, to })
  expect(nodeText(chip('date'))).toContain(label); expect(dialog()).toBeUndefined()
  expect(chip('date').parent.props.class).toContain('active')
  await open('date')
  expect(option('data-range', value).props['aria-pressed']).toBe(true)
  expect(option('data-range', value).children.some(n => n.props['data-selected-check'] !== undefined)).toBe(true)
  await click(option('data-range', 'all'))
  expect(params()).toEqual({ kind: 'all' }); expect(nodeText(chip('date'))).toContain('All time')
  expect(chip('date').parent.props.class).not.toContain('active')
})

it('This month crosses the year boundary in MYT', async () => {
  vi.setSystemTime(new Date('2026-12-31T16:01:00Z'))
  await mount(); await preset('month')
  expect(params()).toEqual({ kind: 'all', from: '2027-01-01', to: '2027-01-01' })
})

it('date options follow the approved order and custom inputs only appear after Pick dates', async () => {
  await mount(); await open('date')
  const options = w.all().filter(n => n.type === 'button' && n.props['aria-pressed'] !== undefined)
  expect(options.map(n => nodeText(n.children.find(child => child.type === 'span')).trim())).toEqual(['All time', 'Last 7 days', 'Last 30 days', 'This month', 'Pick dates…'])
  expect(w.find(n => n.type === 'input')).toBeUndefined()
  await click(button('data-pick-dates'))
  expect(w.find(n => n.props.id === 'history-from')).toBeTruthy()
  expect(w.text()).toContain(messages.en.rewardHistory.mytDates)
})

it('Pick dates validates drafts inline, applies once and shows a localized short range', async () => {
  await mount(); await custom('2026-12-13', '2026-12-12')
  expect(state.get).toHaveBeenCalledTimes(1)
  expect(nodeText(w.find(n => n.props.role === 'alert'))).toContain(messages.en.rewardHistory.invalidRange)
  await click(button('data-apply-dates')); expect(dialog()).toBeTruthy(); expect(state.get).toHaveBeenCalledTimes(1)
  await setHistoryField(w, 'history-from', '2026-12-01')
  await click(button('data-apply-dates'))
  expect(params()).toEqual({ kind: 'all', from: '2026-12-01', to: '2026-12-12' })
  expect(state.get).toHaveBeenCalledTimes(2); expect(dialog()).toBeUndefined()
  expect(nodeText(chip('date'))).toContain('1 Dec – 12 Dec')
  await open('date'); expect(button('data-pick-dates').props['aria-pressed']).toBe(true)
})

it('closing custom edits without Apply keeps the committed date filter', async () => {
  await mount(); await preset('30d'); await custom('2026-12-02', '2026-12-03')
  const calls = state.get.mock.calls.length
  doc.dispatchEvent(new KeyboardEventForHost('Escape')); await flushHistory()
  expect(state.get).toHaveBeenCalledTimes(calls); expect(nodeText(chip('date'))).toContain('Last 30 days')
  await open('date'); await click(button('data-pick-dates'))
  expect(w.find(n => n.props.id === 'history-from').props.value).toBe('2026-11-13')
})

it.each([['all', 'All types'], ['recycling', 'Recycling'], ['redemption', 'Vouchers'], ['cashout', 'Cash-out'], ['adjustment', 'Point adjustments']])('type %s applies its kind without material', async (value, label) => {
  await mount(); await kind(value)
  expect(params()).toEqual({ kind: value }); expect(nodeText(chip('type'))).toContain(label); expect(dialog()).toBeUndefined()
  await open('type'); expect(option('data-kind', value).props['aria-pressed']).toBe(true)
  expect(option('data-kind', 'rewards')).toBeUndefined()
})

it('type order matches the mockup and cash-out is hidden in kiosk', async () => {
  await mount(); await open('type')
  expect(w.all().filter(n => n.props['data-kind']).map(n => n.props['data-kind'])).toEqual(['all', 'recycling', 'redemption', 'cashout', 'adjustment'])
  await click(option('data-kind', 'cashout'))
  state.kiosk = true; state.auth.user = { id: 2, account_role: 'user' }; await flushHistory()
  expect(params()).toEqual({ kind: 'all' }); await open('type')
  expect(option('data-kind', 'cashout')).toBeUndefined()
})

it('each inline remove button resets only its own filter', async () => {
  await mount(); await preset('30d'); await kind('recycling')
  const remove = label => w.find(n => n.type === 'button' && n.props['aria-label'] === `Remove filter: ${label}`)
  expect(remove('Last 30 days').parent).toBe(chip('date').parent)
  expect(remove('Last 30 days').parent.type).not.toBe('button')
  await click(remove('Last 30 days')); expect(params()).toEqual({ kind: 'recycling' })
  await preset('month'); await click(remove('Recycling'))
  expect(params()).toEqual({ kind: 'all', from: '2026-12-01', to: '2026-12-12' })
})

it('the only Clear filters action is in no-match and resets both chips', async () => {
  await mount(); await preset('7d'); await kind('adjustment')
  const clear = w.all().filter(n => n.type === 'button' && nodeText(n).trim() === 'Clear filters')
  expect(clear).toHaveLength(1); expect(w.text()).toContain(messages.en.activity.noMatch)
  await click(clear[0]); expect(params()).toEqual({ kind: 'all' })
  expect(nodeText(chip('date'))).toContain('All time'); expect(nodeText(chip('type'))).toContain('All types')
})

class KeyboardEventForHost extends Event {
  constructor(key, extra = {}) { super('keydown', { cancelable: true }); this.key = key; Object.assign(this, extra) }
}
it('phone dialog is labelled/modal, receives focus, traps Tab, and Escape restores the chip', async () => {
  await mount(); const trigger = chip('date'); await open('date')
  expect(trigger.props['aria-expanded']).toBe(true)
  expect(dialog().props['aria-modal']).toBe(true)
  const heading = w.find(n => n.props.id === dialog().props['aria-labelledby'])
  expect(doc.activeElement).toBe(heading)
  const options = w.all().filter(n => n.type === 'button' && dialog().contains(n))
  dialog().querySelectorAll = () => options
  doc.activeElement = options.at(-1)
  doc.dispatchEvent(new KeyboardEventForHost('Tab')); expect(doc.activeElement).toBe(options[0])
  doc.dispatchEvent(new KeyboardEventForHost('Tab', { shiftKey: true })); expect(doc.activeElement).toBe(options.at(-1))
  doc.dispatchEvent(new KeyboardEventForHost('Escape')); await flushHistory()
  expect(dialog()).toBeUndefined(); expect(doc.activeElement).toBe(trigger); expect(trigger.props['aria-expanded']).toBe(false)
  expect(doc.body.style.overflow).toBe('auto')
})

it('desktop popover is not modal; scrim closes it and returns focus', async () => {
  media.matches = false; await mount(); const trigger = chip('type'); await open('type')
  expect(dialog().props['aria-modal']).toBeUndefined()
  expect(doc.body.style.overflow).toBe('auto')
  await click(w.find(n => n.props['data-filter-scrim'] !== undefined))
  expect(dialog()).toBeUndefined(); expect(doc.activeElement).toBe(trigger)
})

it.each(['en', 'my', 'id', 'zh-Hans', 'ta'])('new filter copy and custom dates render without fallback (%s)', async locale => {
  await mount(locale); await open('date'); await click(button('data-pick-dates'))
  expect(w.text()).not.toMatch(/activity\.filter\.|rewardHistory\./)
  for (const key of ['allTypes', 'thisMonth', 'pickDates', 'apply']) expect(messages[locale].activity.filter[key]).toBeTruthy()
  await setHistoryField(w, 'history-from', '2026-12-01'); await setHistoryField(w, 'history-to', '2026-12-12')
  await click(button('data-apply-dates'))
  expect(nodeText(chip('date'))).not.toContain('2026-12-01')
})
