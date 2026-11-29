import { describe, expect, it } from 'vitest'
import { resolveLegacyAccountView } from './accountViews'

describe('legacy account links', () => {
  it.each([['redeem', '/cash-out'], ['history', '/cash-out'], ['info', null], ['profile', null], [undefined, null]])('resolves %s', (view, target) => {
    expect(resolveLegacyAccountView(view)).toBe(target)
  })
})
