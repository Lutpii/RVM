import { describe, it, expect, vi, afterEach } from 'vitest'
import { createIdleClock, IDLE_TIMEOUT_MS } from './idleClock'
const minute = 60000
function setup() {
  vi.useFakeTimers(); vi.setSystemTime(10000000)
  let last = Date.now()
  const writeLast = vi.fn(ts => { last = ts })
  const onExpire = vi.fn()
  const clock = createIdleClock({ timeoutMs: IDLE_TIMEOUT_MS, readLast: () => last, writeLast, onExpire })
  clock.start()
  return {clock, writeLast, onExpire, otherTab: () => { last = Date.now() }, removeLast: () => { last = null }}
}
afterEach(() => vi.useRealTimers())
describe('idle clock', () => {
  it('missing shared timestamp expires on resume without recreating activity', () => {
    const {clock, removeLast, onExpire, writeLast} = setup()
    removeLast(); clock.resume()
    expect(onExpire).toHaveBeenCalledTimes(1)
    expect(onExpire).toHaveBeenCalledWith(true)
    expect(writeLast).not.toHaveBeenCalled()
  })
  it('missing shared timestamp expires when the timer fires', () => {
    const {removeLast, onExpire} = setup()
    removeLast(); vi.advanceTimersByTime(IDLE_TIMEOUT_MS)
    expect(onExpire).toHaveBeenCalledTimes(1)
    expect(vi.getTimerCount()).toBe(0)
  })
  it.each(['activity', 'resume'])('%s after 31 min expires instead of resetting', action => {
    const {clock, writeLast, onExpire} = setup(); const writes = writeLast.mock.calls.length
    vi.setSystemTime(Date.now() + 31 * minute); clock[action]()
    expect(onExpire).toHaveBeenCalledTimes(1); expect(writeLast).toHaveBeenCalledTimes(writes)
  })
  it('activity within the window resets the clock', () => {
    const {clock, writeLast, onExpire} = setup()
    vi.advanceTimersByTime(10 * minute); clock.activity(); expect(writeLast).toHaveBeenLastCalledWith(Date.now())
    vi.advanceTimersByTime(29 * minute); expect(onExpire).not.toHaveBeenCalled()
    vi.advanceTimersByTime(minute + 1); expect(onExpire).toHaveBeenCalledTimes(1)
  })
  it('another tab activity keeps this tab alive', () => {
    const {clock, otherTab, onExpire} = setup()
    vi.advanceTimersByTime(25 * minute); otherTab(); vi.advanceTimersByTime(6 * minute); clock.resume()
    expect(onExpire).not.toHaveBeenCalled(); vi.advanceTimersByTime(24 * minute + 1); expect(onExpire).toHaveBeenCalledTimes(1)
  })
  it('stop cancels pending expiry', () => { const {clock, onExpire} = setup(); clock.stop(); vi.advanceTimersByTime(31*minute); clock.resume(); clock.activity(); expect(onExpire).not.toHaveBeenCalled() })
  it('expires at most once', () => { const {clock, onExpire} = setup(); vi.advanceTimersByTime(31*minute); clock.activity(); clock.resume(); expect(onExpire).toHaveBeenCalledTimes(1) })
})
