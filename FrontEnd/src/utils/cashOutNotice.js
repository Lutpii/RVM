import {cashOutCurrency} from './simulated'
const settledLive = item => item.provenance === 'live' && ['paid', 'rejected', 'failed'].includes(item.status)
const storageKey = (userId, currency) => `rvm_cashout_seen_${userId}:${currency}`

// Resolve localStorage inside the try: even reading the property can throw.
export function loadSeen(userId, storage, currency = 'real') {
  try {
    const seen = JSON.parse((storage ?? globalThis.localStorage).getItem(storageKey(userId,currency)))
    return seen && typeof seen === 'object' && !Array.isArray(seen) ? seen : {}
  } catch {
    return {}
  }
}

export function latestUnseenResult(items, seen) {
  return items.filter(item => settledLive(item) && seen[item.id] !== item.status)
    .reduce((latest, item) => !latest || Number(item.id) > Number(latest.id) ? item : latest, null)
}

export function dismissResult(userId, items, result, storage) {
  markSeen(userId, [result], storage)
  return items.filter(item => item.id !== result.id)
}

export function markSeen(userId, items, storage) {
  try {
    storage ??= globalThis.localStorage
    for (const currency of ['real','demo']) {
      const seen = loadSeen(userId, storage, currency)
      for (const item of items.filter(item => settledLive(item) && cashOutCurrency(item) === currency)) seen[item.id] = item.status
      storage.setItem(storageKey(userId,currency), JSON.stringify(seen))
    }
  } catch { /* Device storage is optional. */ }
}
