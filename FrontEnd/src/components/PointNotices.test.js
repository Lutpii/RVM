import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { defineComponent, h, provide, reactive, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import { usePointNotices } from '@/composables/usePointNotices'
import Notices from './PointNotices.vue'
import Toast from './ToastNotice.vue'
const api=vi.hoisted(()=>({get:vi.fn(),post:vi.fn()}))
vi.mock('@/services/api',()=>({default:api,isKioskMode:()=>false}))
let w,auth,feed,win,doc
const tick=async()=>{for(let i=0;i<20;i++)await nextTick()}
const notice=(id,direction='add',points=5,extra={})=>({id,direction,points,currency:'real',reason_code:'other',reason_text:`Reason ${id}`,created_at:'2026-12-03T00:00:00Z',...extra})
const reply=notices=>({data:{success:true,notices}})
const pending=()=>{let resolve,reject;return {promise:new Promise((r,j)=>{resolve=r;reject=j}),resolve:v=>resolve(v),reject:e=>reject(e)}}
beforeEach(()=>{
 auth=reactive({user:{id:1,account_role:'user'},token:'one',isLoggedIn:true,isDemo:false,mustChangePassword:false,fetchMe:vi.fn()})
 win=new EventTarget();doc=new EventTarget();doc.visibilityState='visible';vi.stubGlobal('window',win);vi.stubGlobal('document',doc)
 api.get.mockReset().mockResolvedValue(reply([]));api.post.mockReset().mockResolvedValue({data:{success:true}})
 Toast.render=withClientRender(Toast,readFileSync(new URL('./ToastNotice.vue',import.meta.url),'utf8')).render
})
afterEach(()=>{w?.unmount();w=null;vi.unstubAllGlobals()})
async function mount(locale='en'){
 const Child=withClientRender(Notices,readFileSync(new URL('./PointNotices.vue',import.meta.url),'utf8'))
 w=mountHost(defineComponent({setup(){feed=usePointNotices(auth);provide('pointNotices',feed);return()=>h('div',[h(Child,{kind:'add'}),h(Child,{kind:'remove'})])}}),{plugins:[createI18n({legacy:false,locale,messages})]});await tick()
}
const button=attr=>w.find(n=>n.type==='button'&&n.props[attr]!==undefined)
it('grouped_add_remove_display_and_ack uses displayed snapshots only',async()=>{
 api.get.mockResolvedValueOnce(reply([notice(1),notice(2,'add',7),notice(3,'remove',4),notice(4,'remove',6)]));await mount()
 expect(w.text()).toContain('12');expect(w.text()).toContain('10');for(let id=1;id<=4;id++)expect(w.text()).toContain(`Reason ${id}`)
 expect(api.post).toHaveBeenCalledWith('/user/point-notices/seen',{ids:[1,2]})
 expect(api.post.mock.calls.flatMap(([,b])=>b.ids)).not.toContain(3)
 const ack=pending();api.post.mockReturnValueOnce(ack.promise);const dismiss=button('data-notice-dismiss').props.onClick();await tick()
 api.get.mockResolvedValueOnce(reply([notice(3,'remove',4),notice(4,'remove',6),notice(5,'remove',9)]));await feed.refresh();await tick()
 expect(api.post.mock.calls[1][1]).toEqual({ids:[3,4]});ack.resolve({data:{success:true}});await dismiss;await tick()
 expect(w.text()).toContain('Reason 5');expect(api.post.mock.calls.flatMap(([,b])=>b.ids)).not.toContain(5)
})
it('failed_fetch_ack_and_account_switch discard stale continuations and keep retryable rows',async()=>{
 api.get.mockRejectedValueOnce(new Error('offline'));await mount();expect(button('data-notice-fetch-retry')).toBeTruthy()
 api.get.mockResolvedValueOnce(reply([notice(1,'remove')]));await button('data-notice-fetch-retry').props.onClick();await tick()
 api.post.mockRejectedValueOnce(new Error('offline'));await button('data-notice-dismiss').props.onClick();await tick();expect(w.text()).toContain('Reason 1')
 const old=pending();api.post.mockReturnValueOnce(old.promise);const acknowledging=button('data-notice-dismiss').props.onClick();await tick()
 api.get.mockResolvedValueOnce(reply([notice(2,'remove',3,{currency:'demo'})]));auth.user={id:2,account_role:'demo'};auth.isDemo=true;auth.token='two';await tick()
 old.resolve({data:{success:true}});await acknowledging;await tick();expect(w.text()).toContain('Reason 2');expect(w.text()).toContain('Simulated');expect(w.text()).not.toContain('Reason 1')
 const fetch=pending();api.get.mockReturnValueOnce(fetch.promise);const refreshing=feed.refresh();auth.user={id:3,account_role:'user'};auth.isDemo=false;auth.token='three';api.get.mockResolvedValueOnce(reply([]));await tick()
 fetch.resolve(reply([notice(99)]));await refreshing;await tick();expect(w.text()).not.toContain('Reason 99')
})
it('addition ack failure retries only displayed IDs; hidden fetch does not acknowledge',async()=>{
 doc.visibilityState='hidden';api.get.mockResolvedValueOnce(reply([notice(1)]));api.post.mockRejectedValueOnce(new Error('lost ack'));await mount();expect(api.post).not.toHaveBeenCalled()
 doc.visibilityState='visible';doc.dispatchEvent(new Event('visibilitychange'));await tick();expect(api.post).toHaveBeenCalledTimes(1)
 api.get.mockResolvedValueOnce(reply([notice(1),notice(2)]));await feed.refresh();await tick();await button('data-notice-ack-retry').props.onClick();await tick()
 expect(api.post.mock.calls[1][1]).toEqual({ids:[1]})
})
it('notice_sum_above_safe_limit_exact and individual preset reasons, without private notes',async()=>{
 api.get.mockResolvedValueOnce(reply([notice(1,'remove','9007199254740991',{reason_code:'demo_reset',reason_text:null,internal_note:'SECRET'}),notice(2,'remove','9007199254740991')]))
 await mount();expect(w.text()).toContain('18014398509481982');expect(w.text()).toContain('Demo points reset');expect(w.text()).not.toContain('SECRET')
})
it.each(['en','my','id'])('notice labels localized (%s)',async locale=>{api.get.mockResolvedValueOnce(reply([notice(1,'remove',3,{reason_code:'misuse',reason_text:null})]));await mount(locale);expect(w.text()).not.toContain('pointChanges.');expect(button('data-notice-dismiss')).toBeTruthy()})
it('poll reloads /me only when a new notice arrives, and admins do not poll',async()=>{
 await mount();expect(api.get).toHaveBeenCalledWith('/user/point-notices');expect(auth.fetchMe).not.toHaveBeenCalled()
 await feed.refresh();await tick();expect(auth.fetchMe).not.toHaveBeenCalled()
 api.get.mockResolvedValueOnce(reply([notice(9,'remove',2)]));await feed.refresh();await tick();expect(auth.fetchMe).toHaveBeenCalledOnce()
 api.get.mockResolvedValueOnce(reply([notice(9,'remove',2)]));await feed.refresh();await tick();expect(auth.fetchMe).toHaveBeenCalledOnce()
 w.unmount();w=null;api.get.mockClear();auth.user={id:7,account_role:'admin'};auth.token='admin'
 await mount();await feed.refresh();await tick();expect(api.get).not.toHaveBeenCalledWith('/user/point-notices')
})
