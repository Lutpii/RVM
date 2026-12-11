import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { reactive, ref } from 'vue'
import { messages } from '@/locales'
import CashHistory from './CashOutHistoryView.vue'
import { historyGlobals, mountHistory, setHistoryField, flushHistory, cashRow, nodeText } from '@/test-utils/historyHost'
const state = vi.hoisted(() => ({ kiosk:false, auth:null, query:{}, shared:null, get:vi.fn() }))
vi.mock('@/services/api', () => ({ isKioskMode:()=>state.kiosk, default:{ get:(...args)=>state.get(...args) } }))
vi.mock('@/store/auth', () => ({ useAuthStore:()=>state.auth }))
vi.mock('vue-router', async () => { const {defineComponent,h}=await import('vue');return {useRoute:()=>({query:state.query}),
  RouterLink:defineComponent({props:['to'],setup:p=>()=>h('a',{href:typeof p.to==='string'?p.to:p.to.path})})} })
let w, win
beforeEach(()=>{ state.kiosk=false; state.query={}; state.shared=null; state.auth=reactive({user:{id:1,account_role:'user'}, token:'token-1',isDemo:false});
  state.get.mockReset().mockResolvedValue({data:{success:true,redemptions:[cashRow()]}}); win=historyGlobals().win })
afterEach(()=>{w?.unmount();w=null;vi.unstubAllGlobals()})
async function mount(locale='en'){w=await mountHistory(CashHistory,'CashOutHistoryView',locale,{'cashOutItems':state.shared});return w}
const retry = () => w.find(n=>n.props['data-history-retry']!==undefined)
const clear = () => w.find(n=>n.props['data-history-clear']!==undefined)
const pending = () => { let resolve,reject; const promise=new Promise((a,b)=>{resolve=a;reject=b});return {promise,resolve,reject} }

it.each(['UTC','America/Los_Angeles','Asia/Tokyo'])('cashout_dates_request_myt_bounds (%s)',async zone=>{
 const previous=process.env.TZ; process.env.TZ=zone
 try { await mount(); await setHistoryField(w,'history-from','2026-12-03');await setHistoryField(w,'history-to','2026-12-03')
  expect(state.get).toHaveBeenLastCalledWith('/user/redemptions',{params:{from:'2026-12-03',to:'2026-12-03'}})
  expect(w.text()).toContain('3 Dec 2026');expect(w.text()).not.toContain('2 Dec 2026')
 } finally {if (previous === undefined) delete process.env.TZ; else process.env.TZ=previous}
})
it('cashout_invalid_reversed_empty_and_retry',async()=>{
 await mount(); await setHistoryField(w,'history-from','2026-12-04');const count=state.get.mock.calls.length
 await setHistoryField(w,'history-to','2026-12-03');expect(state.get).toHaveBeenCalledTimes(count)
 expect(w.find(n=>n.props.role==='alert')).toBeTruthy()
 await setHistoryField(w,'history-from','2026-02-30');expect(state.get).toHaveBeenCalledTimes(count)
 state.get.mockRejectedValueOnce({response:{status:422,data:{message:'Invalid dates from server'}}})
 await clear().props.onClick();await flushHistory();expect(w.text()).toContain('Invalid dates from server')
 state.get.mockResolvedValueOnce({data:{success:true,redemptions:[]}})
 await retry().props.onClick();await flushHistory();expect(w.text()).toContain('No cash-outs yet.')
 expect(state.get).toHaveBeenLastCalledWith('/user/redemptions',{params:{}})
 state.get.mockRejectedValueOnce(new Error('offline'));await setHistoryField(w,'history-from','2026-12-03')
 state.get.mockResolvedValueOnce({data:{redemptions:[]}});await retry().props.onClick();await flushHistory()
 expect(state.get).toHaveBeenLastCalledWith('/user/redemptions',{params:{from:'2026-12-03'}})
})
it('cashout_filter_replies_cannot_replace_newer_scope',async()=>{
 await mount();const old=pending();state.get.mockReturnValueOnce(old.promise);await setHistoryField(w,'history-from','2026-12-03')
 state.get.mockResolvedValueOnce({data:{redemptions:[cashRow(20,{payout_reference:'NEW-20'})]}})
 await setHistoryField(w,'history-to','2026-12-03');old.resolve({data:{redemptions:[cashRow(10,{payout_reference:'OLD-10'})]}});await flushHistory()
 expect(w.text()).toContain('NEW-20');expect(w.text()).not.toContain('OLD-10')
 const accountOld=pending();state.get.mockReturnValueOnce(accountOld.promise);win.dispatchEvent(new Event('focus'));await flushHistory()
 state.get.mockResolvedValueOnce({data:{redemptions:[cashRow(30,{payout_reference:'ACCOUNT-30'})]}})
 state.auth.user={id:2,account_role:'demo'};state.auth.isDemo=true;await flushHistory()
 accountOld.reject({response:{data:{message:'STALE ERROR'}}});await flushHistory()
 expect(w.text()).toContain('ACCOUNT-30');expect(w.text()).not.toContain('STALE ERROR')
 const clearOld=pending(), newest=pending();state.get.mockReturnValueOnce(clearOld.promise);await setHistoryField(w,'history-from','2026-12-02')
 state.get.mockReturnValueOnce(newest.promise);await clear().props.onClick();await flushHistory()
 clearOld.resolve({data:{redemptions:[cashRow(40)]}});await flushHistory()
 expect(w.find(n=>n.props['aria-busy']==='true')).toBeTruthy()
 newest.resolve({data:{redemptions:[]}});await flushHistory();expect(w.text()).toContain('No cash-outs yet.')
 const gone=pending();state.get.mockReturnValueOnce(gone.promise);win.dispatchEvent(new Event('pageshow'));await flushHistory()
 w.unmount();w=null;gone.reject(new Error('after unmount'));await flushHistory()
})
it('cashout_history_keeps_masking_and_kiosk_refusal',async()=>{
 await mount();expect(w.text()).toContain('RM 5.00');expect(w.text()).not.toContain('701234564821')
 const row=w.find(n=>n.type==='button'&&n.props.class==='row');await row.props.onClick();await flushHistory()
 expect(w.text()).toContain('•••• 4821');expect(w.text()).toContain('REF-11A');expect(w.find(n=>n.props.role==='dialog')).toBeTruthy()
 w.unmount();w=null;state.kiosk=true;state.get.mockClear();await mount()
 expect(state.get).not.toHaveBeenCalled();expect(w.text()).toContain('own account')
})
it.each(['en','my','id'])('history filter labels are translated (%s)',async locale=>{
 await mount(locale);expect(w.text()).not.toContain('rewardHistory.');expect(w.find(n=>n.props.for==='history-from')).toBeTruthy()
})

it('return refresh keeps the receipt open and updates it without crossing filters',async()=>{
 await mount();await w.find(n=>n.type==='button'&&n.props.class==='row').props.onClick();await flushHistory()
 state.get.mockResolvedValueOnce({data:{redemptions:[cashRow(1,{status:'rejected',payout_reference:null,reject_reason:'not_registered',refunded_at:'2026-12-03T16:00:00Z'})]}})
 win.dispatchEvent(new Event('focus'));await flushHistory()
 const dialog=w.find(n=>n.props.role==='dialog');expect(dialog).toBeTruthy();expect(nodeText(dialog)).toContain(messages.en.cashOut.history.returned.replace('{points}', '500'))
 await setHistoryField(w,'history-from','2026-12-03');expect(w.find(n=>n.props.role==='dialog')).toBeUndefined()
})

it('global payout updates revalidate the current filtered history without copying unfiltered rows',async()=>{
 state.shared=ref(null);await mount();await setHistoryField(w,'history-from','2026-12-03')
 state.get.mockResolvedValueOnce({data:{redemptions:[cashRow(1,{payout_reference:'CURRENT-FILTER'})]}})
 state.shared.value=[cashRow(9,{payout_reference:'OUTSIDE-DATES'})];await flushHistory()
 expect(state.get).toHaveBeenLastCalledWith('/user/redemptions',{params:{from:'2026-12-03'}})
 expect(w.text()).toContain('CURRENT-FILTER');expect(w.text()).not.toContain('OUTSIDE-DATES')
})
it('background refresh keeps the list visible (no blink on every payout poll)',async()=>{
 state.shared=ref(null);await mount();expect(w.text()).toContain('REF-11A')
 const next=pending();state.get.mockReturnValueOnce(next.promise)
 state.shared.value=[cashRow(1)];await flushHistory()
 expect(w.text()).toContain('REF-11A');expect(w.find(n=>n.props['aria-busy']==='true'||n.props['aria-busy']===true)).toBeUndefined()
 next.resolve({data:{success:true,redemptions:[cashRow(2,{payout_reference:'REF-NEW'})]}});await flushHistory()
 expect(w.text()).toContain('REF-NEW')
 // A failed background refresh keeps the rows and shows no error.
 state.get.mockRejectedValueOnce(new Error('offline'));win.dispatchEvent(new Event('focus'));await flushHistory()
 expect(w.text()).toContain('REF-NEW');expect(retry()).toBeUndefined()
})
