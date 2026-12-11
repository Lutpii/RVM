import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { effectScope, nextTick, ref } from 'vue'
import { useVoucherValidity } from './useVoucherValidity.js'

const START = Date.parse('2026-12-17T23:59:00Z')
let listeners
beforeEach(() => {
  vi.useFakeTimers(); vi.setSystemTime(START)
  listeners = { window: {}, document: {} }
  const target = name => ({
    addEventListener: (type, fn) => { listeners[name][type] = fn },
    removeEventListener: (type, fn) => { if (listeners[name][type] === fn) delete listeners[name][type] },
  })
  vi.stubGlobal('window', target('window'))
  vi.stubGlobal('document', { ...target('document'), visibilityState: 'visible' })
})
afterEach(() => { vi.useRealTimers(); vi.unstubAllGlobals() })

it('open_voucher_crosses_deadline_without_remount: the clock ticks at the nearest deadline', async () => {
  const rows = ref([{ expires_at: '2026-12-18T00:00:00Z' }, { expires_at: '2026-12-19T00:00:00Z' }, { expires_at: null }])
  const scope = effectScope()
  const { nowMs } = scope.run(() => useVoucherValidity(() => rows.value, async () => {}))
  expect(nowMs.value).toBe(START)
  vi.advanceTimersByTime(59_999)
  expect(nowMs.value).toBeLessThan(Date.parse('2026-12-18T00:00:00Z'))
  vi.advanceTimersByTime(1)
  expect(nowMs.value).toBe(Date.parse('2026-12-18T00:00:00Z'))
  // New rows reschedule.
  rows.value = [{ expires_at: '2026-12-18T00:00:30Z' }]
  await nextTick()
  vi.advanceTimersByTime(30_000)
  expect(nowMs.value).toBe(Date.parse('2026-12-18T00:00:30Z'))
  scope.stop()
})

it('voucher_reopen_focus_and_visibility_revalidate and discard stale replies', async () => {
  const replies = []
  const refresh = vi.fn(isCurrent => new Promise(resolve => replies.push({ isCurrent, resolve })))
  const scope = effectScope()
  const { nowMs } = scope.run(() => useVoucherValidity(() => [], refresh))
  vi.setSystemTime(START + 5000)
  listeners.window.focus()
  expect(nowMs.value).toBe(START + 5000)
  expect(refresh).toHaveBeenCalledTimes(1)
  document.visibilityState = 'hidden'
  listeners.document.visibilitychange()
  expect(refresh).toHaveBeenCalledTimes(1)
  document.visibilityState = 'visible'
  listeners.document.visibilitychange()
  listeners.window.pageshow()
  expect(refresh).toHaveBeenCalledTimes(3)
  // Only the newest request may apply its reply.
  expect(replies[0].isCurrent()).toBe(false)
  expect(replies[2].isCurrent()).toBe(true)
  scope.stop()
  expect(replies[2].isCurrent()).toBe(false)
})

it('disposes listeners and timers with its owner', () => {
  const scope = effectScope()
  scope.run(() => useVoucherValidity(() => [{ expires_at: '2026-12-18T00:00:00Z' }], async () => {}))
  expect(Object.keys(listeners.window).sort()).toEqual(['focus', 'pageshow'])
  scope.stop()
  expect(listeners.window).toEqual({})
  expect(listeners.document).toEqual({})
  expect(vi.getTimerCount()).toBe(0)
})

it('works without a browser window (server render)', () => {
  vi.stubGlobal('window', undefined); vi.stubGlobal('document', undefined)
  const scope = effectScope()
  const { nowMs, revalidate } = scope.run(() => useVoucherValidity(() => [], async () => {}))
  expect(typeof nowMs.value).toBe('number')
  expect(typeof revalidate).toBe('function')
  scope.stop()
})
