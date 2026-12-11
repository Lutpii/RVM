import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { reactive, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { messages } from '@/locales'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import Choice from './RewardsChoiceView.vue'
import Catalogue from './RewardsView.vue'
import CashOut from './CashOutView.vue'
const state = vi.hoisted(() => ({ auth:null, kiosk:false, get:vi.fn() }))
vi.mock('@/services/api', () => ({ isKioskMode:()=>state.kiosk, default:{get:(...args)=>state.get(...args)} }))
vi.mock('@/store/auth', () => ({useAuthStore:()=>state.auth}))
vi.mock('vue-router',async()=>{const {defineComponent,h}=await import('vue');return {
 useRouter:()=>({push:vi.fn()}), RouterLink:defineComponent({props:['to'],setup:(p,c)=>()=>h('a',{href:p.to},c.slots.default?.())})}})
vi.mock('@/components/cashout/CashOutForm.vue',async()=>({default:(await import('vue')).defineComponent({render:()=>null})}))
let w
const flush=async()=>{for(let i=0;i<12;i++)await nextTick()}
beforeEach(()=>{state.kiosk=false;state.auth=reactive({user:{id:1,account_role:'user'},token:'one',isDemo:false,displayBalance:1500});
 state.get.mockReset().mockImplementation(async path=>({data:path.includes('config')?{settings:{points_per_unit:100,rm_per_unit:1},simulated:state.auth.isDemo}:{reward_items:[]}}))})
afterEach(()=>{w?.unmount();w=null})
async function mount(component,locale='en') {
 w=mountHost(withClientRender(component,readFileSync(new URL(`./${component.__name}.vue`,import.meta.url),'utf8')),
  {plugins:[createI18n({legacy:false,locale,messages}),{install:app=>app.directive('reveal',{})}]})
 await flush();return w
}
it.each(['en','my','id'])('Rewards choice presents vouchers and cash-out in %s',async locale=>{
 await mount(Choice,locale)
 expect(w.find(n=>n.props.href==='/rewards/vouchers')).toBeTruthy()
 expect(w.find(n=>n.props.href==='/cash-out')).toBeTruthy()
 expect(w.text()).toContain('15.00');expect(w.text()).not.toContain('rewardHistory.')
})
it('choice respects simulated preview, unavailable preview and kiosk refusal',async()=>{
 state.auth.isDemo=true;await mount(Choice);expect(w.text()).toContain(messages.en.demoRole.simulatedRm)
 w.unmount();w=null;state.get.mockRejectedValueOnce(new Error('offline'));await mount(Choice)
 expect(w.find(n=>n.props.href==='/cash-out')).toBeTruthy()
 w.unmount();w=null;state.kiosk=true;state.get.mockClear();await mount(Choice)
 expect(w.find(n=>n.props.href==='/cash-out')).toBeUndefined();expect(state.get).not.toHaveBeenCalled()
})
it('catalogue and form link to their own history without fetching or embedding it',async()=>{
 await mount(Catalogue)
 expect(w.find(n=>n.props.href==='/rewards/vouchers/history')).toBeTruthy()
 expect(state.get).toHaveBeenCalledWith('/user/reward-items')
 expect(state.get.mock.calls.some(([path])=>path.includes('redemptions'))).toBe(false)
 w.unmount();w=null;state.get.mockClear();await mount(CashOut)
 expect(w.find(n=>n.props.href==='/cash-out/history')).toBeTruthy();expect(state.get).not.toHaveBeenCalled()
})
