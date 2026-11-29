import { describe, expect, it } from 'vitest'
import {
  amountChips, formatMobile, waitingLabel, maskAccount, newOperationId, normalizeBankAccount, normalizeMobile, pointsForSen, statusMeta,
} from './payout.js'

const RM1 = { points_per_unit: 100, rm_per_unit: 1 }
const SEN10 = { points_per_unit: 100, rm_per_unit: 0.1 }

describe('normalizeMobile', () => {
  it.each([
    ['0123456789', '60123456789'],
    ['012-345 6789', '60123456789'],
    ['+60 12 345 6789', '60123456789'],
    ['60123456789', '60123456789'],
    [' 0123456789 ', '60123456789'],
    ['12-345 6789', '60123456789'],
    ['01112345678', '601112345678'],
  ])('normalises %s', (input, expected) => {
    expect(normalizeMobile(input)).toBe(expected)
  })

  it.each(['12345', '0312345678', '6512345678', '', 'abc'])('rejects %s', (input) => {
    expect(normalizeMobile(input)).toBeNull()
  })
})

describe('normalizeBankAccount', () => {
  it('strips spaces and dashes', () => {
    expect(normalizeBankAccount('7012-3456 4821')).toBe('701234564821')
  })

  it('rejects 5 and 21 digits and letters', () => {
    expect(normalizeBankAccount('12345')).toBeNull()
    expect(normalizeBankAccount('1'.repeat(21))).toBeNull()
    expect(normalizeBankAccount('12345a')).toBeNull()
  })

  it('accepts the 6 and 20 digit boundaries', () => {
    expect(normalizeBankAccount('123456')).toBe('123456')
    expect(normalizeBankAccount('1'.repeat(20))).toBe('1'.repeat(20))
  })
})

describe('maskAccount', () => {
  it('masks a bank account to its last four digits', () => {
    expect(maskAccount('bank', '701234564821')).toBe('•••• 4821')
  })

  it('masks the middle of a mobile number', () => {
    expect(maskAccount('ewallet', '60123456789')).toBe('+60 12-••• 6789')
  })
})

describe('amountChips', () => {
  it('bounds All by balance at 100 pts = RM 1', () => {
    const chips = amountChips(RM1, 1250, 5000)
    expect(chips.map(c => c.label)).toEqual(['RM 1', 'RM 5', 'RM 10', 'All'])
    const all = chips[3]
    expect(all.points).toBe(1200)
    expect(all.sen).toBe(1200)
    expect(all.disabled).toBe(false)
    expect(chips[2]).toMatchObject({ points: 1000, sen: 1000, disabled: false })
  })

  it('disables every chip with only 80 points', () => {
    expect(amountChips(RM1, 80, 5000).every(c => c.disabled)).toBe(true)
  })

  it('bounds All by the remaining daily allowance', () => {
    const all = amountChips(RM1, 10000, 300).at(-1)
    expect(all).toMatchObject({ points: 300, sen: 300, disabled: false })
    expect(amountChips(RM1, 10000, 300)[2].disabled).toBe(true)
  })

  it('needs 1,000 points for RM 1 at 100 pts = RM 0.10', () => {
    expect(amountChips(SEN10, 5000, 5000)[0]).toMatchObject({ points: 1000, sen: 100, disabled: false })
  })

  // X36: at a non-divisor rate the chip must show what the backend will record for those points.
  const SEN30 = { points_per_unit: 100, rm_per_unit: 0.3 }

  it('derives sen from the rounded-up points at 100 pts = RM 0.30', () => {
    const chips = amountChips(SEN30, 10000, 5000)
    expect(chips[0]).toMatchObject({ key: 'rm1', label: 'RM 1.20', points: 400, sen: 120 })
    expect(chips[1]).toMatchObject({ key: 'rm5', label: 'RM 5.10', points: 1700, sen: 510 })
    expect(chips[2]).toMatchObject({ key: 'rm10', label: 'RM 10.20', points: 3400, sen: 1020 })
  })

  it('checks the allowance against the actual amount, not the requested one', () => {
    expect(amountChips(SEN30, 10000, 100)[0].disabled).toBe(true)
    expect(amountChips(SEN30, 10000, 120)[0].disabled).toBe(false)
  })

  it('keeps exact labels and stable keys at divisor rates', () => {
    expect(amountChips(RM1, 10000, 5000).map(c => c.key)).toEqual(['rm1', 'rm5', 'rm10', 'all'])
  })
})

describe('pointsForSen', () => {
  it('converts sen to points', () => {
    expect(pointsForSen(RM1, 500)).toBe(500)
    expect(pointsForSen(SEN10, 100)).toBe(1000)
  })
})

describe('statusMeta', () => {
  it('maps every status to a label key, icon and tone', () => {
    expect(statusMeta('pending').labelKey).toBe('cashOut.status.awaitingTransfer')
    expect(statusMeta('processing').labelKey).toBe('cashOut.status.inTransfer')
    expect(statusMeta('paid').labelKey).toBe('cashOut.status.paid')
    expect(statusMeta('rejected').labelKey).toBe('cashOut.status.rejected')
    expect(statusMeta('failed').labelKey).toBe('cashOut.status.failed')
    for (const s of ['pending', 'processing', 'paid', 'rejected', 'failed']) {
      expect(statusMeta(s).icon).toBeTruthy()
      expect(statusMeta(s).tone).toBeTruthy()
    }
  })
})

describe('newOperationId', () => {
  it('returns a fresh UUID each time', () => {
    const a = newOperationId()
    expect(a).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/)
    expect(newOperationId()).not.toBe(a)
  })
})

describe('formatMobile', () => {
  it('spaces a normalised number for reading', () => {
    expect(formatMobile('60123456789')).toBe('+60 12-345 6789')
    expect(formatMobile('601112345678')).toBe('+60 11-1234 5678')
  })
})

describe('waitingLabel', () => {
  const now = new Date('2026-11-30T10:00:00Z')
  it('shows minutes, hours, then days and hours', () => {
    expect(waitingLabel('2026-11-30T09:40:00Z', now)).toBe('20 min')
    expect(waitingLabel('2026-11-30T07:00:00Z', now)).toBe('3 h')
    expect(waitingLabel('2026-11-29T06:00:00Z', now)).toBe('1 d 4 h')
    expect(waitingLabel('2026-11-30T10:00:30Z', now)).toBe('0 min')
  })
})
