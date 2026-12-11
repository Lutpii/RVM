const MAX_INTERACTIVE = 9007199254740991n
const MAX_BALANCE = 18446744073709551615n

export function parseInteractivePoints(raw) {
  if (typeof raw !== 'string' || !/^\d+$/.test(raw)) return null
  const value = BigInt(raw)
  return value <= MAX_INTERACTIVE ? Number(value) : null
}

// Reject already-rounded JSON numbers. Decimal strings retain their exact value.
export function pointBalance(raw) {
  if (typeof raw === 'number' && Number.isSafeInteger(raw) && raw >= 0) return raw
  if (typeof raw === 'string' && /^\d+$/.test(raw) && BigInt(raw) <= MAX_BALANCE) return raw
  throw new Error('Invalid point balance')
}

export function sumPointValues(values) {
  return values.reduce((total, value) => total + BigInt(pointBalance(value)), 0n).toString()
}

export function publicPointReason(reason, t) {
  if (!reason) return ''
  if (reason.code === 'other') return reason.text || ''
  if (['deposit_correction', 'event_bonus', 'misuse', 'demo_reset'].includes(reason.code)) return t(`pointChanges.reasons.${reason.code}`)
  return reason.text || ''
}
