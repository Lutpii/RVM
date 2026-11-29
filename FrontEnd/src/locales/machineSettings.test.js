import { describe, it, expect } from 'vitest'
import { machineSettings } from './machineSettings.js'
describe('settings panel translations', () => {
  for (const locale of ['en', 'my', 'id']) {
    it(`provides matching keys and interpolation parameters in ${locale}`, () => {
      expect(Object.keys(machineSettings[locale]).sort()).toEqual(Object.keys(machineSettings.en).sort())
      for (const [key, english] of Object.entries(machineSettings.en)) {
        expect(machineSettings[locale][key].trim()).not.toBe('')
        const params = (text) => [...text.matchAll(/\{(\w+)\}/g)].map((match) => match[1]).sort()
        expect(params(machineSettings[locale][key])).toEqual(params(english))
      }
    })
  }
})
