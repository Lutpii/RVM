import { it, expect, vi, beforeEach, afterEach } from 'vitest'
import { createRenderer, h, inject, reactive, nextTick, ssrContextKey } from 'vue'
import App from './App.vue'
import CashOutHomeCard from './components/cashout/CashOutHomeCard.vue'
import { markSeen } from './utils/cashOutNotice'

const state = vi.hoisted(() => ({ auth:null, read:vi.fn(), get:vi.fn(), shared:null }))
vi.mock('@/store/auth', () => ({useAuthStore:()=>state.auth}))
vi.mock('@/services/api', () => ({default:{get:(...args)=>state.get(...args)},
  readCashOutUpdate:(...args)=>state.read(...args), isKioskMode:()=>false,
  identityGuard:{current:()=>1,isCurrent:ticket=>ticket===1}}))
vi.mock('vue-router', () => ({RouterView:{render:()=>null},RouterLink:{render:()=>null},
  useRoute:()=>({path:'/dashboard',meta:{},query:{}})}))
vi.mock('vue-i18n', () => ({useI18n:()=>({locale:{value:'en'},t:key=>key,te:()=>false})}))
vi.mock('@/composables/useLenisScroll', () => ({useLenisScroll:()=>{}}))
vi.mock('@/composables/useIdleLogout', () => ({useIdleLogout:()=>{}}))

// Run real App/Home setup and lifecycles without a browser layout engine.
const renderer = createRenderer({
  createElement:()=>({}), createText:()=>({}), createComment:()=>({}),
  insert:()=>{}, remove:()=>{}, setText:()=>{}, setElementText:()=>{}, patchProp:()=>{},
  parentNode:()=>null, nextSibling:()=>null,
})
const Probe = {setup() {
  state.shared = {
    items:inject('cashOutItems'), revision:inject('cashOutRevision'), created:inject('cashOutCreated'),
  }
  return () => h({...CashOutHomeCard,render:()=>null})
}}
const row = status => ({id:1,status,provenance:'live',amount_sen:500,points_spent:500,destination:{provider:'GrabPay',masked:'1234'}})
const config = {settings:{points_per_unit:100,rm_per_unit:1,min_points:500},remaining_today_sen:5000}
let app
const flush = async () => { for (let i=0;i<8;i++) await nextTick() }
function mount() {
  app=renderer.createApp({...App,render:()=>h(Probe)})
  app.provide(ssrContextKey,{modules:new Set()})
  app.mount({})
}
beforeEach(() => {
  vi.useFakeTimers(); state.read.mockReset(); state.get.mockReset()
  const values=new Map()
  vi.stubGlobal('localStorage',{getItem:k=>values.get(k)??null,setItem:(k,v)=>values.set(k,v),removeItem:k=>values.delete(k)})
  vi.stubGlobal('document',Object.assign(new EventTarget(),{visibilityState:'visible',documentElement:{setAttribute:()=>{}}}))
  state.auth=reactive({isLoggedIn:true,user:{id:1,total_points:100},updatePoints(points){this.user.total_points=points}})
  state.get.mockImplementation(async path=>({data:path.includes('config')?config:{redemptions:[]}}))
})

it('forced password blocks background discovery until the password gate clears', async () => {
  state.auth.mustChangePassword=true
  state.read.mockResolvedValue({data:{redemptions:[]}})
  mount();await flush()
  expect(state.read).not.toHaveBeenCalled()
  state.auth.mustChangePassword=false;await flush()
  expect(state.read).toHaveBeenCalledTimes(1)
})
afterEach(() => {app?.unmount();app=null;vi.useRealTimers();vi.unstubAllGlobals()})

it('App retries failed startup discovery and begins live updates', async () => {
  state.read.mockRejectedValueOnce(new Error('offline')).mockResolvedValueOnce({data:{redemptions:[row('processing')]}})
  mount(); await flush(); expect(state.shared.items.value).toBe(null)
  await vi.advanceTimersByTimeAsync(1000)
  expect(state.shared.items.value).toEqual([row('processing')])
  state.read.mockImplementation(async path=>({data:path==='/auth/me'?{user:{total_points:600}}:{redemptions:[row('rejected')]}}))
  await vi.advanceTimersByTimeAsync(5000)
  expect(state.shared.items.value).toEqual([row('rejected')])
  expect(state.auth.user.total_points).toBe(600)
})

it('App ignores startup discovery that predates a creation seed', async () => {
  let discover, poll
  state.read.mockImplementationOnce(()=>new Promise(resolve=>discover=resolve))
    .mockImplementationOnce(()=>new Promise(resolve=>poll=resolve))
  mount(); await flush()
  state.shared.created(row('processing'))
  discover({data:{redemptions:[]}}); await flush()
  expect(state.shared.items.value).toBe(null)
  poll({data:{redemptions:[row('processing')]}}); await flush()
  expect(state.shared.items.value).toEqual([row('processing')])
  state.read.mockImplementation(async path=>({data:path==='/auth/me'?{user:{total_points:100}}:{redemptions:[row('paid')]}}))
  await vi.advanceTimersByTimeAsync(5000)
  expect(state.shared.items.value).toEqual([row('paid')])
})

it('a result already seen by another tab still refreshes balance, Home config, and shared history', async () => {
  state.read.mockResolvedValueOnce({data:{redemptions:[row('processing')]}})
  mount(); await flush()
  markSeen(1,[row('rejected')])
  state.read.mockImplementation(async path=>({data:path==='/auth/me'?{user:{total_points:600}}:path?.includes('config')?config:{redemptions:[row('rejected')]}}))
  await vi.advanceTimersByTimeAsync(5000); await flush()
  expect(state.auth.user.total_points).toBe(600)
  expect(state.shared.revision.value).toBe(1)
  expect(state.shared.items.value).toEqual([row('rejected')])
  expect(state.read).toHaveBeenCalledWith('/user/cash-out/config')
})
