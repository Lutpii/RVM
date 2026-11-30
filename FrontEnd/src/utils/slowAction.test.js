import { it, expect, vi, afterEach } from 'vitest'
import { trackSlow } from './slowAction'
afterEach(() => vi.useRealTimers())
it('fast success never shows the hint', async () => {
  vi.useFakeTimers(); const hint=vi.fn(); const p=trackSlow(new Promise(r=>setTimeout(()=>r('ok'),2000)),hint)
  await vi.advanceTimersByTimeAsync(2000); expect(await p).toBe('ok'); await vi.advanceTimersByTimeAsync(20000); expect(hint).not.toHaveBeenCalled()
})
it('fast failure never shows the hint later', async () => {
  vi.useFakeTimers(); const hint=vi.fn(); const error=new Error('network'); const p=trackSlow(new Promise((_,r)=>setTimeout(()=>r(error),1000)),hint)
  const assertion=expect(p).rejects.toBe(error); await vi.advanceTimersByTimeAsync(1000); await assertion
  await vi.advanceTimersByTimeAsync(20000); expect(hint).not.toHaveBeenCalled()
})
it('slow request shows then hides the hint', async () => {
  vi.useFakeTimers(); const hint=vi.fn(); const p=trackSlow(new Promise(r=>setTimeout(()=>r(12),12000)),hint)
  await vi.advanceTimersByTimeAsync(8000); expect(hint.mock.calls).toEqual([[true]])
  await vi.advanceTimersByTimeAsync(4000); expect(await p).toBe(12); expect(hint.mock.calls).toEqual([[true],[false]])
})
