import { describe, it, expect } from 'vitest'
import { machineCards } from './machineCards.js'
describe('station card translations', () => {
  for (const locale of ['en', 'my', 'id']) {
    it(`provides matching keys and interpolation parameters in ${locale}`, () => {
      expect(Object.keys(machineCards[locale]).sort()).toEqual(Object.keys(machineCards.en).sort())
      for (const [key, english] of Object.entries(machineCards.en)) {
        expect(machineCards[locale][key].trim()).not.toBe('')
        const params = (text) => [...text.matchAll(/\{(\w+)\}/g)].map((match) => match[1]).sort()
        expect(params(machineCards[locale][key])).toEqual(params(english))
      }
    })
  }
})
