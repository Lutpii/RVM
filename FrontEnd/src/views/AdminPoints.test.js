import { afterEach, expect, it, vi } from 'vitest'
import { createSSRApp, ref } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createI18n } from 'vue-i18n'
import { createPinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { messages } from '@/locales'
import Admin from './AdminView.vue'
const state=vi.hoisted(()=>({auth:{user:{id:1,account_role:'admin'},token:'t',fetchMe:vi.fn()},get:vi.fn(),put:vi.fn()}))
vi.mock('@/services/api',()=>({default:{get:(...a)=>state.get(...a),put:(...a)=>state.put(...a)}}))
vi.mock('@/store/auth',()=>({useAuthStore:()=>state.auth}))
afterEach(()=>{vi.unstubAllGlobals();vi.clearAllMocks()})
async function form(){
 vi.stubGlobal('localStorage',{getItem:()=>null});vi.stubGlobal('window',{location:{origin:'http://localhost'}})
 state.get.mockResolvedValue({data:{}});state.put.mockResolvedValue({data:{}})
 let model;const app=createSSRApp(Admin);app.provide('showToast',vi.fn());app.provide('theme',ref('light'));app.provide('toggleTheme',vi.fn());app.directive('tap',{});app.directive('swipe',{})
 app.use(createPinia()).use(createI18n({legacy:false,locale:'en',messages})).use(createRouter({history:createMemoryHistory(),routes:[{path:'/',component:{render:()=>null}}]}))
 app.mixin({created(){if(this.$.type.__name==='AdminView')model=this.$.setupState}});await renderToString(app);return model
}
it('actual admin profile form never sends either retired balance field',async()=>{
 const model=await form();const user={id:7,account_role:'demo',name:'Aina',total_points:0,demo_total_points:45,is_verified:1,role:'user'}
 model.editUser(user);model.editingUser.name='New';model.editingUser.total_points=100;model.editingUser.demo_total_points=100
 await model.saveUser();expect(state.put).toHaveBeenCalledExactlyOnceWith('/admin/users/7',{name:'New'})
})
it('reconciled original result refreshes canonical user balances silently without applying stale snapshots',async()=>{
 const model=await form();model.users=[{id:7,total_points:99,demo_total_points:0}];model.adjustingPoints=model.users[0];model.loadingUsers=false
 let finish;state.get.mockImplementation(url=>url==='/admin/users'?new Promise(r=>finish=r):Promise.resolve({data:{}}))
 const refreshing=model.pointAdjustmentChanged({success:true,total_points:45,demo_total_points:0})
 expect(model.users[0].total_points).toBe(99);expect(model.loadingUsers).toBe(false)
 expect(state.get).toHaveBeenCalledWith('/admin/users',expect.any(Object));finish({data:{users:{data:[{id:7,total_points:73,demo_total_points:0}],total:1,last_page:1}}});await refreshing
 expect(model.users[0].total_points).toBe(73);expect(model.loadingUsers).toBe(false)
})
