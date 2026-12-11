import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { reactive } from 'vue'
import { readFileSync } from 'node:fs'
import { withClientRender } from '@/test-utils/mountHost'
import VoucherModal from '@/components/VoucherModal.vue'
import History from './VoucherHistoryView.vue'
import { historyGlobals, mountHistory, setHistoryField, flushHistory, nodeText } from '@/test-utils/historyHost'
const state=vi.hoisted(()=>({auth:null,get:vi.fn(),query:{}}))
vi.mock('@/services/api',()=>({isKioskMode:()=>false,default:{get:(...args)=>state.get(...args)}}))
vi.mock('@/store/auth',()=>({useAuthStore:()=>state.auth}))
vi.mock('vue-router',async()=>{const {defineComponent,h}=await import('vue');return {useRoute:()=>({query:state.query}),RouterLink:defineComponent({props:['to'],setup:p=>()=>h('a',{href:typeof p.to==='string'?p.to:p.to.path})})}})
vi.mock('@/utils/voucher',()=>({voucherQrDataUrl:async()=> 'data:image/png;base64,qr',voucherImageDataUrl:vi.fn()}))
VoucherModal.render=withClientRender(VoucherModal,readFileSync(new URL('../components/VoucherModal.vue',import.meta.url),'utf8')).render
let w,win
const voucher=(id,extra={})=>({id,reward_name:`Voucher ${id}`,voucher_code:`RVM-${id}`,status:'valid',used_at:null,expires_at:null,created_at:'2026-12-03T00:00:00Z',...extra})
const response=rows=>({data:{redemptions:{data:rows,current_page:1,last_page:3,total:45}}})
beforeEach(()=>{state.auth=reactive({user:{id:1,account_role:'user'},token:'one',isDemo:false});state.query={};state.get.mockReset().mockResolvedValue(response([voucher(1)]));win=historyGlobals().win})
afterEach(()=>{w?.unmount();w=null;vi.useRealTimers();vi.unstubAllGlobals()})
async function mount(locale='en'){w=await mountHistory(History,'VoucherHistoryView',locale);return w}
const rows=()=>w.all().filter(n=>n.type==='button'&&n.props.class==='voucher-row')
it('history_links_redirects_and_filters',async()=>{
 await mount();await setHistoryField(w,'history-from','2026-12-03');await setHistoryField(w,'history-to','2026-12-03');await setHistoryField(w,'history-status','valid')
 expect(state.get).toHaveBeenLastCalledWith('/user/reward-redemptions',{params:{from:'2026-12-03',to:'2026-12-03',status:'valid',page:1}})
 await w.find(n=>n.props['data-history-next']!==undefined).props.onClick();await flushHistory()
 expect(state.get).toHaveBeenLastCalledWith('/user/reward-redemptions',{params:{from:'2026-12-03',to:'2026-12-03',status:'valid',page:2}})
 expect(w.find(n=>n.props.href==='/rewards/vouchers')).toBeTruthy()
})
it('history_crosses_deadline_reorders_and_return_revalidates',async()=>{
 vi.useFakeTimers();vi.setSystemTime(Date.parse('2026-12-03T15:59:59Z'))
 state.get.mockResolvedValue(response([voucher(1,{expires_at:'2026-12-03T16:00:00Z',created_at:'2026-12-03T01:00:00Z'}),voucher(2),
  voucher(3,{status:'used',expires_at:'2026-12-01T00:00:00Z'}),voucher(4,{status:'unavailable',used_at:'2026-12-01T00:00:00Z'})]))
 await mount();expect(nodeText(rows()[0])).toContain('Valid until 4 Dec 2026, 00:00 (MYT)')
 expect(nodeText(rows()[1])).toContain('No expiry date')
 vi.advanceTimersByTime(1000);await flushHistory()
 expect(nodeText(rows()[0])).toContain('RVM-2');expect(nodeText(rows()[1])).toContain('Expired')
 expect(nodeText(rows().find(n=>nodeText(n).includes('RVM-3')))).toContain('Used');expect(nodeText(rows().find(n=>nodeText(n).includes('RVM-4')))).toContain('Unavailable')
 await setHistoryField(w,'history-status','used');await w.find(n=>n.props['data-history-next']!==undefined).props.onClick();await flushHistory()
 win.dispatchEvent(new Event('focus'));await flushHistory()
 expect(state.get).toHaveBeenLastCalledWith('/user/reward-redemptions',{params:{status:'used',page:2}})
})
it('ignores late voucher results after filtering and unmount',async()=>{
 await mount();let resolve;state.get.mockReturnValueOnce(new Promise(r=>{resolve=r}))
 await setHistoryField(w,'history-from','2026-12-03');state.get.mockResolvedValueOnce(response([voucher(50)]))
 await setHistoryField(w,'history-status','used');resolve(response([voucher(99)]));await flushHistory()
 expect(w.text()).toContain('RVM-50');expect(w.text()).not.toContain('RVM-99')
})

it('deadline arrival sorts the inactive group by creation and ID',async()=>{
 vi.useFakeTimers();vi.setSystemTime(Date.parse('2026-12-03T15:59:59Z'))
 state.get.mockResolvedValue(response([
  voucher(1,{expires_at:'2026-12-03T16:00:00Z',created_at:'2026-12-02T00:00:00Z'}),
  voucher(2,{created_at:'2026-12-01T00:00:00Z'}),
  voucher(3,{status:'used',created_at:'2026-12-03T00:00:00Z'}),
  voucher(4,{status:'used',created_at:'2026-12-03T00:00:00Z'})]))
 await mount();vi.advanceTimersByTime(1000);await flushHistory()
 expect(rows().map(n=>nodeText(n).match(/RVM-\d+/)?.[0])).toEqual(['RVM-2','RVM-4','RVM-3','RVM-1'])
})
it('scope changes cannot leave an invisible status filter selected',async()=>{
 await mount();await setHistoryField(w,'history-status','used')
 state.auth.user={id:2,account_role:'demo'};state.auth.isDemo=true;await flushHistory()
 expect(state.get).toHaveBeenLastCalledWith('/user/reward-redemptions',{params:{page:1}})
 const select=w.find(n=>n.props.id==='history-status')
 expect(select.options[select.selectedIndex].value).toBe('all')
})

it('keeps an open voucher through deadline and return, closes it on scope/filter changes',async()=>{
 vi.useFakeTimers();vi.setSystemTime(Date.parse('2026-12-03T15:59:59Z'))
 const expiring=voucher(1,{expires_at:'2026-12-03T16:00:00Z'})
 state.get.mockImplementation(async path=>path.startsWith('/vouchers/')?{data:{voucher:{...expiring,status:'used',used_at:'2026-12-03T16:00:00Z'}}}:response([expiring]))
 await mount();await rows()[0].props.onClick();await flushHistory()
 expect(w.find(n=>n.props.role==='dialog')).toBeTruthy()
 vi.advanceTimersByTime(1000);await flushHistory()
 expect(w.find(n=>n.props.role==='dialog')).toBeTruthy();expect(w.text()).toContain('Expired')
 win.dispatchEvent(new Event('focus'));await flushHistory()
 expect(w.find(n=>n.props.role==='dialog')).toBeTruthy()
 expect(nodeText(w.find(n=>n.props.role==='dialog'))).toContain('Used')
 await setHistoryField(w,'history-from','2026-12-03');expect(w.find(n=>n.props.role==='dialog')).toBeUndefined()
 await rows()[0].props.onClick();await flushHistory();state.auth.user={id:2,account_role:'user'}
 expect(w.find(n=>n.props.role==='dialog')).toBeTruthy();await flushHistory()
 expect(w.find(n=>n.props.role==='dialog')).toBeUndefined()
})
it('return refresh keeps the voucher list visible while it reloads',async()=>{
 await mount();expect(rows()).toHaveLength(1)
 let resolve;state.get.mockReturnValueOnce(new Promise(r=>{resolve=r}))
 win.dispatchEvent(new Event('focus'));await flushHistory()
 expect(rows()).toHaveLength(1);expect(w.text()).not.toContain('Loading history')
 resolve(response([voucher(1),voucher(5)]));await flushHistory()
 expect(rows()).toHaveLength(2)
})
