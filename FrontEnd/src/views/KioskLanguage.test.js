import {it,expect,vi,afterEach} from 'vitest'
import {reactive,defineComponent,h,nextTick} from 'vue'
import {useAuthStore} from '@/store/auth'
import {useLanguage} from '@/composables/useLanguage'
import {authGlobals,mountLanguage} from '@/test-utils/authLanguage'
const state=vi.hoisted(()=>({route:null}))
vi.mock('vue-router',()=>({useRoute:()=>state.route}))
let w
afterEach(()=>{w?.unmount();vi.restoreAllMocks();vi.unstubAllGlobals()})
it('test_language_context_matrix kiosk ignores scanned account and restores account/public on exit/expiry',async()=>{
 const pinia=authGlobals();state.route=reactive({name:'kiosk-session',path:'/kiosk/x/session',fullPath:'/kiosk/x/session'});localStorage.setItem('rvm_lang_public','my');localStorage.setItem('rvm_lang_kiosk','ta');const auth=useAuthStore();auth.setAuth({id:1,preferred_language:'id'},'token')
 let lang;const C=defineComponent({setup(){lang=useLanguage({sync:true});return()=>h('p',lang.locale.value)}})
 // This component already has a client render function.
 const {mountHost}=await import('@/test-utils/mountHost');const {createI18n}=await import('vue-i18n');const {messages}=await import('@/locales');w=mountHost(C,{plugins:[pinia,createI18n({legacy:false,locale:'en',messages})]})
 expect(lang.locale.value).toBe('ta');expect(lang.languages.value.map(l=>l.code)).not.toContain('id');await lang.setLanguage('my');expect(localStorage.getItem('rvm_lang_kiosk')).toBe('my')
 state.route.name='dashboard';state.route.path='/dashboard';state.route.fullPath='/dashboard';await nextTick();expect(lang.locale.value).toBe('id')
 auth.clearAuth();await nextTick();expect(lang.locale.value).toBe('my');expect(localStorage.getItem('rvm_lang_public')).toBe('my')
})
