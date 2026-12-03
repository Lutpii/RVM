import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { startHeartbeat } from './heartbeat.js'

const flush = () => new Promise((r) => setTimeout(r, 0))

describe('startHeartbeat', () => {
  beforeEach(() => vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval'] }))
  afterEach(() => vi.useRealTimers())

  it('posts immediately and then every interval', async () => {
    const post = vi.fn().mockResolvedValue({})
    const stop = startHeartbeat({ post, getState: async () => ({ profile: 'legacy' }), intervalMs: 1000 })
    await flush()
    expect(post).toHaveBeenCalledTimes(1)
    vi.advanceTimersByTime(2000)
    await flush()
    expect(post).toHaveBeenCalledTimes(3)
    stop()
  })

  it('reports a fault from a 2bin state with fault set', async () => {
    const post = vi.fn().mockResolvedValue({})
    const stop = startHeartbeat({ post, getState: async () => ({ profile: '2bin', fault: 'flap_jam' }), intervalMs: 1000 })
    await flush()
    expect(post).toHaveBeenCalledWith('/hardware/heartbeat', { fault: true, fault_reason: 'flap_jam' })
    stop()
  })

  it.each([null, undefined])('unknown_state_sends_null for %s', async (state) => {
    const post = vi.fn().mockResolvedValue({})
    const stop = startHeartbeat({ post, getState: async () => state, intervalMs: 1000 })
    await flush()
    expect(post).toHaveBeenCalledWith('/hardware/heartbeat', { fault: null, fault_reason: null })
    stop()
  })

  it('unknown_state_sends_null when getState rejects', async () => {
    const post = vi.fn().mockResolvedValue({})
    const stop = startHeartbeat({ post, getState: async () => { throw new Error('offline') } })
    await flush()
    expect(post).toHaveBeenCalledWith('/hardware/heartbeat', { fault: null, fault_reason: null })
    stop()
  })

  it.each([{ profile: '2bin', fault: null }, { profile: 'legacy' }])('known healthy state sends false: %j', async (state) => {
    const post = vi.fn().mockResolvedValue({})
    const stop = startHeartbeat({ post, getState: async () => state })
    await flush()
    expect(post).toHaveBeenCalledWith('/hardware/heartbeat', { fault: false, fault_reason: null })
    stop()
  })

  it.each([
    [{ reason: 'flap_jam', message: 'Check flap' }, 'flap_jam'],
    [{ message: 'Check flap' }, 'Check flap'],
    [{ code: 'jam', stage: 2 }, '{"code":"jam","stage":2}'],
  ])('structured_reason_preserved: %j', async (fault, reason) => {
    const post = vi.fn().mockResolvedValue({})
    const stop = startHeartbeat({ post, getState: async () => ({ profile: '2bin', fault }) })
    await flush()
    expect(post).toHaveBeenCalledWith('/hardware/heartbeat', { fault: true, fault_reason: reason })
    stop()
  })

  it('structured_reason_preserved safely handles circular faults', async () => {
    const fault = {}
    fault.self = fault
    const post = vi.fn().mockResolvedValue({})
    const stop = startHeartbeat({ post, getState: async () => ({ profile: '2bin', fault }) })
    await flush()
    expect(post).toHaveBeenCalledWith('/hardware/heartbeat', { fault: true, fault_reason: 'Unknown hardware fault' })
    stop()
  })

  it('bounds fault reasons to the backend limit', async () => {
    const post = vi.fn().mockResolvedValue({})
    const stop = startHeartbeat({ post, getState: async () => ({ profile: '2bin', fault: { reason: 'x'.repeat(300) } }) })
    await flush()
    expect(post).toHaveBeenCalledWith('/hardware/heartbeat', { fault: true, fault_reason: 'x'.repeat(255) })
    stop()
  })

  it('keeps ticking when post or getState rejects', async () => {
    const post = vi.fn().mockRejectedValue(new Error('offline'))
    const getState = vi.fn().mockRejectedValueOnce(new Error('boom')).mockResolvedValue(null)
    const stop = startHeartbeat({ post, getState, intervalMs: 1000 })
    await flush()
    vi.advanceTimersByTime(1000)
    await flush()
    expect(getState).toHaveBeenCalledTimes(2)
    expect(post).toHaveBeenCalled()
    stop()
  })

  it('stop() clears the timer', async () => {
    const post = vi.fn().mockResolvedValue({})
    const stop = startHeartbeat({ post, getState: async () => null, intervalMs: 1000 })
    await flush()
    stop()
    vi.advanceTimersByTime(5000)
    await flush()
    expect(post).toHaveBeenCalledTimes(1)
  })
})
