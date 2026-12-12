import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { h, nextTick, ref } from 'vue'
import { createPinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Panel from '@/components/admin/machines/BinAlertsPanel.vue'
import { useBinAlerts } from '@/composables/useBinAlerts.js'
import Admin from './AdminView.vue'
import Detail from '@/components/admin/machines/MachineDetailPanel.vue'
import LocationCard from '@/components/platform/LocationCard.vue'
import { toStations } from '@/utils/admin/machineStations.js'

const api=vi.hoisted(()=>({get:vi.fn(),post:vi.fn(),flags:{platformMode:false}}))
vi.mock('@/services/api',()=>({default:api,registerClearAuth:vi.fn(),registerLanguageResolver:vi.fn(),registerPasswordRequired:vi.fn()}))
vi.mock('@/utils/featureFlags',async original=>({...await original(),get platformMode(){return api.flags.platformMode}}))
vi.mock('@/components/UserAvatar.vue',()=>({default:{render:()=>null}}))
vi.mock('@/components/DemoDataBadge.vue',()=>({default:{render:()=>null}}))
const component=withClientRender(Panel,readFileSync(new URL('../components/admin/machines/BinAlertsPanel.vue',import.meta.url),'utf8'))
const settle=async()=>{for(let i=0;i<10;i++){await Promise.resolve();await nextTick()}}
const row={episode_id:17,machine_id:4,machine_code:'RVM-004',machine_name:'Lobby',material:'plastic',level:90,band:90,highest_band:90,acknowledged_by:null,acknowledged_at:null}
const projection=(scope='real',alerts=[row])=>({success:true,scope,warning_count:alerts.length,alerts})
let view,scope,alerts
async function mount(locale='en') {
 scope=ref('real')
 view=mountHost({setup(){alerts=useBinAlerts(scope);return()=>h(component,{...alerts,alerts:alerts.alerts.value,loading:alerts.loading.value,error:alerts.error.value,busy:alerts.busy.value,onAcknowledge:alerts.acknowledge,onReset:alerts.reset,onRetry:alerts.refresh})}},{plugins:[createI18n({legacy:false,locale,messages})]})
 await settle()
}
beforeEach(()=>{vi.resetAllMocks();api.get.mockResolvedValue({data:projection()});api.post.mockResolvedValue({data:projection('real',[{...row,acknowledged_by:1,acknowledged_at:'2026-12-03T04:00:00Z'}])})})
afterEach(()=>{view?.unmount();view=null;vi.unstubAllGlobals()})
const button=key=>view.find(n=>n.type==='button'&&n.props['data-action']===key)

it.each(['en','my','id'])('admin_capacity_controls_matrix: episode ack preserves warning and selected zero reset (%s)',async locale=>{
 await mount(locale)
 expect(view.text()).toContain(messages[locale].binAlerts.estimated)
 await button('ack').props.onClick();await settle()
 expect(api.post).toHaveBeenLastCalledWith('/admin/bin-alerts/17/ack',{scope:'real'})
 expect(alerts.warningCount.value).toBe(1)
 expect(button('ack').props.disabled).toBe(true)
 await button('reset').props.onClick();await settle()
 expect(api.post).toHaveBeenCalledTimes(1)
 api.post.mockResolvedValueOnce({data:projection('real',[])})
 await button('confirm-reset').props.onClick();await settle()
 expect(api.post).toHaveBeenLastCalledWith('/admin/machines/4/bins/reset',{materials:['plastic'],scope:'real'})
 expect(alerts.warningCount.value).toBe(0)
})
it('discards old-scope and overlapping poll replies, including real-demo-real ABA',async()=>{
 await mount()
 let old;api.get.mockImplementationOnce(()=>new Promise(resolve=>old=resolve))
 const pending=alerts.refresh()
 scope.value='demo';await settle();scope.value='real';await settle()
 old({data:projection('real',[{...row,episode_id:99}])});await pending;await settle()
 expect(alerts.alerts.value[0].episode_id).toBe(17)
 let earlier;api.get.mockImplementationOnce(()=>new Promise(resolve=>earlier=resolve))
 const poll=alerts.refresh();api.get.mockResolvedValueOnce({data:projection('real',[])})
 await alerts.refresh();earlier({data:projection()});await poll
 expect(alerts.warningCount.value).toBe(0)
})
it('does not let a stale action reply erase the current scope and retains failure/retry feedback',async()=>{
 await mount();let resolve
 api.post.mockImplementationOnce(()=>new Promise(done=>resolve=done))
 const action=alerts.acknowledge(row)
 api.get.mockResolvedValue({data:projection('demo',[])})
 scope.value='demo';await settle();resolve({data:projection()});await action
 expect(alerts.warningCount.value).toBe(0)
 expect(alerts.busy.value).toBe(false)
 api.get.mockRejectedValueOnce(new Error('offline'));await alerts.refresh();await settle()
 expect(view.find(n=>n.props.role==='alert')).toBeDefined()
 api.get.mockResolvedValueOnce({data:projection('demo',[row])});await button('retry').props.onClick();await settle()
 api.post.mockRejectedValueOnce(new Error('offline'));await button('ack').props.onClick();await settle()
 expect(alerts.warningCount.value).toBe(1)
 expect(view.text()).toContain(messages.en.binAlerts.failed)
})

it.each([false,true])('admin_capacity_controls_matrix: mounted sidebars and Overview/Machines share current warnings (%s)',async mode=>{
 api.flags.platformMode=mode
 vi.stubGlobal('localStorage',{getItem:key=>key==='rvm_user'?JSON.stringify({id:1,role:'admin'}):null,setItem:vi.fn(),removeItem:vi.fn()})
 vi.stubGlobal('sessionStorage',{getItem:()=>null,setItem:vi.fn(),removeItem:vi.fn()})
 vi.stubGlobal('window',{innerWidth:1200,location:{origin:'http://localhost'},addEventListener:vi.fn(),removeEventListener:vi.fn()})
 vi.stubGlobal('document',{addEventListener:vi.fn(),removeEventListener:vi.fn(),querySelectorAll:()=>[]})
 let level=90, adminState
 api.get.mockImplementation(async path=>({data:path==='/admin/bin-alerts'?projection('real',level >= 80 ? [row] : []):{success:true,stats:{},machines:[{id:4,machine_code:'RVM-004',name:'Lobby',plastic_level:level,status:'active'}],locations:[],data:[],users:[],sessions:[],settings:{},pending_count:0}}))
 Panel.render=component.render
 const adminComponent=withClientRender(Admin,readFileSync(new URL('./AdminView.vue',import.meta.url),'utf8'))
 const plugin={install(app){app.provide('theme',ref('light'));app.provide('toggleTheme',vi.fn());app.provide('showToast',vi.fn());app.directive('tap',{});app.directive('swipe',{});app.mixin({created(){if(this.$.type.__name==='AdminView')adminState=this.$.setupState}})}}
 view=mountHost(adminComponent,{plugins:[createPinia(),createI18n({legacy:false,locale:'en',messages}),createRouter({history:createMemoryHistory(),routes:[{path:'/',component:{render:()=>null}}]}),plugin]})
 await settle()
 expect(view.find(n=>n.props['data-capacity-count']!=null)?.text).toBe('1')
 expect(view.text()).toContain('90%')
 expect(view.text()).toContain('Collection due')
 const machines=view.all().find(n=>n.type==='button' && n.children.some(c=>c.text==='Machines'))
 await machines.props.onClick();await settle()
 expect(button('ack')).toBeDefined()
 await button('ack').props.onClick();await settle()
 expect(view.find(n=>n.props['data-capacity-count']!=null)?.text).toBe('1')
 api.post.mockImplementationOnce(async()=>{level=0;return {data:projection('real',[])}})
 await button('reset').props.onClick();await settle()
 await button('confirm-reset').props.onClick();await settle()
 expect(adminState.adminMachines[0].plastic_level).toBe(0)
 expect(view.find(n=>n.props['data-capacity-count']!=null)).toBeUndefined()
})

it('selected emptying in Machines confirms only the chosen material, including below-warning bins',async()=>{
 vi.stubGlobal('window',{location:{origin:'http://localhost'}})
 vi.stubGlobal('document',{body:{style:{}},addEventListener:vi.fn(),removeEventListener:vi.fn()})
 const reset=vi.fn()
 const row=toStations([{id:4,machine_code:'RVM-004',name:'Lobby',plastic_level:40,aluminum_level:90,status:'active'}])[0].places[0].machines[0]
 const c=withClientRender(Detail,readFileSync(new URL('../components/admin/machines/MachineDetailPanel.vue',import.meta.url),'utf8'))
 view=mountHost(c,{props:{row,open:true,onReset:reset,capacityError:true},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 view.find(n=>n.props.role==='dialog').querySelector=()=>null
 await settle()
 await view.find(n=>n.type==='button'&&n.props['data-empty-material']==='plastic').props.onClick();await settle()
 expect(reset).not.toHaveBeenCalled()
 await view.find(n=>n.type==='button'&&n.props['data-confirm-empty']!=null).props.onClick();await settle()
 expect(reset).toHaveBeenCalledWith({machine:row.machine,materials:['plastic']})
 expect(view.text()).toContain(messages.en.binAlerts.estimated)
 expect(view.text()).toContain(messages.en.binAlerts.failed)
})

it('public station capacity text remains visible independently of offline/fault status',async()=>{
 const machine={id:4,machine_type:'rvm',name:'Lobby',status:'fault',bins:{plastic:90,aluminum:10}}
 const c=withClientRender(LocationCard,readFileSync(new URL('../components/platform/LocationCard.vue',import.meta.url),'utf8'))
 view=mountHost(c,{props:{location:{machines:[machine]},expanded:true},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 expect(view.text()).toContain('Fault')
 expect(view.text()).toContain('Collection due')
 expect(view.text()).toContain(messages.en.binAlerts.estimated)
 const station=toStations([{id:4,machine_code:'OFFLINE',plastic_level:90,status:'active',last_seen_at:'2020-01-01T00:00:00Z'}])[0]
 expect(station.attentionCount).toBe(1)
})

it('no capacity alerts shows a quiet status chip instead of the full card',async()=>{
 api.get.mockResolvedValue({data:projection('real',[])})
 await mount('en')
 expect(view.text()).toContain(messages.en.binAlerts.ok)
 expect(view.text()).not.toContain(messages.en.binAlerts.title)
 expect(view.find(n=>n.props?.['data-bin-alerts-ok']!=null)).toBeTruthy()
})
