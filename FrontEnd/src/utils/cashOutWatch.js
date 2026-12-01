import {cashOutCurrency,cashOutStatusKey} from './simulated'
import {latestUnseenResult,loadSeen,markSeen} from './cashOutNotice'
const active = rows => rows.filter(r => ['pending','processing'].includes(r.status))
export function createCashOutWatch({ userId, fetchItems, onResult, onItems = () => {}, onReconcile = () => {}, isVisible = () => document.visibilityState === 'visible', storage }) {
  let rows = [], running = false, timer = null, inFlight = false, generation = 0
  let discovering = false, retryMs = 1000
  function clear() { clearTimeout(timer); timer = null }
  function schedule() {
    clear()
    if (!running || !isVisible() || (!discovering && !active(rows).length)) return
    timer = setTimeout(check, discovering ? retryMs : active(rows).some(r => r.status === 'processing') ? 5000 : 30000)
  }
  async function check() {
    clear()
    if (!running || !isVisible() || (!discovering && !active(rows).length) || inFlight) return
    inFlight = true
    const ticket = generation
    const ids = new Set(active(rows).map(r => r.id))
    try {
      const next = await fetchItems()
      if (!running || ticket !== generation) return
      // If hidden during the request, retain the active seed and deliver on return.
      if (!isVisible()) return
      discovering = false; retryMs = 1000
      const completed = next.filter(r => ids.has(r.id) && ['paid','rejected','failed'].includes(r.status))
      const result = latestUnseenResult(completed.filter(r => loadSeen(userId,storage,cashOutCurrency(r))[r.id] !== r.status), {})
      rows = next
      onItems(next)
      if (completed.length) onReconcile(completed)
      if (result) { markSeen(userId, [result], storage); onResult(result, cashOutStatusKey(result) || (result.status === 'paid' ? 'cashOut.notice.paid' : 'cashOut.notice.returned')) }
    } catch { /* Retain unresolved discovery or active seeds for the next attempt. */ }
    finally {
      if (ticket === generation) {
        inFlight = false; schedule()
        if (discovering) retryMs = Math.min(retryMs * 2, 30000)
      }
    }
  }
  return {
    // Omitted seed means discovery is unresolved; an explicit [] is a successful empty read.
    start(seed) {
      generation++; running = true; inFlight = false; rows = seed ?? []
      discovering = seed == null; retryMs = 1000
      if (discovering) return check()
      schedule()
    },
    update(seed) { generation++; inFlight = false; discovering = false; rows = seed; schedule() },
    check,
    visibilityChanged() { clear(); if (isVisible()) return check() },
    stop() { running = false; generation++; inFlight = false; clear() },
  }
}
