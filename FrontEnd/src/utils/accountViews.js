export const CASH_OUT_HISTORY_LINK = { path: '/cash-out/history' }
export function wantsHistorySection(query) { return query?.section === 'history' }
export function resolveLegacyAccountView(view) {
  return view === 'history' ? CASH_OUT_HISTORY_LINK : view === 'redeem' ? '/cash-out' : null
}

export function redirectLegacyRewardHistory(to) {
  const voucher = to.path === '/rewards' || to.path === '/rewards/vouchers'
  if ((voucher || to.path === '/cash-out') && (wantsHistorySection(to.query) || to.hash === '#cash-out-history')) {
    const { section, ...query } = to.query || {}
    return { path: voucher ? '/rewards/vouchers/history' : '/cash-out/history', query, replace:true }
  }
}
