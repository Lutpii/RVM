import '@/test-utils/passwordInput'
import {it,expect,vi,afterEach} from 'vitest'
import {nextTick} from 'vue'
import {createI18n} from 'vue-i18n'
import {readFileSync} from 'node:fs'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import Login from './LoginView.vue'
const state=vi.hoisted(()=>({auth:{},push:vi.fn()}))
vi.mock('@/store/auth',()=>({useAuthStore:()=>state.auth}))
vi.mock('vue-router',async()=>{const {defineComponent,h}=await import('vue');return {useRouter:()=>({push:state.push}),useRoute:()=>({query:{}}),RouterLink:defineComponent({setup:(_,ctx)=>()=>h('a',ctx.slots.default?.())})}})
let w
afterEach(()=>{w?.unmount();vi.unstubAllGlobals();vi.clearAllMocks()})
it('eye_is_plain_44px_and_keyboard_named without changing login submission or errors',async()=>{
 vi.stubGlobal('document',{activeElement:null});vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{})
 const ticket={attemptId:'password-test'}
 state.auth={beginAuthAttempt:()=>ticket,isAuthAttemptCurrent:()=>true,invalidateAuthAttempts(){},login:vi.fn().mockResolvedValue({success:false,message:'Incorrect credentials'})}
 w=mountHost(withClientRender(Login,readFileSync(new URL('./LoginView.vue',import.meta.url),'utf8')),{plugins:[createI18n({legacy:false,locale:'en',messages})]})
 const eye=w.find(n=>n.props['aria-label']==='Show password: Password');expect(eye).toBeTruthy()
 expect(eye.props.type).toBe('button')
 for(const token of ['w-11','h-11','bg-transparent','border-0','focus-visible:outline-2'])expect(eye.props.class.split(' ')).toContain(token)
 const input=w.find(n=>n.props.id==='login-password')
 expect(input.props.autocomplete).toBe('current-password');expect(input.props.required).toBeDefined()
 w.find(n=>n.props.autocomplete==='username').props['onUpdate:modelValue']('owner@example.test')
 input.props['onUpdate:modelValue']('password123');input.props.onInput({target:{value:'password123'}})
 eye.props.onClick();await nextTick()
 expect(input.props.type).toBe('text');expect(eye.props['aria-label']).toBe('Hide password: Password')
 await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});await nextTick()
 expect(state.auth.login).toHaveBeenCalledWith({email:'owner@example.test',password:'password123'},ticket)
 expect(w.find(n=>n.props.role==='alert').text).toBe('Incorrect credentials')
 expect(state.push).not.toHaveBeenCalled()
 state.auth.login.mockResolvedValue({success:true})
 await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}})
 expect(state.push).toHaveBeenCalledWith({path:'/welcome',query:{redirect:'/dashboard'}})
})
