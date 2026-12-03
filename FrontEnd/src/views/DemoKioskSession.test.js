import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { nextTick, reactive, ref } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import DemoKioskSession from './DemoKioskSessionView.vue'
import '@/test-utils/materialIcon'

const state = vi.hoisted(() => ({ rvm: null, auth: null }))
vi.mock('@/store/rvm', () => ({ useRvmStore: () => state.rvm }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => state.auth }))
vi.mock('vue-router', () => ({
  useRoute: () => ({ params: { machineCode: 'DEMO' } }),
  useRouter: () => ({ replace: vi.fn() }),
}))
vi.mock('@/services/api', () => ({
  default: { get: async () => ({ data: { id: 7, machine_code: 'DEMO', is_demo: true, status: 'active' } }) },
  setKioskToken: vi.fn(),
}))
vi.mock('@/composables/useKioskSessionGuard', () => ({
  useKioskSessionGuard: () => ({ showOverlay: ref(false), msLeft: ref(0), sessionEnded: ref(false), endingSession: ref(false), poke: vi.fn() }),
}))
vi.mock('@/components/LanguageSwitch.vue', () => ({ default: { render: () => null } }))

const component = withClientRender(DemoKioskSession, readFileSync(new URL('./DemoKioskSessionView.vue', import.meta.url), 'utf8'))
let wrapper

beforeEach(() => {
  state.auth = reactive({ user: { name: 'Demo owner', total_points: 9000, demo_total_points: 99 } })
  state.rvm = reactive({
    session: { session_code: 'test', machine: { id: 7 }, credit_currency: 'demo', current_points: 42, start_points: 40 },
    isGuest: false,
    currentStep: 'choose',
    currentTransaction: null,
    localSummary: { points_earned: 2, transactions: [], start_points: 40 },
  })
})

afterEach(() => wrapper?.unmount())

function mount(locale = 'en') {
  wrapper = mountHost(component, {
    plugins: [createI18n({ legacy: false, locale, messages }), {
      install(app) {
        app.provide('theme', ref('light'))
        app.provide('toggleTheme', vi.fn())
      },
    }],
  })
  return wrapper
}

const badge = () => wrapper.find(node => node.props.class === 'badge points-badge')
const label = () => badge().children.find(node => node.props.class === 'badge-label').text
const balance = () => badge().children.find(node => node.props.class === 'badge-value points-animate').text

it.each([['en', 'Demo points'], ['my', 'Mata demo'], ['id', 'Poin demo']])('demo_balance_uses_credit_currency (%s)', async (locale, expected) => {
  mount(locale)
  await nextTick()
  expect(label()).toBe(expected)
  expect(balance()).toBe('42')
  expect(state.auth.user.total_points).toBe(9000)
  expect(state.auth.user.demo_total_points).toBe(99)
})

it('guest_keeps_donation_wording', async () => {
  state.rvm.isGuest = true
  state.auth.user = null
  mount()
  await nextTick()
  expect(label()).toBe('Donating')
  expect(balance()).toBe('2')
})

it('real_keeps_total_points', async () => {
  state.rvm.session.credit_currency = 'real'
  mount()
  await nextTick()
  expect(label()).toBe('Total Points')
  expect(balance()).toBe('42')
  state.rvm.session.credit_currency = 'demo'
  await nextTick()
  expect(label()).toBe('Demo points')
  expect(balance()).toBe('42')
})
