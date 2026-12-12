import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { createSSRApp, ref, nextTick } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createI18n } from 'vue-i18n'
import { createPinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { messages } from '@/locales'
import Admin from './AdminView.vue'
const mocks=vi.hoisted(()=>({get:vi.fn(),post:vi.fn(),put:vi.fn(),toast:vi.fn(),flags:{platformMode:false}}))
vi.mock('@/utils/featureFlags',async original=>({...await original(),get platformMode(){return mocks.flags.platformMode}}))
vi.mock('@/services/api',()=>({default:mocks,registerClearAuth:vi.fn(),registerLanguageResolver:vi.fn(),registerPasswordRequired:vi.fn()}))
beforeEach(()=>{vi.clearAllMocks();mocks.flags.platformMode=false;mocks.get.mockResolvedValue({data:{success:true,locations:[{id:7,name:'Same'},{id:8,name:'Same'}],machines:[]}})})
afterEach(()=>vi.unstubAllGlobals())
async function setup(prepare=()=>{},locale='en') {
 vi.stubGlobal('localStorage',{getItem:key=>key==='rvm_user'?JSON.stringify({id:1,role:'admin'}):null})
 vi.stubGlobal('sessionStorage',{getItem:()=>null});vi.stubGlobal('window',{location:{origin:'http://localhost'}})
 const app=createSSRApp(Admin);app.provide('showToast',mocks.toast);app.provide('theme',ref('light'));app.provide('toggleTheme',vi.fn());app.directive('tap',{});app.directive('swipe',{})
 app.use(createPinia()).use(createI18n({legacy:false,locale,messages})).use(createRouter({history:createMemoryHistory(),routes:[{path:'/dashboard',component:{render:()=>null}}]}))
 let state;app.mixin({created(){if(this.$.type.__name==='AdminView'){state=this.$.setupState;prepare(state)}}})
 const html=await renderToString(app);return {state,html}
}
it.each([false,true])('station_identity_matrix: Add/Edit preserve IDs and null (%s)',async mode=>{
 mocks.flags.platformMode=mode
 const {state:s}=await setup();await s.loadStations();s.openAddMachine();Object.assign(s.newMachine,{machine_code:'NEW',name:'Machine',location_id:7})
 mocks.post.mockResolvedValue({data:{success:true,machine:{id:20,location_id:7}}});await s.addMachine()
 expect(mocks.post).toHaveBeenCalledWith('/admin/machines',expect.objectContaining({location_id:7}))
 s.openEditMachine({id:20,name:'Machine',location_id:7,latitude:'',longitude:''});s.editingMachine.location_id=null
 mocks.put.mockResolvedValue({data:{success:true,machine:{id:20,location_id:null}}});await s.saveMachine()
 expect(mocks.put).toHaveBeenCalledWith('/admin/machines/20',expect.objectContaining({location_id:null}))
})
it.each(['add','edit'])('old_admin_form_after_backend_rollout: %s retains rejected draft',async kind=>{
 const {state:s}=await setup();await s.loadStations();
 const error={response:{data:{code:'station_selection_required',errors:{location_id:['Reload and select a station.']}}}}
 if(kind==='add'){s.openAddMachine();Object.assign(s.newMachine,{machine_code:'OLD',name:'Draft'});delete s.newMachine.location_id;mocks.post.mockRejectedValue(error);await s.addMachine();expect(s.showAddMachine).toBe(true);expect(s.newMachine.name).toBe('Draft')}
 else{s.openEditMachine({id:2,name:'Draft',latitude:1,longitude:2});delete s.editingMachine.location_id;mocks.put.mockRejectedValue(error);await s.saveMachine();expect(s.editingMachine.name).toBe('Draft')}
 expect(s.machineError).toContain('Reload and select');expect(mocks.toast).not.toHaveBeenCalled()
})
it.each([404,500,'shape'])('station_api_unavailable_disables_forms: %s with retry',async failure=>{
 const {state:s}=await setup();if(failure==='shape')mocks.get.mockResolvedValue({data:{}});else mocks.get.mockRejectedValue({response:{status:failure}})
 await s.loadStations();s.openAddMachine();Object.assign(s.newMachine,{name:'Draft',machine_code:'NEW'});await s.addMachine()
 s.openEditMachine({id:1,name:'Draft'});await s.saveMachine()
 expect(s.stationsReady).toBe(false);expect(mocks.post).not.toHaveBeenCalled();expect(mocks.put).not.toHaveBeenCalled()
 mocks.get.mockResolvedValue({data:{success:true,locations:[]}});await s.loadStations();expect(s.stationsReady).toBe(true)
})
it.each(['en','my','id'])('labelled station controls and disabled save before API verification: %s',async locale=>{
 const {html}=await setup(s=>s.openAddMachine(),locale)
 expect(html).toContain('id="new-machine-station"');expect(html).toContain('for="new-machine-station"');expect(html).toContain(messages[locale].adminStations.unavailable)
})


it.each([false,true])('station_identity_matrix: whole station order and ID focus survive rename (%s)',async mode=>{
 mocks.flags.platformMode=mode
 const focus=vi.fn();const card={dataset:{stationId:'location:8'},querySelector:()=>({focus})}
 vi.stubGlobal('document',{querySelectorAll:()=>[card]})
 const {state:s}=await setup();s.adminMachines=[{id:1,name:'A',location_id:7,station:{name:'Same'}},{id:2,name:'B',location_id:8,station:{name:'Same'}},{id:3,name:'C',location_id:7,station:{name:'Same'}}]
 s.moveMachineStation('location:8',-1);await nextTick();expect(focus).toHaveBeenCalledOnce()
 const location={id:7,name:'Renamed'};await s.refreshStationAssignments({location})
 expect(s.machineStations.map(x=>x.id)).toEqual(['location:8','location:7'])
 expect(s.machineStations[1].name).toBe('Renamed')
 mocks.put.mockResolvedValue({data:{order:[2,1,3]}});await s.saveMachineOrder()
 expect(mocks.put).toHaveBeenCalledWith('/admin/machines/order',{order:[2,1,3]},mode?{params:{types:'all'}}:undefined)
 expect(s.adminMachines.map(m=>m.id)).toEqual([2,1,3])
})
it('merge selects target across drafts and all members without changing spots or order',async()=>{
 const {state:s}=await setup();s.openAddMachine();s.newMachine.location_id=7;s.openEditMachine({id:1,name:'Machine',location_id:7})
 s.adminMachines=[{id:1,location_id:7,location_name:'Lobby',latitude:1,is_demo:false},{id:2,location_id:8,location_name:'Upstairs',is_demo:true}]
 await s.refreshStationAssignments({sourceId:7,targetId:8,location:{id:8,name:'Target'}})
 expect(s.newMachine.location_id).toBe(8);expect(s.editingMachine.location_id).toBe(8)
 expect(s.adminMachines).toMatchObject([{id:1,location_id:8,location_name:'Lobby',latitude:1,is_demo:false},{id:2,location_id:8,location_name:'Upstairs',is_demo:true}])
 expect(s.machineStations).toHaveLength(1)
})

import { h, reactive } from 'vue'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import StationCard from '@/components/admin/machines/StationCard.vue'
const cardComponent=withClientRender(StationCard,readFileSync(new URL('../components/admin/machines/StationCard.vue',import.meta.url),'utf8'))
it('rename retains the StationCard node, action button and ID key',async()=>{
 const station=reactive({id:'location:7',name:'Before',places:[],machineCount:0,attentionCount:0})
 const view=mountHost({render:()=>h(cardComponent,{key:station.id,station})},{plugins:[createI18n({legacy:false,locale:'en',messages})]})
 const article=view.find(n=>n.type==='article'),button=view.find(n=>n.type==='button')
 expect(article.props['data-station-id']).toBe('location:7')
 station.name='After';await nextTick()
 expect(view.find(n=>n.type==='article')).toBe(article);expect(view.find(n=>n.type==='button')).toBe(button)
 expect(button.props['aria-label']).toContain('After');view.unmount()
})
