import { afterEach, expect, it } from 'vitest'
import { isKioskMode, setKioskToken } from './api'

afterEach(() => setKioskToken(null))
it('exposes the active kiosk token mode for cash-out guards', () => {
  setKioskToken('test-token')
  expect(isKioskMode()).toBe(true)
  setKioskToken(null)
  expect(isKioskMode()).toBe(false)
})
