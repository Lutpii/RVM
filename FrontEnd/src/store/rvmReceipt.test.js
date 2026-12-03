import { beforeEach, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import api from '@/services/api'
import { useRvmStore } from './rvm'

vi.mock('@/services/api', () => ({ default: { post: vi.fn(), get: vi.fn() } }))
vi.mock('@/services/compactor', () => ({ getHardwareState: vi.fn() }))
beforeEach(() => {
  vi.resetAllMocks()
  const data = new Map()
  const storage = { getItem: k => data.get(k) ?? null, setItem: (k, v) => data.set(k, v), removeItem: k => data.delete(k) }
  vi.stubGlobal('sessionStorage', storage)
  vi.stubGlobal('localStorage', storage)
  setActivePinia(createPinia())
})

it('demo receipts update only the DEMO session balance, never its frozen real total', async () => {
  const rvm = useRvmStore()
  rvm.session = { session_code: 'D-8', credit_currency: 'demo', current_points: 25 }
  api.post.mockResolvedValue({ data: { success: true, item_id: 81, transaction_id: 9,
    status: 'credited', credited_points: 0, simulated_points: 0, demo_credited_points: 5,
    credit_currency: 'demo', total_points: 900, demo_total_points: 30, code: 'item_simulated' } })
  await rvm.processStep('complete', { item_id: 81 })
  expect(rvm.session.current_points).toBe(30)
  expect(rvm.localSummary.points_earned).toBe(5)
})

it('session and summary project DEMO snapshots without using the real wallet', async () => {
  const rvm = useRvmStore()
  const session = { session_code: 'D-8', credit_currency: 'demo', start_points: 900,
    end_points: 900, current_points: 900, points_earned: 0,
    demo_start_points: 25, demo_end_points: 30, demo_points_earned: 5 }
  rvm.setSession(session)
  expect(rvm.session.start_points).toBe(25)
  expect(rvm.session.current_points).toBe(30)
  api.get.mockResolvedValue({data:{success:true,summary:session}})
  const result=await rvm.getSummary()
  expect(result.summary.end_points).toBe(30)
  expect(result.summary.points_earned).toBe(5)
})

it.each([false, true])('carries capture identity through member/guest classification and completion (guest=%s)', async guest => {
  const rvm = useRvmStore()
  rvm.session = { session_code: 'S-8' }
  rvm.isGuest = guest
  rvm.guestSessionIsReal = guest
  const captured = { success: true, item_id: 81, image_path: 'captures/server.jpg' }
  const classified = { success: true, item_id: 81, material: 'plastic', accepted: true, quoted_points: 5 }
  const receipt = { success: true, item_id: 81, transaction_id: 9, status: 'credited',
    credited_points: 0, simulated_points: 5, total_points: 20, code: 'item_simulated' }
  api.post.mockResolvedValueOnce({ data: captured }).mockResolvedValueOnce({ data: classified })
    .mockResolvedValueOnce({ data: receipt })
  await rvm.processStep('capture')
  await rvm.processStep('classify')
  expect(api.post).toHaveBeenNthCalledWith(2, guest ? '/hardware/classify' : '/transactions/classify',
    expect.objectContaining({ session_code: 'S-8', item_id: 81 }))
  expect(await rvm.processStep('complete')).toEqual(receipt)
  expect(api.post).toHaveBeenLastCalledWith(guest ? '/hardware/session/complete' : '/transactions/complete',
    expect.objectContaining({ session_code: 'S-8', item_id: 81 }))
  expect(rvm.currentTransaction).toEqual(receipt)
  expect(rvm.session.current_points).toBe(20)
})

it('guest classification failure rejects and never returns a mock', async () => {
  const rvm = useRvmStore()
  rvm.isGuest = true
  rvm.guestSessionIsReal = true
  rvm.session = { session_code: 'G-8' }
  api.post.mockRejectedValue(new Error('offline'))
  await expect(rvm.processStep('classify', { item_id: 81 })).rejects.toThrow()
})

it('failed guest start never fabricates an active session', async () => {
  api.post.mockRejectedValue(new Error('offline'))
  const rvm = useRvmStore()
  await expect(rvm.startGuestSession('RVM-A', { id: 1 })).rejects.toThrow()
  expect(rvm.session).toBeNull()
  expect(rvm.guestSessionIsReal).toBe(false)
})

it('guest weigh returns its server quote without completing or sorting an item', async () => {
  const rvm = useRvmStore()
  rvm.isGuest = true
  rvm.guestSessionIsReal = true
  rvm.session = { session_code: 'G-8' }
  api.post.mockResolvedValueOnce({ data: { success: true, item_id: 81 } })
    .mockResolvedValueOnce({ data: { success: true, item_id: 81, accepted: true, material: 'plastic', quoted_points: 0, weight_grams: 0 } })
  await rvm.processStep('capture')
  await rvm.processStep('classify')
  expect(await rvm.processStep('weigh')).toMatchObject({ quoted_points: 0 })
  expect(await rvm.processStep('weigh')).not.toHaveProperty('weight_grams')
  expect(api.post).toHaveBeenCalledTimes(2)
  expect(rvm.localSummary.transactions).toEqual([])
})

it('receipt replay is tallied once and a pending response adds nothing', () => {
  const rvm = useRvmStore()
  const receipt = { success: true, item_id: 81, status: 'credited', transaction_id: 9,
    credited_points: 0, simulated_points: 5, total_points: 20, code: 'item_simulated', material: 'plastic' }
  rvm.recordReceipt(receipt)
  rvm.recordReceipt(receipt)
  rvm.recordReceipt({ item_id: 82, status: 'needs_check' })
  expect(rvm.localSummary.transactions).toHaveLength(1)
  expect(rvm.localSummary.points_earned).toBe(0)
  expect(rvm.localSummary.transactions[0]).toMatchObject({ item_id: 81, points_earned: 0, simulated_points: 5 })
})

it('a saved limit receipt counts the deposited item with zero earned points', () => {
  const rvm = useRvmStore()
  rvm.recordReceipt({ success: true, item_id: 81, transaction_id: 9, status: 'credited',
    credited_points: 0, simulated_points: 0, total_points: 100, limit_reached: true,
    material: 'plastic', carbon_saved: 0.012, code: 'session_limit_reached' })
  expect(rvm.localSummary.total_items).toBe(1)
  expect(rvm.localSummary.points_earned).toBe(0)
  expect(rvm.localSummary.transactions[0]).toMatchObject({ is_valid: true, carbon_saved: 0.012 })
})

it('reload preserves in-flight item identity and stored zero receipt totals', async () => {
  const rvm = useRvmStore()
  rvm.session = { session_code: 'S-8', current_points: 0 }
  rvm.guestMachineCode = 'RVM-A'
  api.post.mockResolvedValue({ data: { success: true, item_id: 81, image_path: null } })
  await rvm.processStep('capture')
  await nextTick()
  setActivePinia(createPinia())
  const fresh = useRvmStore()
  expect(fresh.restoreKioskSession('RVM-A')).toBe(true)
  expect(fresh.currentItem.item_id).toBe(81)
  expect(fresh.session.current_points).toBe(0)
})

it('restoration discards pre-rollout local earnings without a server receipt', () => {
  sessionStorage.setItem('rvm_kiosk_state', JSON.stringify({ machineCode: 'RVM-A',
    session: { session_code: 'S-8', start_points: 100 }, currentStep: 'complete',
    currentTransaction: { points_earned: 20 },
    localSummary: { start_points: 100, points_earned: 20, total_items: 1,
      transactions: [{ material: 'plastic', points_earned: 20, is_valid: true }] },
  }))
  const rvm = useRvmStore()
  expect(rvm.restoreKioskSession('RVM-A')).toBe(true)
  expect(rvm.localSummary.points_earned).toBe(0)
  expect(rvm.localSummary.transactions).toEqual([])
})

it('drops a response from a session that was replaced while the request was in flight', async () => {
  const rvm = useRvmStore()
  rvm.session = { session_code: 'S-8' }
  let finish
  api.post.mockReturnValue(new Promise(resolve => { finish = resolve }))
  const request = rvm.processStep('capture')
  rvm.resetSession()
  rvm.session = { session_code: 'S-9' }
  finish({ data: { success: true, item_id: 81 } })
  await expect(request).rejects.toThrow()
  expect(rvm.currentItem).toBeNull()
  expect(rvm.currentTransaction).toBeNull()
})

it('a late guest-start response cannot replace a newer session', async () => {
  const rvm = useRvmStore()
  let finish
  api.post.mockReturnValue(new Promise(resolve => { finish = resolve }))
  const starting = rvm.startGuestSession('RVM-A', { id: 1 })
  rvm.session = { session_code: 'S-new' }
  finish({ data: { success: true, session_code: 'G-old' } })
  await expect(starting).rejects.toThrow()
  expect(rvm.session.session_code).toBe('S-new')
  expect(rvm.isGuest).toBe(false)
})


it('local completion projections omit legacy weight keys and aliases', () => {
  const rvm = useRvmStore()
  rvm.session = { session_code: 'S-15' }
  rvm.recordReceipt({ success: true, item_id: 150, transaction_id: 15, status: 'credited',
    material: 'plastic', credited_points: 5, weight_grams: 23, weight: 23, carbon_saved: 0.012 })
  expect(rvm.localSummary.transactions[0]).not.toHaveProperty('weight')
  expect(rvm.localSummary.transactions[0]).not.toHaveProperty('weight_grams')
  expect(rvm.localSummary.transactions[0]).toMatchObject({ material: 'plastic', points_earned: 5, carbon_saved: 0.012 })
})


it('restored cached quotes and receipts omit weights without losing item identity or credit', () => {
  sessionStorage.setItem('rvm_kiosk_state', JSON.stringify({ machineCode: 'RVM-A',
    session: { session_code: 'S-15' }, currentItem: { item_id: 15, material: 'plastic', quoted_points: 5, weight_grams: 23 },
    currentTransaction: { item_id: 15, transaction_id: 25, credited_points: 5, weight: 23 },
    localSummary: { transactions: [{ success: true, status: 'credited', item_id: 15, transaction_id: 25,
      material: 'plastic', credited_points: 5, weight_grams: 23 }] } }))
  const rvm = useRvmStore()
  expect(rvm.restoreKioskSession('RVM-A')).toBe(true)
  expect(rvm.currentItem).not.toHaveProperty('weight_grams')
  expect(rvm.currentItem).toMatchObject({ item_id: 15, quoted_points: 5 })
  expect(rvm.currentTransaction).not.toHaveProperty('weight')
  expect(rvm.localSummary.transactions[0]).not.toHaveProperty('weight_grams')
  expect(rvm.localSummary.points_earned).toBe(5)
})

it('cached legacy member/guest quote responses are projected without weight', async () => {
  const rvm = useRvmStore()
  rvm.session = { session_code: 'S-15' }
  api.post.mockResolvedValue({ data: { success: true, item_id: 15, material: 'plastic', accepted: true,
    quoted_points: 5, weight_grams: 23, weight: 23 } })
  const result = await rvm.processStep('classify', { item_id: 15 })
  expect(result).not.toHaveProperty('weight_grams')
  expect(rvm.currentItem).not.toHaveProperty('weight')
  rvm.isGuest = true
  expect(await rvm.processStep('weigh')).toMatchObject({ item_id: 15, quoted_points: 5 })
  expect(await rvm.processStep('weigh')).not.toHaveProperty('weight_grams')
})
