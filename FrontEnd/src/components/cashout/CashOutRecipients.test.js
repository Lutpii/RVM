import {it,expect,vi,afterEach} from 'vitest'
import {nextTick} from 'vue'
import {createI18n} from 'vue-i18n'
import {readFileSync} from 'node:fs'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import Recipients from './CashOutRecipients.vue'
import Manage from './ManageDestinations.vue'
import Picker from './DestinationPicker.vue'
import Logo from './ProviderLogo.vue'
const state=vi.hoisted(()=>({}))
vi.mock('@/store/auth',()=>({useAuthStore:()=>({user:{id:1}})}))
vi.mock('@/services/api',()=>({isKioskMode:()=>false,default:{get:async url=>({data:url.endsWith('config')?{ewallets:['GrabPay'],banks:[]}:{accounts:state.accounts}}),post:async()=>{state.accounts.push({id:2,destination_type:'ewallet',provider:'GrabPay',masked:'6789'});return {data:{account_id:2}}},delete:async()=>{state.accounts=state.accounts.filter(r=>r.id!==1)}}}))
for(const [component,name] of [[Manage,'ManageDestinations'],[Picker,'DestinationPicker'],[Logo,'ProviderLogo']])component.render=withClientRender(component,readFileSync(new URL(`./${name}.vue`,import.meta.url),'utf8')).render
let wrapper
async function settle(){for(let i=0;i<12;i++)await nextTick()}
afterEach(()=>{wrapper?.unmount();vi.unstubAllGlobals()})
it('recipients reuses saved list and supports adding and deleting',async()=>{
 state.accounts=[{id:1,destination_type:'ewallet',provider:'GrabPay',masked:'1234'}]
 const values={};vi.stubGlobal('sessionStorage',{getItem:k=>values[k]??null,setItem:(k,v)=>values[k]=v});vi.stubGlobal('document',{activeElement:null});vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{})
 wrapper=mountHost(withClientRender(Recipients,readFileSync(new URL('./CashOutRecipients.vue',import.meta.url),'utf8')),{plugins:[createI18n({legacy:false,locale:'en',messages})]});await settle()
 expect(wrapper.text()).toContain('1234');wrapper.find(n=>n.props['data-add-recipient']!==undefined).props.onClick();await settle();wrapper.find(n=>n.props.id==='co-mobile').props['onUpdate:modelValue']('123456789');await settle();wrapper.find(n=>n.props.class==='primary').props.onClick();await settle();expect(wrapper.text()).toContain('6789')
 wrapper.find(n=>n.props.class==='remove').props.onClick();await settle();wrapper.find(n=>n.props.class==='danger').props.onClick();await settle();expect(wrapper.text()).not.toContain('1234');expect(wrapper.text()).toContain('6789')
})
