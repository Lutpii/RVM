import { describe, it, expect, vi } from 'vitest'
import { leaveKioskFlow, createIdentityGuard, oneIdentityHeaders } from './authIdentity'

describe('security #10: one identity per request', () => {
  it('leaving kiosk flow clears kiosk token before browser rehydrate', () => {
    const calls = []
    leaveKioskFlow({ clearKioskToken: () => calls.push('clear'), rehydrate: () => calls.push('rehydrate') })
    expect(calls).toEqual(['clear', 'rehydrate'])
  })

  it('stale fetchMe result after identity switch is dropped', () => {
    const guard = createIdentityGuard()
    const ticket = guard.current()
    guard.bump() // e.g. kiosk scan, logout or login happened while /auth/me was in flight
    expect(guard.isCurrent(ticket)).toBe(false)
    expect(guard.isCurrent(guard.current())).toBe(true)
  })

  it('requests never carry both kiosk header and bearer', () => {
    const both = { 'X-Kiosk-Token': 'k', Authorization: 'Bearer b', 'X-App-Locale': 'en' }
    expect(oneIdentityHeaders({ ...both }, true)).toEqual({ 'X-Kiosk-Token': 'k', 'X-App-Locale': 'en' })
    expect(oneIdentityHeaders({ ...both }, false)).toEqual({ Authorization: 'Bearer b', 'X-App-Locale': 'en' })
  })

  it('leaves a single identity untouched', () => {
    expect(oneIdentityHeaders({ Authorization: 'Bearer b' }, false)).toEqual({ Authorization: 'Bearer b' })
    expect(oneIdentityHeaders({ 'X-Kiosk-Token': 'k' }, true)).toEqual({ 'X-Kiosk-Token': 'k' })
  })

  it('works with axios header objects that expose delete', () => {
    const headers = { 'X-Kiosk-Token': 'k', Authorization: 'Bearer b', delete: vi.fn(function (name) { delete this[name] }) }
    oneIdentityHeaders(headers, true)
    expect(headers.delete).toHaveBeenCalledWith('Authorization')
  })
})
