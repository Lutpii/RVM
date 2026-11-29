// Per-channel delivery state from the admin cash-out API: null | 'pending' | 'sent' | 'failed'.
// X40: shown on every request (not only settled ones). 'pending' that is still there when an
// admin looks means the post-commit delivery never finished, so it is retryable like 'failed'.
const RETRYABLE = ['pending', 'failed']

export function notificationLabelKey(state, channel, emailEnabled) {
  if (channel === 'email' && emailEnabled === false) return 'notifInactive'
  return { sent: 'notifSent', pending: 'notifPending', failed: 'notifFailed' }[state] || 'notifNone'
}

export function hasNotifications(n) {
  return Boolean(n?.telegram || n?.email)
}

export function canRetryNotifications(n) {
  return RETRYABLE.includes(n?.telegram) || RETRYABLE.includes(n?.email)
}
