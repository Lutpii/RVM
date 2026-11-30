export const CASH_OUT_HISTORY_LINK = { path: '/cash-out', query: { section: 'history' } }
export function wantsHistorySection(query) { return query?.section === 'history' }
export function resolveLegacyAccountView(view) {
  return view === 'history' ? CASH_OUT_HISTORY_LINK : view === 'redeem' ? '/cash-out' : null
}
