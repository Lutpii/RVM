import {it,expect} from 'vitest'
import {readFileSync,readdirSync} from 'node:fs'
import {fileURLToPath} from 'node:url'
import {BANK_LOGOS,BANK_KEY_BY_NAME,providerLogoSource} from './providers'
const config=readFileSync(new URL('../../../../BackEnd/config/payout.php',import.meta.url),'utf8')
const banks=[...config.matchAll(/'key' => '([^']+)', 'name' => '([^']+)'/g)].map(([,key,name])=>({key,name}))
it('every configured bank name resolves to its key',()=>{expect(banks).toHaveLength(26); for(const {key,name} of banks) expect(BANK_KEY_BY_NAME[name]).toBe(key)})
it('looks up every available local file and falls back for missing files',()=>{
 const files=readdirSync(fileURLToPath(new URL('../../assets/banks',import.meta.url))).filter(f=>/\.(svg|png)$/.test(f))
 for(const {key,name} of banks) {
   const available=files.some(f=>f.replace(/\.(svg|png)$/,'')===key)
   expect(Boolean(BANK_LOGOS[key])).toBe(available)
   expect(providerLogoSource('bank',name)).toBe(available ? BANK_LOGOS[key] : null)
 }
})
it('bank code takes precedence and a failed image falls back to PhBank source',()=>{
 const files={maybank:'/test-existing-logo.svg',cimb:'/test-other-logo.png'}
 expect(providerLogoSource('bank','Maybank','cimb',false,files)).toBe('/test-other-logo.png')
 expect(providerLogoSource('bank','Maybank',null,true,files)).toBeNull()
 expect(providerLogoSource('bank','Unknown')).toBeNull()
})
