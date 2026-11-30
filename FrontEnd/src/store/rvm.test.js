import { describe, it, expect, vi, beforeEach } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'

vi.mock('@/services/api', () => ({
  default: { post: vi.fn(() => Promise.resolve({ data: {} })), get: vi.fn() },
}))
vi.mock('@/services/compactor', () => ({ getHardwareState: vi.fn() }))

import api from '@/services/api'
import { getHardwareState } from '@/services/compactor'
import { useRvmStore } from './rvm.js'

describe('rvm store hardware profile', () => {
  beforeEach(() => {
    const mem = new Map()
    vi.stubGlobal('localStorage', {
      getItem: (k) => (mem.has(k) ? mem.get(k) : null),
      setItem: (k, v) => mem.set(k, String(v)),
      removeItem: (k) => mem.delete(k),
    })
    setActivePinia(createPinia())
    vi.clearAllMocks()
  })

  it('keeps the last known profile while the service is unavailable', async () => {
    const rvm = useRvmStore()
    getHardwareState.mockResolvedValue({ profile: '2bin' })
    await rvm.detectHardwareProfile()
    for (const answer of [{ profile: 'unavailable' }, null]) {
      getHardwareState.mockResolvedValue(answer)
      expect(await rvm.detectHardwareProfile()).toBe('2bin')
    }
  })

  it('remembers the profile across page loads', async () => {
    getHardwareState.mockResolvedValue({ profile: '2bin' })
    await useRvmStore().detectHardwareProfile()
    setActivePinia(createPinia())
    getHardwareState.mockResolvedValue(null)
    const fresh = useRvmStore()
    expect(fresh.hardwareProfile).toBe('2bin')
    expect(await fresh.detectHardwareProfile()).toBe('2bin')
  })

  it('stays 2bin after a session reset', async () => {
    getHardwareState.mockResolvedValue({ profile: '2bin' })
    const rvm = useRvmStore()
    await rvm.detectHardwareProfile()
    rvm.resetSession()
    expect(rvm.hardwareProfile).toBe('2bin')
  })

  it('detects the 2-bin compactor', async () => {
    getHardwareState.mockResolvedValue({ profile: '2bin', chamber_material: null })
    const rvm = useRvmStore()
    expect(rvm.hardwareProfile).toBe('legacy')
    expect(await rvm.detectHardwareProfile()).toBe('2bin')
    expect(rvm.hardwareProfile).toBe('2bin')
  })

  it('falls back to legacy for the 4-bin service or no service', async () => {
    const rvm = useRvmStore()
    for (const answer of [{ profile: 'legacy' }, null]) {
      getHardwareState.mockResolvedValue(answer)
      expect(await rvm.detectHardwareProfile()).toBe('legacy')
    }
  })

  it('does not call /hardware/sort for guests on the 2-bin machine', async () => {
    getHardwareState.mockResolvedValue({ profile: '2bin' })
    const rvm = useRvmStore()
    rvm.isGuest = true
    rvm.guestSessionIsReal = true
    rvm.session = { session_code: 'G-8' }
    rvm.currentItem = { item_id: 81 }
    await rvm.detectHardwareProfile()
    await rvm.processStep('complete')
    expect(api.post).not.toHaveBeenCalledWith('/hardware/sort', expect.anything())
    expect(api.post).toHaveBeenCalledWith('/hardware/session/complete', { session_code: 'G-8', item_id: 81 })
  })

  it('propagates a guest classification error without inventing a mock result', async () => {
    api.post.mockRejectedValueOnce(new Error('network down'))
    const rvm = useRvmStore()
    rvm.isGuest = true
    rvm.guestSessionIsReal = true
    rvm.session = { session_code: 'G-8' }
    rvm.currentItem = { item_id: 81 }
    await expect(rvm.processStep('classify')).rejects.toThrow('network down')
    expect(rvm.localSummary.transactions).toEqual([])
  })

  it('legacy guests complete their stored item and leave sorting to the server', async () => {
    const rvm = useRvmStore()
    rvm.isGuest = true
    rvm.guestSessionIsReal = true
    rvm.session = { session_code: 'G-8' }
    rvm.currentItem = { item_id: 81 }
    await rvm.processStep('complete')
    expect(api.post).toHaveBeenCalledWith('/hardware/session/complete', { session_code: 'G-8', item_id: 81 })
    expect(api.post).not.toHaveBeenCalledWith('/hardware/sort', expect.anything())
  })
})
