import { getCurrentScope, onScopeDispose, ref, watch } from 'vue'
import { voucherDeadlineMs } from '@/utils/voucherStatus'

const MAX_DELAY = 2147483647 // setTimeout limit (~24.8 days)

/**
 * Keeps open voucher screens current without a remount.
 * - nowMs ticks at the nearest future deadline of getRows(), so a voucher
 *   turns Expired on screen at its deadline (rows without one get no timer).
 * - On focus, page show or becoming visible again, the clock is resampled and
 *   refreshRows(isCurrent) refetches the canonical rows; a reply whose
 *   isCurrent() is false (newer request started, or owner gone) must be dropped.
 * Listeners and the timer are removed with the owning component/scope.
 */
export function useVoucherValidity(getRows, refreshRows) {
  const nowMs = ref(Date.now())
  let timer = null
  let generation = 0
  let disposed = false

  function schedule() {
    clearTimeout(timer)
    timer = null
    if (disposed) return
    const now = Date.now()
    const next = Math.min(...(getRows() || []).map(voucherDeadlineMs).filter(ms => ms !== null && ms > now))
    if (!Number.isFinite(next)) return
    timer = setTimeout(() => { nowMs.value = Date.now(); schedule() }, Math.min(next - now, MAX_DELAY))
  }

  async function revalidate() {
    if (disposed) return
    nowMs.value = Date.now()
    schedule()
    const mine = ++generation
    await refreshRows?.(() => !disposed && mine === generation)
  }

  const onVisible = () => { if (globalThis.document?.visibilityState !== 'hidden') revalidate() }
  const win = typeof window === 'undefined' ? null : window
  const doc = typeof document === 'undefined' ? null : document
  win?.addEventListener?.('focus', onVisible)
  win?.addEventListener?.('pageshow', onVisible)
  doc?.addEventListener?.('visibilitychange', onVisible)

  watch(() => (getRows() || []).map(row => row?.expires_at ?? '').join('|'), schedule, { immediate: true })

  if (getCurrentScope()) {
    onScopeDispose(() => {
      disposed = true
      clearTimeout(timer)
      timer = null
      win?.removeEventListener?.('focus', onVisible)
      win?.removeEventListener?.('pageshow', onVisible)
      doc?.removeEventListener?.('visibilitychange', onVisible)
    })
  }

  return { nowMs, revalidate }
}
