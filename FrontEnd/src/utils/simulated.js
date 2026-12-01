// Consume classification supplied by the API, independently of the viewer's role.
export const isSimulated = row => row?.simulated === true || row?.is_demo === true
  || row?.payout_method === 'simulated'
  || row?.credit_currency === 'demo' || ['simulated', 'simulated_used'].includes(row?.status)

export const cashOutCurrency = row => isSimulated(row) ? 'demo' : 'real'

export function cashOutStatusKey(row) {
  if (!isSimulated(row)) return null
  if (row.status === 'paid') return 'demoRole.completed'
  return ['rejected', 'failed'].includes(row.status) ? 'demoRole.returned' : 'demoRole.requestPending'
}
