export function receiptSteps(item) {
  const requested = {key:'requested',state:'done',at:item.created_at ?? null}
  const settled = ['rejected','failed'].includes(item.status)
  const transfer = {key:'inTransfer',state:settled ? (item.claimed_at ? 'done' : 'skipped') : item.status === 'paid' ? 'done' : item.status === 'processing' ? 'current' : 'upcoming',at:item.claimed_at ?? null}
  const result = settled ? {key:item.status,state:'done',at:item.refunded_at ?? null} : {key:'paid',state:item.status === 'paid' ? 'done' : 'upcoming',at:item.paid_at ?? null}
  return [requested,transfer,result]
}
