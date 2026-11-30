import { it, expect, vi, afterEach } from 'vitest'
import { effectScope, reactive } from 'vue'
import { useIdleLogout } from './useIdleLogout'

const state = vi.hoisted(() => ({ auth: null, route: {path:'/dashboard',name:'dashboard',fullPath:'/dashboard',query:{}}, push: vi.fn() }))
vi.mock('vue', async original => ({ ...(await original()), onUnmounted: () => {} }))
vi.mock('vue-i18n', () => ({useI18n: () => ({t:key=>key})}))
vi.mock('vue-router', () => ({useRoute: () => state.route, useRouter: () => ({push:state.push})}))
vi.mock('@/store/auth', () => ({useAuthStore: () => state.auth}))

let scope
afterEach(() => { scope?.stop(); vi.useRealTimers(); vi.unstubAllGlobals(); vi.clearAllMocks() })
it('token removal in another tab immediately clears the session and redirects', async () => {
  vi.useFakeTimers()
  const values = new Map([['rvm_last_activity', String(Date.now())]])
  vi.stubGlobal('localStorage', { getItem:k=>values.get(k)??null, setItem:(k,v)=>values.set(k,v), removeItem:k=>values.delete(k) })
  vi.stubGlobal('window', new EventTarget())
  vi.stubGlobal('document', Object.assign(new EventTarget(), {visibilityState:'hidden'}))
  state.auth = reactive({isLoggedIn:true, clearAuth:vi.fn(() => {state.auth.isLoggedIn=false}), logout:vi.fn()})
  scope = effectScope(); scope.run(() => useIdleLogout(vi.fn()))
  window.dispatchEvent(Object.assign(new Event('storage'), {key:'unrelated',newValue:null,storageArea:localStorage}))
  expect(state.auth.clearAuth).not.toHaveBeenCalled()
  window.dispatchEvent(Object.assign(new Event('storage'), {key:'rvm_token',newValue:null,storageArea:localStorage}))
  await Promise.resolve()
  expect(state.auth.isLoggedIn).toBe(false)
  expect(state.push).toHaveBeenCalledWith({name:'login',query:{redirect:'/dashboard'}})
  expect(vi.getTimerCount()).toBe(0)
})
it('a delayed removal event is ignored when another tab has already signed in again', async () => {
  vi.useFakeTimers()
  const values = new Map([['rvm_last_activity', String(Date.now())], ['rvm_token', 'newer-login']])
  vi.stubGlobal('localStorage', { getItem:k=>values.get(k)??null, setItem:(k,v)=>values.set(k,v), removeItem:k=>values.delete(k) })
  vi.stubGlobal('window', new EventTarget())
  vi.stubGlobal('document', Object.assign(new EventTarget(), {visibilityState:'hidden'}))
  state.auth = reactive({isLoggedIn:true, clearAuth:vi.fn(), logout:vi.fn()})
  scope = effectScope(); scope.run(() => useIdleLogout(vi.fn()))
  window.dispatchEvent(Object.assign(new Event('storage'), {key:'rvm_token',newValue:null,storageArea:localStorage}))
  window.dispatchEvent(Object.assign(new Event('storage'), {key:null,newValue:null,storageArea:localStorage}))
  await Promise.resolve()
  expect(state.auth.clearAuth).not.toHaveBeenCalled()
  expect(values.get('rvm_token')).toBe('newer-login')
  expect(state.push).not.toHaveBeenCalled()
})
