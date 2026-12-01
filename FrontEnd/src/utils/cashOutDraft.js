const key = (userId, currency) => `rvm_cashout_draft_${userId}:${currency}`
export function loadCashOutDraft(userId, storage, currency = 'real') {
  if (!userId) return {}
  try { const value=JSON.parse((storage ?? globalThis.sessionStorage).getItem(key(userId,currency))); return value && typeof value === 'object' && !Array.isArray(value) ? value : {} } catch { return {} }
}
export function saveCashOutDraft(userId, patch, storage, currency = 'real') {
  if (!userId) return
  try { storage ??= globalThis.sessionStorage; storage.setItem(key(userId,currency),JSON.stringify({...loadCashOutDraft(userId,storage,currency),...patch})) } catch { /* Draft storage is optional. */ }
}
export function clearCashOutDraft(userId, storage, currency = 'real') {
  try { (storage ?? globalThis.sessionStorage).removeItem(key(userId,currency)) } catch { /* Optional storage. */ }
}
