// Admin data switch: which rows the admin panel shows (real / demo / needs review).
// Remembered for the browser session so a refresh keeps the choice.
export const DATA_SCOPES = ['real', 'demo', 'quarantine']
export const DATA_SCOPE_KEY = 'rvm_admin_data_scope'

function defaultStorage() {
  try { return typeof sessionStorage === 'undefined' ? null : sessionStorage } catch { return null }
}

export function readDataScope(storage = defaultStorage()) {
  try {
    const value = storage?.getItem(DATA_SCOPE_KEY)
    return DATA_SCOPES.includes(value) ? value : 'real'
  } catch {
    return 'real'
  }
}

export function writeDataScope(scope, storage = defaultStorage()) {
  if (!DATA_SCOPES.includes(scope)) return
  try { storage?.setItem(DATA_SCOPE_KEY, scope) } catch { /* storage unavailable: keep in memory only */ }
}

// A response is only usable if the data scope has not changed since the request
// started; otherwise it belongs to a previous scope and must be dropped.
export function isStaleScope(requestScope, currentScope) {
  return requestScope !== currentScope
}
