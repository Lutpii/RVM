import {afterEach,expect,it,vi} from 'vitest'
import {createSSRApp,ref} from 'vue'
import {renderToString} from 'vue/server-renderer'
import {createI18n} from 'vue-i18n'
import {createPinia} from 'pinia'
import {createMemoryHistory,createRouter} from 'vue-router'
import {messages} from '@/locales'
import AdminView from './AdminView.vue'
import {readDataScope} from '@/utils/admin/dataScope'
const api=vi.hoisted(()=>({get:vi.fn(async()=>({data:{}}))}));vi.mock('@/services/api',()=>({default:api,registerClearAuth:vi.fn(),registerLanguageResolver:vi.fn(),registerPasswordRequired:vi.fn()}))
const exports=vi.hoisted(()=>({downloadExcel:vi.fn()}));vi.mock('@/utils/admin/excelExport',()=>exports)
afterEach(()=>{vi.unstubAllGlobals();vi.clearAllMocks()})
it('old stored all scope falls back to real',()=>{expect(readDataScope({getItem:()=> 'all'})).toBe('real')})
it('voucher list switches scope and nav badge fetch is always real',async()=>{
 vi.stubGlobal('localStorage',{getItem:key=>key==='rvm_user'?JSON.stringify({id:1,role:'admin'}):null});vi.stubGlobal('sessionStorage',{getItem:()=>null});vi.stubGlobal('window',{location:{origin:'http://localhost'}})
 let state;const app=createSSRApp(AdminView);app.provide('showToast',vi.fn());app.provide('theme',ref('light'));app.provide('toggleTheme',vi.fn());app.directive('tap',{});app.directive('swipe',{})
 app.use(createPinia()).use(createI18n({legacy:false,locale:'en',messages})).use(createRouter({history:createMemoryHistory(),routes:[{path:'/',component:{render:()=>null}}]}))
 app.mixin({created(){if(this.$.type.__name==='AdminView')state=this.$.setupState}});await renderToString(app)
 await state.fetchTabData('rewards');expect(api.get.mock.calls.find(([path])=>path==='/admin/redemptions')[1].params.data).toBe('real')
 state.dataScope='demo';await state.fetchTabData('rewards');expect(api.get.mock.calls.filter(([p])=>p==='/admin/redemptions').at(-1)[1].params.data).toBe('demo')
 await state.fetchCashOutPending();expect(api.get.mock.calls.find(([path])=>path==='/admin/cash-outs')[1].params.scope).toBe('real')
 await state.exportTable('users');expect(exports.downloadExcel).toHaveBeenLastCalledWith(api,'/admin/users/export',expect.objectContaining({data:'demo'}),'rvm_users')
 await state.exportTable('redemptions');expect(exports.downloadExcel).toHaveBeenLastCalledWith(api,'/admin/redemptions/export',{data:'demo',status:'all'},'rvm_redemptions')
 api.get.mockResolvedValueOnce({data:{demo_role:{enabled:false,account_count:9}}});await state.openCreateAccount();expect(state.creatingAccount).toBe(true);expect(state.demoAccountMeta.enabled).toBe(false)
 api.get.mockResolvedValueOnce({data:{user:{id:2,role:'user',account_role:'demo',demo_total_points:90,total_points:800,saved_recipients_count:4}}}).mockResolvedValueOnce({data:{demo_role:{enabled:true,account_count:9}}})
 await state.openRoleChange({id:2});expect(state.changingRole.saved_recipients_count).toBe(4)
 api.get.mockResolvedValueOnce({data:{demo_role:{enabled:true,account_count:9}}});await state.openDemoReset();expect(state.demoAccountMeta.account_count).toBe(9)
 api.put=vi.fn(async()=>({data:{}}));state.editUser({id:2,role:'user',account_role:'demo',demo_total_points:90,total_points:800});state.editingUser.total_points=100;state.editingUser.name='Renamed';await state.saveUser();expect(api.put).toHaveBeenCalledTimes(1);expect(api.put).toHaveBeenCalledWith('/admin/users/2',{name:'Renamed'})
})
