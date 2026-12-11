import { describe, expect, it } from 'vitest'
import { voucherStatus, voucherDeadlineMs, formatVoucherDeadline, voucherValidityText } from './voucherStatus.js'

const DEADLINE = '2026-12-18T00:00:00Z'
const at = Date.parse(DEADLINE)

describe('voucher_status_parity', () => {
  // Same precedence as App\Support\VoucherPolicy: unavailable > used > expired > valid.
  it.each([
    ['valid before deadline', { status: 'valid', expires_at: DEADLINE }, at - 1, 'valid'],
    ['exact deadline expires', { status: 'valid', expires_at: DEADLINE }, at, 'expired'],
    ['simulated past deadline', { status: 'simulated', expires_at: DEADLINE }, at + 1, 'expired'],
    ['used beats expired', { status: 'used', used_at: '2026-12-10T00:00:00Z', expires_at: DEADLINE }, at + 1, 'used'],
    ['simulated_used beats expired', { status: 'simulated_used', expires_at: DEADLINE }, at + 1, 'used'],
    ['unavailable beats expired', { status: 'unavailable', expires_at: DEADLINE }, at + 1, 'unavailable'],
    ['legacy null never expires', { status: 'valid', expires_at: null }, at + 1e12, 'valid'],
    ['server expired is never revived', { status: 'expired', expires_at: DEADLINE }, at - 1e9, 'expired'],
    ['server simulated_expired is never revived', { status: 'simulated_expired', expires_at: DEADLINE }, at - 1e9, 'expired'],
    ['unknown status is unavailable', { status: 'weird' }, at, 'unavailable'],
  ])('%s', (_, row, now, state) => {
    expect(voucherStatus(row, 'voucher', now).state).toBe(state)
  })

  it('expired uses its own label for both label sets', () => {
    expect(voucherStatus({ status: 'valid', expires_at: DEADLINE }, 'rewards', at).labelKey).toBe('voucherExpiry.statusExpired')
    expect(voucherStatus({ status: 'valid', expires_at: DEADLINE }, 'voucher', at - 1).labelKey).toBe('voucher.statusValid')
  })

  it('defaults to the current clock', () => {
    expect(voucherStatus({ status: 'valid', expires_at: '2000-01-01T00:00:00Z' }).state).toBe('expired')
  })
})

describe('deadline formatting', () => {
  it('reads the deadline and shows it in MYT whatever the browser zone', () => {
    expect(voucherDeadlineMs({ expires_at: DEADLINE })).toBe(at)
    expect(voucherDeadlineMs({ expires_at: null })).toBeNull()
    expect(voucherDeadlineMs({ expires_at: 'garbage' })).toBeNull()
    // 00:00 UTC = 08:00 in Kuala Lumpur.
    expect(formatVoucherDeadline(DEADLINE, 'en')).toMatch(/18 Dec 2026.*08:00/)
  })

  it('labels the deadline or its absence', () => {
    const t = (key, values) => `${key}${values ? ':' + values.date : ''}`
    expect(voucherValidityText({ expires_at: DEADLINE }, t, 'en')).toMatch(/^voucherExpiry\.validUntil:18 Dec 2026.*08:00$/)
    expect(voucherValidityText({ expires_at: null }, t, 'en')).toBe('voucherExpiry.noExpiry')
  })
})
