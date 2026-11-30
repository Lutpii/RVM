import {it,expect,vi,afterEach} from 'vitest'
import {reactive,nextTick} from 'vue'
import {createI18n} from 'vue-i18n'
import {readFileSync} from 'node:fs'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import SessionFloat from './SessionFloat.vue'
const {store,route}=vi.hoisted(()=>({store:{},route:{}}))
vi.mock('@/store/activeSession',()=>({useActiveSessionStore:()=>store.value}))
vi.mock('@/store/auth',()=>({useAuthStore:()=>({isLoggedIn:true})}))
vi.mock('vue-router',()=>({useRoute:()=>route.value}))
const mounted=[]
function mount(storage) {
 vi.useFakeTimers();const values={};vi.stubGlobal('sessionStorage',storage||{getItem:k=>values[k]??null,setItem:(k,v)=>values[k]=v})
 vi.stubGlobal('document',{addEventListener:vi.fn(),removeEventListener:vi.fn()});vi.stubGlobal('window',{matchMedia:()=>({matches:true})})
 store.value=reactive({session:{session_code:'A',machine:{name:'Machine A'},items:[]},sheetOpen:false,start:vi.fn(),stop:vi.fn()})
 route.value=reactive({name:'dashboard',path:'/dashboard',meta:{showAppNav:true}})
 const wrapper=mountHost(withClientRender(SessionFloat,readFileSync(new URL('./SessionFloat.vue',import.meta.url),'utf8')),{plugins:[createI18n({legacy:false,locale:'en',messages})]});mounted.push(wrapper);return wrapper
}
afterEach(()=>{mounted.splice(0).forEach(w=>w.unmount());vi.useRealTimers();vi.unstubAllGlobals()})
it('first view shows intro card and Got it collapses to pill',async()=>{
 const w=mount();expect(w.text()).toContain('Put your items in the machine. Points appear here.');const got=w.find(n=>n.type==='button'&&n.text==='Got it');expect(got).toBeTruthy();got.props.onClick();await nextTick();expect(w.text()).not.toContain('Put your items')
})
it('same session after reload shows pill directly',()=>{const w=mount({getItem:()=> '1',setItem:vi.fn()});expect(w.text()).not.toContain('Put your items')})
it('timeout collapses and a new session shows intro again',async()=>{const w=mount();await vi.advanceTimersByTimeAsync(10000);expect(w.text()).not.toContain('Put your items');store.value.session={session_code:'B',machine:{name:'Machine B'},items:[]};await nextTick();expect(w.text()).toContain('Put your items')})
