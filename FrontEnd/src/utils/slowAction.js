export const SLOW_HINT_MS = 8000
export async function trackSlow(promise, onSlow, delayMs = SLOW_HINT_MS) {
  let shown = false
  const timer = setTimeout(() => { shown = true; onSlow(true) }, delayMs)
  try { return await promise }
  finally { clearTimeout(timer); if (shown) onSlow(false) }
}
