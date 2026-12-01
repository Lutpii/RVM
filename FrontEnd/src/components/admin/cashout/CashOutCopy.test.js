import {it,expect,vi,afterEach} from 'vitest'
import {nextTick} from 'vue'
import {createI18n} from 'vue-i18n'
import {readFileSync} from 'node:fs'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import Sheet from './CashOutDetailSheet.vue'
import Logo from '@/components/cashout/ProviderLogo.vue'
const state=vi.hoisted(()=>({post:vi.fn(), delayed:null}))
vi.mock('@/services/api',()=>({default:{get:async()=>state.delayed || ({data:{cash_out:state.row}}),post:state.post}}))
vi.mock('@/store/auth',()=>({useAuthStore:()=>({user:{id:1}})}))
Logo.render=withClientRender(Logo,readFileSync(new URL('../../cashout/ProviderLogo.vue',import.meta.url),'utf8')).render
let wrapper
afterEach(()=>{wrapper?.unmount();state.delayed=null;vi.unstubAllGlobals()})
it.each(['bank','ewallet'])('copy keeps the %s number selectable in its field',async type=>{
 vi.stubGlobal('navigator',{clipboard:{writeText:vi.fn().mockResolvedValue()}})
 state.row={id:1,user:{name:'Owner'},status:'processing',claimed_by:{id:1},claim_token:'test-claim',payout_method:'manual',amount_sen:500,points_spent:500,destination:{type,provider:type==='bank'?'Maybank':'GrabPay',account:type==='bank'?'701234564821':'60123456789'},created_at:'2026-11-30T12:00:00Z'}
 wrapper=mountHost(withClientRender(Sheet,readFileSync(new URL('./CashOutDetailSheet.vue',import.meta.url),'utf8')),{props:{id:1},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 for(let i=0;i<8;i++)await nextTick()
 const input=wrapper.find(n=>n.props.id==='cashout-recipient-number');expect(input).toBeTruthy();const before=input.value;expect(input.props.readonly).toBeDefined()
 const copy=wrapper.find(n=>n.props['aria-label']==='Copy recipient number');await copy.props.onClick();await nextTick()
 expect(input.value).toBe(before);expect(wrapper.text()).toContain('Copied');expect(navigator.clipboard.writeText).toHaveBeenCalledWith(type==='bank'?'701234564821':'0123456789')
})
it.each(['pending','processing','paid'])('demo detail hides payment instructions and copy buttons in %s',async status=>{
 state.row={id:1,is_demo:true,payout_method:'simulated',user:{name:'Demo'},status,claimed_by:{id:1},claim_token:'token',amount_sen:500,points_spent:500,destination:{type:'bank',provider:'Maybank',account:'123456789',how_to_pay:'Transfer using your bank'},created_at:'2026-12-01T00:00:00Z'}
 wrapper=mountHost(withClientRender(Sheet,readFileSync(new URL('./CashOutDetailSheet.vue',import.meta.url),'utf8')),{props:{id:1},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 for(let i=0;i<8;i++)await nextTick()
 expect(wrapper.text()).toContain('Demo request. Do not transfer money.');expect(wrapper.text()).not.toContain('Transfer using your bank')
 expect(wrapper.text()).not.toMatch(/In transfer|\bPaid\b/i)
 expect(wrapper.text()).not.toContain(' pts')
 expect(wrapper.text()).toContain('Demo points')
 expect(wrapper.text()).toContain(status==='paid'?'Demo request completed. No money was sent.':'Demo request in progress. No money will be sent.')
 expect(wrapper.find(n=>n.props.id==='cashout-recipient-number')).toBeUndefined();expect(wrapper.find(n=>n.props['aria-label']==='Copy recipient number')).toBeUndefined()
 if(status!=='paid'){expect(wrapper.text()).toContain('No money will be sent.');expect(wrapper.text()).toContain(status==='pending'?'Start demo request':'Complete demo request')}
})

it.each(['processing','paid'])('real detail keeps its payment status (%s)',async status=>{
 state.row={id:1,is_demo:false,payout_method:'manual',user:{name:'Real'},status,amount_sen:500,points_spent:500,destination:{type:'bank',provider:'Maybank',account:'123456789'},created_at:'2026-12-01T00:00:00Z'}
 wrapper=mountHost(withClientRender(Sheet,readFileSync(new URL('./CashOutDetailSheet.vue',import.meta.url),'utf8')),{props:{id:1},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 for(let i=0;i<8;i++)await nextTick()
 expect(wrapper.text()).toContain(status==='paid'?'Paid':'In transfer')
 expect(wrapper.text()).not.toContain('No money was sent.')
})
it('demo detail traps focus and restores the opener',async()=>{
 const opener={focus:vi.fn()},doc={activeElement:opener};vi.stubGlobal('document',doc)
 state.row={id:1,is_demo:true,payout_method:'simulated',user:{name:'Demo'},status:'pending',amount_sen:500,destination:{},created_at:'2026-12-01T00:00:00Z'}
 wrapper=mountHost(withClientRender(Sheet,readFileSync(new URL('./CashOutDetailSheet.vue',import.meta.url),'utf8')),{props:{id:1},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 for(let i=0;i<8;i++)await nextTick()
 const root=wrapper.find(n=>n.props.role==='dialog'),first={focus:vi.fn()},last={focus:vi.fn()};root.querySelectorAll=()=>[first,last];doc.activeElement=last
 const handlers=[root.props.onKeydown].flat();handlers.forEach(fn=>fn({key:'Tab',preventDefault(){}}));expect(first.focus).toHaveBeenCalled()
 wrapper.unmount();wrapper=null;expect(opener.focus).toHaveBeenCalled()
})
it('focus enters the detail immediately while its request is unresolved',async()=>{
 let finish; state.delayed=new Promise(resolve=>{finish=resolve})
 const opener={focus:vi.fn()};vi.stubGlobal('document',{activeElement:opener})
 const focused=vi.fn()
 wrapper=mountHost(withClientRender(Sheet,readFileSync(new URL('./CashOutDetailSheet.vue',import.meta.url),'utf8')),{props:{id:1},onFocus:focused,plugins:[createI18n({legacy:false,locale:'en',messages})]})
 await nextTick();await nextTick()
 expect(focused).toHaveBeenCalledOnce()
 expect(focused.mock.calls[0][0].props['aria-label']).toBe(messages.en.adminUi.cashOut.detail.close)
 finish({data:{cash_out:state.row}});await nextTick()
})
it('failed demo action gives a failure toast without a payment form',async()=>{
 state.post.mockRejectedValue(new Error('offline'));const toast=vi.fn()
 state.row={id:1,is_demo:true,payout_method:'simulated',user:{name:'Demo'},status:'pending',amount_sen:500,destination:{},created_at:'2026-12-01T00:00:00Z'}
 wrapper=mountHost(withClientRender(Sheet,readFileSync(new URL('./CashOutDetailSheet.vue',import.meta.url),'utf8')),{props:{id:1},plugins:[createI18n({legacy:false,locale:'en',messages}),{install(app){app.provide('showToast',toast)}}]})
 for(let i=0;i<8;i++)await nextTick()
 await wrapper.find(n=>n.type==='button'&&n.text==='Start demo request').props.onClick();for(let i=0;i<8;i++)await nextTick()
 expect(toast).toHaveBeenCalledWith(expect.any(String),'error');expect(wrapper.find(n=>n.props.id==='co-ref')).toBeUndefined()
})
