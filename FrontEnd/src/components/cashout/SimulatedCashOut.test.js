import {it,expect,vi} from 'vitest'
import {createSSRApp} from 'vue'
import {renderToString} from '@vue/server-renderer'
import {createI18n} from 'vue-i18n'
import {messages} from '@/locales'
import Confirm from './CashOutConfirmSheet.vue'
import Status from './CashOutStatus.vue'
import History from './CashOutHistoryList.vue'
import Receipt from './CashOutReceiptSheet.vue'
const row={id:1,simulated:true,status:'paid',amount_sen:500,points_spent:5000,destination:{type:'ewallet',provider:'tng',masked:'1234'}}
async function render(component,props,locale='en') {
 const app=createSSRApp(component,props);app.use(createI18n({legacy:false,locale,messages}))
 const ctx={};const html=await renderToString(app,ctx);return html+Object.values(ctx.teleports||{}).join('')
}
it.each(['en','my','id'])('simulated confirm sheet says no money will be sent (%s)',async locale=>{
 const html=await render(Confirm,{open:true,simulated:true,destination:{type:'ewallet',account:'1234'},amountSen:500,points:5000,balance:6000},locale)
 expect(html).toContain(messages[locale].demoRole.noMoney || 'MISSING noMoney')
 expect(html).toContain(messages[locale].demoRole.sendRequest || 'MISSING sendRequest')
 expect(html).toContain(messages[locale].demoRole.simulatedRm)
 expect(html).not.toContain(' pts')
 expect(html).toContain(messages[locale].demoRole.points)
})
it('simulated status never says money was paid',async()=>{
 const html=await render(Status,{redemption:row});expect(html).toContain('Demo request completed. No money was sent.')
 expect(html).not.toContain(messages.en.cashOut.tracker.transferring);expect(html).not.toContain(messages.en.cashOut.tracker.email)
})
it('history and receipt use the server row without a demo store',async()=>{
 for(const component of [History,Receipt]) {
  const html=await render(component,component===History?{items:[row]}:{item:row})
  expect(html).toContain('Simulated RM');expect(html).toContain('Demo request completed. No money was sent.')
 }
 expect(await render(Status,{redemption:{...row,simulated:false}})).not.toContain('No money was sent.')
})

it.each(['en','my','id'])('history keeps long simulated explanations outside its compact badge (%s)',async locale=>{
 for(const status of ['processing','paid']) {
  const html=await render(History,{items:[{...row,status}]},locale)
  const badge=html.match(/<span class="badge[^>]*>([\s\S]*?)<\/span>/)[1]
  const explanation=messages[locale].demoRole[status==='paid'?'completed':'requestPending']
  expect(badge).not.toContain(explanation)
  expect(badge).toContain(messages[locale].demoRole[status==='paid'?'requestCompletedLabel':'requestProcessingLabel'])
  expect(html).toMatch(new RegExp('<span class="line2"[^>]*>'+explanation.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')+'<\\/span>'))
 }
})

import {createPinia} from 'pinia'
import {useAuthStore} from '@/store/auth'
import Form from './CashOutForm.vue'
import api from '@/services/api'
vi.mock('vue-router',()=>({useRouter:()=>({push:vi.fn()})}))
vi.mock('@/services/api',()=>({default:{get:vi.fn(),post:vi.fn()},registerClearAuth:vi.fn(),registerLanguageResolver:vi.fn(),registerPasswordRequired:vi.fn()}))
it.each(['en','my','id'])('server config selects DEMO balance, draft and response wallet (%s)',async locale=>{
 const values={};vi.stubGlobal('sessionStorage',{getItem:k=>values[k]??null,setItem:(k,v)=>values[k]=v,removeItem:k=>delete values[k]})
 values['rvm_cashout_draft_1:demo']=JSON.stringify({amountText:'5'})
 vi.stubGlobal('localStorage',{getItem:()=>null,setItem:()=>{},removeItem:()=>{}})
 const pinia=createPinia();const auth=useAuthStore(pinia)
 auth.user={id:1,role:'user',total_points:90000,demo_total_points:6000}
 api.get.mockImplementation(async path=>({data:path.includes('config')?{simulated:true,open:true,ewallets:['tng'],banks:[],remaining_today_sen:5000,settings:{points_per_unit:100,rm_per_unit:0.1,min_points:100,daily_max_sen:5000}}:{accounts:[{id:2,simulated:true,destination_type:'ewallet',provider:'tng',masked:'1234'}]}}))
 api.post.mockResolvedValue({data:{total_points:90000,demo_total_points:1000,redemption:{...row,status:'pending'}}})
 const app=createSSRApp(Form);app.use(pinia).use(createI18n({legacy:false,locale,messages}))
 let state;app.mixin({async serverPrefetch(){if(this.$.type.__name==='CashOutForm'){state=this.$.setupState;await state.load()}}})
 const html=await renderToString(app);expect(html).toContain('6,000');expect(html).not.toContain('90,000');expect(html).toContain(messages[locale].demoRole.simulatedRm)
 expect(html).toContain({en:'100 demo points = Simulated RM 0.10',my:'100 mata demo = RM simulasi 0.10',id:'100 poin demo = RM simulasi 0.10'}[locale])
 expect(html).not.toContain(' pts');expect(html).not.toContain(' ? ')
 expect(html).toContain(messages[locale].demoRole.simulatedRm+' 50.00')
 expect(state.amountText).toBe('5');await state.confirm();expect(auth.user.demo_total_points).toBe(1000);expect(auth.user.total_points).toBe(90000)
 vi.unstubAllGlobals()
})

import {nextTick} from 'vue'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {readFileSync} from 'node:fs'
it('confirm traps focus, closes with Escape and restores its opener',async()=>{
 const focus=vi.fn(),close=vi.fn(),focused=vi.fn();const opener={focus}
 vi.stubGlobal('document',{activeElement:opener})
 const w=mountHost(withClientRender(Confirm,readFileSync(new URL('./CashOutConfirmSheet.vue',import.meta.url),'utf8')),{props:{open:true,simulated:true,destination:{},amountSen:500,points:500,balance:1000,onEdit:close},plugins:[createI18n({legacy:false,locale:'en',messages})],onFocus:focused})
 await nextTick();expect(focused).toHaveBeenCalled()
 const dialog=w.find(n=>n.props.role==='dialog');const buttons=w.all().filter(n=>n.type==='button')
 dialog.querySelectorAll=()=>buttons;document.activeElement=buttons.at(-1)
 const preventDefault=vi.fn();dialog.props.onKeydown({key:'Tab',preventDefault})
 expect(preventDefault).toHaveBeenCalled();dialog.props.onKeydown({key:'Escape',preventDefault})
 expect(close).toHaveBeenCalledOnce();w.unmount();expect(focus).toHaveBeenCalledOnce();vi.unstubAllGlobals()
})
