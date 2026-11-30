export function sessionPointNotice(previous, next) {
  if (!previous || !next || !next.session_code || previous.session_code !== next.session_code) return null
  const before = Number(previous.points_earned), after = Number(next.points_earned)
  if (!Number.isFinite(before) || !Number.isFinite(after) || after <= before) return null
  return {points:after-before,simulated:next.is_demo === true || next.machine?.is_demo === true || next.simulated === true}
}
