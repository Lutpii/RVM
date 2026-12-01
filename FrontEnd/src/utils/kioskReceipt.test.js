import { describe, expect, it } from 'vitest'
import { receiptOutcome } from './kioskReceipt'

const receipt = { success: true, item_id: 8, status: 'credited', credited_points: 5,
  simulated_points: 0, total_points: 105, limit_reached: false, code: 'transaction_completed' }

describe('receiptOutcome', () => {
  it('selects the receipt currency and leaves no-credit receipts without a wallet update', () => {
    const demo = { ...receipt, credit_currency: 'demo', credited_points: 0,
      demo_credited_points: 5, demo_total_points: 30, code: 'item_simulated' }
    expect(receiptOutcome(demo).totalPoints).toBe(30)
    expect(receiptOutcome(demo).creditedPoints).toBe(5)
    expect(receiptOutcome({ ...demo, demo_total_points: undefined }).totalPoints).toBeNull()
    expect(receiptOutcome({ ...receipt, credit_currency: 'none' }).totalPoints).toBeNull()
  })
  it('network error is pending even if a stale saved response is present', () => {
    expect(receiptOutcome(receipt, new Error('timeout'))).toEqual({
      kind: 'pending', creditedPoints: 0, simulatedPoints: 0, totalPoints: null, reason: null,
    })
  })
  it('credited 0 with limit_reached is limit', () => {
    expect(receiptOutcome({ ...receipt, credited_points: 0, limit_reached: true })).toEqual({
      kind: 'limit', creditedPoints: 0, simulatedPoints: 0, totalPoints: 105, reason: 'session_limit_reached',
    })
  })
  it('demo receipt is simulated with zero credited', () => {
    expect(receiptOutcome({ ...receipt, credited_points: 0, simulated_points: 5, code: 'item_simulated' })).toEqual({
      kind: 'simulated', creditedPoints: 0, simulatedPoints: 5, totalPoints: 105, reason: null,
    })
    expect(receiptOutcome({ ...receipt, credited_points: 0, code: 'item_simulated' }).kind).toBe('simulated')
    expect(receiptOutcome({ ...receipt, credited_points: 0, simulated_points: 5, code: undefined }).kind).toBe('simulated')
  })
  it('rejected reason passes through', () => {
    expect(receiptOutcome({ success: true, item_id: 8, accepted: false, reason: 'ai_unavailable' })).toEqual({
      kind: 'rejected', creditedPoints: 0, simulatedPoints: 0, totalPoints: null, reason: 'ai_unavailable',
    })
  })
  it('saved uses server totals only and preserves zero', () => {
    expect(receiptOutcome({ ...receipt, credited_points: 0, total_points: 0, points_earned: 999 })).toEqual({
      kind: 'saved', creditedPoints: 0, simulatedPoints: 0, totalPoints: 0, reason: null,
    })
    expect(receiptOutcome(receipt).creditedPoints).toBe(5)
    expect(receiptOutcome({ ...receipt, total_points: undefined }).totalPoints).toBeNull()
  })
  it.each([null, {}, { success: true, quoted_points: 20, points_earned: 20 },
    { ...receipt, success: false }, { ...receipt, status: 'deposit_pending' },
    { ...receipt, credited_points: null }, { ...receipt, credited_points: -1 },
    { ...receipt, credited_points: '5' }])('never promotes an incomplete or invalid receipt to saved: %j', data => {
    expect(receiptOutcome(data).kind).toBe('pending')
    expect(receiptOutcome(data).creditedPoints).toBe(0)
  })
  it('keeps a needs-check reason without treating an HTTP failure as success', () => {
    expect(receiptOutcome({ status: 'needs_check', code: 'deposit_needs_check' }).reason).toBe('deposit_needs_check')
  })
})
