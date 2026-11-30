import { describe, expect, it } from 'vitest'
import {
  refreshCashOutAmount, parseRmInput, validateAmount, amountChips, formatMobile, waitingLabel, maskAccount, newOperationId, normalizeBankAccount, normalizeMobile, pointsForSen, statusMeta,
} from './payout.js'

const RM1 = { points_per_unit: 100, rm_per_unit: 1, min_points: 500 }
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

describe('parseRmInput', () => {
  it.each([['12', 1200], ['12.00', 1200], ['RM 12', 1200], ['12.5', 1250], ['12,50', 1250], [' RM 12.00 ', 1200], ['', null], ['abc', null], ['-5', null], ['1.234', null], ['1e2', null], ['12foo', null]])('parses %s safely', (text, sen) => {
    expect(parseRmInput(text)).toBe(sen)
  })
})

describe('validateAmount', () => {
  it('refreshes the allowance before revalidating a typed amount after settings change', async () => {
    const fresh = { open: true, settings: { ...RM1, version: 2, daily_max_sen: 700 }, remaining_today_sen: 700 }
    const result = await refreshCashOutAmount(async () => fresh, 1250, 'RM 8')
    expect(result.config).toEqual(fresh)
    expect(result.amount).toEqual({ sen: 800, points: 800, error: 'above_daily' })
  })
  it('does not approve stale config when a refresh fails', async () => {
    await expect(refreshCashOutAmount(async () => { throw Error('offline') }, 1250, '8')).rejects.toThrow('offline')
  })
  it('returns the exact valid amount and points', () => {
    expect(validateAmount(RM1, 1250, 5000, 1200)).toEqual({ sen: 1200, points: 1200, error: null })
  })
  it.each([[1250, 5000, null, 'empty'], [1250, 5000, 1250, 'not_unit'], [1250, 5000, 400, 'below_min'], [1250, 5000, 1300, 'above_balance'], [10000, 300, 500, 'above_daily']])('checks balance %s allowance %s amount %s', (balance, remaining, sen, error) => {
    expect(validateAmount(RM1, balance, remaining, sen).error).toBe(error)
  })
})

describe('amountChips', () => {
  it.each([[1250, 5000, ['rm5', 'rm10', 'all'], 1200], [10000, 700, ['rm5', 'all'], 700], [1000, 5000, ['rm5', 'all'], 1000]])('offers valid shortcuts for balance %s allowance %s', (balance, remaining, keys, allSen) => {
    const chips = amountChips(RM1, balance, remaining)
    expect(chips.map(c => c.key)).toEqual(keys)
    expect(chips.at(-1).sen).toBe(allSen)
    expect(chips.every(c => !('disabled' in c))).toBe(true)
  })
  it('hides all shortcuts below the minimum', () => {
    expect(amountChips(RM1, 300, 5000)).toEqual([])
    expect(amountChips(RM1, 10000, 300)).toEqual([])
  })
  it('drops fixed amounts that are not whole units at a non-divisor rate', () => {
    expect(amountChips({ ...RM1, rm_per_unit: 0.3 }, 10000, 1000)).toEqual([{ key: 'all', label: 'All', points: 3300, sen: 990 }])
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

import {maxCashOutSen} from './payout'
it.each([[1750,5000,1700],[300,5000,null],[9000,0,null],[9000,5000,5000]])('maximum cash-out for balance %i and remaining %i', (balance,remaining,want)=>expect(maxCashOutSen({points_per_unit:100,rm_per_unit:1,min_points:500},balance,remaining)).toBe(want))
