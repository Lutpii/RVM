import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { defineComponent, h, reactive, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Sheet from './AdjustPointsSheet.vue'
import './testSheet'
const state=vi.hoisted(()=>({auth:null,post:vi.fn()}))
vi.mock('@/services/api',()=>({default:{post:(...args)=>state.post(...args)}}))
vi.mock('@/store/auth',()=>({useAuthStore:()=>state.auth}))
let w, props, changed
const tick=async()=>{for(let i=0;i<16;i++)await nextTick()}
const target=(id=7,role='user',balance=40)=>({id,name:'Aina',account_role:role,total_points:balance,demo_total_points:balance})
const key=(actor=1,id=7)=>`rvm_pending_point_adjustment:${actor}:${id}`
const pending=()=>{let resolve;return {promise:new Promise(r=>resolve=r),resolve:v=>resolve(v)}}
beforeEach(()=>{
 vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{});vi.stubGlobal('document',{activeElement:null})
 const values=new Map();vi.stubGlobal('sessionStorage',{getItem:k=>values.get(k)??null,setItem:(k,v)=>values.set(k,String(v)),removeItem:k=>values.delete(k)})
 state.auth=reactive({user:{id:1,account_role:'admin'},token:'one'});state.post.mockReset();changed=vi.fn()
})
afterEach(()=>{w?.unmount();w=null;vi.unstubAllGlobals()})
async function mount(user=target(),locale='en',onFocus=()=>{}){
 props=reactive({user});const Child=withClientRender(Sheet,readFileSync(new URL('./AdjustPointsSheet.vue',import.meta.url),'utf8'))
 w=mountHost(defineComponent({setup:()=>()=>h(Child,{...props,onChanged:changed})}),{onFocus,plugins:[createI18n({legacy:false,locale,messages})]});await tick()
}
async function field(id,value){const n=w.find(n=>n.props.id===id);n.props['onUpdate:modelValue'](value);await tick()}
async function submit(){await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});await tick()}
it.each(['user','demo'])('preview_validation_and_retry_identity (%s)',async role=>{
 await mount(target(7,role));await field('adjust-amount','0005');await field('adjust-reason','other');await field('adjust-reason-text','  Event correction  ');await field('adjust-note','  PRIVATE  ')
 expect(w.text()).toContain('45');expect(w.text()).toContain('Preview only')
 state.post.mockImplementation(()=>{expect(sessionStorage.getItem(key())).toBeTruthy();return Promise.reject(new Error('lost'))})
 await submit();const [url,payload]=state.post.mock.calls[0]
 expect(url).toBe('/admin/users/7/points/adjust');expect(payload).toMatchObject({amount:'5',currency:role==='demo'?'demo':'real',direction:'add',reason_code:'other',reason_text:'Event correction',internal_note:'PRIVATE'})
 expect(payload).not.toHaveProperty('total_points');expect(payload.request_key).toMatch(/^[0-9a-f-]{36}$/)
 await submit();expect(state.post.mock.calls[1]).toEqual([url,payload]);expect(w.text()).toContain('Reconcile')
})
it.each([['user','add'],['user','remove'],['demo','add'],['demo','remove']])('adjust_lost_reply_close_reopen_reload_reuses_intent (%s %s)',async(role,direction)=>{
 await mount(target(7,role));await field('adjust-direction',direction);await field('adjust-amount','5');await field('adjust-reason','deposit_correction')
 state.post.mockRejectedValueOnce(new Error('committed reply lost'));await submit();const sent=structuredClone(state.post.mock.calls[0])
 w.unmount();w=null;await mount(target(7,role,95));expect(w.find(n=>n.props.id==='adjust-amount').props.disabled).toBe(true)
 state.post.mockResolvedValueOnce({data:{success:true,total_points:45,demo_total_points:45}});await submit()
 expect(state.post.mock.calls[1]).toEqual(sent);expect(sessionStorage.getItem(key())).toBeNull();expect(changed).toHaveBeenCalledTimes(1)
 w.unmount();w=null;await mount(target(7,role));await field('adjust-amount','2');state.post.mockResolvedValueOnce({data:{success:true}});await submit()
 expect(state.post.mock.calls[2][1].request_key).not.toBe(sent[1].request_key)
})
it('unresolved_adjustment_blocks_edited_intent including hash conflict and pause',async()=>{
 await mount();await field('adjust-amount','5');state.post.mockRejectedValue({response:{status:409,data:{code:'point_operation_conflict'}}});await submit()
 const sent=structuredClone(state.post.mock.calls[0]);await field('adjust-amount','30');await field('adjust-direction','remove')
 state.post.mockRejectedValue({response:{status:503}});await submit();expect(state.post.mock.calls[1]).toEqual(sent);expect(sessionStorage.getItem(key())).toBeTruthy()
})
it('adjust_account_target_switch_isolated drops late completion without deleting pending intent',async()=>{
 let focuses=0;await mount(target(),'en',()=>focuses++);await field('adjust-amount','5');const old=pending();state.post.mockReturnValueOnce(old.promise)
 const sending=submit();await tick();props.user=target(8);await tick();await submit();const before=focuses;old.resolve({data:{success:true}});await sending;expect(focuses).toBe(before)
 expect(sessionStorage.getItem(key())).toBeTruthy();expect(changed).not.toHaveBeenCalled();expect(w.find(n=>n.props.id==='adjust-amount').value).toBe('')
 state.auth.user={id:2,account_role:'admin'};state.auth.token='two';props.user=target();await tick()
 expect(w.find(n=>n.props.id==='adjust-amount').value).toBe('');expect(state.post).toHaveBeenCalledTimes(1)
})
it('adjust_storage_failure_prevents_request and corrupted intent fails closed',async()=>{
 await mount();await field('adjust-amount','5');vi.spyOn(sessionStorage,'setItem').mockImplementation(()=>{throw Error('quota')});await submit()
 expect(state.post).not.toHaveBeenCalled();expect(w.text()).toContain('storage')
 w.unmount();w=null;sessionStorage.setItem.mockRestore();sessionStorage.setItem(key(),'{bad');await mount();await field('adjust-amount','5');await submit();expect(state.post).not.toHaveBeenCalled()
})
it('request_preview_and_unsafe_balance_exact; remove/Other require a public reason',async()=>{
 await mount(target(7,'demo','18446744073709551615'));await field('adjust-amount','1');expect(w.text().replace(/[.,\s\u00a0\u202f]/g,'')).toContain('18446744073709551615');expect(w.text()).toContain('safely');await submit();expect(state.post).not.toHaveBeenCalled()
 props.user=target(8,'demo','9007199254740991');await tick();await field('adjust-amount','1');expect(w.text()).toContain('safely');await submit();expect(state.post).not.toHaveBeenCalled()
 await field('adjust-direction','remove');await field('adjust-amount','9007199254740992');await submit();expect(state.post).not.toHaveBeenCalled()
 await field('adjust-amount','1');await submit();expect(state.post).not.toHaveBeenCalled();await field('adjust-reason','other');await submit();expect(state.post).not.toHaveBeenCalled()
 await field('adjust-reason-text','Valid reason');state.post.mockResolvedValue({data:{success:true}});await submit();expect(state.post.mock.calls[0][1].amount).toBe('1')
})
it.each(['en','my','id'])('adjustment labels localized (%s)',async locale=>{await mount(target(),locale);expect(w.text()).not.toContain('pointChanges.');expect(w.find(n=>n.props.for==='adjust-amount')).toBeTruthy()})
it('unsafe numeric amount API is never accepted; 422 releases proof and token changes retain it',async()=>{
 await mount();await field('adjust-amount',9007199254740992);await submit();expect(state.post).not.toHaveBeenCalled()
 await field('adjust-amount','5');state.post.mockRejectedValueOnce({response:{status:422,data:{code:'insufficient_points'}}});await submit();const first=state.post.mock.calls[0][1].request_key;expect(sessionStorage.getItem(key())).toBeNull()
 const old=pending();state.post.mockReturnValueOnce(old.promise);const sending=submit();await tick();expect(state.post.mock.calls[1][1].request_key).not.toBe(first)
 state.auth.token='renewed';await tick();old.resolve({data:{success:true}});await sending;expect(sessionStorage.getItem(key())).toBeTruthy();expect(changed).not.toHaveBeenCalled()
})
it('failed submit focuses the error summary and currency changes reconcile the original currency',async()=>{
 let focused;await mount(target(),'en',n=>focused=n);await submit();expect(focused.props.role).toBe('alert')
 await field('adjust-amount','5');state.post.mockRejectedValueOnce(new Error('lost'));await submit();const sent=structuredClone(state.post.mock.calls[0])
 props.user=target(7,'demo');await tick();state.post.mockResolvedValueOnce({data:{success:true}});await submit();expect(state.post.mock.calls[1]).toEqual(sent)
})
it('logout disables submission while keeping the old admin intent for reconciliation',async()=>{
 await mount();await field('adjust-amount','5');state.post.mockRejectedValueOnce(new Error('lost'));await submit()
 state.auth.user=null;state.auth.token=null;await tick();await field('adjust-amount','8');await submit()
 expect(state.post).toHaveBeenCalledTimes(1);expect(sessionStorage.getItem(key())).toBeTruthy()
})
