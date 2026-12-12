import {it,expect,vi,afterEach} from 'vitest'
import {reactive,nextTick} from 'vue'
import {createI18n} from 'vue-i18n'
import {readFileSync} from 'node:fs'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import Account from './UserSettingsView.vue'
import Password from '@/components/PasswordSettings.vue'
import ContactDetails from '@/components/ContactDetails.vue'
const state=vi.hoisted(()=>({}))
vi.mock('@/store/auth',()=>({useAuthStore:()=>state.auth}))
vi.mock('@/services/api',()=>({isKioskMode:()=>false,default:{get:async url=>({data:url.endsWith('support-contact')?{contact:state.contact}:{}}),post:async url=>{state.posted=url;return {data:{success:true}}}}}))
vi.mock('vue-router',async()=>{const {defineComponent,h}=await import('vue');return {useRouter:()=>({push:location=>{state.route.query=location.query||{}},replace:vi.fn()}),useRoute:()=>state.route,RouterLink:defineComponent({props:['to'],setup:(p,ctx)=>()=>h('a',{href:typeof p.to==='string'?p.to:p.to?.path},ctx.slots.default?.())})}})
vi.mock('@/components/UserAvatar.vue',async()=>({default:(await import('vue')).defineComponent({render:()=>null})}))
vi.mock('@/components/LanguageSwitch.vue',async()=>{const {defineComponent,h}=await import('vue');return {default:defineComponent({setup:(_,ctx)=>()=>h('div',ctx.slots.default?.({current:{label:'English'}}))})}})
Password.render=withClientRender(Password,readFileSync(new URL('../components/PasswordSettings.vue',import.meta.url),'utf8')).render
ContactDetails.render=withClientRender(ContactDetails,readFileSync(new URL('../components/ContactDetails.vue',import.meta.url),'utf8')).render
let wrappers=[]
async function mount({view,contact=null}={}) {
 vi.stubGlobal('localStorage',{getItem:()=>null,setItem:vi.fn()});vi.stubGlobal('window',{scrollTo(){},history:{state:{}}});vi.stubGlobal('document',{activeElement:null});vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{})
 state.contact=contact;state.posted=null;state.cleared=false;state.auth=reactive({user:{id:1,name:'Current Owner',email:'owner@example.test',has_password:false},isAdmin:false,fetchMe:async()=>{},clearAuth:()=>{state.cleared=true},logoutAll:async()=>{state.posted='/auth/logout-all';state.cleared=true;return {success:true}}});state.route=reactive({query:view?{view}:{}})
 const w=mountHost(withClientRender(Account,readFileSync(new URL('./UserSettingsView.vue',import.meta.url),'utf8')),{plugins:[createI18n({legacy:false,locale:'en',messages}),{install:app=>{app.provide('theme','light');app.provide('toggleTheme',()=>{});app.provide('showToast',()=>{})}}]});wrappers.push(w);for(let i=0;i<12;i++)await nextTick();return w
}
afterEach(()=>{wrappers.splice(0).forEach(w=>w.unmount());vi.unstubAllGlobals()})
it('Account offers the recipients row',async()=>{const w=await mount();expect(w.text()).toContain('Cash-out recipients')})
it('Help contact shows DSME by default and admin contact overrides it',async()=>{const d=await mount();expect(d.text()).toContain('Help & contact');d.find(n=>n.props['data-help-contact']!==undefined).props.onClick();await nextTick();expect(d.text()).toContain('dsme171@yahoo.com');const w=await mount({contact:{email:'help@example.test'}});w.find(n=>n.props['data-help-contact']!==undefined).props.onClick();await nextTick();expect(w.text()).toContain('help@example.test');expect(w.text()).not.toContain('dsme171@yahoo.com')})
it('edit form prefills current name',async()=>{const w=await mount({view:'profile'});w.find(n=>n.props.class==='edit-btn').props.onClick();await nextTick();expect(w.find(n=>n.props.id==='pf-name').value).toBe('Current Owner')})
it('sign out of all devices asks first, then revokes and clears auth',async()=>{const w=await mount();w.find(n=>n.props['data-logout-all']!==undefined).props.onClick();await nextTick();await nextTick();expect(w.text()).toContain('Sign out of all devices?');expect(state.posted).toBe(null);await w.find(n=>n.props['data-logout-all-confirm']!==undefined).props.onClick();await nextTick();expect(state.posted).toBe('/auth/logout-all');expect(state.cleared).toBe(true)})

it('option A My rewards links directly to both histories',async()=>{
 const w=await mount()
 expect(w.find(n=>n.type==='h2'&&n.text==='My rewards')).toBeTruthy()
 expect(w.find(n=>n.props.href==='/rewards/vouchers/history')).toBeTruthy()
 expect(w.find(n=>n.props.href==='/cash-out/history')).toBeTruthy()
})
