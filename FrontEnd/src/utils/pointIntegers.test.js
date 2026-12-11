import { expect, it } from 'vitest'
import { parseInteractivePoints, sumPointValues } from './pointIntegers'

it('raw_2pow53_boundaries_before_conversion', () => {
  expect(parseInteractivePoints('9007199254740991')).toBe(9007199254740991)
  expect(parseInteractivePoints('00012')).toBe(12)
  expect(parseInteractivePoints('0')).toBe(0)
  for (const raw of ['9007199254740992','9007199254740993','18446744073709551615','-1','1.0','1e3',' 3','',null,9007199254740992]) {
    expect(parseInteractivePoints(raw)).toBeNull()
  }
})
it('notice_sum_above_safe_limit_exact', () => {
  expect(sumPointValues(['9007199254740991', 1, '18446744073709551615'])).toBe('18455751272964292607')
  expect(sumPointValues([])).toBe('0')
  expect(() => sumPointValues([9007199254740992])).toThrow()
})
