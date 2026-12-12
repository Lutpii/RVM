import { beforeEach, afterEach, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import api from '@/services/api'
import { useAuthStore } from './auth'
const member=(id=1,language='my')=>({id,role:'user',total_points:0,preferred_language:language})
const deferred=()=>{let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b});return {promise,resolve,reject}}
const memory=()=>{const m=new Map();return {getItem:k=>m.get(k)??null,setItem:(k,v)=>m.set(k,String(v)),removeItem:k=>m.delete(k)}}
beforeEach(()=>{vi.stubGlobal('localStorage',memory());vi.stubGlobal('sessionStorage',memory());vi.stubGlobal('window',{location:{hostname:'localhost',origin:'http://localhost',href:''}});setActivePinia(createPinia())})
afterEach(()=>{vi.restoreAllMocks();vi.unstubAllGlobals()})
it.each(['login','register','verifyOtp'])('test_auth_attempt_race_matrix %s rejects obsolete success/error',async method=>{
  for(const invalidation of ['logout','clearAuth','suspendForKiosk','rehydrate','away-back','new-login']) for(const rejected of [false,true]) {
    const auth=useAuthStore();auth.setAuthContext('/login');const ticket=auth.beginAuthAttempt('/login');const d=deferred();vi.spyOn(api,'post').mockReturnValue(d.promise)
    const pending=method==='verifyOtp'?auth.verifyOtp({email:'x'},'123456',ticket):auth[method]({},ticket)
    if(invalidation==='logout') {vi.spyOn(api,'post').mockResolvedValue({data:{success:true}});await auth.logout()}
    else if(invalidation==='away-back'){auth.setAuthContext('/other');auth.setAuthContext('/login')}
    else if(invalidation==='new-login')auth.setAuth(member(9,'id'),'new')
    else auth[invalidation]()
    if(rejected)d.reject(Error('old error'));else d.resolve({data:{success:true,token:'obsolete',user:member()}})
    const result=await pending;expect(result.stale).toBe(true);expect(auth.token).not.toBe('obsolete');expect(localStorage.getItem('rvm_token')).not.toBe('obsolete');expect(auth.isAuthAttemptCurrent(ticket,'/login')).toBe(false)
    vi.restoreAllMocks()
  }
})
it('current install rebinds ticket and late logout preserves newer identity',async()=>{
  const auth=useAuthStore();auth.setAuthContext('/login');const ticket=auth.beginAuthAttempt('/login')
  vi.spyOn(api,'post').mockResolvedValue({data:{success:true,token:'first',user:member()}})
  expect((await auth.login({},ticket)).success).toBe(true);expect(auth.isAuthAttemptCurrent(ticket,'/login')).toBe(true)
  const d=deferred();vi.spyOn(api,'post').mockReturnValue(d.promise);const pending=auth.logout();expect(auth.isLoggedIn).toBe(false)
  auth.setAuth(member(2,'id'),'second');d.resolve({data:{success:true}});await pending
  expect(auth.token).toBe('second');expect(localStorage.getItem('rvm_token')).toBe('second');expect(api.defaults.headers.common.Authorization).toBe('Bearer second')
})
it('profile saves serialize, preserve failed choice and ignore old account responses',async()=>{
  const auth=useAuthStore();auth.setAuthContext('/account');auth.setAuth(member(),'token');localStorage.setItem('rvm_lang_public','ta');localStorage.setItem('rvm_lang_kiosk','en')
  const d=deferred();vi.spyOn(api,'put').mockReturnValue(d.promise)
  const first=auth.saveLanguage('id','/account');expect((await auth.saveLanguage('ta','/account')).busy).toBe(true)
  d.reject(Error('failed'));expect((await first).error).toBeTruthy();expect(auth.user.preferred_language).toBe('my')
  const e=deferred();vi.spyOn(api,'put').mockReturnValue(e.promise);const pending=auth.saveLanguage('id','/account');auth.clearAuth();auth.setAuth(member(2,'ta'),'new');e.resolve({data:{success:true,user:member(1,'id')}})
  expect((await pending).stale).toBe(true);expect(auth.user.preferred_language).toBe('ta');expect(localStorage.getItem('rvm_lang_public')).toBe('ta');expect(localStorage.getItem('rvm_lang_kiosk')).toBe('en')
})
it('Google requires matching per-tab ticket, cannot supersede identity, exchanges once',async()=>{
  const auth=useAuthStore();auth.setAuthContext('/login');const ticket=auth.beginAuthAttempt('/login')
  vi.spyOn(api,'get').mockResolvedValue({data:{url:'http://localhost/oauth'}})
  await auth.loginWithGoogle(ticket);expect(window.location.href).toBe('http://localhost/oauth')
  expect(auth.resumeGoogleAttempt('wrong','/auth/callback')).toBeNull()
  const callback=auth.resumeGoogleAttempt(ticket.attemptId,'/auth/callback');expect(callback).toBeTruthy()
  vi.spyOn(api,'post').mockResolvedValue({data:{success:true,token:'google',user:member()}})
  expect((await auth.exchangeGoogle('code',callback)).data.success).toBe(true);expect((await auth.exchangeGoogle('code',callback)).stale).toBe(true)
  auth.setAuthContext('/login');const old=auth.beginAuthAttempt('/login');await auth.loginWithGoogle(old);auth.setAuth(member(3),'new')
  expect(auth.resumeGoogleAttempt(old.attemptId,'/auth/callback')).toBeNull()
  sessionStorage.removeItem('rvm_google_attempt');expect(auth.resumeGoogleAttempt(old.attemptId,'/auth/callback')).toBeNull()
})
it('headers use resolver and old 401 cannot clear a new attempt',async()=>{
  const auth=useAuthStore();auth.setAuthContext('/account');auth.setAuth(member(1,'id'),'token');localStorage.setItem('rvm_lang_public','my');localStorage.setItem('rvm_lang_kiosk','ta')
  const request=api.interceptors.request.handlers[0].fulfilled
  expect(request({headers:{}}).headers['X-App-Locale']).toBe('id')
  const config=request({headers:{}});auth.beginAuthAttempt('/login')
  await expect(api.interceptors.response.handlers[0].rejected({config,response:{status:401}})).rejects.toBeTruthy();expect(auth.token).toBe('token')
  auth.setAuthContext('/kiosk/a');auth.suspendForKiosk();expect(request({headers:{}}).headers['X-App-Locale']).toBe('ta')
})
it('Google exchange binds code to the per-tab ticket; late redirect rejection stays obsolete',async()=>{
 const auth=useAuthStore();auth.setAuthContext('/login');const ticket=auth.beginAuthAttempt('/login');vi.spyOn(api,'get').mockResolvedValue({data:{url:'http://localhost/oauth'}});await auth.loginWithGoogle(ticket);const cb=auth.resumeGoogleAttempt(ticket.attemptId,'/auth/callback')
 let body;vi.spyOn(api,'post').mockImplementation(async(path,data)=>{body=data;return {data:{success:true,user:member(),token:'current'}}});await auth.exchangeGoogle('one-use',cb);expect(body).toEqual({code:'one-use',client_ticket:ticket.attemptId})
 const d=deferred();auth.setAuthContext('/login');const next=auth.beginAuthAttempt('/login');vi.spyOn(api,'get').mockReturnValue(d.promise);const pending=auth.loginWithGoogle(next);auth.clearAuth();d.resolve({data:{url:'http://localhost/obsolete'}});expect((await pending).stale).toBe(true);expect(window.location.href).toBe('http://localhost/oauth')
})
it('a late me read cannot replace a newer saved profile preference',async()=>{
 const auth=useAuthStore();auth.setAuthContext('/account');auth.setAuth(member(),'token');const d=deferred();vi.spyOn(api,'get').mockReturnValue(d.promise);const pending=auth.fetchMe();vi.spyOn(api,'put').mockResolvedValue({data:{success:true,user:{preferred_language:'id'}}});await auth.saveLanguage('id','/account');d.resolve({data:{success:true,user:member(1,'my')}});await pending;expect(auth.user.preferred_language).toBe('id')
})
it('logout-all invalidates before IO, reports failure honestly, and ignores a late old success',async()=>{
 const auth=useAuthStore();auth.setAuthContext('/account');auth.setAuth(member(),'first');const old=auth.beginAuthAttempt('/account');const d=deferred();vi.spyOn(api,'post').mockReturnValue(d.promise);const pending=auth.logoutAll();expect(auth.isAuthAttemptCurrent(old,'/account')).toBe(false);d.reject(Error('offline'));expect((await pending).error).toBeTruthy();expect(auth.token).toBe('first')
 const e=deferred();vi.spyOn(api,'post').mockReturnValue(e.promise);const second=auth.logoutAll();auth.setAuth(member(9),'new');e.resolve({data:{success:true}});expect((await second).stale).toBe(true);expect(auth.token).toBe('new')
})
it('current wrong-password 401 remains current for inline error/finally; OTP-required 403 reaches the step',async()=>{
 const auth=useAuthStore();auth.setAuthContext('/login');const ticket=auth.beginAuthAttempt('/login');const adapter=api.defaults.adapter
 try {
  api.defaults.adapter=async config=>Promise.reject({config,response:{status:401,data:{message:'Incorrect credentials'}}})
  await expect(auth.login({},ticket)).rejects.toMatchObject({response:{data:{message:'Incorrect credentials'}}});expect(auth.isAuthAttemptCurrent(ticket,'/login')).toBe(true)
  api.defaults.adapter=async config=>Promise.reject({config,response:{status:403,data:{success:false,needs_verification:true}}})
  expect((await auth.login({},ticket)).needs_verification).toBe(true)
 } finally {api.defaults.adapter=adapter}
})
it('OAuth survives a page reload, while failed epoch storage cannot preserve an invalidated old ticket',async()=>{
 let auth=useAuthStore();auth.setAuthContext('/login');const ticket=auth.beginAuthAttempt('/login');vi.spyOn(api,'get').mockResolvedValue({data:{url:'http://localhost/oauth'}});await auth.loginWithGoogle(ticket)
 setActivePinia(createPinia());auth=useAuthStore();expect(auth.resumeGoogleAttempt(ticket.attemptId,'/auth/callback')).toBeTruthy()
 auth.setAuthContext('/login');const next=auth.beginAuthAttempt('/login');await auth.loginWithGoogle(next)
 const setItem=sessionStorage.setItem;sessionStorage.setItem=(key,value)=>{if(key==='rvm_auth_epoch')throw Error('quota');setItem(key,value)}
 auth.clearAuth();expect(sessionStorage.getItem('rvm_google_attempt')).toBeNull()
 setActivePinia(createPinia());auth=useAuthStore();expect(auth.resumeGoogleAttempt(next.attemptId,'/auth/callback')).toBeNull()
})
it('a cached user without a token cannot supply the account language header',()=>{
 localStorage.setItem('rvm_user',JSON.stringify(member(1,'id')));localStorage.setItem('rvm_lang_public','my');useAuthStore();expect(api.interceptors.request.handlers[0].fulfilled({headers:{}}).headers['X-App-Locale']).toBe('my')
})
it('keeps profile writes serialized across an away/back visit until the old request settles',async()=>{
 const auth=useAuthStore();auth.setAuthContext('/account');auth.setAuth(member(),'first');const d=deferred();const put=vi.spyOn(api,'put').mockReturnValue(d.promise);const first=auth.saveLanguage('id','/account');auth.setAuthContext('/other');auth.setAuthContext('/account');const next=auth.saveLanguage('ta','/account');await Promise.resolve();expect(put).toHaveBeenCalledTimes(1);d.resolve({data:{success:true,user:{preferred_language:'id'}}});expect((await first).stale).toBe(true);expect((await next).busy).toBe(true);expect(auth.user.preferred_language).toBe('my')
})
