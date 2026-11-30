export function takeSessionIntro(code, storage) {
  if (!code) return false
  try {
    storage ??= globalThis.sessionStorage
    const key = `rvm_session_intro_${code}`
    if (storage.getItem(key)) return false
    storage.setItem(key, '1')
  } catch { /* A session is still usable when storage is blocked. */ }
  return true
}
