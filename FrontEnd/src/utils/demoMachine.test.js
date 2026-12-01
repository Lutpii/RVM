import { describe, it, expect, vi, beforeEach } from 'vitest'

vi.mock('@/services/api', () => ({ default: { get: vi.fn() } }))
import api from '@/services/api'
import { isDemoMachine } from './demoMachine'

const resp = (machine) => ({ data: { id: 1, status: 'active', ...machine } })

describe('isDemoMachine', () => {
  beforeEach(() => { vi.clearAllMocks() })

  it('true when the machine has is_demo === true', async () => {
    api.get.mockResolvedValue(resp({ machine_code: 'RVM-DEMO', is_demo: true }))
    expect(await isDemoMachine('RVM-DEMO')).toBe(true)
    expect(api.get).toHaveBeenCalledExactlyOnceWith('/kiosk/machines/RVM-DEMO')
  })
  it('false when is_demo is false', async () => {
    api.get.mockResolvedValue(resp({ machine_code: 'RVM-001', is_demo: false }))
    expect(await isDemoMachine('RVM-001')).toBe(false)
  })
  it('false when the machine is not found', async () => {
    api.get.mockResolvedValue(resp({ machine_code: 'A', is_demo: true }))
    expect(await isDemoMachine('B')).toBe(false)
  })
  it('false when the request fails', async () => {
    api.get.mockRejectedValue(new Error('network'))
    expect(await isDemoMachine('RVM-DEMO')).toBe(false)
  })
  it.each(['maintenance', 'inactive'])('false for a %s machine', async status => {
    api.get.mockResolvedValue(resp({ machine_code: 'RVM-DEMO', is_demo: true, status }))
    expect(await isDemoMachine('RVM-DEMO')).toBe(false)
  })
  it('encodes the machine code without using discovery', async () => {
    api.get.mockResolvedValue(resp({ machine_code: 'RVM A', is_demo: true }))
    expect(await isDemoMachine('RVM A')).toBe(true)
    expect(api.get).toHaveBeenCalledExactlyOnceWith('/kiosk/machines/RVM%20A')
  })
  it.each([1, 'true', null])('refuses a non-boolean demo flag %s', async is_demo => {
    api.get.mockResolvedValue(resp({ machine_code: 'RVM-A', is_demo }))
    expect(await isDemoMachine('RVM-A')).toBe(false)
  })
})
