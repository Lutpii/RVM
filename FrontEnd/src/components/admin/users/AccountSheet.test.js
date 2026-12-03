import PasswordInput from '@/test-utils/passwordInput'
import {afterEach,expect,it,vi} from 'vitest'
import {nextTick,ref,h,defineComponent} from 'vue'
import {createI18n} from 'vue-i18n'
import {readFileSync} from 'node:fs'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import Sheet from './AccountSheet.vue'
let w
it('keeps the password eye in the sheet keyboard focus cycle',async()=>{
 const doc={activeElement:null};vi.stubGlobal('document',doc);vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{})
 const rendered=withClientRender(Sheet,readFileSync(new URL('./AccountSheet.vue',import.meta.url),'utf8'))
 w=mountHost(defineComponent({setup:()=>()=>h(rendered,{title:'Create'},{default:()=>h(PasswordInput,{id:'initial-password',label:'Initial password',autocomplete:'new-password'})})}),{plugins:[createI18n({legacy:false,locale:'en',messages})],onFocus:n=>{doc.activeElement=n}})
 const root=w.find(n=>n.props.role==='dialog')
 root.querySelectorAll=()=>w.all().filter(n=>root.contains(n)&&['button','input'].includes(n.type))
 await nextTick();await nextTick()
 const eye=w.find(n=>n.props['aria-label']==='Show password: Initial password')
 expect(eye).toBeTruthy();doc.activeElement=eye
 const preventDefault=vi.fn();root.props.onKeydown[0]({key:'Tab',preventDefault})
 expect(preventDefault).toHaveBeenCalled();expect(doc.activeElement.props['aria-label']).toBe(messages.en.common.close)
 root.props.onKeydown[0]({key:'Tab',shiftKey:true,preventDefault})
 expect(doc.activeElement).toBe(eye)
})
afterEach(()=>{w?.unmount();vi.unstubAllGlobals()})
it('sheets trap focus, close on Escape and return focus',async()=>{
 const opener={focus:vi.fn()},doc={activeElement:opener};vi.stubGlobal('document',doc)
 const close=vi.fn();w=mountHost({...withClientRender(Sheet,readFileSync(new URL('./AccountSheet.vue',import.meta.url),'utf8')),setup:Sheet.setup},{props:{title:'Test',onClose:close},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 const section=w.find(n=>n.props.role==='dialog'),first={focus:vi.fn()},last={focus:vi.fn()}
 section.querySelectorAll=()=>[first,last];await nextTick();await nextTick();expect(first.focus).toHaveBeenCalled()
 doc.activeElement=last;const preventDefault=vi.fn();section.props.onKeydown[0]({key:'Tab',preventDefault});expect(first.focus).toHaveBeenCalledTimes(2)
 doc.activeElement=first;section.props.onKeydown[0]({key:'Tab',shiftKey:true,preventDefault});expect(last.focus).toHaveBeenCalled()
 section.props.onKeydown[1]({key:'Escape'});expect(close).toHaveBeenCalled()
 w.unmount();w=null;expect(opener.focus).toHaveBeenCalled()
})
it('uses native checked-radio tab order and moves focus off a newly disabled control',async()=>{
 const busy=ref(false),doc={activeElement:null};vi.stubGlobal('document',doc)
 const rendered=withClientRender(Sheet,readFileSync(new URL('./AccountSheet.vue',import.meta.url),'utf8'))
 w=mountHost(defineComponent({setup:()=>()=>h(rendered,{title:'Create',busy:busy.value})}),{plugins:[createI18n({legacy:false,locale:'en',messages})],onFocus:n=>{doc.activeElement=n}})
 const root=w.find(n=>n.props.role==='dialog'),checked={type:'radio',name:'role',checked:true,focus:vi.fn()},unchecked={type:'radio',name:'role',checked:false,focus:vi.fn()},save={disabled:false,focus:vi.fn()}
 root.querySelectorAll=()=>[checked,unchecked,save];await nextTick();await nextTick()
 doc.activeElement=save;save.disabled=true;busy.value=true;await nextTick();await nextTick()
 expect(doc.activeElement?.props?.role).toBe('dialog')
 const preventDefault=vi.fn();root.props.onKeydown[0]({key:'Tab',shiftKey:true,preventDefault})
 expect(preventDefault).toHaveBeenCalled();expect(checked.focus).toHaveBeenCalled();expect(unchecked.focus).not.toHaveBeenCalled()
 expect(root.props['aria-busy']).toBeUndefined()
 expect(w.text()).toContain(messages.en.settings.saving)
})
it('focuses the requested first field and restores the edit opener',async()=>{
 const opener={focus:vi.fn()},field={focus:vi.fn()};vi.stubGlobal('document',{activeElement:opener})
 w=mountHost(withClientRender(Sheet,readFileSync(new URL('./AccountSheet.vue',import.meta.url),'utf8')),{props:{title:'Edit',initialFocus:'#edit-user-name'},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 const root=w.find(n=>n.props.role==='dialog');root.querySelector=selector=>selector==='#edit-user-name'?field:null
 await nextTick();await nextTick();expect(field.focus).toHaveBeenCalledOnce()
 w.unmount();w=null;expect(opener.focus).toHaveBeenCalledOnce()
})
