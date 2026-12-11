import { computed, nextTick, onScopeDispose, shallowRef, watch } from 'vue'
import api, { isKioskMode } from '@/services/api'
import { useAuthStore } from '@/store/auth'

// One owner for request lifetime: filters, account changes, returns and disposal
// invalidate success, error and finally together (including account A -> B -> A).
export function useHistoryRows({ endpoint, getParams, dateError, paginated = false, allowKiosk = false, refreshOnReturn = true, onLoaded, onInvalidate }) {
  const auth = useAuthStore()
  const rows = shallowRef([])
  const loading = shallowRef(false)
  const error = shallowRef('')
  const lastPage = shallowRef(1)
  let generation = 0
  let disposed = false
  const scope = () => JSON.stringify([auth.user?.id, auth.user?.account_role ?? auth.user?.role, auth.isDemo, auth.token])
  const paramsKey = computed(() => JSON.stringify(getParams()))

  // silent = background refresh (return to the page, payout poll, deadline): the
  // shown rows stay until the new reply replaces them, and a failure keeps them.
  async function reload(isCurrent = () => true, { silent = false } = {}) {
    const mine = ++generation, owner = scope(), query = paramsKey.value
    const current = () => !disposed && mine === generation && owner === scope() && query === paramsKey.value
      && (allowKiosk || !isKioskMode()) && isCurrent()
    const quiet = silent && !error.value && !loading.value
    if (!quiet) { rows.value = []; error.value = ''; lastPage.value = 1; loading.value = false }
    if ((!allowKiosk && isKioskMode()) || dateError.value || !auth.user?.id) return
    if (!quiet) loading.value = true
    try {
      const { data } = await api.get(endpoint, { params: JSON.parse(query) })
      if (!current()) return
      const result = data.redemptions
      rows.value = paginated ? (result?.data || []) : (Array.isArray(result) ? result : [])
      lastPage.value = paginated ? Math.max(1, Number(result?.last_page) || 1) : 1
      onLoaded?.(rows.value)
    } catch (cause) {
      if (current() && !quiet) error.value = cause.response?.data?.message || 'rewardHistory.loadError'
    } finally {
      if (current()) loading.value = false
    }
  }
  // Invalidate synchronously, then coalesce one UI action (clear/identity update)
  // into one request after Vue has applied all of that action's fields.
  let scheduled = false
  watch([paramsKey, scope], () => {
    ++generation; rows.value = []; error.value = ''; loading.value = false
    onInvalidate?.()
    if (scheduled) return
    scheduled = true
    nextTick(() => { scheduled = false; if (!disposed) reload() })
  }, { immediate: true, flush: 'sync' })
  const refresh = (isCurrent = () => true) => reload(isCurrent, { silent: true })
  const onReturn = () => { if (globalThis.document?.visibilityState !== 'hidden') refresh() }
  const win = typeof window === 'undefined' ? null : window
  const doc = typeof document === 'undefined' ? null : document
  if (refreshOnReturn) {
    win?.addEventListener?.('focus', onReturn); win?.addEventListener?.('pageshow', onReturn)
    doc?.addEventListener?.('visibilitychange', onReturn)
  }
  onScopeDispose(() => {
    disposed = true; ++generation
    win?.removeEventListener?.('focus', onReturn); win?.removeEventListener?.('pageshow', onReturn)
    doc?.removeEventListener?.('visibilitychange', onReturn)
  })
  return { rows, loading, error, lastPage, reload, refresh }
}

export function historyDateError(from, to) {
  const valid = value => !value || (/^\d{4}-\d{2}-\d{2}$/.test(value)
    && Number.isFinite(Date.parse(`${value}T00:00:00Z`)) && new Date(`${value}T00:00:00Z`).toISOString().slice(0, 10) === value)
  if (!valid(from) || !valid(to)) return 'rewardHistory.invalidDate'
  return from && to && from > to ? 'rewardHistory.invalidRange' : ''
}
