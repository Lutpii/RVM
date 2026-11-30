const key = userId => `rvm_cashout_draft_${userId}`
export function loadCashOutDraft(userId, storage) {
  if (!userId) return {}
  try { const value=JSON.parse((storage ?? globalThis.sessionStorage).getItem(key(userId))); return value && typeof value === 'object' && !Array.isArray(value) ? value : {} } catch { return {} }
}
export function saveCashOutDraft(userId, patch, storage) {
  if (!userId) return
  try { storage ??= globalThis.sessionStorage; storage.setItem(key(userId),JSON.stringify({...loadCashOutDraft(userId,storage),...patch})) } catch { /* Draft storage is optional. */ }
}
export function clearCashOutDraft(userId, storage) {
  try { (storage ?? globalThis.sessionStorage).removeItem(key(userId)) } catch { /* Optional storage. */ }
}
