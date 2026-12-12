import { afterEach, expect, it, vi } from 'vitest'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Dashboard from './DashboardView.vue'
import '@/test-utils/materialIcon'
import Balance from '@/components/platform/PointsCo2Card.vue'
const state = vi.hoisted(() => ({ demo: false, platform: false }))
vi.mock('@/utils/featureFlags', () => ({ get platformMode() { return state.platform }, demoDataLabel: false }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => ({ get isDemo() { return state.demo }, displayBalance: 18, user: {}, fetchMe: async () => {} }) }))
vi.mock('@/services/api', () => ({ default: { get: async () => ({ data: {} }) } }))
vi.mock('leaflet', () => ({ default: { Icon: { Default: { prototype: {}, mergeOptions() {} } } } }))
// The cash-out wrapper now owns the wallet slot as well as result notices.
vi.mock('@/components/cashout/CashOutHomeCard.vue', () => ({ default: { render() { return this.$slots.default?.({ config: null, maxSen: null, showCashOut: false, unseen: false }) } } }))
vi.mock('@/components/platform/CarbonSourcesNote.vue', () => ({ default: { render: () => null } }))
vi.mock('vue-router', () => ({ RouterLink: { render: () => null } }))
Balance.render=withClientRender(Balance,readFileSync(new URL('../components/platform/PointsCo2Card.vue',import.meta.url),'utf8')).render
let w;afterEach(()=>w?.unmount())
it.each(['en','my','id'])('both dashboard layouts distinguish demo and real balances (%s)',locale=>{
 for(const platform of [false,true])for(const demo of [false,true]) {
  state.platform=platform;state.demo=demo
  w=mountHost(withClientRender(Dashboard,readFileSync(new URL('./DashboardView.vue',import.meta.url),'utf8')),{plugins:[createI18n({legacy:false,locale,messages}),{install:app=>app.directive('reveal',{})}]})
  expect(w.text()).toContain(demo?messages[locale].demoRole.points:platform?messages[locale].dashboard.platform.totalPoints:messages[locale].dashboard.totalPoints)
  if(!demo)expect(w.text()).not.toContain(messages[locale].demoRole.points)
  w.unmount();w=null
 }
})
