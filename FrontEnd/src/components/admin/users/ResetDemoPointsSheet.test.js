import { afterEach, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Sheet from './ResetDemoPointsSheet.vue'
import './testSheet'
const api=vi.hoisted(()=>({post:vi.fn()}));vi.mock('@/services/api',()=>({default:api}))
let w;afterEach(()=>w?.unmount())
it('reset sheet shows open demo requests',async()=>{
 w=mountHost(withClientRender(Sheet,readFileSync(new URL('./ResetDemoPointsSheet.vue',import.meta.url),'utf8')),{props:{count:5},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 expect(w.text()).toContain('This affects 5 demo accounts')
 api.post.mockRejectedValue({response:{status:409,data:{code:'simulated_cash_outs_open',count:2}}})
 await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});await nextTick()
 expect(w.text()).toContain('Finish or reject 2 demo cash-out requests first');expect(w.text()).toContain('Reset to 0')
})
it('locales complete',()=>{for(const lang of ['en','my','id']) {expect(messages[lang].adminAccounts).toBeTruthy();expect(Object.keys(messages[lang].adminAccounts)).toEqual(Object.keys(messages.en.adminAccounts))}})
