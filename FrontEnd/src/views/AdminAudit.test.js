import { afterEach, expect, it, vi } from 'vitest'
import { createSSRApp, ref } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createI18n } from 'vue-i18n'
import { createPinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { messages } from '@/locales'
import Admin from './AdminView.vue'
vi.mock('@/services/api',()=>({default:{get:async()=>({data:{}})},registerClearAuth:vi.fn(),registerPasswordRequired:vi.fn()}))
afterEach(()=>vi.unstubAllGlobals())
async function render(locale, prepare) {
 vi.stubGlobal('localStorage',{getItem:key=>key==='rvm_user'?JSON.stringify({id:1,role:'admin'}):null})
 vi.stubGlobal('sessionStorage',{getItem:()=>null});vi.stubGlobal('window',{location:{origin:'http://localhost'}})
 const app=createSSRApp(Admin);app.provide('showToast',vi.fn());app.provide('theme',ref('light'));app.provide('toggleTheme',vi.fn());app.directive('tap',{});app.directive('swipe',{})
 app.use(createPinia()).use(createI18n({legacy:false,locale,messages})).use(createRouter({history:createMemoryHistory(),routes:[{path:'/dashboard',component:{render:()=>null}}]}))
 app.mixin({created(){if(this.$.type.__name==='AdminView')prepare(this.$.setupState)}})
 const ctx={};const html=await renderToString(app,ctx);return html+Object.values(ctx.teleports||{}).join('')
}
it.each(['en','my','id'])('demo balance editor has a labelled dialog and labelled fields (%s)',async locale=>{
 const html=await render(locale,state=>state.editUser({id:2,name:'Demo owner',role:'demo',demo_total_points:42,total_points:900,is_verified:1}))
 expect(html).toMatch(/role="dialog"[^>]*aria-modal="true"[^>]*aria-labelledby="account-sheet-title"/)
 expect(html).toMatch(/<h2 id="account-sheet-title"[^>]*>/)
 for(const id of ['edit-user-name','edit-user-points','edit-user-verified']){
  expect(html).toContain('for="'+id+'"');expect(html).toContain('id="'+id+'"')
 }
 expect(html).toContain(messages[locale].adminAccounts.demoBalance)
 expect(html).toMatch(/<input[^>]*id="edit-user-points"[^>]*>/)
 expect(html).toMatch(/<input[^>]*value="42"[^>]*>/)
})
it('voucher scope selection has a selected class and visible non-colour indicator',async()=>{
 const html=await render('en',state=>{state.activeTab='rewards';state.dataScope='demo'})
 const group=html.slice(html.indexOf(messages.en.adminUi.redemptionHistory))
 expect(group).toMatch(/class="(?:scope-btn active|active scope-btn)"[^>]*aria-pressed="true"[^>]*>[\s\S]*?<svg[\s\S]*?Demo/)
})
it('bin alerts and detection review show material icons',async()=>{
 const bins=await render('en',state=>{state.activeTab='dashboard';state.fullBins=[{id:1,name:'Test',aluminum_level:95,plastic_level:95,paper_level:95}]})
 for(const material of ['aluminum','plastic','paper'])expect(bins).toContain('data-material-icon="'+material+'"')
 const detection=await render('en',state=>{state.activeTab='detection';state.loadingDetectionLogs=false;state.detectionLogs=[{id:1,ai_detected_type:'glass',ai_confidence:.9}]})
 expect(detection).toContain('data-material-icon="glass"')
})
