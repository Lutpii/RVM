import '@/test-utils/passwordInput'
import { beforeEach } from 'vitest'
beforeEach(()=>{vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{});vi.stubGlobal('document',{activeElement:null})})
import { afterEach, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Sheet from './CreateAccountSheet.vue'
import './testSheet'
const api = vi.hoisted(() => ({ post: vi.fn() }))
vi.mock('@/services/api', () => ({ default: api }))
let w
afterEach(() => { w?.unmount(); vi.clearAllMocks();vi.unstubAllGlobals() })
const tick = async () => { for (let i = 0; i < 10; i++) await nextTick() }
function mount(props = {}, onFocus) {
 w = mountHost(withClientRender(Sheet, readFileSync(new URL('./CreateAccountSheet.vue', import.meta.url), 'utf8')), { props, onFocus, plugins: [createI18n({legacy:false,locale:'en',messages})] }); return w
}
it('role radio defaults to user and explains each role', async () => {
 mount({demoEnabled:true}); await tick()
 expect(w.find(n => n.props.id === 'create-role-user').props['onUpdate:modelValue']).toBeTypeOf('function')
 expect(w.text()).toContain('Points, cash-outs and vouchers are simulated')
 expect(w.text()).toContain('They must change this password')
 await w.find(n => n.type === 'form').props.onSubmit({preventDefault(){}})
 expect(api.post).not.toHaveBeenCalled()
})
it('demo option disabled with reason when paused', () => {
 mount({demoEnabled:false})
 expect(w.find(n => n.props.id === 'create-role-demo').props.disabled).toBe(true)
 expect(w.text()).toContain('Demo accounts are paused')
})
it('create sheet shows inline errors per field and focuses the first', async () => {
 let focused; mount({demoEnabled:true}, n => { focused=n })
 for (const [key,value] of Object.entries({name:'New',email:'new@test.local',password:'password123',password_confirmation:'password123'})) w.find(n=>n.props.id==='create-'+key).props['onUpdate:modelValue'](value)
 api.post.mockRejectedValue({response:{status:422,data:{errors:{email:['Already used'],phone:['Invalid phone']}}}})
 await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}}); await tick()
 expect(w.text()).toContain('Already used'); expect(w.text()).toContain('Invalid phone')
 expect(focused.props.id).toBe('create-email')
 expect(focused.props['aria-describedby']).toBe('create-email-error')
})
it('saves user by default and prevents duplicate submissions', async () => {
 mount({demoEnabled:true}); for(const [key,value] of Object.entries({name:'New',email:'new@test.local',password:'password123',password_confirmation:'password123'})) w.find(n=>n.props.id==='create-'+key).props['onUpdate:modelValue'](value)
 let finish; api.post.mockReturnValue(new Promise(r=>{finish=r}))
 const submit=w.find(n=>n.type==='form').props.onSubmit; const pending=submit({preventDefault(){}}); await tick(); await submit({preventDefault(){}})
 expect(api.post).toHaveBeenCalledTimes(1); expect(api.post.mock.calls[0][1].role).toBe('user'); finish({data:{user:{id:2}}}); await pending
})
it('password visibility controls are independent and named',async()=>{
 mount();const show=w.find(n=>n.props['aria-label']==='Show password: Initial password');expect(show).toBeTruthy();await show.props.onClick();await nextTick()
 expect(w.find(n=>n.props.id==='create-password').props.type).toBe('text');expect(w.find(n=>n.props.id==='create-password_confirmation').props.type).toBe('password')
 expect(w.find(n=>n.props['aria-label']==='Show password: Confirm password')).toBeTruthy()
 expect(show.props.class.split(' ')).toContain('bg-transparent')
 expect(w.find(n=>n.props.id==='create-password').props.autocomplete).toBe('new-password')
})
it('error_focus_and_autocomplete_preserved',async()=>{
 let focused;mount({demoEnabled:true},n=>{focused=n})
 for(const [key,value] of Object.entries({name:'New',email:'new@test.local',password:'password123',password_confirmation:'password123'}))w.find(n=>n.props.id==='create-'+key).props['onUpdate:modelValue'](value)
 api.post.mockRejectedValue({response:{status:422,data:{errors:{password:['Choose another password']}}}})
 await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});await tick()
 expect(focused.props.id).toBe('create-password')
 expect(focused.props['aria-invalid']).toBe(true)
 expect(focused.props['aria-describedby']).toBe('create-password-error')
 expect(focused.props.autocomplete).toBe('new-password')
 expect(w.text()).toContain('Choose another password')
})
