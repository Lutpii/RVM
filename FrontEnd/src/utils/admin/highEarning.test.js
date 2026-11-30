import { describe, expect, it } from 'vitest'
import { createI18n } from 'vue-i18n'
import { messages } from '@/locales'
import { highEarningLabel } from './highEarning'

describe('highEarningLabel', () => {
  const t = createI18n({ legacy: false, locale: 'en', messages }).global.t
  it('returns null under the threshold', () => {
    expect(highEarningLabel({ high_earning: false, earned_points_7d: 999 }, t)).toBeNull()
    expect(highEarningLabel({}, t)).toBeNull()
    expect(highEarningLabel(null, t)).toBeNull()
  })
  it('returns localized text with points', () => {
    expect(highEarningLabel({ high_earning: true, earned_points_7d: 1200 }, t))
      .toBe('High earning: 1200 points in 7 days')
  })
  it('uses the server flag rather than a client threshold', () => {
    expect(highEarningLabel({ high_earning: false, earned_points_7d: 9000 }, t)).toBeNull()
    expect(highEarningLabel({ high_earning: true, earned_points_7d: 10 }, t))
      .toBe('High earning: 10 points in 7 days')
  })
  it.each(['my', 'id'])('translates the badge in %s', (locale) => {
    const translate = createI18n({ legacy: false, locale, fallbackLocale: false, messages }).global.t
    const text = highEarningLabel({ high_earning: true, earned_points_7d: 1200 }, translate)
    expect(text).toContain('1200')
    expect(text).not.toContain('High earning')
    expect(text).not.toContain('adminUi.')
  })
})
