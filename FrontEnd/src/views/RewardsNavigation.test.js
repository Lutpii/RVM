import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { reactive, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { messages } from '@/locales'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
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
it.each(['en','my','id'])('Rewards opens the catalogue with a balance card, cash-out and my vouchers in %s',async locale=>{
 await mount(Catalogue,locale)
 expect(w.find(n=>n.props.href==='/cash-out')).toBeTruthy()
 expect(w.find(n=>n.props.href==='/rewards/vouchers/history')).toBeTruthy()
 expect(w.find(n=>n.props['data-rewards-balance']!=null)).toBeTruthy()
 expect(w.text()).toContain(messages[locale].rewards.balanceLabel)
 expect(w.text()).toContain('15.00');expect(w.text()).not.toContain('rewards.')
})
it('balance card respects simulated preview, unavailable preview and kiosk refusal',async()=>{
 state.auth.isDemo=true;await mount(Catalogue);expect(w.text()).toContain(messages.en.demoRole.simulatedRm)
 w.unmount();w=null;state.get.mockImplementation(async path=>{if(path.includes('config'))throw new Error('offline');return {data:{reward_items:[]}}});await mount(Catalogue)
 expect(w.find(n=>n.props.href==='/cash-out')).toBeTruthy()
 w.unmount();w=null;state.kiosk=true;state.get.mockClear();await mount(Catalogue)
 expect(w.find(n=>n.props.href==='/cash-out')).toBeUndefined();expect(state.get.mock.calls.some(([path])=>path.includes('config'))).toBe(false)
})
it('catalogue and form link to their own history without fetching or embedding it',async()=>{
 await mount(Catalogue)
 expect(w.find(n=>n.props.href==='/rewards/vouchers/history')).toBeTruthy()
 expect(state.get).toHaveBeenCalledWith('/user/reward-items')
 expect(state.get.mock.calls.some(([path])=>path.includes('redemptions'))).toBe(false)
 w.unmount();w=null;state.get.mockClear();await mount(CashOut)
 expect(w.find(n=>n.props.href==='/cash-out/history')).toBeTruthy();expect(state.get).not.toHaveBeenCalled()
})
it('reward cards show Redeem when affordable and the shortfall otherwise',async()=>{
 state.get.mockImplementation(async path=>({data:path.includes('config')?{settings:{points_per_unit:100,rm_per_unit:1},simulated:false}:{reward_items:[
  {id:1,name:'Cheap',points_cost:500,stock:null,is_available:true},{id:2,name:'Dear',points_cost:2000,stock:null,is_available:true}]}}))
 await mount(Catalogue)
 expect(w.all().filter(n=>n.props?.['data-reward-cta']!=null)).toHaveLength(1)
 expect(w.find(n=>n.props['data-reward-short']!=null).text).toContain('500 pts short')
 expect(w.text()).not.toContain(messages.en.rewards.unlimitedStock)
})
