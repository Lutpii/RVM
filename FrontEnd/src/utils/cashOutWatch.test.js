import {it,expect,vi,afterEach} from 'vitest'
import {createCashOutWatch} from './cashOutWatch'
import {loadSeen} from './cashOutNotice'
const row=(status='pending')=>({id:1,status,provenance:'live',points_spent:500,amount_sen:500,destination:{provider:'GrabPay',masked:'1234'}})
function setup(status='pending') {
 vi.useFakeTimers(); let visible=true; const values={}; const storage={getItem:k=>values[k]??null,setItem:(k,v)=>values[k]=v}
 const fetchItems=vi.fn().mockResolvedValue([row(status)]); const onResult=vi.fn(),onItems=vi.fn()
 const watch=createCashOutWatch({userId:1,fetchItems,onResult,onItems,storage,isVisible:()=>visible})
 watch.start(status ? [row(status)] : [])
 return {watch,fetchItems,onResult,onItems,storage,hide:()=>visible=false,show:()=>visible=true}
}
afterEach(()=>vi.useRealTimers())
it('pending polls every 30 s, processing every 5 s',async()=>{
 const s=setup(); await vi.advanceTimersByTimeAsync(29999); expect(s.fetchItems).not.toHaveBeenCalled(); await vi.advanceTimersByTimeAsync(1); expect(s.fetchItems).toHaveBeenCalledTimes(1)
 s.fetchItems.mockResolvedValue([row('processing')]); await s.watch.check(); const count=s.fetchItems.mock.calls.length; await vi.advanceTimersByTimeAsync(5000); expect(s.fetchItems).toHaveBeenCalledTimes(count+1)
})
it('hidden stops polling, visible checks at once',async()=>{
 const s=setup(); s.hide(); await s.watch.visibilityChanged(); await vi.advanceTimersByTimeAsync(60000); expect(s.fetchItems).not.toHaveBeenCalled(); s.show(); await s.watch.visibilityChanged(); expect(s.fetchItems).toHaveBeenCalledTimes(1)
})
it('no active request starts no timer',async()=>{const s=setup(null); await vi.advanceTimersByTimeAsync(60000); expect(s.fetchItems).not.toHaveBeenCalled(); expect(vi.getTimerCount()).toBe(0)})
it('paid result toasts once and is marked seen',async()=>{
 const s=setup(); s.fetchItems.mockResolvedValue([row('paid')]); await s.watch.check(); expect(s.onResult).toHaveBeenCalledTimes(1); expect(loadSeen(1,s.storage)).toEqual({'1':'paid'}); await s.watch.visibilityChanged(); expect(s.onResult).toHaveBeenCalledTimes(1); expect(vi.getTimerCount()).toBe(0)
})
it('rejected result uses returned points message',async()=>{const s=setup(); s.fetchItems.mockResolvedValue([row('rejected')]); await s.watch.check(); expect(s.onResult).toHaveBeenCalledWith(expect.objectContaining({status:'rejected',points_spent:500}),'cashOut.notice.returned')})
it('failed check is silent and retried',async()=>{const s=setup(); s.fetchItems.mockRejectedValueOnce(new Error('network')); await s.watch.check(); expect(s.onResult).not.toHaveBeenCalled(); await vi.advanceTimersByTimeAsync(30000); expect(s.fetchItems).toHaveBeenCalledTimes(2)})
it('stopping discards an in-flight result from an old identity',async()=>{const s=setup(); let resolve; s.fetchItems.mockImplementation(()=>new Promise(r=>resolve=r)); const p=s.watch.check(); s.watch.stop(); resolve([row('paid')]); await p; expect(s.onResult).not.toHaveBeenCalled(); expect(s.onItems).not.toHaveBeenCalled()})
it('unresolved discovery retries with capped backoff then starts active polling', async () => {
 const s=setup(null)
 s.fetchItems.mockRejectedValue(new Error('offline'))
 await s.watch.start()
 expect(s.fetchItems).toHaveBeenCalledTimes(1)
 for (const delay of [1000,2000,4000,8000,16000,30000,30000]) {
  const count=s.fetchItems.mock.calls.length
  await vi.advanceTimersByTimeAsync(delay-1); expect(s.fetchItems).toHaveBeenCalledTimes(count)
  await vi.advanceTimersByTimeAsync(1); expect(s.fetchItems).toHaveBeenCalledTimes(count+1)
 }
 s.fetchItems.mockResolvedValue([row('processing')])
 await vi.advanceTimersByTimeAsync(30000)
 expect(s.onItems).toHaveBeenLastCalledWith([row('processing')])
 const count=s.fetchItems.mock.calls.length
 await vi.advanceTimersByTimeAsync(5000); expect(s.fetchItems).toHaveBeenCalledTimes(count+1)
})
it('visibility return retries unresolved discovery immediately and stops after an empty success', async () => {
 const s=setup(null); s.fetchItems.mockRejectedValueOnce(new Error('offline'))
 await s.watch.start(); s.hide(); await s.watch.visibilityChanged()
 await vi.advanceTimersByTimeAsync(60000); expect(s.fetchItems).toHaveBeenCalledTimes(1)
 s.fetchItems.mockResolvedValue([]); s.show(); await s.watch.visibilityChanged()
 expect(s.onItems).toHaveBeenLastCalledWith([])
 await vi.advanceTimersByTimeAsync(60000); expect(s.fetchItems).toHaveBeenCalledTimes(2)
 expect(vi.getTimerCount()).toBe(0)
})
it('late empty discovery cannot erase a request seeded after creation', async () => {
 const s=setup(null); let resolve
 s.fetchItems.mockImplementationOnce(()=>new Promise(r=>resolve=r))
 const discovery=s.watch.start()
 expect(s.fetchItems).toHaveBeenCalledTimes(1)
 s.watch.update([row('processing')])
 resolve([]); await discovery
 expect(s.onItems).not.toHaveBeenCalled()
 s.fetchItems.mockResolvedValue([row('paid')]); await vi.advanceTimersByTimeAsync(5000)
 expect(s.onResult).toHaveBeenCalledWith(expect.objectContaining({id:1,status:'paid'}),'cashOut.notice.paid')
})
it.each(['paid','rejected','failed'])('both tabs reconcile %s even when only one shows a toast', async status => {
 vi.useFakeTimers()
 const values={}; const storage={getItem:k=>values[k]??null,setItem:(k,v)=>values[k]=v}
 const tabs=[0,1].map(() => {
  const onResult=vi.fn(), onReconcile=vi.fn(), onItems=vi.fn()
  const watcher=createCashOutWatch({userId:1,storage,isVisible:()=>true,
   fetchItems:async()=>[row(status)],onResult,onReconcile,onItems})
  watcher.start([row('processing')])
  return {watcher,onResult,onReconcile,onItems}
 })
 await tabs[0].watcher.check(); await tabs[1].watcher.check()
 expect(tabs[0].onResult).toHaveBeenCalledTimes(1)
 expect(tabs[1].onResult).not.toHaveBeenCalled()
 for (const tab of tabs) {
  expect(tab.onReconcile).toHaveBeenCalledTimes(1)
  expect(tab.onItems).toHaveBeenLastCalledWith([row(status)])
  await tab.watcher.visibilityChanged()
  expect(tab.onReconcile).toHaveBeenCalledTimes(1)
 }
 expect(vi.getTimerCount()).toBe(0)
})

it('simulated completion uses demo copy and its own seen namespace',async()=>{
 const s=setup();s.fetchItems.mockResolvedValue([{...row('paid'),simulated:true}]);await s.watch.check()
 expect(s.onResult).toHaveBeenCalledWith(expect.objectContaining({simulated:true}),'demoRole.completed')
 expect(loadSeen(1,s.storage,'demo')).toEqual({'1':'paid'});expect(loadSeen(1,s.storage,'real')).toEqual({})
})
