import {it,expect} from 'vitest'
import {demoRole} from './demoRole'
it.each(['en','my','id'])('demo user screen copy is complete in %s',locale=>{
 expect(Object.keys(demoRole[locale]).sort()).toEqual(Object.keys(demoRole.en).sort())
 for(const value of Object.values(demoRole[locale]))expect(typeof value==='string' && value.trim().length>0).toBe(true)
 for(const key of ['noMoney','sendRequest','completed','voucherBand','rewardsNote','awardSaved'])expect(demoRole[locale][key]).toBeTruthy()
})
