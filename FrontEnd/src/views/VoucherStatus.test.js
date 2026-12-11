import { afterEach, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Rewards from './VoucherHistoryView.vue'
import Voucher from './VoucherView.vue'

const state = vi.hoisted(() => ({ voucher: null, rows: [] }))
vi.mock('@/services/api', () => ({ isKioskMode: () => false, default: { get: async path => ({ data:
  path.startsWith('/vouchers/') ? { voucher: state.voucher } :
  path === '/user/reward-redemptions' ? { redemptions: { data: state.rows } } : {} }) } }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => ({ user: {id:1,account_role:'demo'}, token:'one', isAdmin: false, isDemo: true, displayBalance: 50 }) }))
vi.mock('vue-router', async () => ({ useRoute: () => ({ query: {}, params: { code: 'DEMO-CODE' } }),
  RouterLink: (await import('vue')).defineComponent({ render() { return null } }) }))
let wrapper
afterEach(() => wrapper?.unmount())
async function mount(component, locale) {
  wrapper = mountHost(withClientRender(component, readFileSync(new URL(`./${component.__name}.vue`, import.meta.url), 'utf8')),
    { plugins: [createI18n({ legacy: false, locale, messages }), { install: app => app.directive('reveal', {}) }] })
  for (let i = 0; i < 12; i++) await nextTick()
  return wrapper
}

it.each(['en', 'my', 'id'])('Rewards keeps unused and used text beside the demo band (%s)', async locale => {
  state.rows = [{ id: 1, reward_name: 'Unused fixture', voucher_code: 'DEMO-ONE', status: 'simulated', is_demo: true, used_at: null },
    { id: 2, reward_name: 'Used fixture', voucher_code: 'DEMO-TWO', status: 'simulated_used', is_demo: true, used_at: '2026-12-01T00:00:00Z' }]
  const w = await mount(Rewards, locale)
  const rows = w.all().filter(n => n.type === 'button' && n.props.class === 'voucher-row')
  const text = node => [node.text, ...node.children.map(text)].join(' ')
  expect(text(rows[0])).toContain(messages[locale].demoRole.voucherBand)
  expect(text(rows[0])).toContain(messages[locale].voucher.statusValid)
  expect(text(rows[1])).toContain(messages[locale].demoRole.voucherBand)
  expect(text(rows[1])).toContain(messages[locale].voucher.statusUsed)
})

it.each(['simulated', 'simulated_used', 'unavailable'])('public voucher renders %s separately from refusal notices', async status => {
  state.voucher = { code: 'DEMO-CODE', status, reward_name: 'Coffee', holder: 'Owner',
    is_demo: status !== 'unavailable', redeemed_at: '2026-12-01T00:00:00Z',
    notice: status === 'unavailable' ? 'This voucher cannot be exchanged for a reward.' : messages.en.demoRole.voucherBand }
  const w = await mount(Voucher, 'en')
  const badge = w.find(n => String(n.props.class).startsWith('status-badge'))
  expect(badge.props.class).toContain(status === 'simulated' ? 'valid' : status === 'simulated_used' ? 'used' : 'unavailable')
  const badgeText = [badge.text, ...badge.children.map(n => n.text)].join(' ')
  if (status === 'unavailable') {
    expect(badgeText).not.toContain(messages.en.voucher.statusUsed)
    expect(w.text()).toContain(state.voucher.notice)
    expect(w.find(n => n.props.class === 'use-btn')).toBeUndefined()
  } else {
    expect(badgeText).toContain(status === 'simulated' ? messages.en.voucher.statusValid : messages.en.voucher.statusUsed)
    expect(w.text()).toContain(messages.en.demoRole.voucherBand)
  }
})

it.each(['simulated_used', 'unavailable'])('Rewards normalizes %s even without used_at', async status => {
  state.rows = [{ id: 3, reward_name: 'Coffee', voucher_code: 'DEMO-THREE', status, is_demo: true, used_at: null }]
  const w = await mount(Rewards, 'en')
  const badge = w.find(n => String(n.props.class).startsWith('voucher-status'))
  expect(badge.props.class).toContain(status === 'unavailable' ? 'unavailable' : 'used')
  expect(badge.children.some(n => n.type === 'svg')).toBe(true)
})

it.each(['en','my','id'])('real reward vouchers retain their existing short labels (%s)',async locale=>{
 state.rows=[{id:1,reward_name:'Real reward',voucher_code:'RVM-REAL',status:'valid',is_demo:false,used_at:null}]
 const w=await mount(Rewards,locale)
 const badge=w.find(n=>String(n.props.class).startsWith('voucher-status'))
 expect([badge.text,...badge.children.map(n=>n.text)].join(' ')).toContain(messages[locale].rewards.statusValid)
 expect([badge.text,...badge.children.map(n=>n.text)].join(' ')).not.toContain(messages[locale].voucher.statusValid)
 expect(w.text()).not.toContain(messages[locale].demoRole.voucherBand)
})

it.each([['valid', 'RVM-CODE'], ['simulated', 'DEMO-CODE']])('open_voucher_crosses_deadline_without_remount on the public page (%s)', async (status, code) => {
  vi.useFakeTimers(); vi.setSystemTime(Date.parse('2026-12-17T23:59:59Z'))
  state.voucher = { code, status, reward_name: 'Coffee', holder: 'Owner', is_demo: status === 'simulated',
    redeemed_at: '2026-12-04T00:00:00Z', used_at: null, expires_at: '2026-12-18T00:00:00Z' }
  const w = await mount(Voucher, 'en')
  const badge = () => w.find(n => String(n.props.class).startsWith('status-badge'))
  expect(badge().props.class).toContain('valid')
  expect(w.text()).toContain('Valid until 18 Dec 2026, 08:00 (MYT)')
  vi.advanceTimersByTime(1000)
  for (let i = 0; i < 6; i++) await nextTick()
  expect(badge().props.class).toContain('expired')
  expect([badge().text, ...badge().children.map(n => n.text)].join(' ')).toContain(messages.en.voucherExpiry.statusExpired)
  expect(w.text()).toContain(messages.en.voucherExpiry.expiredNote)
  expect(w.text()).not.toContain(messages.en.voucher.adminHint)
  vi.useRealTimers()
})

it('public page labels a legacy voucher without a deadline', async () => {
  state.voucher = { code: 'RVM-CODE', status: 'valid', reward_name: 'Coffee', holder: 'Owner', is_demo: false,
    redeemed_at: '2026-11-04T00:00:00Z', used_at: null, expires_at: null }
  const w = await mount(Voucher, 'my')
  expect(w.text()).toContain(messages.my.voucherExpiry.noExpiry)
  expect(w.find(n => String(n.props.class).startsWith('status-badge')).props.class).toContain('valid')
})
