import '@/test-utils/passwordInput'
import {it,expect,vi,afterEach} from 'vitest'
import {nextTick,defineComponent,h} from 'vue'
import {createI18n} from 'vue-i18n'
import {readFileSync} from 'node:fs'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import Register from './RegisterView.vue'
const state=vi.hoisted(()=>({}))
vi.mock('@/store/auth',()=>({useAuthStore:()=>state.auth}))
vi.mock('vue-router',async()=>{const {defineComponent,h}=await import('vue');return {useRouter:()=>({push:vi.fn()}),useRoute:()=>({query:{}}),RouterLink:defineComponent({setup:(_,ctx)=>()=>h('a',ctx.slots.default?.())})}})
let wrappers=[]
afterEach(()=>{wrappers.splice(0).forEach(w=>w.unmount());vi.unstubAllGlobals()})
it('toggles_each_field_independently',async()=>{
 vi.stubGlobal('sessionStorage',{getItem:()=>null,setItem:vi.fn(),removeItem:vi.fn()});vi.stubGlobal('document',{activeElement:null});vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{})
 state.auth={}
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
 state.auth={register:vi.fn().mockRejectedValue({response:{data:{code:'email_already_registered',sign_in_method:method,errors:{email:['already registered']}}}})}
 const w=mountHost(withClientRender(Register,readFileSync(new URL('./RegisterView.vue',import.meta.url),'utf8')),{plugins:[createI18n({legacy:false,locale:'en',messages})]});wrappers.push(w)
 const inputs=w.all().filter(n=>n.type==='input');for(const [i,value] of ['Owner','existing@test.local','password123','password123'].entries())inputs[i].props['onUpdate:modelValue'](value)
 await nextTick();await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});await nextTick()
 const email=w.find(n=>n.props.autocomplete==='email');expect(email.props['aria-describedby']).toBe('register-email-error');const error=w.find(n=>n.props.id==='register-email-error');expect(error.props.role).toBe('alert');expect(w.text()).toContain('This email is already registered. Sign in instead.');if(method==='google')expect(w.text()).toContain('Sign in with Google')
})
