import {it,expect,vi,afterEach} from 'vitest'
import {nextTick} from 'vue'
import {createI18n} from 'vue-i18n'
import {readFileSync} from 'node:fs'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import Activity from './ActivityView.vue'
import '@/test-utils/materialIcon'
import Voucher from '@/components/VoucherModal.vue'
vi.mock('@/components/DemoDataBadge.vue',async()=>({default:(await import('vue')).defineComponent({render:()=>null})}))
const auth={user:{id:1,account_role:'user'},token:'test',isDemo:false}
vi.mock('@/store/auth',()=>({useAuthStore:()=>auth}))
vi.mock('@/services/api',()=>({isKioskMode:()=>false,default:{get:async()=>({data:{success:true,events:[{
 id:'redemption-7',kind:'redemption',currency:'real',simulated:false,occurred_at:'2026-11-30T01:00:00Z',materials:[],points:-100,
 item:{id:7,reward_name:'Test voucher',voucher_code:'QR-TEST',points_spent:100,created_at:'2026-11-30T01:00:00Z',expires_at:null,status:'valid'},
}],next_cursor:null}})}}))
vi.mock('@/utils/voucher',()=>({voucherQrDataUrl:async()=> 'data:image/png;base64,test',voucherImageDataUrl:vi.fn()}))
Voucher.render=withClientRender(Voucher,readFileSync(new URL('../components/VoucherModal.vue',import.meta.url),'utf8')).render
let wrapper
afterEach(()=>{wrapper?.unmount();vi.unstubAllGlobals()})
it('redeemed Activity voucher opens the Rewards QR sheet',async()=>{
 vi.stubGlobal('document',{activeElement:null});vi.stubGlobal('window',{location:{origin:'https://example.test',pathname:'/'}})
 wrapper=mountHost(withClientRender(Activity,readFileSync(new URL('./ActivityView.vue',import.meta.url),'utf8')),{plugins:[createI18n({legacy:false,locale:'en',messages})]})
 for(let i=0;i<12;i++)await nextTick()
 const row=wrapper.find(n=>n.type==='button'&&String(n.props.class).includes('activity-item'));expect(row).toBeTruthy();row.props.onClick();for(let i=0;i<4;i++)await nextTick();expect(wrapper.text()).toContain('QR-TEST')
})
it('material filter options and selected chip show shared icons',async()=>{
 vi.stubGlobal('document',{activeElement:null});vi.stubGlobal('window',{location:{origin:'https://example.test',pathname:'/'}})
 wrapper=mountHost(withClientRender(Activity,readFileSync(new URL('./ActivityView.vue',import.meta.url),'utf8')),{plugins:[createI18n({legacy:false,locale:'en',messages})]})
 for(let i=0;i<12;i++)await nextTick()
 wrapper.find(n=>n.type==='button'&&String(n.props.class).includes('filter-btn')).props.onClick();await nextTick()
 const option=wrapper.find(n=>n.type==='button'&&n.children.some(c=>c.props['data-material-icon']==='plastic'))
 expect(option).toBeTruthy();option.props.onClick();await nextTick()
 wrapper.find(n=>n.type==='button'&&String(n.props.class)==='done-btn').props.onClick();await nextTick()
 expect(wrapper.find(n=>n.props['data-material-icon']==='plastic')).toBeTruthy()
})
