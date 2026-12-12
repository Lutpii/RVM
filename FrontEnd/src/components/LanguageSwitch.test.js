import {it,expect,vi,afterEach} from 'vitest'
import {reactive,nextTick} from 'vue'
import api from '@/services/api'
import {useAuthStore} from '@/store/auth'
import {authGlobals,mountLanguage,deferred} from '@/test-utils/authLanguage'
import Switch from './LanguageSwitch.vue'
const state=vi.hoisted(()=>({route:null}))
vi.mock('vue-router',()=>({useRoute:()=>state.route}))
vi.mock('@/components/LanguagePill.vue',async original=>{const {withClientRender}=await import('@/test-utils/mountHost');const {readFileSync}=await import('node:fs');return {default:withClientRender((await original()).default,readFileSync(new URL('./LanguagePill.vue',import.meta.url),'utf8'))}})
let w
afterEach(()=>{w?.unmount();vi.restoreAllMocks();vi.unstubAllGlobals()})
it('test_language_context_matrix Account saves serialize and failed choice remains visible with retry',async()=>{
  const pinia=authGlobals();state.route=reactive({path:'/account',fullPath:'/account',name:'account'});const auth=useAuthStore();auth.setAuthContext('/account');auth.setAuth({id:1,preferred_language:'my'},'token')
  localStorage.setItem('rvm_lang_public','en');localStorage.setItem('rvm_lang_kiosk','ta')
  w=mountLanguage(Switch,new URL('./LanguageSwitch.vue',import.meta.url),pinia,{variant:'row'})
  w.find(n=>n.props['aria-haspopup']==='menu').props.onClick();await nextTick()
  expect(w.all().filter(n=>n.props.role==='menuitemradio')).toHaveLength(5)
  const d=deferred();vi.spyOn(api,'put').mockReturnValue(d.promise)
  const choose=w.all().filter(n=>n.props.role==='menuitemradio')[4];const pending=choose.props.onClick();await nextTick()
  expect(w.find(n=>n.props['aria-haspopup']==='menu').props.disabled).toBe(true)
  d.reject(Error('offline'));await pending;await nextTick()
  expect(auth.user.preferred_language).toBe('my');expect(w.i18n.global.locale.value).toBe('my');expect(w.find(n=>n.props.role==='alert')).toBeTruthy()
  w.find(n=>n.props['aria-haspopup']==='menu').props.onClick();await nextTick()
  vi.spyOn(api,'put').mockResolvedValue({data:{success:true,user:{preferred_language:'id'}}})
  await w.all().filter(n=>n.props.role==='menuitemradio')[4].props.onClick();await nextTick()
  expect(w.i18n.global.locale.value).toBe('id');expect(document.documentElement.lang).toBe('id');expect(localStorage.getItem('rvm_lang_public')).toBe('en');expect(localStorage.getItem('rvm_lang_kiosk')).toBe('ta')
  auth.clearAuth();await nextTick();expect(w.i18n.global.locale.value).toBe('en')
})
it('public/admin pill has four reachable options and falls back visibly from an Indonesian account',async()=>{
 const pinia=authGlobals();state.route=reactive({name:'admin',path:'/admin',fullPath:'/admin'});const auth=useAuthStore();auth.setAuthContext('/admin');auth.setAuth({id:1,preferred_language:'id'},'token');w=mountLanguage(Switch,new URL('./LanguageSwitch.vue',import.meta.url),pinia)
 const active=w.find(n=>n.type==='button'&&Array.isArray(n.props.class)?n.props.class.includes('active'):String(n.props.class).includes('lang-pill-btn active'))
 expect(active).toBeTruthy();expect(active.text).toBe('EN')
 const pill=w.find(n=>String(n.props.class).includes('lang-pill-gradient'));expect(pill.props.style['--lang-count']).toBe(4)
 active.props.onClick();await nextTick();expect(w.all().filter(n=>n.type==='button'&&n.props.tabindex===0)).toHaveLength(4)
 expect(w.text()).not.toContain('ID')
})
it('late preference completion cannot close a newer account menu',async()=>{
 const pinia=authGlobals();state.route=reactive({name:'account',path:'/account',fullPath:'/account'});const auth=useAuthStore();auth.setAuthContext('/account');auth.setAuth({id:1,preferred_language:'my'},'first');w=mountLanguage(Switch,new URL('./LanguageSwitch.vue',import.meta.url),pinia,{variant:'row'})
 const trigger=()=>w.find(n=>n.props['aria-haspopup']==='menu');trigger().props.onClick();await nextTick();const d=deferred();vi.spyOn(api,'put').mockReturnValue(d.promise);const pending=w.all().filter(n=>n.props.role==='menuitemradio')[4].props.onClick();auth.setAuth({id:2,preferred_language:'ta'},'second');await nextTick();expect(trigger().props['aria-expanded']).toBe(true)
 d.resolve({data:{success:true,user:{preferred_language:'id'}}});await pending;await nextTick();expect(trigger().props['aria-expanded']).toBe(true)
})
it('admin pill reports a failed save without changing the saved preference',async()=>{
 const pinia=authGlobals();state.route=reactive({name:'admin',path:'/admin',fullPath:'/admin'});const auth=useAuthStore();auth.setAuthContext('/admin');auth.setAuth({id:1,preferred_language:'my'},'first');w=mountLanguage(Switch,new URL('./LanguageSwitch.vue',import.meta.url),pinia)
 const active=w.find(n=>n.type==='button'&&String(n.props.class).includes('lang-pill-btn active'));active.props.onClick();await nextTick();vi.spyOn(api,'put').mockRejectedValue(Error('offline'));w.find(n=>n.props.title==='English').props.onClick();await new Promise(r=>setTimeout(r,0));expect(w.find(n=>n.props.role==='alert')).toBeTruthy();expect(auth.user.preferred_language).toBe('my')
})
