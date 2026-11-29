export function resolveLegacyAccountView(view) {
  return view === 'redeem' || view === 'history' ? '/cash-out' : null
}
