import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { reactive, nextTick, defineComponent, h } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { parse, compileStyle } from '@vue/compiler-sfc'
import postcss from 'postcss'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Rewards from './RewardsView.vue'

const state = vi.hoisted(() => ({ auth: null, kiosk: false, items: [], get: vi.fn(), post: vi.fn() }))
vi.mock('@/services/api', () => ({ isKioskMode: () => state.kiosk, default: { get: (...args) => state.get(...args), post: (...args) => state.post(...args) } }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => state.auth }))
vi.mock('vue-router', () => ({ RouterLink: defineComponent({ props: ['to'], setup: (p, { slots }) => () => h('a', { href: p.to }, slots.default?.()) }) }))
let view
const nodes = cls => view.all().filter(n => String(n.props.class || '').split(' ').includes(cls))
const within = (parent, predicate) => view.all().find(n => parent.contains(n) && predicate(n))
const text = parent => view.all().filter(n => parent.contains(n) && n.type !== '#comment').map(n => n.text).join(' ')
const flush = async () => { for (let i = 0; i < 10; i++) await nextTick() }
const reward = overrides => ({ id: 1, name: 'Coffee', category: 'Food', points_cost: 2000, stock: 20, is_available: true, ...overrides })
beforeEach(() => {
  state.kiosk = false
  state.items = [reward()]
  state.auth = reactive({ user: { id: 1 }, token: 'one', isDemo: false, displayBalance: 1500 })
  state.post.mockReset()
  state.get.mockReset().mockImplementation(async path => ({ data: path.includes('config')
    ? { settings: { points_per_unit: 100, rm_per_unit: 1 }, simulated: false }
    : { reward_items: state.items } }))
})
afterEach(() => { view?.unmount(); view = null; vi.unstubAllGlobals() })
async function mount(locale = 'en') {
  view = mountHost(withClientRender(Rewards, readFileSync(new URL('./RewardsView.vue', import.meta.url), 'utf8')), {
    plugins: [createI18n({ legacy: false, locale, messages }), { install: app => app.directive('reveal', {}) }],
  })
  await flush()
}

it('shows the points badge, formatted balance, RM preview and both existing links in the strip', async () => {
  await mount()
  const strip = nodes('balance-card')[0]
  expect(within(strip, n => n.props['data-rewards-balance'] != null).text).toBe('1,500 pts')
  expect(text(strip)).toContain('≈ RM 15.00')
  expect(nodes('balance-badge')).toHaveLength(1)
  expect(within(strip, n => n.props.href === '/cash-out')).toBeTruthy()
  expect(within(strip, n => n.props.href === '/rewards/vouchers/history')).toBeTruthy()
})
it('keeps vouchers available and omits cash-out and its preview request in kiosk mode', async () => {
  state.kiosk = true; await mount()
  expect(view.find(n => n.props.href === '/cash-out')).toBeUndefined()
  expect(view.find(n => n.props.href === '/rewards/vouchers/history')).toBeTruthy()
  expect(state.get).not.toHaveBeenCalledWith('/user/cash-out/config')
})
it('uses the image inside the short band and keeps the stock pill in that band', async () => {
  state.items = [reward({ image_url: '/coffee.webp' })]; await mount()
  const band = nodes('reward-band')[0]
  expect(band).toBeTruthy()
  expect(within(band, n => n.type === 'img').props.src).toBe('/coffee.webp')
  expect(within(band, n => String(n.props.class).includes('reward-stock')).text).toBe('20 left')
  expect(nodes('reward-category-icon')).toHaveLength(0)
})
it.each([
  ['Food', 'food'], ['Baucar Minuman', 'food'], ['Shopping', 'shopping'],
  ['Education', 'education'], ['Unknown', 'other'], [null, 'other'],
])('uses a category icon band for %s without an image', async (category, expected) => {
  state.items = [reward({ category })]; await mount()
  expect(nodes('reward-band')[0]?.props.class).toContain(`reward-band-${expected}`)
  expect(nodes('reward-category-icon')).toHaveLength(1)
  expect(nodes('reward-band')[0].children.some(n => n.type === 'img')).toBe(false)
})
it('styles shared category identities from their shared name ahead of stale legacy text', async () => {
  state.items = [reward({ category: 'Food', reward_category_id: 7, reward_category: { id: 7, name: 'Pendidikan', name_en: 'Education' } })]
  await mount()
  expect(nodes('reward-band')[0]?.props.class).toContain('reward-band-education')
})
it('exposes 75 percent progress, updates it with balance and caps at 100', async () => {
  await mount()
  const progress = () => view.find(n => n.props.role === 'progressbar')
  expect(progress()).toBeTruthy()
  expect(progress().props).toMatchObject({ 'aria-valuenow': 75, 'aria-valuemin': 0, 'aria-valuemax': 100 })
  expect(progress().props['aria-label']).toContain('Coffee')
  state.auth.displayBalance = 3000; await flush()
  expect(progress().props['aria-valuenow']).toBe(100)
  expect(progress().children[0].props.style.width).toBe('100%')
})
it('handles zero balance and free rewards without invalid progress values', async () => {
  state.auth.displayBalance = 0
  state.items = [reward(), reward({ id: 2, points_cost: 0 })]; await mount()
  expect(view.all().filter(n => n.props.role === 'progressbar').map(n => n.props['aria-valuenow'])).toEqual([0, 100])
})
it('shows a full pill shortfall until affordable, then a primary visual Redeem span', async () => {
  await mount()
  expect(nodes('reward-short')[0].type).toBe('span')
  expect(nodes('reward-short')[0].text).toBe('500 pts short')
  state.auth.displayBalance = 2000; await flush()
  expect(nodes('reward-cta')[0].type).toBe('span')
  expect(nodes('reward-cta')[0].text).toBe('Redeem')
  expect(nodes('reward-short')).toHaveLength(0)
  expect(nodes('reward-card')[0].children.some(n => n.type === 'button')).toBe(false)
})
it('does not advertise primary redemption for unavailable or sold-out items', async () => {
  state.items = [reward({ is_available: false, points_cost: 100 }), reward({ id: 2, stock: 0, points_cost: 100 })]
  await mount()
  expect(nodes('reward-cta')).toHaveLength(0)
  expect(nodes('reward-unavailable')).toHaveLength(2)
})
it('omits unlimited stock and preserves simulated stock in the band', async () => {
  state.items = [reward({ stock: null }), reward({ id: 2, stock: 999, simulated: true })]; await mount()
  expect(nodes('reward-stock')).toHaveLength(1)
  expect(nodes('reward-band')[1]?.contains(nodes('reward-stock')[0])).toBe(true)
  expect(nodes('reward-stock')[0].text).toBe(messages.en.demoRole.rewardStock)
})
it('opens existing detail without sending a redemption when a card is clicked', async () => {
  vi.stubGlobal('document', { activeElement: null })
  await mount()
  nodes('reward-card')[0].props.onClick(); await flush()
  const dialog = view.find(n => n.props.role === 'dialog')
  expect(dialog).toBeTruthy()
  expect(text(dialog)).toContain('Coffee')
  expect(text(dialog)).toContain(messages.en.rewards.validityForfeiture)
  expect(state.post).not.toHaveBeenCalled()
})
it.each(['en', 'my', 'id', 'zh-Hans', 'ta'])('provides a translated progress label in %s', async locale => {
  expect(messages[locale].rewards.progressLabel).toBeTruthy()
  await mount(locale)
  expect(view.find(n => n.props.role === 'progressbar').props['aria-label']).toBe(messages[locale].rewards.progressLabel.replace('{name}', 'Coffee'))
})

it('keeps the compiled light palette on the scoped Rewards page below the theme ancestor', () => {
  const { descriptor } = parse(readFileSync(new URL('./RewardsView.vue', import.meta.url), 'utf8'))
  const css = compileStyle({ source: descriptor.styles[0].content, filename: 'RewardsView.vue', id: 'data-v-test', scoped: true })
  expect(css.errors).toEqual([])
  const rules = postcss.parse(css.code).nodes.filter(n => n.type === 'rule')
  const lightPalette = rules.find(n => n.nodes.some(d => d.prop === '--reward-food-bg' && d.value === '#fff7ed'))
  expect(lightPalette.selector).toMatch(/\[data-theme="light"\]\s+\.rewards-page\[data-v-test\]/)
})

it('uses an AA contrast foreground/background pair for the primary action', () => {
  const { descriptor } = parse(readFileSync(new URL('./RewardsView.vue', import.meta.url), 'utf8'))
  const root = postcss.parse(descriptor.styles[0].content)
  const action = root.nodes.find(n => n.selector === '.reward-cta')
  const background = action.nodes.find(n => n.prop === 'background').value
  const tokens = { '--accent-blue': '#4e6ef2' }
  root.walkDecls(/^--reward-/, d => { if (/^#[\da-f]{6}$/i.test(d.value)) tokens[d.prop] = d.value })
  const color = tokens[background.match(/var\(([^)]+)\)/)[1]]
  const channels = color.match(/[\da-f]{2}/gi).map(c => parseInt(c, 16) / 255).map(c => c <= .04045 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4)
  const luminance = channels[0] * .2126 + channels[1] * .7152 + channels[2] * .0722
  expect(1.05 / (luminance + .05)).toBeGreaterThanOrEqual(4.5)
})
