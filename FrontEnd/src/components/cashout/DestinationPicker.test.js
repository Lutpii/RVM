import {it,expect,vi,afterEach} from 'vitest'
import {nextTick} from 'vue'
import {createI18n} from 'vue-i18n'
import {readFileSync} from 'node:fs'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import Picker from './DestinationPicker.vue'
import Logo from './ProviderLogo.vue'
Logo.render=withClientRender(Logo,readFileSync(new URL('./ProviderLogo.vue',import.meta.url),'utf8')).render
let wrappers=[]
function mount() {
 const values={};vi.stubGlobal('sessionStorage',{getItem:k=>values[k]??null,setItem:(k,v)=>values[k]=v,removeItem:k=>delete values[k]});vi.stubGlobal('Document',class Document {});vi.stubGlobal('ShadowRoot',class ShadowRoot {});vi.stubGlobal('document',{activeElement:null});vi.stubGlobal('window',{confirm:vi.fn(()=>false)})
 const props={ewallets:['GrabPay','Boost'],banks:[{key:'maybank',name:'Maybank',popular:true}],draftUserId:1,onBack:vi.fn()}
 const make=()=>{const w=mountHost(withClientRender(Picker,readFileSync(new URL('./DestinationPicker.vue',import.meta.url),'utf8')),{props,plugins:[createI18n({legacy:false,locale:'en',messages})]});wrappers.push(w);return w}
 return {make,props}
}
afterEach(()=>{wrappers.splice(0).forEach(w=>w.unmount());vi.unstubAllGlobals()})
it('typed number survives remount and bank tab switch',async()=>{
 const {make}=mount();const w=make();w.find(n=>n.props.id==='co-mobile').props['onUpdate:modelValue']('123456789');await nextTick();w.unmount();wrappers=[]
 const second=make();expect(second.find(n=>n.props.id==='co-mobile').value).toBe('123456789')
 const bank=second.find(n=>n.type==='button'&&n.props.class?.includes('seg-btn')&&n.children.some(c=>c.text?.includes('Bank')));bank.props.onClick();await nextTick()
 second.find(n=>n.props.id==='co-account').props['onUpdate:modelValue']('70123456789');await nextTick()
 const wallet=second.find(n=>n.type==='button'&&n.props.class?.includes('seg-btn')&&n.children.some(c=>c.text?.includes('E-wallet')));wallet.props.onClick();await nextTick();expect(second.find(n=>n.props.id==='co-mobile').value).toBe('123456789')
})
it('Back asks before discarding unsaved typed input',async()=>{const {make,props}=mount();const w=make();w.find(n=>n.props.id==='co-mobile').props['onUpdate:modelValue']('1234');await nextTick();await w.find(n=>n.props.class==='back-btn').props.onClick();await nextTick();expect(w.text()).toContain('Discard the unsaved number?');expect(props.onBack).not.toHaveBeenCalled();w.find(n=>n.props['data-discard']!==undefined).props.onClick();expect(props.onBack).toHaveBeenCalled()})

