const points = value => Number.isFinite(value) && value >= 0

// Only completion receipts can confer points. A quote, HTTP 200 or lost
// response is not evidence of credit. Do not fall back to points_earned.
export function receiptOutcome(response, error = null) {
  const reason = response?.reason ?? response?.code ?? null
  const pending = { kind: 'pending', creditedPoints: 0, simulatedPoints: 0, totalPoints: null,
    reason: error ? (error.response?.data?.code ?? null) : reason }
  if (error) return pending
  const currency = response?.credit_currency ?? 'real'
  const balance = currency === 'demo' ? response?.demo_total_points : currency === 'real' ? response?.total_points : null
  const totalPoints = points(balance) ? balance : null
  if (response?.accepted === false || response?.status === 'rejected' || response?.step === 'rejected') {
    return { ...pending, kind: 'rejected', totalPoints }
  }
  if (response?.success !== true || response?.status !== 'credited'
    || !points(response?.credited_points)) return pending
  if (response.limit_reached === true) {
    return { ...pending, kind: 'limit', totalPoints, reason: 'session_limit_reached' }
  }
  if (currency === 'demo') {
    if (!points(response.demo_credited_points)) return pending
    return { ...pending, kind: 'simulated', demoAward: true, creditedPoints: response.demo_credited_points,
      simulatedPoints: response.simulated_points ?? 0, totalPoints, reason: null }
  }
  if (response.code === 'item_simulated' || response.simulated_points > 0) {
    if (response.credited_points !== 0 || !points(response.simulated_points)) return pending
    return { ...pending, kind: 'simulated', simulatedPoints: response.simulated_points, totalPoints, reason: null }
  }
  return { ...pending, kind: 'saved', creditedPoints: response.credited_points, totalPoints, reason: null }
}
