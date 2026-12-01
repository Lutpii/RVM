import {it,expect,vi,afterEach} from 'vitest'
import {createSSRApp} from 'vue'
import {renderToString} from '@vue/server-renderer'
import {createI18n} from 'vue-i18n'
import {messages} from '@/locales'
import VoucherModal from '@/components/VoucherModal.vue'
import {voucherImageDataUrl} from './voucher'
afterEach(()=>vi.unstubAllGlobals())
it.each(['en','my','id'])('voucher sheet and saved png carry the demo band in %s',async locale=>{
 const band=messages[locale].demoRole.voucherBand;expect(band).toBeTruthy()
 const app=createSSRApp(VoucherModal,{voucher:{is_demo:true,voucher_code:'DEMO-123',reward_name:'Mug',created_at:'2026-12-01'}})
 app.use(createI18n({legacy:false,locale,messages}));const ctx={};await renderToString(app,ctx);expect(ctx.teleports.body).toContain(band)
 const ctx2={measureText:s=>({width:s.length*12}),fillRect:vi.fn(),fillText:vi.fn(),drawImage:vi.fn()}
 vi.stubGlobal('document',{createElement:()=>({getContext:()=>ctx2,toDataURL:()=> 'png'})})
 vi.stubGlobal('Image',class {set src(value){this.onload()}})
 await voucherImageDataUrl({code:'DEMO-123',rewardName:'Mug',dateText:'Today',qrDataUrl:'qr',title:'Voucher',footer:'Exchange me',simulated:true,demoBand:band})
 expect(ctx2.fillText.mock.calls.map(c=>c[0]).join(' ')).toContain(band);expect(ctx2.fillText.mock.calls.flat()).not.toContain('Exchange me')
})
