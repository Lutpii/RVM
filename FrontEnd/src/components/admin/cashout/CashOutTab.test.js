import {afterEach,expect,it,vi} from 'vitest'
import {nextTick} from 'vue'
import {createI18n} from 'vue-i18n'
import {readFileSync} from 'node:fs'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import Tab from './CashOutTab.vue'
const state=vi.hoisted(()=>({calls:[],rows:[],route:{query:{}},replace:vi.fn(),delayed:null}))
vi.mock('vue-router',()=>({useRoute:()=>state.route,useRouter:()=>({replace:state.replace})}))
vi.mock('@/services/api',()=>({default:{get:async(path,options)=>{state.calls.push([path,options]);return state.delayed || {data:{cash_outs:{data:state.rows,last_page:1,total:state.rows.length},summary:{waiting_count:options.params.scope==='demo'?7:2}}}}}}))
vi.mock('./CashOutSettingsCard.vue',()=>({default:{render:()=>null}}))
import Logo from '@/components/cashout/ProviderLogo.vue'
Logo.render=withClientRender(Logo,readFileSync(new URL('../../cashout/ProviderLogo.vue',import.meta.url),'utf8')).render
let w;afterEach(()=>{w?.unmount();state.calls=[];state.rows=[];state.delayed=null})
it('scope defaults to real; badge counts real only after switching to demo',async()=>{
 const pending=vi.fn();w=mountHost(withClientRender(Tab,readFileSync(new URL('./CashOutTab.vue',import.meta.url),'utf8')),{props:{onPending:pending},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 for(let i=0;i<8;i++)await nextTick()
 expect(state.calls[0][1].params.scope).toBe('real');expect(pending).toHaveBeenLastCalledWith(2)
 const demo=w.find(n=>n.type==='button'&&n.text==='Demo');expect(demo).toBeTruthy();await demo.props.onClick();for(let i=0;i<8;i++)await nextTick()
 expect(state.calls.some(([,o])=>o.params.scope==='demo')).toBe(true);expect(pending).toHaveBeenLastCalledWith(2)
 expect(w.text()).toContain('No money will be sent.');expect(w.text()).toContain('Simulated RM');expect(w.text()).toContain('Demo requests completed this month')
})

it.each(['en','my','id'])('demo empty state and live results stay in-app (%s)',async locale=>{
 w=mountHost(withClientRender(Tab,readFileSync(new URL('./CashOutTab.vue',import.meta.url),'utf8')),{plugins:[createI18n({legacy:false,locale,messages})]})
 for(let i=0;i<8;i++)await nextTick()
 const live=w.find(n=>n.props.role==='status'&&n.props['aria-atomic']==='true');expect(live).toBeTruthy()
 let finish;state.delayed=new Promise(r=>{finish=r})
 await w.find(n=>n.type==='button'&&n.text===messages[locale].adminAccounts.demo).props.onClick()
 await nextTick();expect(w.text()).toContain(messages[locale].adminAccounts.queueLoading.replace('{scope}',messages[locale].adminAccounts.demo))
 finish({data:{cash_outs:{data:[],last_page:1,total:0},summary:{waiting_count:0}}})
 for(let i=0;i<8;i++)await nextTick()
 expect(w.text()).toContain(messages[locale].adminAccounts.demoEmpty)
 expect(w.text()).not.toContain('Telegram')
 expect(live.text).toBe(messages[locale].adminAccounts.queueLoaded.replace('{n}','0').replace('{scope}',messages[locale].adminAccounts.demo))
})

it('demo queue uses a neutral recipient heading and short status badges',async()=>{
 state.rows=[{id:8,is_demo:true,status:'paid',user:{name:'Demo'},destination:{provider:'GrabPay'},amount_sen:500,created_at:'2026-12-01T00:00:00Z'}]
 w=mountHost(withClientRender(Tab,readFileSync(new URL('./CashOutTab.vue',import.meta.url),'utf8')),{plugins:[createI18n({legacy:false,locale:'en',messages})]})
 for(let i=0;i<8;i++)await nextTick()
 await w.find(n=>n.type==='button'&&n.text==='Demo').props.onClick();for(let i=0;i<8;i++)await nextTick()
 expect(w.find(n=>n.type==='th'&&n.text==='Demo recipient')).toBeTruthy()
 const badge=w.find(n=>n.props.class==='tag green');expect(badge).toBeTruthy()
 const text=n=>[n.text,...n.children.map(text)].join(' ')
 expect(text(badge)).toContain('Completed');expect(text(badge)).not.toContain('No money was sent.')
 expect(w.text()).toContain('Demo request completed. No money was sent.')
})

it.each(['processing','paid'])('demo queue and filters never use real payment status wording (%s)',async status=>{
 state.rows=[{id:8,payout_method:'simulated',status,claimed_by:{id:1,name:'Admin'},user:{name:'Demo'},destination:{type:'bank',provider:'Maybank'},amount_sen:500,created_at:'2026-12-01T00:00:00Z'}]
 w=mountHost(withClientRender(Tab,readFileSync(new URL('./CashOutTab.vue',import.meta.url),'utf8')),{plugins:[createI18n({legacy:false,locale:'en',messages})]})
 for(let i=0;i<8;i++)await nextTick()
 await w.find(n=>n.type==='button'&&n.text==='Demo').props.onClick()
 for(let i=0;i<8;i++)await nextTick()
 expect(w.text()).not.toMatch(/In transfer|Paid/i)
 expect(w.text()).toContain(status==='paid'?'Demo request completed. No money was sent.':'Demo request in progress. No money will be sent.')
})
