import { afterEach, describe, expect, it, vi } from 'vitest'
import { createToast } from './toast'

afterEach(() => vi.useRealTimers())
describe('app toast', () => {
  it('keeps a message visible for four seconds', () => {
    vi.useFakeTimers()
    const toast = createToast()
    toast.showToast('Saved')
    expect(toast.toastState.value).toEqual({ show: true, message: 'Saved', type: 'success' })
    vi.advanceTimersByTime(3999)
    expect(toast.toastState.value.show).toBe(true)
    vi.advanceTimersByTime(1)
    expect(toast.toastState.value.show).toBe(false)
  })
  it('restarts the timer for a replacement message', () => {
    vi.useFakeTimers()
    const toast = createToast()
    toast.showToast('Saved')
    vi.advanceTimersByTime(3000)
    toast.showToast('Failed', 'error')
    vi.advanceTimersByTime(1000)
    expect(toast.toastState.value).toEqual({ show: true, message: 'Failed', type: 'error' })
    vi.advanceTimersByTime(3000)
    expect(toast.toastState.value.show).toBe(false)
  })
  it('dismisses immediately and cancels the timer', () => {
    vi.useFakeTimers()
    const toast = createToast()
    toast.showToast('Saved')
    toast.hideToast()
    expect(toast.toastState.value.show).toBe(false)
    expect(vi.getTimerCount()).toBe(0)
  })
})
