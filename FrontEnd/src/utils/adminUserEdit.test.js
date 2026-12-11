import { describe, it, expect } from 'vitest'
import { userEditRequests } from './adminUserEdit'

const original = { id: 7, name: 'Aina', email: 'a@x.my', total_points: 40, role: 'user',
  is_verified: true, demo_total_points: 0, account_status: 'active', created_at: '2026-11-01' }

describe('userEditRequests', () => {
  it('sends only the fields that changed (a name edit never sends role or points)', () => {
    expect(userEditRequests(original, { ...original, name: 'Aina Z' })).toEqual([{ name: 'Aina Z' }])
  })
  it('sends nothing when nothing changed', () => {
    expect(userEditRequests(original, { ...original })).toEqual([])
  })
  it('never sends read-only fields', () => {
    expect(userEditRequests(original, { ...original, created_at: 'x', id: 9, account_status: 'suspended' })).toEqual([])
  })
  it('never sends retired balance fields, including mixed profile/role edits', () => {
    expect(userEditRequests(original, { ...original, total_points: 0, role: 'demo', name: 'B' }))
      .toEqual([{ name: 'B' }, { role: 'demo' }])
    expect(userEditRequests(original, { ...original, total_points: 90, demo_total_points: 60 })).toEqual([])
  })
  it('a role-only change is one request', () => {
    expect(userEditRequests(original, { ...original, role: 'admin' })).toEqual([{ role: 'admin' }])
  })
  it('compares points as numbers', () => {
    expect(userEditRequests(original, { ...original, total_points: '40' })).toEqual([])
  })
})
