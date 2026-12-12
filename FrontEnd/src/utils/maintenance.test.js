import { describe, expect, it } from 'vitest'
import { isMaintenance, maintenanceText } from './maintenance.js'
import { LANGUAGES } from '../composables/useLanguage.js'
import { messages } from '../locales/index.js'

describe('isMaintenance', () => {
  it('blocks production builds while the switch is on', () => {
    expect(isMaintenance({ PROD: true }, true)).toBe(true)
  })

  it('lets production builds through once the switch is off', () => {
    expect(isMaintenance({ PROD: true }, false)).toBe(false)
  })

  it('never blocks local dev unless previewing', () => {
    expect(isMaintenance({ PROD: false }, true)).toBe(false)
    expect(isMaintenance({ PROD: false, VITE_MAINTENANCE_PREVIEW: 'true' }, false)).toBe(true)
  })

  it('lets one deploy opt out with VITE_MAINTENANCE_MODE=false', () => {
    expect(isMaintenance({ PROD: true, VITE_MAINTENANCE_MODE: 'false' }, true)).toBe(false)
  })
})

describe('maintenanceText', () => {
  it('shows Tamil maintenance and account reassurance text', () => {
    expect(maintenanceText.ta?.title).toBe('பராமரிப்பில் உள்ளது')
    expect(maintenanceText.ta?.safe).toBe('உங்கள் கணக்கும் புள்ளிகளும் பாதுகாப்பாக உள்ளன.')
  })
  it('provides translated maintenance text for every registered interface locale', () => {
    for (const locale of Object.keys(messages)) {
      expect(Object.keys(maintenanceText[locale] || {}).sort(), locale).toEqual(['body', 'safe', 'tab', 'title'])
    }
  })
  it('has current messages or an English fallback for each app language until Task 20', () => {
    for (const { code } of LANGUAGES) {
      expect(Object.keys(maintenanceText[code] || maintenanceText.en).sort()).toEqual(['body', 'safe', 'tab', 'title'])
    }
  })
})
