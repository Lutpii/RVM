import { expect, it } from 'vitest'
import { demoRole } from './demoRole'
import { adminAccounts } from './adminAccounts'

const expected = {
 en: { band:'Demo voucher · cannot be exchanged for a reward', stock:'Demo reward · no real stock is used', points:'Demo points', queue:'{count} · Simulated RM {rm}', rate:'{points} demo points = Simulated RM {rm}' },
 my: { band:'Baucar demo · tidak boleh ditukar dengan ganjaran', stock:'Ganjaran demo · stok sebenar tidak digunakan', points:'Mata demo', queue:'{count} · RM simulasi {rm}', rate:'{points} mata demo = RM simulasi {rm}' },
 id: { band:'Voucher demo · tidak dapat ditukar dengan hadiah', stock:'Hadiah demo · stok nyata tidak digunakan', points:'Poin demo', queue:'{count} · RM simulasi {rm}', rate:'{points} poin demo = RM simulasi {rm}' },
}
it.each(['en','my','id'])('Task 15 binding copy and terminology agree (%s)', lang => {
 const copy=demoRole[lang], admin=adminAccounts[lang], want=expected[lang]
 expect(copy.voucherBand).toBe(want.band);expect(copy.rewardStock).toBe(want.stock)
 expect(copy.points).toBe(want.points);expect(admin.demoBalance).toBe(want.points)
 expect(admin.demoQueueValue).toBe(want.queue);expect(copy.rate).toBe(want.rate)
})
it.each(['en','my','id'])('all new audit copy keys are translated and retain placeholders (%s)', lang => {
 for(const [module,keys] of [[demoRole,['rewardStock','rate','dailyLimit','amountHelp','allAmount']],[adminAccounts,['demoEmpty','demoRecipient','queueLoading','queueLoaded']]]) {
  for(const key of keys) {
   expect(module[lang][key]?.trim()).toBeTruthy()
   expect(module[lang][key].match(/\{\w+\}/g)?.sort()).toEqual(module.en[key].match(/\{\w+\}/g)?.sort())
   expect(module[lang][key]).not.toContain('?')
  }
 }
})
