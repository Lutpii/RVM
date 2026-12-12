import '@/test-utils/passwordInput'
import { beforeEach, afterEach, expect, it, vi } from 'vitest'
import { reactive, nextTick, defineComponent, h } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import { useAuthStore } from '@/store/auth'
import api from '@/services/api'
import Account from './UserSettingsView.vue'
import Password from '@/components/PasswordSettings.vue'
import Dashboard from './DashboardView.vue'
import StationCard from '@/components/platform/StationCard.vue'
import LocationCard from '@/components/platform/LocationCard.vue'
import PointsCo2Card from '@/components/platform/PointsCo2Card.vue'
import '@/test-utils/materialIcon'
import Rewards from './RewardsView.vue'
import Badge from '@/components/DemoDataBadge.vue'
import { markSeen } from '@/utils/cashOutNotice'

const state=vi.hoisted(()=>({guard:null,route:null,replace:vi.fn(),toast:vi.fn(),focus:vi.fn()}))
vi.mock('vue-router',async()=>{
 const {defineComponent,h}=await import('vue')
 return {createWebHashHistory:()=>({}),createRouter:()=>({beforeEach:fn=>{state.guard=fn}}),
 useRoute:()=>state.route,useRouter:()=>({replace:state.replace,push:state.replace}),
 RouterLink:defineComponent({setup:(_,ctx)=>()=>h('a',ctx.slots.default?.())})}
})
vi.mock('@/components/UserAvatar.vue',()=>({default:defineComponent({render:()=>null})}))
vi.mock('@/components/LanguageSwitch.vue',()=>({default:defineComponent({setup:(_,ctx)=>()=>h('div',ctx.slots.default?.({current:{label:'English'}}))})}))
vi.mock('@/utils/featureFlags',()=>({platformMode:false,demoDataLabel:true}))
// Keep the wallet visible now that CashOutHomeCard owns its slot.
vi.mock('@/components/cashout/CashOutHomeCard.vue',()=>({default:{render(){return this.$slots.default?.({config:null,maxSen:null,showCashOut:false,unseen:false})}}}))
vi.mock('@/components/platform/CarbonSourcesNote.vue',()=>({default:{render:()=>null}}))
vi.mock('leaflet',()=>({default:{Icon:class{static Default={prototype:{},mergeOptions(){}}}}}))
vi.mock('@vue-leaflet/vue-leaflet',()=>({LMap:{render:()=>null},LTileLayer:{render:()=>null},LMarker:{render:()=>null},LPopup:{render:()=>null}}))
import '@/router'

Badge.render=withClientRender(Badge,readFileSync(new URL('../components/DemoDataBadge.vue',import.meta.url),'utf8')).render
Password.render=withClientRender(Password,readFileSync(new URL('../components/PasswordSettings.vue',import.meta.url),'utf8')).render
// The native Vitest loader supplies SSR templates; exercise the real station
// children with client renders, as the host-mounted Dashboard requires.
for(const [component,file] of [[StationCard,'../components/platform/StationCard.vue'],[LocationCard,'../components/platform/LocationCard.vue'],[PointsCo2Card,'../components/platform/PointsCo2Card.vue']]){
 component.render=withClientRender(component,readFileSync(new URL(file,import.meta.url),'utf8')).render
}
let wrappers=[]
const flush=async()=>{for(let i=0;i<18;i++)await nextTick()}
beforeEach(()=>{
 const values=new Map()
 vi.stubGlobal('localStorage',{getItem:k=>values.get(k)??null,setItem:(k,v)=>values.set(k,String(v)),removeItem:k=>values.delete(k)})
 vi.stubGlobal('window',{location:{hash:''},scrollTo(){},history:{state:{}},matchMedia:()=>({matches:false,addEventListener(){},removeEventListener(){}})})
 vi.stubGlobal('document',{activeElement:null,querySelector:vi.fn(),title:''})
 vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{})
 setActivePinia(createPinia());state.replace.mockReset();state.toast.mockReset();state.focus.mockReset()
 state.route=reactive({path:'/account',query:{view:'password'},meta:{}})
})
afterEach(()=>{wrappers.splice(0).forEach(w=>w.unmount());vi.restoreAllMocks();vi.unstubAllGlobals()})
function mount(component,file){const w=mountHost(withClientRender(component,readFileSync(new URL(file,import.meta.url),'utf8')),{onFocus:el=>state.focus(el.props.id),plugins:[createI18n({legacy:false,locale:'en',messages}),{install:app=>{app.directive('reveal',{});app.provide('theme','light');app.provide('toggleTheme',()=>{});app.provide('showToast',state.toast)}}]});wrappers.push(w);return w}
const user=(demo=false,forced=false)=>({id:1,name:'Owner',email:'o@example.test',has_password:true,role:'user',account_role:demo?'demo':'user',total_points:900,demo_total_points:35,must_change_password:forced})
const navigate=async(path,query={})=>{const next=vi.fn();await state.guard({path,query,meta:{},fullPath:path},{path:'/',name:'landing'},next);return next.mock.calls[0]?.[0]}

it('forced password: login then 423 then change then normal navigation',async()=>{
 let current=user(false,true)
 vi.spyOn(api,'post').mockResolvedValue({data:{success:true,user:current,token:'t'}})
 const get=vi.spyOn(api,'get').mockImplementation(async()=>({data:{success:true,user:current}}))
 vi.spyOn(api,'put').mockImplementation(async()=>{current=user();return {data:{success:true}}})
 const auth=useAuthStore();await auth.login({email:current.email,password:'initial'})
 expect(await navigate('/privacy')).toEqual({path:'/account',query:{view:'password'}})
 expect(await navigate('/account',{view:'password'})).toBeUndefined()
 const handler=api.interceptors.response.handlers[0].rejected
 await handler({config:api.interceptors.request.handlers[0].fulfilled({headers:{}}),response:{status:423,data:{code:'password_change_required'}}}).catch(()=>{})
 expect(window.location.hash).toBe('/account?view=password')
 const w=mount(Account,'./UserSettingsView.vue');await flush()
 expect(w.find(n=>n.props.id==='pw-cur')).toBeTruthy()
 expect(state.focus).toHaveBeenCalledWith('pw-cur')
  expect(w.find(n=>n.props.id==='pw-cur').props.autocomplete).toBe('current-password')
  const eye=w.find(n=>n.props['aria-label']==='Show password: New Password')
  expect(eye.props.type).toBe('button');eye.props.onClick();await nextTick()
  expect(w.find(n=>n.props.id==='pw-new').props.type).toBe('text')
  expect(w.find(n=>n.props.id==='pw-conf').props.type).toBe('password')
 expect(w.text()).not.toContain('Your Points')
 expect(get.mock.calls.map(c=>c[0])).not.toContain('/user/account-summary')
 w.find(n=>n.props.id==='pw-cur').props['onUpdate:modelValue']('initial123')
 w.find(n=>n.props.id==='pw-new').props['onUpdate:modelValue']('replacement123')
 w.find(n=>n.props.id==='pw-conf').props['onUpdate:modelValue']('replacement123')
 await nextTick();await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});await flush()
 expect(auth.mustChangePassword).toBe(false)
 expect(state.toast).toHaveBeenCalledWith('Password changed')
 expect(state.replace).toHaveBeenCalledWith('/dashboard')
 expect(await navigate('/privacy')).toBeUndefined()
})
it('423 sets the persisted gate even if the cached user was not forced',async()=>{
 const auth=useAuthStore();auth.setAuth(user(),'t')
 await api.interceptors.response.handlers[0].rejected({config:api.interceptors.request.handlers[0].fulfilled({headers:{}}),response:{status:423,data:{code:'password_change_required'}}}).catch(()=>{})
 expect(auth.mustChangePassword).toBe(true)
 auth.rehydrate();expect(auth.mustChangePassword).toBe(true)
 expect(await navigate('/demo-kiosk/RVM-DEMO')).toEqual({path:'/account',query:{view:'password'}})
})
it.each([false,true])('account cards show every value for real and demo users after reload (%s)',async demo=>{
 const current=user(demo);const auth=useAuthStore();auth.setAuth(current,'t');auth.rehydrate()
 state.route.query={}
 vi.spyOn(api,'get').mockImplementation(async path=>({data:path==='/auth/me'?{success:true,user:current}:path==='/user/account-summary'?{summary:{total_points:demo?null:900,display_points:demo?35:900,items_recycled:12,carbon_saved_kg:2.5,earned_this_month:77,redeemed_this_month:11,active_vouchers:3,impact_label:demo?'estimated':'actual'}}:path==='/user/reward-rate'?{rate:{points:100,rm:1}}:{}}))
 const w=mount(Account,'./UserSettingsView.vue');await flush()
 const text=w.text();for(const value of [demo?'35':'900','12','2.50 kg','+77','−11'])expect(text).toContain(value)
 expect(text).toContain(demo?'0.35':'9.00')
 expect(text).toContain('3 active')
 expect(text.includes('Simulated RM')).toBe(demo)
 expect(text.includes('Estimated impact')).toBe(demo)
})
it.each([false,true])('stale cached machines are replaced by the server list (demo=%s)',async demo=>{
 useAuthStore().setAuth(user(demo),'t')
 localStorage.setItem('rvm_machines',JSON.stringify([{id:2,name:'Stale demo machine',is_demo:true}]))
 // The server scopes discovery to the current audience; stale storage must not
 // reintroduce a demo-only row for a real account (or replace the demo list).
 const serverMachine={id:1,name:demo?'Current demo RVM':'Physical RVM',machine_code:'RVM-SERVER-1',is_demo:demo,status:'active',last_seen_at:new Date().toISOString(),location_name:'Campus',aluminum_level:25,plastic_level:50,paper_level:75}
 const get=vi.spyOn(api,'get').mockImplementation(async path=>({data:path==='/machines'?{machines:[serverMachine]}:{success:true,user:user(demo)}}))
 const w=mount(Dashboard,'./DashboardView.vue');await flush()
 expect(get).toHaveBeenCalledWith('/machines')
 expect(w.text()).toContain(serverMachine.name);expect(w.text()).not.toContain('Stale demo machine')
 expect(w.all().filter(n=>n.props['data-machine-id']!=null).map(n=>n.props['data-machine-id'])).toEqual([1])
 expect(w.text()).not.toContain('RVM-SERVER-1') // machine codes are for staff, not the user Home
 expect(w.text()).toContain(messages.en.platform.status.available)
 expect(w.text().includes(messages.en.platform.simulated)).toBe(demo)
 const toggle=w.find(n=>n.props.class==='location-toggle')
 expect(toggle.props['aria-expanded']).toBe(false)
 toggle.props.onClick();await flush()
 expect(w.find(n=>n.props.class==='location-toggle').props['aria-expanded']).toBe(true)
 expect(w.all().filter(n=>n.type==='progress').map(n=>n.props.value)).toEqual([25,50,75])
 expect(w.all().filter(n=>n.props.class?.split?.(' ').includes('material-icon'))).toHaveLength(3)
})

it('dashboard shows DEMO balance rather than preserved real points',async()=>{
 useAuthStore().setAuth(user(true),'t')
 vi.spyOn(api,'get').mockResolvedValue({data:{success:true,user:user(true),machines:[]}})
 const w=mount(Dashboard,'./DashboardView.vue');await flush()
 expect(w.text()).toContain('35');expect(w.text()).not.toContain('900')
})
it('reward affordability and redemption update only the DEMO wallet',async()=>{
 const auth=useAuthStore();auth.setAuth(user(true),'t')
 const item={id:1,name:'Refill',points_cost:40,is_available:true,stock:null}
 vi.spyOn(api,'get').mockImplementation(async path=>({data:path==='/user/reward-items'?{reward_items:[item]}:{}}))
 vi.spyOn(api,'post').mockResolvedValue({data:{success:true,total_points:0,demo_total_points:10,redemption:{is_demo:true}}})
 const w=mount(Rewards,'./RewardsView.vue');await flush()
 w.find(n=>n.props.class==='reward-card').props.onClick();await nextTick()
 expect(w.find(n=>n.props.class==='redeem-btn').props.disabled).toBe(true)
 auth.updatePoints(50,'demo');await nextTick()
 expect(w.find(n=>n.props.class==='redeem-btn').props.disabled).toBe(false)
 await w.find(n=>n.props.class==='redeem-btn').props.onClick();await flush()
 expect(auth.user.total_points).toBe(900);expect(auth.user.demo_total_points).toBe(10)
})

it('forced password failure is linked to the field, focused, and repeat submits stay disabled',async()=>{
 useAuthStore().setAuth(user(false,true),'t')
 vi.spyOn(api,'get').mockResolvedValue({data:{}})
 let reject
 const put=vi.spyOn(api,'put').mockImplementation(()=>new Promise((_,no)=>{reject=no}))
 const w=mount(Account,'./UserSettingsView.vue');await flush()
 for(const [id,value] of [['pw-cur','initial123'],['pw-new','replacement123'],['pw-conf','replacement123']])w.find(n=>n.props.id===id).props['onUpdate:modelValue'](value)
 await nextTick()
 const form=w.find(n=>n.type==='form')
 const pending=form.props.onSubmit({preventDefault(){}})
 await nextTick();expect(w.find(n=>n.props.class==='save-btn full-btn').props.disabled).toBe(true)
 await form.props.onSubmit({preventDefault(){}});expect(put).toHaveBeenCalledTimes(1)
 reject({response:{status:422,data:{message:'Current password is incorrect'}}});await pending;await flush()
 expect(w.find(n=>n.props.id==='pw-cur').props['aria-describedby']).toBe('pw-cur-error')
 expect(state.focus.mock.calls.at(-1)[0]).toBe('pw-cur')
 expect(state.toast).toHaveBeenCalledWith('Current password is incorrect','error')
 expect(state.replace).not.toHaveBeenCalled()
})

it('a newly required password opens and focuses an already mounted password screen',async()=>{
 const auth=useAuthStore();auth.setAuth(user(),'t')
 const w=mount(Account,'./UserSettingsView.vue');await flush()
 expect(w.find(n=>n.props.id==='pw-cur')).toBeUndefined()
 auth.user={...auth.user,must_change_password:true};await flush()
 expect(w.find(n=>n.props.id==='pw-cur')).toBeTruthy()
 expect(state.focus).toHaveBeenCalledWith('pw-cur')
})

it('a delayed password-required response for A cannot force account B',async()=>{
 const auth=useAuthStore();auth.setAuth(user(),'token-a')
 let rejectRequest
 const request=api.get('/protected',{adapter:config=>new Promise((_,reject)=>{rejectRequest=()=>reject({config,response:{status:423,data:{code:'password_change_required'}}})})}).catch(e=>e)
 await flush()
 auth.clearAuth();auth.setAuth({...user(),id:2},'token-b')
 window.location.hash='/dashboard'
 rejectRequest();await request
 expect(auth.user.id).toBe(2);expect(auth.mustChangePassword).toBe(false)
 expect(window.location.hash).toBe('/dashboard')
 auth.rehydrate();expect(auth.mustChangePassword).toBe(false)
})

it('successful password update clears the persisted gate when auth refresh fails',async()=>{
 const auth=useAuthStore();auth.setAuth(user(false,true),'t')
 vi.spyOn(api,'get').mockRejectedValue(new Error('offline'))
 vi.spyOn(api,'put').mockResolvedValue({data:{success:true,message:'Password updated successfully.'}})
 const w=mount(Account,'./UserSettingsView.vue');await flush()
 for(const [id,value] of [['pw-cur','initial123'],['pw-new','replacement123'],['pw-conf','replacement123']])w.find(n=>n.props.id===id).props['onUpdate:modelValue'](value)
 await nextTick();await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});await flush()
 expect(auth.mustChangePassword).toBe(false)
 auth.rehydrate();expect(auth.mustChangePassword).toBe(false)
 expect(state.toast).toHaveBeenCalledWith('Password changed')
 expect(state.replace).toHaveBeenCalledWith('/dashboard')
})

it('a delayed successful password update for A cannot clear the forced gate of B',async()=>{
 const auth=useAuthStore();auth.setAuth(user(false,true),'token-a')
 let finish
 vi.spyOn(api,'put').mockImplementation((url,data)=>api.request({url,method:'put',data,
  adapter:config=>new Promise(resolve=>{finish=()=>resolve({config,data:{success:true},status:200,headers:{}})})}))
 const get=vi.spyOn(api,'get').mockRejectedValue(new Error('offline'))
 const w=mount(Account,'./UserSettingsView.vue');await flush()
 for(const [id,value] of [['pw-cur','initial123'],['pw-new','replacement123'],['pw-conf','replacement123']])w.find(n=>n.props.id===id).props['onUpdate:modelValue'](value)
 await nextTick();const pending=w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});await flush()
 auth.clearAuth();auth.setAuth({...user(false,true),id:2},'token-b')
 finish();await pending;await flush()
 expect(auth.mustChangePassword).toBe(true)
 expect(get).not.toHaveBeenCalled()
 expect(state.replace).not.toHaveBeenCalled()
})

it.each(['unseen','demo','real'])('account menu checks seen DEMO results in their own currency (%s)',async seen=>{
 const current=user(true);useAuthStore().setAuth(current,'t');state.route.query={}
 const row={id:7,is_demo:true,provenance:'live',status:'paid',amount_sen:500}
 if(seen!=='unseen')markSeen(1,[{...row,is_demo:seen==='demo'}])
 vi.spyOn(api,'get').mockImplementation(async path=>({data:path==='/auth/me'?{success:true,user:current}:path==='/user/redemptions'?{redemptions:[row]}:{}}))
 const w=mount(Account,'./UserSettingsView.vue');await flush()
 expect(!!w.find(n=>n.props.class==='cash-out-dot')).toBe(seen!=='demo')
})

it.each([
 ['new_password','newPw','pw-new','The new password must be at least 8 characters.'],
 ['new_password','newPw','pw-new','The new password confirmation does not match.'],
 ['new_password_confirmation','confirm','pw-conf','The confirmation does not match.'],
 ['current_password','current','pw-cur','The current password field is required.'],
])('Laravel %s validation errors attach to the right control (%s)',async(serverField,field,id,message)=>{
 useAuthStore().setAuth(user(false,true),'t')
 vi.spyOn(api,'put').mockRejectedValue({response:{status:422,data:{message,errors:{[serverField]:[message]}}}})
 const w=mount(Account,'./UserSettingsView.vue');await flush()
 for(const [key,value] of [['pw-cur','initial123'],['pw-new','replacement123'],['pw-conf','replacement123']])w.find(n=>n.props.id===key).props['onUpdate:modelValue'](value)
 await nextTick();await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});await flush()
 expect(w.find(n=>n.props.id===id).props['aria-describedby']).toBe(id+'-error')
 expect(w.find(n=>n.props.id===id+'-error').text).toBe(message)
 expect(state.focus.mock.calls.at(-1)[0]).toBe(id)
})
