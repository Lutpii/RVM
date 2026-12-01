import {it,expect,vi,afterEach} from 'vitest'
import {nextTick} from 'vue'
import {createI18n} from 'vue-i18n'
import {readFileSync} from 'node:fs'
import {mountHost,withClientRender} from '@/test-utils/mountHost'
import {messages} from '@/locales'
import Voucher from './VoucherModal.vue'
vi.mock('@/utils/voucher',()=>({voucherQrDataUrl:async()=> 'data:image/png;base64,test',voucherImageDataUrl:vi.fn()}))
let wrapper
afterEach(()=>{wrapper?.unmount();vi.unstubAllGlobals()})
it('voucher sheet closes with Escape and restores the opening row focus',async()=>{
 const focus=vi.fn();vi.stubGlobal('document',{activeElement:{focus}});const close=vi.fn()
 wrapper=mountHost(withClientRender(Voucher,readFileSync(new URL('./VoucherModal.vue',import.meta.url),'utf8')),{props:{voucher:{voucher_code:'TEST-QR',reward_name:'Voucher',created_at:'2026-11-30T01:00:00Z'},onClose:close},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 await nextTick();const dialog=wrapper.find(n=>n.props.role==='dialog');expect(dialog).toBeTruthy();dialog.props.onKeydown({key:'Escape',preventDefault(){}});expect(close).toHaveBeenCalledOnce();wrapper.unmount();wrapper=null;expect(focus).toHaveBeenCalledOnce()
})

import {voucherImageDataUrl} from '@/utils/voucher'
it.each(['en','my','id'])('saved demo voucher passes the translated band to PNG (%s)',async locale=>{
 const toast=vi.fn();const anchor={click:vi.fn(),remove:vi.fn()};vi.stubGlobal('document',{activeElement:null,createElement:()=>anchor,body:{appendChild:vi.fn()}})
 voucherImageDataUrl.mockResolvedValue('data:image/png;base64,test')
 wrapper=mountHost(withClientRender(Voucher,readFileSync(new URL('./VoucherModal.vue',import.meta.url),'utf8')),{props:{voucher:{is_demo:true,voucher_code:'DEMO-TEST',reward_name:'Voucher',created_at:'2026-12-01'}},plugins:[createI18n({legacy:false,locale,messages}),app=>app.provide('showToast',toast)]})
 await nextTick();await nextTick()
 await wrapper.find(n=>n.props.class==='save-btn').props.onClick()
 expect(voucherImageDataUrl).toHaveBeenLastCalledWith(expect.objectContaining({simulated:true,demoBand:messages[locale].demoRole.voucherBand}))
 expect(anchor.click).toHaveBeenCalledOnce();expect(toast).toHaveBeenCalledWith(messages[locale].demoRole.saved)
})
