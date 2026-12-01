import { it, expect, vi, beforeEach, afterEach } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { useAuthStore } from '@/store/auth'
import { messages } from '@/locales'
import DemoAccountBanner from './DemoAccountBanner.vue'
import DemoDataBadge from './DemoDataBadge.vue'
vi.mock('@/utils/featureFlags',()=>({demoDataLabel:true,platformMode:false}))

let wrappers=[]
beforeEach(()=>{vi.stubGlobal('localStorage',{getItem:()=>null,setItem:()=>{},removeItem:()=>{}});setActivePinia(createPinia())})
afterEach(()=>{wrappers.forEach(w=>w.unmount());wrappers=[];vi.unstubAllGlobals()})
function mount(component,file){const w=mountHost(withClientRender(component,readFileSync(new URL(file,import.meta.url),'utf8')),{plugins:[createI18n({legacy:false,locale:'en',messages})]});wrappers.push(w);return w}
it.each(['demo','user','admin'])('banner only for demo accounts (%s)', role=>{
 useAuthStore().setAuth({id:1,role:'user',account_role:role},'t')
 const w=mount(DemoAccountBanner,'./DemoAccountBanner.vue')
 expect(w.text().includes('Simulated · Demo account')).toBe(role==='demo')
})
it('real user render has no demo wording',()=>{
 useAuthStore().setAuth({id:1,role:'user'},'t')
 expect(mount(DemoDataBadge,'./DemoDataBadge.vue').text().trim()).toBe('')
 expect(mount(DemoAccountBanner,'./DemoAccountBanner.vue').text().trim()).toBe('')
})
it('locales have every new key in en, my, id',()=>{
 const keys=['banner','points','simulatedRm','estimatedImpact','passwordRequired','passwordChanged']
 for(const lang of ['en','my','id']) for(const key of keys) expect(messages[lang].demoRole?.[key],`${lang}.${key}`).toEqual(expect.any(String))
 for(const lang of ['en','my','id']) expect(messages[lang].session.insertBtn).toEqual(expect.any(String))
})
