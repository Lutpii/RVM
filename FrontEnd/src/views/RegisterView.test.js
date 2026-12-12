import '@/test-utils/passwordInput'
import {it,expect,vi,afterEach} from 'vitest'
import {nextTick,defineComponent,h,reactive} from 'vue'
import {authGlobals,mountLanguage,deferred} from '@/test-utils/authLanguage'
import api from '@/services/api'
import {createI18n} from 'vue-i18n'
import {readFileSync} from 'node:fs'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import Register from './RegisterView.vue'
const state=vi.hoisted(()=>({}))
vi.mock('@/store/auth',()=>({useAuthStore:()=>state.auth}))
vi.mock('vue-router',async()=>{const {defineComponent,h}=await import('vue');return {useRouter:()=>state.router||({push:vi.fn()}),useRoute:()=>state.route||({query:{}}),RouterLink:defineComponent({setup:(_,ctx)=>()=>h('a',ctx.slots.default?.())})}})
let wrappers=[]
afterEach(()=>{wrappers.splice(0).forEach(w=>w.unmount());state.route=null;state.router=null;vi.restoreAllMocks();vi.unstubAllGlobals()})
it('toggles_each_field_independently',async()=>{
 vi.stubGlobal('sessionStorage',{getItem:()=>null,setItem:vi.fn(),removeItem:vi.fn()});vi.stubGlobal('document',{activeElement:null});vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{})
 state.auth={beginAuthAttempt:()=>({}),isAuthAttemptCurrent:()=>true,invalidateAuthAttempts(){}}
 const w=mountHost(withClientRender(Register,readFileSync(new URL('./RegisterView.vue',import.meta.url),'utf8')),{plugins:[createI18n({legacy:false,locale:'en',messages})]});wrappers.push(w)
 const toggle=w.find(n=>n.props['aria-label']==='Show password: Password')
 expect(toggle).toBeTruthy()
 toggle.props.onClick();await nextTick()
 expect(w.find(n=>n.props.id==='register-password').props.type).toBe('text')
 expect(w.find(n=>n.props.id==='register-password-confirmation').props.type).toBe('password')
 w.find(n=>n.props['aria-label']==='Show password: Confirm Password').props.onClick();await nextTick()
 expect(w.find(n=>n.props.id==='register-password-confirmation').props.type).toBe('text')
 expect(w.find(n=>n.props.id==='register-password').props.autocomplete).toBe('new-password')
 expect(w.find(n=>n.props.id==='register-password').props.minlength).toBe('8')
 expect(w.find(n=>n.props.id==='register-password-confirmation').props.required).toBeDefined()
})
it.each(['password','google'])('registered %s email shows inline sign-in error',async method=>{
 vi.stubGlobal('sessionStorage',{getItem:()=>null,setItem:vi.fn(),removeItem:vi.fn()});vi.stubGlobal('document',{activeElement:null});vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{})
 state.auth={beginAuthAttempt:()=>({}),isAuthAttemptCurrent:()=>true,invalidateAuthAttempts(){},register:vi.fn().mockRejectedValue({response:{data:{code:'email_already_registered',sign_in_method:method,errors:{email:['already registered']}}}})}
 const w=mountHost(withClientRender(Register,readFileSync(new URL('./RegisterView.vue',import.meta.url),'utf8')),{plugins:[createI18n({legacy:false,locale:'en',messages})]});wrappers.push(w)
 const inputs=w.all().filter(n=>n.type==='input');for(const [i,value] of ['Owner','existing@test.local','password123','password123'].entries())inputs[i].props['onUpdate:modelValue'](value)
 await nextTick();await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});await nextTick()
 const email=w.find(n=>n.props.autocomplete==='email');expect(email.props['aria-describedby']).toBe('register-email-error');const error=w.find(n=>n.props.id==='register-email-error');expect(error.props.role).toBe('alert');expect(w.text()).toContain('This email is already registered. Sign in instead.');if(method==='google')expect(w.text()).toContain('Sign in with Google')
})
it.each(['register','otp','resend'])('test_auth_attempt_race_matrix registration %s suppresses old draft/step/errors/finally',async mode=>{
 const {useAuthStore}=await vi.importActual('@/store/auth')
 for(const action of ['clearAuth','new-login','kiosk','away-back'])for(const rejected of [false,true]) {
  const pinia=authGlobals();state.route=reactive({path:'/register',fullPath:'/register',query:{}});state.router={push:vi.fn()};const auth=useAuthStore();state.auth=auth;auth.setAuthContext('/register')
  const w=mountLanguage(Register,new URL('./RegisterView.vue',import.meta.url),pinia);wrappers.push(w)
  const inputs=w.all().filter(n=>n.type==='input');for(const [i,value] of ['Owner','new@test.local','password123','password123'].entries())inputs[i].props['onUpdate:modelValue'](value)
  await nextTick()
  if(mode!=='register'){vi.spyOn(api,'post').mockResolvedValue({data:{success:true}});await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});await nextTick()}
  const d=deferred();vi.spyOn(api,'post').mockReturnValue(d.promise)
  const pending=mode==='resend'?w.find(n=>n.props.class==='resend-btn').props.onClick():mode==='otp'?w.find(n=>String(n.props.class).includes('whatsapp-btn')).props.onClick():w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}})
  await nextTick();const before=w.text();const draft=sessionStorage.getItem('rvm_register_draft')
  if(action==='new-login')auth.setAuth({id:9,preferred_language:'id'},'new');else if(action==='kiosk')auth.suspendForKiosk();else if(action==='away-back'){auth.setAuthContext('/other');auth.setAuthContext('/register')}else auth.clearAuth()
  if(rejected)d.reject({response:{data:{message:'obsolete',code:'email_already_registered',sign_in_method:'google'}}});else d.resolve({data:{success:true,token:'old',user:{id:1}}})
  await pending;await nextTick();expect(w.text()).toBe(before);expect(sessionStorage.getItem('rvm_register_draft')).toBe(draft);expect(auth.token).not.toBe('old');expect(state.router.push).not.toHaveBeenCalled()
  w.unmount();wrappers.pop();vi.restoreAllMocks()
 }
})
it('test_language_context_matrix captures public language for creation and applies the saved account preference',async()=>{
 const {useAuthStore}=await vi.importActual('@/store/auth');const pinia=authGlobals();localStorage.setItem('rvm_lang_public','my');state.route=reactive({path:'/register',fullPath:'/register',query:{}});state.router={push:vi.fn()};state.auth=useAuthStore();state.auth.setAuthContext('/register')
 const w=mountLanguage(Register,new URL('./RegisterView.vue',import.meta.url),pinia);wrappers.push(w);const inputs=w.all().filter(n=>n.type==='input');for(const [i,value] of ['Owner','new@test.local','password123','password123'].entries())inputs[i].props['onUpdate:modelValue'](value);await nextTick()
 let payload;vi.spyOn(api,'post').mockImplementation(async(path,data)=>{payload=data;return {data:{success:true,token:'current',user:{id:1,preferred_language:'id'}}}})
 await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});expect(payload.initial_language).toBe('my');expect(state.auth.user.preferred_language).toBe('id');expect(localStorage.getItem('rvm_lang_public')).toBe('my');expect(sessionStorage.getItem('rvm_register_draft')).toBeNull();expect(state.router.push).toHaveBeenCalledOnce()
})
