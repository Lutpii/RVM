import { describe, expect, it } from 'vitest'
import { resolveLegacyAccountView, wantsHistorySection } from './accountViews'

describe('legacy account links', () => {
  it.each([['redeem', '/cash-out'], ['history', {path:'/cash-out',query:{section:'history'}}], ['info', null], ['profile', null], [undefined, null]])('resolves %s', (view, target) => {
    expect(resolveLegacyAccountView(view)).toEqual(target)
  })
})

it('recognizes history section query',()=>{ expect(wantsHistorySection({section:'history'})).toBe(true); expect(wantsHistorySection({})).toBe(false) })
