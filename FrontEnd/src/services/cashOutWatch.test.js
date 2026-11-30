import {it,expect,vi,afterEach} from 'vitest'
import api,{readCashOutUpdate,registerClearAuth} from './api'
afterEach(()=>{vi.unstubAllGlobals();delete api.defaults.headers.common.Authorization})
it('background cash-out failure does not log out and uses only the browser identity',async()=>{
 vi.stubGlobal('localStorage',{getItem:()=>null}); vi.stubGlobal('window',{location:{hash:'/dashboard'}})
 const clear=vi.fn();registerClearAuth(clear);api.defaults.headers.common.Authorization='Bearer own-test'
 let headers
 const old=api.defaults.adapter
 api.defaults.adapter=async config=>{headers=config.headers;throw Object.assign(new Error('expired'),{response:{status:401},config})}
 try {await expect(readCashOutUpdate()).rejects.toThrow('expired');expect(clear).not.toHaveBeenCalled();expect(window.location.hash).toBe('/dashboard');expect(headers.Authorization).toBe('Bearer own-test');expect(headers['X-Kiosk-Token']).toBeUndefined()}
 finally {api.defaults.adapter=old}
})
