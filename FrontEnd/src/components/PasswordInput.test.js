import {it,expect,vi,afterEach} from 'vitest'
import {defineComponent,h,nextTick,ref} from 'vue'
import {createI18n} from 'vue-i18n'
import {mountHost} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import PasswordInput from '@/test-utils/passwordInput'
let w
afterEach(()=>{w?.unmount();vi.unstubAllGlobals()})
function mount(props={},options={}){
 vi.stubGlobal('document',{activeElement:null});vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{})
 w=mountHost(defineComponent({setup:()=>()=>h(PasswordInput,props)}),{plugins:[createI18n({legacy:false,locale:options.locale||'en',messages})],onFocus:options.onFocus});return w
}
it.each(['en','my','id'])('eye_is_plain_44px_and_keyboard_named (%s)',async locale=>{
 const label=messages[locale].auth.password
 mount({id:'password',label},{locale})
 const input=w.find(n=>n.type==='input'),eye=w.find(n=>n.type==='button')
 expect(eye.props['aria-label']).toBe(messages[locale].auth.showPassword+': '+label)
 expect(eye.props.type).toBe('button');expect(eye.props['aria-pressed']).toBe(false)
 for(const token of ['w-11','h-11','min-w-11','min-h-11','bg-transparent','border-0','p-0','focus-visible:outline-2'])expect(eye.props.class.split(' ')).toContain(token)
 expect(input.props.class.split(' ')).toContain('pr-12')
 expect(w.find(n=>n.type==='svg').props['aria-hidden']).toBe('true')
 eye.props.onClick();await nextTick()
 expect(input.props.type).toBe('text');expect(eye.props['aria-pressed']).toBe(true)
 expect(eye.props['aria-label']).toBe(messages[locale].auth.hidePassword+': '+label)
 eye.props.onClick();await nextTick();expect(input.props.type).toBe('password')
})
it('error_focus_and_autocomplete_preserved',async()=>{
 const control=ref(),model=ref('initial'),invalid=ref(true),focus=vi.fn(),input=vi.fn(),blur=vi.fn()
 vi.stubGlobal('document',{activeElement:null});vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{})
 w=mountHost(defineComponent({setup:()=>()=>h(PasswordInput,{ref:control,id:'confirm',label:'Confirm password',modelValue:model.value,'onUpdate:modelValue':v=>model.value=v,onInput:input,onBlur:blur,invalid:invalid.value,describedby:invalid.value?'confirm-error':undefined,autocomplete:'new-password',required:true,minlength:8,name:'password_confirmation',placeholder:'Confirm password'})}),{plugins:[createI18n({legacy:false,locale:'en',messages})],onFocus:focus})
 const field=w.find(n=>n.type==='input')
 expect(field.props['aria-invalid']).toBe(true);expect(field.props['aria-describedby']).toBe('confirm-error')
 expect(field.props.autocomplete).toBe('new-password');expect(field.props.required).toBe(true);expect(field.props.minlength).toBe(8);expect(field.props.name).toBe('password_confirmation')
 control.value.focus();expect(focus).toHaveBeenCalledWith(field)
 field.props['onUpdate:modelValue']('replacement');const event={target:{value:'replacement'}};field.props.onInput(event);field.props.onBlur(event);await nextTick()
 expect(model.value).toBe('replacement');expect(input).toHaveBeenCalledWith(event);expect(blur).toHaveBeenCalledWith(event)
 invalid.value=false;await nextTick();expect(field.props['aria-invalid']).toBe(false);expect(field.props['aria-describedby']).toBeUndefined()
})
