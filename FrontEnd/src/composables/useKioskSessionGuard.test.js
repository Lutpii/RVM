import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { computed, createRenderer, nextTick, ref } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { useRvmStore } from '@/store/rvm'
import api, { setKioskToken } from '@/services/api'
import { useKioskSessionGuard, SESSION_ENDED_MS } from './useKioskSessionGuard'
import { IDLE_MS, IDLE_COUNTDOWN_MS } from './useIdleTimer'

vi.mock('@/services/api', () => ({ default: { get: vi.fn(), post: vi.fn() }, setKioskToken: vi.fn() }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => ({ user: null }) }))
const { replace } = vi.hoisted(() => ({ replace: vi.fn() }))
vi.mock('vue-router', () => ({ useRouter: () => ({ replace }) }))

// Mount real lifecycle hooks without a browser dependency. Guard, idle timer,
// session watcher and Pinia store all run unchanged; only HTTP/router are edges.
const renderer = createRenderer({
  createComment: () => ({}), insert: () => {}, remove: () => {},
  parentNode: () => null, nextSibling: () => null,
})
let app
beforeEach(() => {
  vi.useFakeTimers()
  vi.clearAllMocks()
  vi.stubGlobal('window', new EventTarget())
  vi.stubGlobal('sessionStorage', { getItem: () => null, setItem: vi.fn(), removeItem: vi.fn() })
  vi.stubGlobal('localStorage', { getItem: () => null, setItem: vi.fn(), removeItem: vi.fn() })
  api.get.mockResolvedValue({ data: { status: 'active' } })
})
afterEach(() => {
  app?.unmount()
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

function mountGuard(kind, step, guest = false) {
  const pinia = createPinia()
  setActivePinia(pinia)
  const rvm = useRvmStore()
  rvm.session = { session_code: 'GUARD-1' }
  rvm.currentStep = step
  rvm.isGuest = guest
  const endAction = vi.fn()
  let guard
  app = renderer.createApp({ setup() {
    guard = useKioskSessionGuard({ kind, step: computed(() => rvm.currentStep), gate: ref(true),
      isGuest: computed(() => rvm.isGuest), sessionCode: computed(() => rvm.session?.session_code),
      endAction, landingPath: () => '/kiosk/GUARD' })
    return () => null
  } })
  app.use(pinia).mount({})
  return { rvm, guard, endAction }
}

const terminalScreens = ['real', 'demo'].flatMap(kind =>
  ['receipt_rejected', 'receipt_limit', 'receipt_pending'].map(step => [kind, step]))

it.each(terminalScreens)('%s %s keeps guest idle expiry working', async (kind, step) => {
  const { guard, endAction } = mountGuard(kind, step, true)
  await vi.advanceTimersByTimeAsync(IDLE_MS)
  expect(guard.showOverlay.value).toBe(true)
  await vi.advanceTimersByTimeAsync(IDLE_COUNTDOWN_MS)
  expect(endAction).toHaveBeenCalledTimes(1)
  expect(api.get).not.toHaveBeenCalled()
})

it.each(terminalScreens)('%s %s observes phone session end and clears identity', async (kind, step) => {
  const { rvm, guard } = mountGuard(kind, step)
  api.get.mockResolvedValue({ data: { status: 'completed' } })
  await vi.advanceTimersByTimeAsync(5000)
  expect(guard.sessionEnded.value).toBe(true)
  await vi.advanceTimersByTimeAsync(SESSION_ENDED_MS)
  expect(rvm.session).toBeNull()
  expect(setKioskToken).toHaveBeenCalledWith(null)
  expect(replace).toHaveBeenCalledWith('/kiosk/GUARD')
})

it('pauses cleanup during an item operation and releases timers on unmount', async () => {
  const { rvm, endAction } = mountGuard('real', 'complete')
  rvm.currentStep = 'dropping'
  await nextTick()
  await vi.advanceTimersByTimeAsync(IDLE_MS + IDLE_COUNTDOWN_MS)
  expect(endAction).not.toHaveBeenCalled()
  expect(api.get).not.toHaveBeenCalled()
  app.unmount()
  app = null
  expect(vi.getTimerCount()).toBe(0)
})
