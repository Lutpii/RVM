import { afterEach, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Rewards from './RewardsView.vue'
import History from './VoucherHistoryView.vue'
import { mountHistory } from '@/test-utils/historyHost'

const state = vi.hoisted(() => ({ demo: false, balance: 1000, rows: [], posted: 0 }))
vi.mock('@/services/api', () => ({ isKioskMode: () => true, default: {
  get: async path => ({ data: path === '/user/reward-items'
    ? { simulated: state.demo, reward_items: [{ id: 7, name: 'Coffee', points_cost: 300, stock: 5, is_available: true, simulated: state.demo }] }
    : path === '/user/reward-redemptions' ? { redemptions: { data: state.rows } } : {} }),
  post: vi.fn(async () => { state.posted++; return { data: { total_points: 700, demo_total_points: 700,
    redemption: { id: 9, voucher_code: state.demo ? 'DEMO-NEW' : 'RVM-NEW', status: state.demo ? 'simulated' : 'valid', is_demo: state.demo } } } }),
} }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => ({ user: {id:1,account_role:'user'}, token:'one', isAdmin: false, get isDemo() { return state.demo },
  get displayBalance() { return state.balance }, updatePoints: vi.fn() }) }))
vi.mock('vue-router', async () => ({ useRoute: () => ({query:{}}), RouterLink: (await import('vue')).defineComponent({ render() { return null } }) }))
vi.mock('@/components/VoucherModal.vue', async () => ({ default: (await import('vue')).defineComponent({ render() { return null } }) }))

let wrapper
afterEach(() => { wrapper?.unmount(); wrapper = null; vi.useRealTimers(); state.posted = 0; state.rows = [] })
const flush = async () => { for (let i = 0; i < 12; i++) await nextTick() }
const textOf = node => [node.text, ...node.children.map(textOf)].join(' ')

async function mount(locale) {
  wrapper = mountHost(withClientRender(Rewards, readFileSync(new URL('./RewardsView.vue', import.meta.url), 'utf8')),
    { plugins: [createI18n({ legacy: false, locale, messages }), { install: app => app.directive('reveal', {}) }] })
  await flush()
  return wrapper
}

it.each([['en', false], ['en', true], ['my', false], ['my', true], ['id', false], ['id', true]])(
  'validity_forfeiture_visible_before_redeem_request (%s, demo=%s)', async (locale, demo) => {
    state.demo = demo; state.balance = 1000
    const w = await mount(locale)
    await w.find(n => n.props.class === 'reward-card').props.onClick()
    await flush()
    const dialog = w.find(n => n.props.role === 'dialog')
    const text = textOf(dialog)
    expect(text).toContain(messages[locale].rewards.validityForfeiture)
    expect(text).toContain(messages[locale].rewards.pointsCost.replace('{points}', '300'))
    if (demo) expect(text).toContain(messages[locale].demoRole.rewardsNote)
    expect(state.posted).toBe(0)
    // The terms sit before the confirm button.
    const all = w.all()
    const terms = all.findIndex(n => n.text === messages[locale].rewards.validityForfeiture)
    const confirm = all.findIndex(n => n.props.class === 'redeem-btn')
    expect(terms).toBeGreaterThan(-1)
    expect(terms).toBeLessThan(confirm)
    await all[confirm].props.onClick()
    await flush()
    expect(state.posted).toBe(1)
  })

it('insufficient points keep the terms and send nothing', async () => {
  state.demo = false; state.balance = 50
  const w = await mount('en')
  await w.find(n => n.props.class === 'reward-card').props.onClick()
  await flush()
  const button = w.find(n => n.props.class === 'redeem-btn')
  expect(button.props.disabled).toBe(true)
  expect(textOf(button)).toContain(messages.en.rewards.insufficientPoints)
  expect(w.text()).toContain(messages.en.rewards.validityForfeiture)
  expect(state.posted).toBe(0)
})

it.each([false, true])('open_voucher_crosses_deadline_without_remount in My vouchers (demo=%s)', async demo => {
  vi.useFakeTimers(); vi.setSystemTime(Date.parse('2026-12-17T23:59:59Z'))
  state.demo = demo
  state.rows = [{ id: 1, reward_name: 'Coffee', voucher_code: demo ? 'DEMO-ONE' : 'RVM-ONE', status: demo ? 'simulated' : 'valid',
    is_demo: demo, used_at: null, expires_at: '2026-12-18T00:00:00Z', created_at:'2026-12-03T01:00:00Z' },
  { id: 2, reward_name: 'Old', voucher_code: 'RVM-OLD', status: 'valid', is_demo: false, used_at: null, expires_at: null, created_at:'2026-12-03T00:00:00Z' }]
  wrapper = await mountHistory(History, 'VoucherHistoryView', 'en')
  const w = wrapper
  const badges = () => w.all().filter(n => String(n.props.class).startsWith('voucher-status'))
  expect(badges()[0].props.class).toContain('valid')
  const row = w.all().filter(n => n.props.class === 'voucher-row')
  expect(textOf(row[0])).toContain('Valid until 18 Dec 2026, 08:00 (MYT)')
  expect(textOf(row[1])).toContain(messages.en.voucherExpiry.noExpiry)
  vi.advanceTimersByTime(1000)
  await flush()
  expect(badges()[1].props.class).toContain('expired')
  expect(textOf(badges()[1])).toContain(messages.en.voucherExpiry.statusExpired)
  expect(badges()[0].props.class).toContain('valid')
})
