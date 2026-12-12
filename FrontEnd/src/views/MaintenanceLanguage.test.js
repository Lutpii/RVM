import {it,expect,vi,afterEach} from 'vitest'
import {createSSRApp,nextTick} from 'vue'
import {renderToString} from 'vue/server-renderer'
import {authGlobals} from '@/test-utils/authLanguage'
import Maintenance from './MaintenanceView.vue'
afterEach(()=>vi.unstubAllGlobals())
it('maintenance public selector excludes Indonesian, persists only public choice and renders Tamil',async()=>{
 authGlobals();document.documentElement.setAttribute=()=>{};localStorage.setItem('rvm_lang_public','en');localStorage.setItem('rvm_lang_kiosk','my');let state;const app=createSSRApp(Maintenance);app.mixin({created(){if(this.$.type.__name==='MaintenanceView')state=this.$.setupState}});const html=await renderToString(app)
 expect((html.match(/<button/g)||[])).toHaveLength(4);expect(html).not.toContain('Bahasa Indonesia')
 state.setLang('ta');await nextTick();expect(localStorage.getItem('rvm_lang_public')).toBe('ta');expect(localStorage.getItem('rvm_lang_kiosk')).toBe('my');expect(state.t.title).toBe('பராமரிப்பில் உள்ளது')
 expect(await renderToString(createSSRApp(Maintenance))).toContain('பராமரிப்பில் உள்ளது')
})
