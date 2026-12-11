import { beforeEach, afterEach, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import api from '@/services/api'
import { useAuthStore } from './auth'
beforeEach(() => {
  const values = new Map()
  vi.stubGlobal('localStorage', { getItem:k=>values.get(k)??null, setItem:(k,v)=>values.set(k,String(v)), removeItem:k=>values.delete(k) })
  vi.stubGlobal('sessionStorage', { getItem:k=>values.get(k)??null, setItem:(k,v)=>values.set(k,String(v)), removeItem:k=>values.delete(k) })
  setActivePinia(createPinia())
})
afterEach(()=>{vi.restoreAllMocks();vi.unstubAllGlobals()})
const member = points => ({id:1,account_role:'demo',total_points:20,demo_total_points:points})
it('safe_auth_balance_roundtrip preserves exact historical strings and pending intents across logout', async()=>{
  const auth=useAuthStore(), exact='18446744073709551615'
  auth.setAuth(member(exact),'one')
  expect(auth.displayBalance).toBe(exact)
  expect(JSON.parse(localStorage.getItem('rvm_points:1:demo:v2'))).toBe(exact)
  setActivePinia(createPinia());expect(useAuthStore().displayBalance).toBe(exact)
  auth.updatePoints('9007199254740993','demo');expect(auth.displayBalance).toBe('9007199254740993')
  auth.updatePoints(9007199254740992,'demo');expect(auth.displayBalance).toBe('9007199254740993')
  vi.spyOn(api,'get').mockResolvedValue({data:{success:true,user:member(9007199254740992)}})
  await auth.fetchMe();expect(auth.displayBalance).toBe('9007199254740993')
  sessionStorage.setItem('rvm_pending_demo_reset:1','proof');auth.clearAuth()
  expect(sessionStorage.getItem('rvm_pending_demo_reset:1')).toBe('proof')
  expect(()=>auth.setAuth(member(9007199254740992),'bad')).toThrow()
  expect(auth.user).toBeNull()
})
it('safe numeric API balances stay numbers including the safe boundary',()=>{
  const auth=useAuthStore();auth.setAuth(member(9007199254740991),'t')
  expect(auth.displayBalance).toBe(9007199254740991)
  auth.updatePoints(0,'demo');expect(auth.displayBalance).toBe(0)
})
