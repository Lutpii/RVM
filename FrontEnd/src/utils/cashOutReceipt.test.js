import {it, expect} from 'vitest'
import {receiptSteps} from './cashOutReceipt'
const base={created_at:'request',claimed_at:null,paid_at:null,refunded_at:null}
it.each([
 ['pending',{},[['requested','done','request'],['inTransfer','upcoming',null],['paid','upcoming',null]]],
 ['processing',{claimed_at:'claim'},[['requested','done','request'],['inTransfer','current','claim'],['paid','upcoming',null]]],
 ['paid',{claimed_at:'claim',paid_at:'paid'},[['requested','done','request'],['inTransfer','done','claim'],['paid','done','paid']]],
 ['rejected',{refunded_at:'refund'},[['requested','done','request'],['inTransfer','skipped',null],['rejected','done','refund']]],
 ['failed',{claimed_at:'claim',refunded_at:'refund'},[['requested','done','request'],['inTransfer','done','claim'],['failed','done','refund']]],
])('%s receipt steps', (status, fields, want)=>{expect(receiptSteps({...base,...fields,status})).toEqual(want.map(([key,state,at])=>({key,state,at})))})
it('legacy row without destination does not throw',()=>expect(()=>receiptSteps({...base,status:'paid',destination:null})).not.toThrow())
