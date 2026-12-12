import {afterEach,expect,it,vi} from 'vitest'
import {createSSRApp,ref} from 'vue'
import {renderToString} from 'vue/server-renderer'
import {createI18n} from 'vue-i18n'
import {createPinia} from 'pinia'
import {createMemoryHistory,createRouter} from 'vue-router'
import {messages} from '@/locales'
import AdminView from './AdminView.vue'
const api=vi.hoisted(()=>({get:vi.fn(async()=>({data:{}}))}));vi.mock('@/services/api',()=>({default:api,registerClearAuth:vi.fn(),registerLanguageResolver:vi.fn(),registerPasswordRequired:vi.fn()}))
const exports=vi.hoisted(()=>({downloadExcel:vi.fn()}));vi.mock('@/utils/admin/excelExport',()=>exports)
afterEach(()=>{vi.unstubAllGlobals();vi.clearAllMocks();vi.useRealTimers()})

async function mountAdmin(){
 vi.stubGlobal('localStorage',{getItem:key=>key==='rvm_user'?JSON.stringify({id:1,role:'admin'}):null});vi.stubGlobal('sessionStorage',{getItem:()=>null});vi.stubGlobal('window',{location:{origin:'http://localhost'}})
 let state;const app=createSSRApp(AdminView);app.provide('showToast',vi.fn());app.provide('theme',ref('light'));app.provide('toggleTheme',vi.fn());app.directive('tap',{});app.directive('swipe',{})
 app.use(createPinia()).use(createI18n({legacy:false,locale:'en',messages})).use(createRouter({history:createMemoryHistory(),routes:[{path:'/',component:{render:()=>null}}]}))
 app.mixin({created(){if(this.$.type.__name==='AdminView')state=this.$.setupState}});await renderToString(app)
 return state
}
const lastRedemptions=()=>api.get.mock.calls.filter(([p])=>p==='/admin/redemptions').at(-1)[1].params

it('status filter resets the page, follows the scope and drives the export',async()=>{
 const state=await mountAdmin()
 expect(state.redemptionStatusOptions.map(o=>o.value)).toEqual(['all','valid','used','expired'])
 state.redemptionsPage=3
 await state.setRedemptionStatus('expired')
 expect(state.redemptionsPage).toBe(1)
 expect(lastRedemptions()).toMatchObject({status:'expired',data:'real',page:1})
 await state.exportTable('redemptions')
 expect(exports.downloadExcel).toHaveBeenLastCalledWith(api,'/admin/redemptions/export',{data:'real',status:'expired'},'rvm_redemptions')
 // A scope switch returns to All and offers the simulated statuses.
 state.setDataScope('demo')
 expect(state.redemptionStatus).toBe('all')
 expect(state.redemptionStatusOptions.map(o=>o.value)).toEqual(['all','simulated','simulated_used','simulated_expired'])
 expect(state.redemptionStatusOptions[3].label).toBe(messages.en.voucherExpiry.filter.simulated_expired)
})

it('a slower reply for an older filter is discarded',async()=>{
 const state=await mountAdmin()
 let releaseOld
 api.get.mockImplementation(async(path,{params}={})=>{
  if(path!=='/admin/redemptions')return {data:{}}
  if(params.status==='valid')await new Promise(r=>{releaseOld=r})
  return {data:{redemptions:{data:[{id:params.status==='valid'?1:2,status:params.status}],total:1,last_page:1}}}
 })
 const old=state.setRedemptionStatus('valid')
 await Promise.resolve()
 await state.setRedemptionStatus('used')
 releaseOld();await old
 expect(state.adminRedemptions.map(r=>r.id)).toEqual([2])
})

// Server render has no live timers; the browser timer path is covered in useVoucherValidity.test.js,
// here the same clock is advanced through the focus/return revalidation.
it('admin rows cross the deadline and show the MYT deadline',async()=>{
 vi.useFakeTimers();vi.setSystemTime(Date.parse('2026-12-17T23:59:59Z'))
 const state=await mountAdmin()
 state.adminRedemptions=[{id:1,status:'simulated',voucher_code:'DEMO-A',expires_at:'2026-12-18T00:00:00Z'},{id:2,status:'valid',voucher_code:'RVM-B',expires_at:null}]
 expect(state.redemptionRowStatus(state.adminRedemptions[0]).state).toBe('valid')
 expect(state.canUseDemoVoucher(state.adminRedemptions[0])).toBe(true)
 expect(state.redemptionValidUntil(state.adminRedemptions[0])).toBe('18 Dec 2026, 08:00')
 expect(state.redemptionValidUntil(state.adminRedemptions[1])).toBe(messages.en.voucherExpiry.noExpiry)
 vi.setSystemTime(Date.parse('2026-12-18T00:00:00Z'));await state.revalidateVouchers()
 expect(state.redemptionRowStatus(state.adminRedemptions[0]).state).toBe('expired')
 expect(state.canUseDemoVoucher(state.adminRedemptions[0])).toBe(false)
})
