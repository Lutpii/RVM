import {expect,it,vi} from 'vitest'
import {readFileSync} from 'node:fs'
import {createI18n} from 'vue-i18n'
import {nextTick} from 'vue'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import Picker from './StationPicker.vue'
const component=withClientRender(Picker,readFileSync(new URL('./StationPicker.vue',import.meta.url),'utf8'))
it('selects numeric station IDs, keeps duplicate names distinct and clears explicitly',async()=>{
 const change=vi.fn();const h=mountHost(component,{props:{id:'station',modelValue:7,stations:[{id:7,name:'Same'},{id:8,name:'Same'}],ready:true,'onUpdate:modelValue':change},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 const select=h.find(n=>n.type==='select');expect(select.props.disabled).toBe(false)
 expect(h.all().filter(n=>n.type==='option').map(n=>n.props.value)).toEqual(['',7,8])
 select.props.onChange({target:{value:'8'}});expect(change).toHaveBeenLastCalledWith(8)
 select.props.onChange({target:{value:''}});expect(change).toHaveBeenLastCalledWith(null)
 await nextTick();h.unmount()
})
it('disables selection and management until verified and exposes retry',()=>{
 const retry=vi.fn();const h=mountHost(component,{props:{id:'station',stations:[],ready:false,onRetry:retry},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 expect(h.find(n=>n.type==='select').props.disabled).toBe(true)
 h.find(n=>n.props['data-station-retry']).props.onClick();expect(retry).toHaveBeenCalledOnce();h.unmount()
})

import Sheet from './StationSheet.vue'
import {createSSRApp} from 'vue'
import {renderToString} from 'vue/server-renderer'
const api=vi.hoisted(()=>({post:vi.fn(),put:vi.fn(),delete:vi.fn()}))
vi.mock('@/services/api',()=>({default:api}))
async function sheet(ready=true){
 let state;const selected=vi.fn(),changed=vi.fn();const app=createSSRApp(Sheet,{stations:[{id:7,name:'Source',spot:'Lobby',latitude:1,longitude:2,machines_count:1},{id:8,name:'Target'}],ready,initialId:7,onSelected:selected,onChanged:changed})
 app.use(createI18n({legacy:false,locale:'en',messages}));app.mixin({created(){if(this.$.type.__name==='StationSheet')state=this.$.setupState}});await renderToString(app);return {state,selected,changed}
}
it('station CRUD uses IDs; merge selects the target ID',async()=>{
 const {state:s,selected,changed}=await sheet();api.put.mockResolvedValue({data:{success:true,location:{id:7,name:'Renamed'}}})
 s.form.name='Renamed';await s.save();expect(api.put).toHaveBeenCalledWith('/admin/locations/7',expect.objectContaining({name:'Renamed',spot:'Lobby',latitude:1,longitude:2}));expect(selected).toHaveBeenLastCalledWith(7)
 s.targetId=8;api.post.mockResolvedValue({data:{success:true,location:{id:8,name:'Target'}}});await s.merge();expect(api.post).toHaveBeenCalledWith('/admin/locations/7/merge',{target_id:8});expect(selected).toHaveBeenLastCalledWith(8);expect(changed).toHaveBeenCalled()
})
it('creates station metadata, deletes empty stations and retains rejected drafts',async()=>{
 const {state:s}=await sheet();s.choose(null);s.form.name='New';api.post.mockResolvedValue({data:{success:true,location:{id:9,name:'New'}}});await s.save();expect(api.post).toHaveBeenCalledWith('/admin/locations',expect.objectContaining({name:'New',spot:null,latitude:null,longitude:null}))
 s.choose(7);api.delete.mockRejectedValue({response:{data:{message:'Move machines first.'}}});await s.remove();expect(s.error).toBe('Move machines first.');expect(s.form.name).toBe('Source')
 s.choose(8);api.delete.mockResolvedValue({data:{success:true}});await s.remove();expect(api.delete).toHaveBeenLastCalledWith('/admin/locations/8')
})
it('blocks station mutations while API unavailable',async()=>{
 vi.clearAllMocks();const {state:s}=await sheet(false);await s.save();await s.merge();await s.remove();expect(api.post).not.toHaveBeenCalled();expect(api.put).not.toHaveBeenCalled();expect(api.delete).not.toHaveBeenCalled()
})
