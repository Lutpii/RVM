import {it,expect,vi,afterEach} from 'vitest'
import {nextTick} from 'vue'
import {createI18n} from 'vue-i18n'
import {readFileSync} from 'node:fs'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import Sheet from './CashOutDetailSheet.vue'
import Logo from '@/components/cashout/ProviderLogo.vue'
const state=vi.hoisted(()=>({}))
vi.mock('@/services/api',()=>({default:{get:async()=>({data:{cash_out:state.row}})}}))
vi.mock('@/store/auth',()=>({useAuthStore:()=>({user:{id:1}})}))
Logo.render=withClientRender(Logo,readFileSync(new URL('../../cashout/ProviderLogo.vue',import.meta.url),'utf8')).render
let wrapper
afterEach(()=>{wrapper?.unmount();vi.unstubAllGlobals()})
it.each(['bank','ewallet'])('copy keeps the %s number selectable in its field',async type=>{
 vi.stubGlobal('navigator',{clipboard:{writeText:vi.fn().mockResolvedValue()}})
 state.row={id:1,user:{name:'Owner'},status:'processing',claimed_by:{id:1},claim_token:'test-claim',payout_method:'manual',amount_sen:500,points_spent:500,destination:{type,provider:type==='bank'?'Maybank':'GrabPay',account:type==='bank'?'701234564821':'60123456789'},created_at:'2026-11-30T12:00:00Z'}
 wrapper=mountHost(withClientRender(Sheet,readFileSync(new URL('./CashOutDetailSheet.vue',import.meta.url),'utf8')),{props:{id:1},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 for(let i=0;i<8;i++)await nextTick()
 const input=wrapper.find(n=>n.props.id==='cashout-recipient-number');expect(input).toBeTruthy();const before=input.value;expect(input.props.readonly).toBeDefined()
 const copy=wrapper.find(n=>n.props['aria-label']==='Copy recipient number');await copy.props.onClick();await nextTick()
 expect(input.value).toBe(before);expect(wrapper.text()).toContain('Copied');expect(navigator.clipboard.writeText).toHaveBeenCalledWith(type==='bank'?'701234564821':'0123456789')
})
