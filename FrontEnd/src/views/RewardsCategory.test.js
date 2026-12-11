import { afterEach, expect, it, vi } from 'vitest'
import { nextTick, defineComponent } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Rewards from './RewardsView.vue'

vi.mock('@/services/api', () => ({ isKioskMode: () => false, default: { get: async () => ({ data: { reward_items: [
  { id: 1, name: 'Coffee', category: 'Old label', reward_category_id: 7, reward_category: { id: 7, name: 'Minuman', name_en: 'Drinks' } },
  { id: 2, name: 'Tea', category: 'Different old label', reward_category_id: 7, reward_category: { id: 7, name: 'Minuman', name_en: 'Drinks' } },
  { id: 3, name: 'Legacy', category: 'Minuman', category_en: 'Legacy drinks', reward_category_id: null },
  { id: 4, name: 'Voucher', category: 'Else', reward_category_id: 8, reward_category: { id: 8, name: 'Lain', name_en: 'Drinks' } },
] } }) } }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => ({ displayBalance: 100 }) }))
vi.mock('vue-router', () => ({ RouterLink: defineComponent({ render: () => null }) }))
let wrapper
afterEach(() => wrapper?.unmount())
const flush = async () => { for (let i = 0; i < 10; i++) await nextTick() }
it('groups chips by shared ID while keeping unlinked legacy text distinct, and labels from the relation', async () => {
  wrapper = mountHost(withClientRender(Rewards, readFileSync(new URL('./RewardsView.vue', import.meta.url), 'utf8')),
    { plugins: [createI18n({ legacy: false, locale: 'en', messages }), { install: app => app.directive('reveal', {}) }] })
  await flush()
  const chips = () => wrapper.all().filter(n => n.type === 'button' && Array.isArray(n.props.class) ? n.props.class.includes('chip') : n.type === 'button' && String(n.props.class).split(' ').includes('chip'))
  expect(chips()).toHaveLength(4)
  expect(chips().map(n => n.text)).toEqual(['All', 'Drinks', 'Legacy drinks', 'Drinks'])
  await chips()[1].props.onClick()
  await flush()
  const cards = wrapper.all().filter(n => n.props.class === 'reward-card')
  expect(cards).toHaveLength(2)
  expect(wrapper.text()).toContain('Coffee')
  expect(wrapper.text()).toContain('Tea')
  expect(wrapper.text()).not.toContain('Voucher')
})
