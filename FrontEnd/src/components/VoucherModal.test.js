import {it,expect,vi,afterEach} from 'vitest'
import {nextTick} from 'vue'
import {createI18n} from 'vue-i18n'
import {readFileSync} from 'node:fs'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import Voucher from './VoucherModal.vue'
vi.mock('@/utils/voucher',()=>({voucherQrDataUrl:async()=> 'data:image/png;base64,test',voucherImageDataUrl:vi.fn()}))
const api=vi.hoisted(()=>({get:vi.fn()}));vi.mock('@/services/api',()=>({default:api}))
let wrapper
afterEach(()=>{wrapper?.unmount();wrapper=null;vi.unstubAllGlobals();vi.useRealTimers();api.get.mockReset()})
it('voucher sheet closes with Escape and restores the opening row focus',async()=>{
 const focus=vi.fn();vi.stubGlobal('document',{activeElement:{focus}});const close=vi.fn()
 wrapper=mountHost(withClientRender(Voucher,readFileSync(new URL('./VoucherModal.vue',import.meta.url),'utf8')),{props:{voucher:{voucher_code:'TEST-QR',reward_name:'Voucher',created_at:'2026-11-30T01:00:00Z'},onClose:close},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 await nextTick();const dialog=wrapper.find(n=>n.props.role==='dialog');expect(dialog).toBeTruthy();dialog.props.onKeydown({key:'Escape',preventDefault(){}});expect(close).toHaveBeenCalledOnce();wrapper.unmount();wrapper=null;expect(focus).toHaveBeenCalledOnce()
})

import {voucherImageDataUrl} from '@/utils/voucher'
it.each(['en','my','id'])('saved demo voucher passes the translated band to PNG (%s)',async locale=>{
 api.get.mockResolvedValue({data:{voucher:{code:'DEMO-TEST',status:'simulated',is_demo:true,used_at:null,expires_at:null}}})
 const toast=vi.fn();const anchor={click:vi.fn(),remove:vi.fn()};vi.stubGlobal('document',{activeElement:null,createElement:()=>anchor,body:{appendChild:vi.fn()}})
 voucherImageDataUrl.mockResolvedValue('data:image/png;base64,test')
 wrapper=mountHost(withClientRender(Voucher,readFileSync(new URL('./VoucherModal.vue',import.meta.url),'utf8')),{props:{voucher:{is_demo:true,voucher_code:'DEMO-TEST',reward_name:'Voucher',created_at:'2026-12-01'}},plugins:[createI18n({legacy:false,locale,messages}),app=>app.provide('showToast',toast)]})
 await nextTick();await nextTick()
 await wrapper.find(n=>n.props.class==='save-btn').props.onClick()
 expect(voucherImageDataUrl).toHaveBeenLastCalledWith(expect.objectContaining({simulated:true,demoBand:messages[locale].demoRole.voucherBand}))
 expect(anchor.click).toHaveBeenCalledOnce();expect(toast).toHaveBeenCalledWith(messages[locale].demoRole.saved)
})

const T0=Date.parse('2026-12-17T23:59:59Z'),DEADLINE='2026-12-18T00:00:00Z'
const flush=async()=>{for(let i=0;i<10;i++)await nextTick()}
function mountSheet(voucher,locale='en'){
 const toast=vi.fn();const anchor={click:vi.fn(),remove:vi.fn()}
 vi.stubGlobal('document',{activeElement:null,createElement:()=>anchor,body:{appendChild:vi.fn()}})
 wrapper=mountHost(withClientRender(Voucher,readFileSync(new URL('./VoucherModal.vue',import.meta.url),'utf8')),{props:{voucher},plugins:[createI18n({legacy:false,locale,messages}),app=>app.provide('showToast',toast)]})
 return {toast,anchor}
}
const textOf=n=>[n.text,...n.children.map(textOf)].join(' ')
it.each([['real','RVM-REAL-0001','valid',messages.en.rewards.statusValid],['demo','DEMO-ABCDEF','simulated',messages.en.rewards.statusValid]])('save_image_crossing_deadline_uses_expired_text (%s)',async(_,code,status,validLabel)=>{
 vi.useFakeTimers();vi.setSystemTime(T0)
 api.get.mockResolvedValue({data:{voucher:{code,status,is_demo:status==='simulated',used_at:null,expires_at:DEADLINE}}})
 voucherImageDataUrl.mockReset().mockImplementation(async opts=>{vi.setSystemTime(T0+2000);return 'data:'+opts.statusText()})
 const {anchor}=mountSheet({voucher_code:code,reward_name:'Coffee',status,is_demo:status==='simulated',created_at:'2026-12-04T00:00:00Z',expires_at:DEADLINE})
 await flush()
 expect(textOf(wrapper.root)).toContain(validLabel)
 expect(textOf(wrapper.root)).toContain('Valid until 18 Dec 2026, 08:00 (MYT)')
 await wrapper.find(n=>n.props.class==='save-btn').props.onClick();await flush()
 expect(api.get).toHaveBeenCalledWith(`/vouchers/${encodeURIComponent(code)}`)
 const opts=voucherImageDataUrl.mock.calls.at(-1)[0]
 expect(opts.validityText).toBe('Valid until 18 Dec 2026, 08:00 (MYT)')
 expect(anchor.href).toBe('data:'+messages.en.voucherExpiry.statusExpired)
 // The open sheet itself also turned Expired without a remount.
 vi.advanceTimersByTime(1000);await flush()
 expect(textOf(wrapper.root)).toContain(messages.en.voucherExpiry.statusExpired)
})
it('open sheet crosses the deadline without a remount',async()=>{
 vi.useFakeTimers();vi.setSystemTime(T0)
 mountSheet({voucher_code:'RVM-REAL-0002',reward_name:'Coffee',status:'valid',created_at:'2026-12-04T00:00:00Z',expires_at:DEADLINE})
 await flush()
 const stamp=()=>wrapper.find(n=>n.props.class==='used-stamp')
 expect(stamp()).toBeUndefined()
 vi.advanceTimersByTime(1000);await flush()
 expect(textOf(stamp())).toContain(messages.en.voucherExpiry.statusExpired)
})
it('failed canonical refresh blocks the download',async()=>{
 api.get.mockRejectedValue(new Error('offline'));voucherImageDataUrl.mockReset()
 const {anchor,toast}=mountSheet({voucher_code:'RVM-REAL-0003',reward_name:'Coffee',status:'valid',created_at:'2026-12-04T00:00:00Z',expires_at:null})
 await flush()
 await wrapper.find(n=>n.props.class==='save-btn').props.onClick();await flush()
 expect(voucherImageDataUrl).not.toHaveBeenCalled();expect(anchor.click).not.toHaveBeenCalled()
 expect(textOf(wrapper.root)).toContain(messages.en.voucherExpiry.refreshFailed)
 expect(toast).toHaveBeenCalledWith(messages.en.voucherExpiry.refreshFailed,'error')
})
it.each([['used','2026-12-05T00:00:00Z',messages.en.rewards.statusUsed],['unavailable',null,messages.en.demoRole.voucherUnavailable]])('refreshed %s status wins over the stale row',async(status,used_at,label)=>{
 api.get.mockResolvedValue({data:{voucher:{code:'RVM-REAL-0004',status,used_at,expires_at:null}}})
 voucherImageDataUrl.mockReset().mockImplementation(async opts=>'data:'+opts.statusText()+'|'+opts.validityText)
 const {anchor}=mountSheet({voucher_code:'RVM-REAL-0004',reward_name:'Coffee',status:'valid',created_at:'2026-12-04T00:00:00Z',expires_at:null})
 await flush()
 await wrapper.find(n=>n.props.class==='save-btn').props.onClick();await flush()
 expect(anchor.href).toBe(`data:${label}|${messages.en.voucherExpiry.noExpiry}`)
})
it.each([['en','Redeemed 4 Dec 2026, 08:00 (MYT)'],['my','Ditebus 4 Dis 2026, 08:00 (MYT)'],['id','Ditukar 4 Des 2026, 08.00 (MYT)']])('redeemed date is shown and saved in Malaysia time (%s)',async(locale,expected)=>{
 api.get.mockResolvedValue({data:{voucher:{code:'RVM-REAL-0003',status:'valid',is_demo:false,used_at:null,expires_at:DEADLINE}}})
 voucherImageDataUrl.mockReset().mockResolvedValue('data:image/png;base64,test')
 mountSheet({voucher_code:'RVM-REAL-0003',reward_name:'Coffee',status:'valid',created_at:'2026-12-04T00:00:00Z',expires_at:DEADLINE},locale)
 await flush()
 const date=wrapper.find(n=>n.props.class==='voucher-date')
 expect(textOf(date).replace(/\s+/g,' ').trim()).toBe(expected)
 await wrapper.find(n=>n.props.class==='save-btn').props.onClick();await flush()
 expect(voucherImageDataUrl.mock.calls.at(-1)[0].dateText).toBe(expected)
})
