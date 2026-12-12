import {it,expect,vi,afterEach} from 'vitest'
import api from './api'
import {useAuthStore} from '@/store/auth'
import {authGlobals,deferred} from '@/test-utils/authLanguage'
afterEach(()=>{vi.restoreAllMocks();vi.unstubAllGlobals()})
it('captures identity before the Axios microtask so an old 401 cannot clear a synchronous new login',async()=>{
 authGlobals();const auth=useAuthStore();auth.setAuthContext('/account');auth.setAuth({id:1},'first');const d=deferred(),adapter=api.defaults.adapter
 try {
  api.defaults.adapter=async config=>{await d.promise;throw {config,response:{status:401,data:{}}}}
  const pending=api.get('/user/profile').catch(error=>error)
  auth.setAuth({id:2},'second');d.resolve();await pending
  expect(auth.token).toBe('second');expect(localStorage.getItem('rvm_token')).toBe('second');expect(api.defaults.headers.common.Authorization).toBe('Bearer second')
 } finally {api.defaults.adapter=adapter}
})
