import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { reactive } from 'vue'
import Activity from './ActivityView.vue'
import { flushHistory, historyGlobals, mountHistory, setHistoryField } from '@/test-utils/historyHost'
import '@/test-utils/materialIcon'
const state = vi.hoisted(() => ({ auth:null, kiosk:false, get:vi.fn() }))
vi.mock('@/services/api', () => ({ isKioskMode:()=>state.kiosk, default:{get:(...args)=>state.get(...args)} }))
vi.mock('@/store/auth', () => ({ useAuthStore:()=>state.auth }))
vi.mock('vue-router', async()=>{const {defineComponent,h}=await import('vue');return {RouterLink:defineComponent({props:['to'],setup:(p,{slots})=>()=>h('a',{href:p.to},slots.default?.())})}})
vi.mock('@/components/DemoDataBadge.vue', async()=>({default:(await import('vue')).defineComponent({render:()=>null})}))
vi.mock('@/utils/voucher',()=>({voucherQrDataUrl:async()=> 'data:image/png;base64,test',voucherImageDataUrl:vi.fn()}))
let w, win
const event = (id, extra={}) => ({ id:`adjustment-${id}`, kind:'adjustment', occurred_at:'2026-12-02T16:00:00Z', currency:'real', simulated:false, materials:[], points:3, item:{description:`Account event ${id}`}, ...extra })
const reply = (events, next_cursor=null) => ({data:{success:true,events,next_cursor}})
const pending = () => {let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b});promise.catch(()=>{});return {resolve,reject,promise}}
const button = attr => w.find(n=>n.type==='button' && n.props[attr]!==undefined)
async function mount(locale='en') { w=await mountHistory(Activity,'ActivityView',locale); return w }
async function open(filter) {button(`data-${filter}-chip`).props.onClick();await flushHistory()}
async function kind(value) {await open('type');w.find(n=>n.props['data-kind']===value).props.onClick();await flushHistory()}
async function dates(from,to) {
 await open('date');button('data-pick-dates').props.onClick();await flushHistory()
 await setHistoryField(w,'history-from',from);await setHistoryField(w,'history-to',to)
 button('data-apply-dates').parent.props.onSubmit(new Event('submit',{cancelable:true}));await flushHistory()
}
beforeEach(()=>{state.kiosk=false;state.auth=reactive({user:{id:1,account_role:'user'},token:'one',isDemo:false});state.get.mockReset().mockResolvedValue(reply([event(1)],'cursor-1'));win=historyGlobals().win})
afterEach(()=>{w?.unmount();w=null;vi.unstubAllGlobals()})

it('activity_filters_paging_retry_and_account_switch',async()=>{
 await mount();expect(state.get).toHaveBeenLastCalledWith('/user/activity',{params:{kind:'all'}});expect(w.text()).toContain('Account event 1')
 state.get.mockResolvedValueOnce(reply([event(2)],'cursor-2'));await button('data-activity-more').props.onClick();await flushHistory()
 expect(state.get).toHaveBeenLastCalledWith('/user/activity',{params:{kind:'all',cursor:'cursor-1'}})
 expect(w.text()).toContain('Account event 1');expect(w.text()).toContain('Account event 2')
 state.get.mockRejectedValueOnce(new Error('offline'));await button('data-activity-more').props.onClick();await flushHistory()
 expect(w.find(n=>n.props.role==='alert')).toBeTruthy();expect(w.text()).toContain('Account event 2')
 state.get.mockResolvedValueOnce(reply([event(3)]));await button('data-activity-retry').props.onClick();await flushHistory()
 expect(state.get).toHaveBeenLastCalledWith('/user/activity',{params:{kind:'all',cursor:'cursor-2'}});expect(w.text()).toContain('Account event 3')
 await dates('2026-12-03','2026-12-03');await kind('adjustment')
 expect(state.get).toHaveBeenLastCalledWith('/user/activity',{params:{kind:'adjustment',from:'2026-12-03',to:'2026-12-03'}})
 const old=pending();state.get.mockReturnValueOnce(old.promise);await kind('all')
 const newest=pending();state.get.mockReturnValueOnce(newest.promise);state.auth.user={id:2,account_role:'demo'};state.auth.isDemo=true;state.auth.token='two';await flushHistory()
 expect(w.text()).not.toContain('Account event');old.resolve(reply([event(90)]));await flushHistory();expect(w.text()).not.toContain('Account event 90')
 newest.resolve(reply([event(20,{currency:'demo',simulated:true})]));await flushHistory();expect(w.text()).toContain('Account event 20')
})
it('invalid draft dates do not send; a preset and retry use current filters even with empty results',async()=>{
 state.get.mockResolvedValue(reply([]));await mount();await open('date');button('data-pick-dates').props.onClick();await flushHistory();await setHistoryField(w,'history-from','2026-12-04');const calls=state.get.mock.calls.length
 await setHistoryField(w,'history-to','2026-12-03');expect(state.get).toHaveBeenCalledTimes(calls);expect(w.find(n=>n.props.role==='alert')).toBeTruthy()
 state.get.mockRejectedValueOnce(new Error('offline'));w.find(n=>n.props['data-range']==='7d').props.onClick();await flushHistory()
 state.get.mockResolvedValueOnce(reply([]));await button('data-activity-retry').props.onClick();await flushHistory()
 const params=state.get.mock.calls.at(-1)[1].params
 expect(params.kind).toBe('all');expect(params.from).toBeTruthy();expect(params.to).toBeTruthy();expect(params).not.toHaveProperty('material')
 expect(w.text()).toContain('No activity matches');expect(w.find(n=>n.props.role==='dialog')).toBeUndefined()
})
it('a return during Load more does not cancel it; a later failed refresh keeps rows silently',async()=>{
 await mount();const old=pending();state.get.mockReturnValueOnce(old.promise);button('data-activity-more').props.onClick();await flushHistory()
 const calls=state.get.mock.calls.length;win.dispatchEvent(new Event('focus'));await flushHistory()
 expect(state.get).toHaveBeenCalledTimes(calls)
 old.resolve(reply([event(90)]));await flushHistory()
 expect(w.text()).toContain('Account event 1');expect(w.text()).toContain('Account event 90')
})
it('a single-page refresh replaces page one when it succeeds',async()=>{
 await mount();state.get.mockResolvedValueOnce(reply([event(8)]));win.dispatchEvent(new Event('focus'));await flushHistory()
 expect(state.get).toHaveBeenLastCalledWith('/user/activity',{params:{kind:'all'}});expect(w.text()).toContain('Account event 8');expect(w.text()).not.toContain('Account event 1')
})
it('token and filter changes discard stale errors and finally; disposal drops pending work',async()=>{
 await mount();const old=pending();state.get.mockReturnValueOnce(old.promise);win.dispatchEvent(new Event('pageshow'));await flushHistory()
 const fresh=pending();state.get.mockReturnValueOnce(fresh.promise);state.auth.token='new-token';await flushHistory();old.reject(new Error('old error'));await flushHistory()
 expect(w.find(n=>n.props['aria-busy']==='true')).toBeTruthy();expect(w.find(n=>n.props.role==='alert')).toBeUndefined()
 w.unmount();w=null;fresh.reject(new Error('unmounted'));await flushHistory()
})
it('kiosk keeps other Activity and offers no cashout filter or payout dialog',async()=>{
 state.kiosk=true;state.get.mockResolvedValue(reply([event(1)]));await mount();expect(w.text()).toContain('Account event 1');await open('type')
 expect(w.find(n=>n.props['data-kind']==='cashout')).toBeUndefined()
 expect(state.get.mock.calls.every(([url])=>url==='/user/activity')).toBe(true)
})
it.each(['en','my','id','zh-Hans','ta'])('Activity controls are localized (%s)',async locale=>{
 await mount(locale);await open('type');expect(w.text()).not.toContain('activityFeed.');expect(w.text()).not.toContain('rewardHistory.');expect(w.text()).not.toContain('activity.filter.')
 expect(w.find(n=>n.props.role==='dialog')).toBeTruthy()
})
it('selected specific kind remains visible when the sheet closes',async()=>{
 await mount();await kind('adjustment')
 expect(w.text()).toContain('Point adjustments')
})
it('server_activity_reasons_after_seen_reset renders lasting preset/custom reasons with legacy fallback',async()=>{
 state.get.mockResolvedValue(reply([event(1,{public_reason:{code:'demo_reset',text:'Demo points reset'}}),event(2,{public_reason:{code:'other',text:'Correction from booth'}}),event(3)]))
 await mount();expect(w.text()).toContain('Demo points reset');expect(w.text()).toContain('Correction from booth');expect(w.text()).toContain('Account event 3')
 win.dispatchEvent(new Event('focus'));await flushHistory();expect(w.text()).toContain('Demo points reset')
})
it('manual dates replace preset labels and kiosk transition resets a cashout-only filter',async()=>{
 await mount();await open('date');w.find(n=>n.props['data-range']==='7d').props.onClick();await flushHistory()
 await dates('2026-12-01','2026-12-03');await kind('cashout')
 expect(w.text()).toContain('1 Dec');expect(w.text()).not.toContain('Last 7 days')
 state.kiosk=true;state.auth.user={id:2,account_role:'user'};await flushHistory()
 expect(state.get).toHaveBeenLastCalledWith('/user/activity',{params:{kind:'all',from:'2026-12-01',to:'2026-12-03'}})
})

import { ref } from 'vue'
import { messages } from '@/locales'
const cashItem = (status) => ({ id:7, simulated:false, status, amount_sen:500, points_spent:500, destination:{type:'ewallet',provider:'TNG',bank_code:null,masked:'•••• 4821'},
  payout_reference:null, reject_reason:null, claimed_at:null, refunded_at:null, paid_at:null, due_at:'2026-12-04T00:00:00+08:00', created_at:'2026-12-02T16:00:00Z', provenance:'live' })
it('payout poll patches cash-out rows in place: no reload, no Loading line, loaded pages kept',async()=>{
 const shared=ref(null)
 state.get.mockResolvedValueOnce(reply([{id:'cashout-7',kind:'cashout',occurred_at:'2026-12-02T17:00:00Z',currency:'real',simulated:false,materials:[],points:-500,item:cashItem('processing')},event(1)],'cursor-1'))
 w=await mountHistory(Activity,'ActivityView','en',{cashOutItems:shared})
 state.get.mockResolvedValueOnce(reply([event(2)]));await button('data-activity-more').props.onClick();await flushHistory()
 const calls=state.get.mock.calls.length
 shared.value=[cashItem('paid')];await flushHistory()
 expect(state.get).toHaveBeenCalledTimes(calls)
 expect(w.text()).toContain('Account event 2')
 expect(w.text()).toContain(messages.en.cashOut.status.paid)
 expect(w.text()).not.toContain(messages.en.activityFeed.loading)
})
it('return refresh keeps rows, shows no Loading line and no error when it fails',async()=>{
 await mount();expect(w.text()).toContain('Account event 1')
 const next=pending();state.get.mockReturnValueOnce(next.promise)
 win.dispatchEvent(new Event('focus'));await flushHistory()
 expect(w.text()).toContain('Account event 1');expect(w.text()).not.toContain(messages.en.activityFeed.loading)
 next.reject(new Error('offline'));await flushHistory()
 expect(w.text()).toContain('Account event 1');expect(w.find(n=>n.props.role==='alert')).toBeUndefined()
})
it('return refresh does not truncate pages loaded with Load more',async()=>{
 await mount();state.get.mockResolvedValueOnce(reply([event(2)]));await button('data-activity-more').props.onClick();await flushHistory()
 const calls=state.get.mock.calls.length
 win.dispatchEvent(new Event('focus'));await flushHistory()
 expect(state.get).toHaveBeenCalledTimes(calls);expect(w.text()).toContain('Account event 2')
})
