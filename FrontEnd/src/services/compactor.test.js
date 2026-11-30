import { beforeEach, expect, it, vi } from 'vitest'
import api from '@/services/api'
import { depositItem } from './compactor'
vi.mock('@/services/api', () => ({ default: { post: vi.fn() } }))
beforeEach(() => vi.resetAllMocks())
it('binds a session deposit to the server item', async () => {
  api.post.mockResolvedValue({ data: { accepted: true, job_id: 'job8' } })
  await depositItem('plastic', true, { sessionCode: 'S-8', itemId: 81 })
  expect(api.post).toHaveBeenCalledWith('/hardware/deposit', {
    material: 'plastic', allow_flush: true, session_code: 'S-8', item_id: 81,
  })
})
it.each([409, 503])('preserves deposit conflict/needs-check evidence (HTTP %i)', async status => {
  const data = { status: 'needs_check', code: 'deposit_already_started', item_id: 81 }
  api.post.mockRejectedValue({ response: { status, data } })
  expect(await depositItem('plastic', false, { sessionCode: 'S-8', itemId: 81 })).toEqual(data)
})
