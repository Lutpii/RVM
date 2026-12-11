import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { nextTick, reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Sheet from './ResetDemoPointsSheet.vue'
import './testSheet'
const api=vi.hoisted(()=>({post:vi.fn()}));vi.mock('@/services/api',()=>({default:api}))
const state=vi.hoisted(()=>({auth:null}));vi.mock('@/store/auth',()=>({useAuthStore:()=>state.auth}))
beforeEach(()=>{const values=new Map();vi.stubGlobal('sessionStorage',{getItem:k=>values.get(k)??null,setItem:(k,v)=>values.set(k,String(v)),removeItem:k=>values.delete(k)});state.auth=reactive({user:{id:1,account_role:'admin'},token:'one'});api.post.mockReset()})
let w;afterEach(()=>{w?.unmount();w=null;vi.unstubAllGlobals()})
const mount=()=>{w=mountHost(withClientRender(Sheet,readFileSync(new URL('./ResetDemoPointsSheet.vue',import.meta.url),'utf8')),{props:{count:5},plugins:[createI18n({legacy:false,locale:'en',messages})]})}
const tick=async()=>{for(let i=0;i<12;i++)await nextTick()}
const submit=async()=>{await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});await tick()}
it('reset_all_lost_reply_reopen_reload_reuses_key and reset_all_resolved_new_intent_gets_new_key',async()=>{
 let balance=50, originalKey, operations=0
 // Simulate 13a's proven once-only API: the first reply is lost after commit.
 api.post.mockImplementation(async(url,body)=>{if(body.request_key!==originalKey){originalKey=body.request_key;balance=0;operations++;throw Error('committed reply lost')}return {data:{success:true,reset_accounts:5}}})
 mount();await submit();const first=structuredClone(api.post.mock.calls[0]);expect(first[1].request_key).toMatch(/^[0-9a-f-]{36}$/);expect(balance).toBe(0)
 balance=17;w.unmount();mount();await submit();expect(api.post.mock.calls[1]).toEqual(first);expect(balance).toBe(17);expect(operations).toBe(1)
 expect(sessionStorage.getItem('rvm_pending_demo_reset:1')).toBeNull()
 w.unmount();mount();api.post.mockResolvedValueOnce({data:{success:true,reset_accounts:1}});await submit();expect(api.post.mock.calls[2][1].request_key).not.toBe(first[1].request_key)
})
it('reset_all_account_switch_does_not_replay or clear another admin intent',async()=>{
 mount();let finish;api.post.mockReturnValueOnce(new Promise(r=>finish=r));const sending=submit();await tick()
 state.auth.user={id:2,account_role:'admin'};state.auth.token='two';await tick();finish({data:{success:true}});await sending
 expect(sessionStorage.getItem('rvm_pending_demo_reset:1')).toBeTruthy();expect(api.post).toHaveBeenCalledTimes(1)
 api.post.mockRejectedValueOnce(new Error('offline'));await submit();expect(api.post.mock.calls[1][1].request_key).not.toBe(api.post.mock.calls[0][1].request_key)
})
it('reset storage failures block requests, including silent writes',async()=>{
 mount();vi.spyOn(sessionStorage,'setItem').mockImplementation(()=>{});await submit();expect(api.post).not.toHaveBeenCalled();expect(w.text()).toContain('storage')
})
it('reset sheet shows open demo requests',async()=>{
 w=mountHost(withClientRender(Sheet,readFileSync(new URL('./ResetDemoPointsSheet.vue',import.meta.url),'utf8')),{props:{count:5},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 expect(w.text()).toContain('This affects 5 demo accounts')
 api.post.mockRejectedValue({response:{status:409,data:{code:'simulated_cash_outs_open',count:2}}})
 await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});await nextTick()
 expect(w.text()).toContain('Finish or reject 2 demo cash-out requests first');expect(w.text()).toContain('Reset to 0')
})
it('locales complete',()=>{for(const lang of ['en','my','id']) {expect(messages[lang].adminAccounts).toBeTruthy();expect(Object.keys(messages[lang].adminAccounts)).toEqual(Object.keys(messages.en.adminAccounts))}})
