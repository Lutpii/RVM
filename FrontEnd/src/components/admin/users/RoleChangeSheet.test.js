import { beforeEach } from 'vitest'
beforeEach(()=>{vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{});vi.stubGlobal('document',{activeElement:null})})
import { afterEach, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Sheet from './RoleChangeSheet.vue'
import './testSheet'
const api=vi.hoisted(()=>({put:vi.fn()})); vi.mock('@/services/api',()=>({default:api}))
let w; afterEach(()=>{w?.unmount();vi.clearAllMocks();vi.unstubAllGlobals()})
function mount(role,onFocus) { w=mountHost(withClientRender(Sheet,readFileSync(new URL('./RoleChangeSheet.vue',import.meta.url),'utf8')),{onFocus,props:{user:{id:2,role,account_role:role,total_points:0,demo_total_points:90,saved_recipients_count:3},demoEnabled:true},plugins:[createI18n({legacy:false,locale:'en',messages})]}); return w }
it('demo to user sheet states demo points become 0 and recipients are removed',()=>{
 mount('demo'); w.find(n=>n.props.id==='change-role').props['onUpdate:modelValue']('user')
 return nextTick().then(()=>{expect(w.text()).toContain('Their demo points (90) will become 0');expect(w.text()).toContain('Saved cash-out recipients (3) will be removed')})
})
it('user to admin sheet does not mention recipients',async()=>{mount('user');w.find(n=>n.props.id==='change-role').props['onUpdate:modelValue']('admin');await nextTick();expect(w.text()).not.toContain('recipients')})
it('refused change shows the reason and keeps confirm disabled',async()=>{
 let focused;mount('user',n=>focused=n);w.find(n=>n.props.id==='change-role').props['onUpdate:modelValue']('demo');await nextTick()
 api.put.mockRejectedValue({response:{status:422,data:{code:'role_change_pending_request'}}});await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});await nextTick()
 expect(w.text()).toContain('Finish or reject the pending request first');expect(w.find(n=>n.props.type==='submit').props.disabled).toBe(true)
 expect(w.find(n=>n.props.id==='change-role').props['aria-describedby']).toBe('role-error')
 expect(focused?.props.id).toBe('change-role')
})
