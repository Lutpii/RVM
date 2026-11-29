import { describe, expect, it } from 'vitest'
import { canRetryNotifications, hasNotifications } from './cashOutNotifications.js'

// X40: delivery state is shown on active requests too, and both stuck (pending) and
// failed steps can be retried; the backend's resend retries both without touching payout state.
describe('cash-out notifications', () => {
  it('shows the block whenever any channel has a state', () => {
    expect(hasNotifications({ telegram: 'failed', email: null })).toBe(true)
    expect(hasNotifications({ telegram: null, email: 'sent' })).toBe(true)
    expect(hasNotifications({ telegram: null, email: null })).toBe(false)
    expect(hasNotifications(undefined)).toBe(false)
  })

  it.each([
    [{ telegram: 'failed', email: null }, true],
    [{ telegram: 'pending', email: null }, true],
    [{ telegram: 'sent', email: 'pending' }, true],
    [{ telegram: 'sent', email: 'failed' }, true],
    [{ telegram: 'sent', email: 'sent' }, false],
    [{ telegram: 'sent', email: null }, false],
    [undefined, false],
  ])('retry for %o is %s', (state, expected) => {
    expect(canRetryNotifications(state)).toBe(expected)
  })
})
