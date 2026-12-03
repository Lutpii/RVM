import '@/test-utils/passwordInput'
import {it,expect,vi,afterEach} from 'vitest'
import {nextTick} from 'vue'
import {createI18n} from 'vue-i18n'
import {readFileSync} from 'node:fs'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import PasswordSettings from './PasswordSettings.vue'
import api from '@/services/api'
vi.mock('@/services/api',()=>({default:{put:vi.fn()},identityGuard:{current:()=>1,isCurrent:()=>true}}))
let mounted=[]
async function mount(hasPassword=true){vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{});vi.stubGlobal('document',{activeElement:null});const w=mountHost(withClientRender(PasswordSettings,readFileSync(new URL('./PasswordSettings.vue',import.meta.url),'utf8')),{props:{hasPassword},plugins:[createI18n({legacy:false,locale:'en',messages})]});mounted.push(w);if(hasPassword){w.find(n=>n.props.class==='edit-btn').props.onClick();await nextTick()}return w}
afterEach(()=>{mounted.splice(0).forEach(w=>w.unmount());vi.unstubAllGlobals()})
it('toggles are per field',async()=>{const w=await mount();const toggle=w.find(n=>n.props['aria-label']==='Show password: Current Password');toggle.props.onClick();await nextTick();expect(w.find(n=>n.props.id==='pw-cur').props.type).toBe('text');expect(w.find(n=>n.props.id==='pw-new').props.type).toBe('password');expect(w.find(n=>n.props.id==='pw-conf').props.type).toBe('password')})
it('eye_is_plain_44px_and_keyboard_named',async()=>{
 const w=await mount()
 for(const label of ['Current Password','New Password','Confirm New Password']){
  const eye=w.find(n=>n.props['aria-label']==='Show password: '+label)
  expect(eye.props.type).toBe('button')
  for(const token of ['password-eye','w-11','h-11','bg-transparent','border-0','p-0','focus-visible:outline-2'])expect(eye.props.class.split(' ')).toContain(token)
 }
})
it('confirm mismatch shows after blur, not while typing',async()=>{const w=await mount();w.find(n=>n.props.id==='pw-new').props['onUpdate:modelValue']('abcdefgh');w.find(n=>n.props.id==='pw-conf').props['onUpdate:modelValue']('different');await nextTick();expect(w.find(n=>n.props.id==='pw-conf-error')).toBeUndefined();w.find(n=>n.props.id==='pw-conf').props.onBlur();await nextTick();expect(w.find(n=>n.props.id==='pw-conf-error')).toBeTruthy();expect(w.find(n=>n.props.class==='save-btn full-btn').props.disabled).toBe(true)})
it('google-only user sees sign-in information and no password form',async()=>{const w=await mount(false);expect(w.text()).toContain('You sign in with Google');expect(w.find(n=>n.type==='input')).toBeUndefined()})
it('announces saving in a persistent live status while the password request is pending',async()=>{
 const w=await mount();const live=w.find(n=>n.props.role==='status'&&n.props['aria-live']==='polite');expect(live).toBeTruthy()
 for(const [id,value] of [['pw-cur','oldpassword'],['pw-new','newpassword'],['pw-conf','newpassword']])w.find(n=>n.props.id===id).props['onUpdate:modelValue'](value)
 let finish;api.put.mockReturnValue(new Promise(r=>{finish=r}))
 const form=w.find(n=>n.type==='form');const pending=form.props.onSubmit({preventDefault(){}});await nextTick()
 expect(form.props['aria-busy']).toBe(true);expect(live.text).toBe(messages.en.settings.saving)
 expect(form.contains(live)).toBe(false)
 finish({data:{success:true}});await pending;await nextTick();expect(form.props['aria-busy']).toBe(false)
})
