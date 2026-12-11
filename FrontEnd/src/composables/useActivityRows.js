import { computed, nextTick, onScopeDispose, shallowRef, watch } from 'vue'
import api, { isKioskMode } from '@/services/api'
import { useAuthStore } from '@/store/auth'

// Cursor ownership differs from numbered histories: append/retry uses the same
// cursor; returns replace page one silently. Scope changes invalidate everything.
export function useActivityRows({ getParams, dateError, onInvalidate, onLoaded }) {
  const auth = useAuthStore()
  const rows = shallowRef([]), nextCursor = shallowRef(null)
  const loading = shallowRef(false), error = shallowRef('')
  const paramsKey = computed(() => JSON.stringify(getParams()))
  const scope = () => JSON.stringify([auth.user?.id, auth.user?.account_role ?? auth.user?.role, auth.isDemo, auth.token, isKioskMode()])
  let generation = 0, disposed = false, scheduled = false, retryCursor = null, pages = 0

  // silent = background refresh of page one: rows, loading and error stay as they
  // are while it runs, and a failure changes nothing on screen.
  async function request(cursor = null, silent = false) {
    const mine = ++generation, owner = scope(), query = paramsKey.value
    const current = () => !disposed && mine === generation && owner === scope() && query === paramsKey.value
    if (!silent) {
      if (!cursor) { rows.value = []; nextCursor.value = null; pages = 0 }
      error.value = ''; retryCursor = cursor
    }
    if (dateError.value || !auth.user?.id) { if (!silent) loading.value = false; return }
    if (!silent) loading.value = true
    try {
      const { data } = await api.get('/user/activity', { params: { ...JSON.parse(query), ...(cursor ? { cursor } : {}) } })
      if (!current()) return
      const events = Array.isArray(data.events) ? data.events : []
      rows.value = cursor ? [...rows.value, ...events] : events
      nextCursor.value = data.next_cursor || null
      pages = cursor ? pages + 1 : 1
      error.value = ''
      onLoaded?.(rows.value)
    } catch (cause) {
      if (current() && !silent) error.value = cause.response?.data?.message || 'activityFeed.loadError'
    } finally {
      if (current() && !silent) loading.value = false
    }
  }
  watch([paramsKey, scope], () => {
    ++generation; rows.value = []; nextCursor.value = null; loading.value = false; error.value = ''; retryCursor = null
    onInvalidate?.()
    if (scheduled) return
    scheduled = true
    nextTick(() => { scheduled = false; if (!disposed) request() })
  }, { immediate:true, flush:'sync' })
  // Only when page one alone is shown and nothing else is in flight or failed:
  // replacing it would otherwise drop pages the user loaded with Load more.
  const refresh = () => { if (!loading.value && !error.value && pages <= 1) return request(null, true) }
  // Payout poll: update the cash-out rows already shown, without a reload.
  function patchCashOuts(items) {
    const byId = new Map((items || []).map(item => [item.id, item]))
    if (!rows.value.some(e => e.kind === 'cashout' && byId.has(e.item?.id))) return
    rows.value = rows.value.map(e => e.kind === 'cashout' && byId.has(e.item?.id) ? { ...e, item: byId.get(e.item.id) } : e)
    onLoaded?.(rows.value)
  }
  const more = () => { if (!loading.value && nextCursor.value) return request(nextCursor.value) }
  const retry = () => request(retryCursor, rows.value.length > 0)
  const onReturn = () => { if (globalThis.document?.visibilityState !== 'hidden') refresh() }
  const win = typeof window === 'undefined' ? null : window, doc = typeof document === 'undefined' ? null : document
  win?.addEventListener?.('focus', onReturn); win?.addEventListener?.('pageshow', onReturn); doc?.addEventListener?.('visibilitychange', onReturn)
  onScopeDispose(() => {
    disposed = true; ++generation
    win?.removeEventListener?.('focus', onReturn); win?.removeEventListener?.('pageshow', onReturn); doc?.removeEventListener?.('visibilitychange', onReturn)
  })
  return { rows, loading, error, nextCursor, more, retry, refresh, patchCashOuts }
}
