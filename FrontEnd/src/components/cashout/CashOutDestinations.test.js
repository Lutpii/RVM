import {it,expect,vi,afterEach} from 'vitest'
import {reactive,nextTick} from 'vue'
import {readFileSync} from 'node:fs'
import {createI18n} from 'vue-i18n'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import Form from './CashOutForm.vue'
import Picker from './DestinationPicker.vue'
import Logo from './ProviderLogo.vue'
const state=vi.hoisted(()=>({}))
vi.mock('@/services/api',()=>({default:{get:(...args)=>state.get(...args),post:(...args)=>state.post(...args)}}))
vi.mock('@/store/auth',()=>({useAuthStore:()=>state.auth}))
vi.mock('vue-router',()=>({useRouter:()=>({push:vi.fn()})}))
for(const [c,name] of [[Picker,'DestinationPicker'],[Logo,'ProviderLogo']])c.render=withClientRender(c,readFileSync(new URL(`./${name}.vue`,import.meta.url),'utf8')).render
let mounted=[]
async function settle(){for(let i=0;i<8;i++)await nextTick()}
function setup(balance=1000){
 const values={};vi.stubGlobal('sessionStorage',{getItem:k=>values[k]??null,setItem:(k,v)=>values[k]=v,removeItem:k=>delete values[k]});vi.stubGlobal('document',{activeElement:null});vi.stubGlobal('Document',class {});vi.stubGlobal('ShadowRoot',class {});vi.stubGlobal('window',{confirm:()=>true})
 state.auth=reactive({user:{id:1,total_points:balance}});let accounts=[{id:1,destination_type:'ewallet',provider:'GrabPay',masked:'1234'}]
 state.get=async url=>({data:url.endsWith('/config')?{open:true,settings:{points_per_unit:100,rm_per_unit:1,min_points:500,daily_max_sen:5000,version:1},remaining_today_sen:5000,active:null,ewallets:['GrabPay'],banks:[]}:{accounts}})
 state.post=async(url,body)=>{expect(url).toBe('/user/payout-accounts');accounts=[...accounts,{id:2,destination_type:body.destination_type,provider:body.provider,masked:'6789'}];return {data:{account_id:2}}}
 const make=()=>{const w=mountHost(withClientRender(Form,readFileSync(new URL('./CashOutForm.vue',import.meta.url),'utf8')),{plugins:[createI18n({legacy:false,locale:'en',messages})]});mounted.push(w);return w};return make
}
afterEach(()=>{mounted.splice(0).forEach(w=>w.unmount());vi.unstubAllGlobals()})
it('below minimum explains missing points before input',async()=>{const w=setup(100)();await settle();expect(w.text()).toContain('You need 400 more points')})
it('a second saved number survives Back and remount',async()=>{
 const make=setup();const w=make();await settle();w.find(n=>n.props.class==='add').props.onClick();await settle()
 w.find(n=>n.props.id==='co-mobile').props['onUpdate:modelValue']('123456789');await settle();w.find(n=>n.props.class==='primary').props.onClick();await settle()
 expect(w.all().filter(n=>n.props.role==='radio')).toHaveLength(2)
 w.find(n=>n.props.class==='add').props.onClick();await settle();w.find(n=>n.props.class==='back-btn').props.onClick();await settle();expect(w.all().filter(n=>n.props.role==='radio')).toHaveLength(2)
 w.unmount();mounted=[];const reloaded=make();await settle();expect(reloaded.all().filter(n=>n.props.role==='radio')).toHaveLength(2)
})
