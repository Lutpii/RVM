import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { createSSRApp, nextTick, ref } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { messages } from '@/locales'
import { useRvmStore } from '@/store/rvm'
import api from '@/services/api'
import RvmSessionView from './RvmSessionView.vue'
import DemoKioskSessionView from './DemoKioskSessionView.vue'
import KioskQrView from './KioskQrView.vue'
import SessionSummaryView from './SessionSummaryView.vue'
import '@/test-utils/materialIcon'
import { depositItem, getHardwareState } from '@/services/compactor'

vi.mock('@/services/api', () => ({ default: { post: vi.fn(), get: vi.fn() }, setKioskToken: vi.fn() }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => ({ user: null, displayBalance: 0, updatePoints: vi.fn() }) }))
const { push } = vi.hoisted(() => ({ push: vi.fn() }))
const { mountedHooks, unmountHooks } = vi.hoisted(() => ({ mountedHooks: [], unmountHooks: [] }))
// SSR intentionally skips mounted hooks. Capture them to exercise the real
// summary loader explicitly without introducing a browser or a test-only API.
vi.mock('vue', async importOriginal => {
  const vue = await importOriginal()
  return { ...vue,
    onMounted: hook => { mountedHooks.push(hook); vue.onMounted(hook) },
    onBeforeUnmount: hook => { unmountHooks.push(hook); vue.onBeforeUnmount(hook) },
  }
})
vi.mock('vue-router', () => ({ useRouter: () => ({ push, replace: vi.fn() }),
  useRoute: () => ({ path: '/kiosk/RVM-A/session', params: { machineCode: 'RVM-A' } }) }))
vi.mock('@/services/compactor', () => ({ getHardwareState: vi.fn(async () => ({ profile: 'legacy' })),
  depositItem: vi.fn(), flushChamber: vi.fn(), isFlapEmpty: vi.fn(async () => true) }))
vi.mock('@/composables/useKioskSessionGuard', () => ({ useKioskSessionGuard: () => ({
  showOverlay: ref(false), msLeft: ref(0), poke: vi.fn(), sessionEnded: ref(false), endingSession: ref(false),
}) }))

beforeEach(() => {
  vi.useFakeTimers()
  vi.clearAllMocks()
  mountedHooks.length = 0
  unmountHooks.length = 0
  getHardwareState.mockResolvedValue({ profile: 'legacy' })
  vi.stubGlobal('localStorage', { getItem: () => null, setItem: vi.fn(), removeItem: vi.fn() })
  vi.stubGlobal('sessionStorage', { getItem: () => null, setItem: vi.fn(), removeItem: vi.fn() })
})
afterEach(() => { vi.useRealTimers(); vi.unstubAllGlobals() })

async function exercise(View, action, configure, runTimers = true) {
  const pinia = createPinia()
  setActivePinia(pinia)
  const rvm = useRvmStore()
  rvm.session = { session_code: 'S-8', machine: { id: 1 }, current_points: 100, start_points: 100 }
  rvm.currentItem = { item_id: 81, material: 'plastic', accepted: true }
  rvm.selectedMaterial = 'plastic'
  rvm.currentStep = 'choose'
  configure?.(rvm)
  let state
  let actionError
  const app = createSSRApp(View)
  app.use(pinia).use(createI18n({ legacy: false, locale: 'en', messages }))
  app.provide('theme', ref('light')).provide('toggleTheme', vi.fn()).provide('setTheme', vi.fn())
  app.mixin({ async serverPrefetch() {
    if (this.$.type.__name === View.__name) {
      state = this.$.setupState
      try {
        const work = action(state, this.$)
        if (runTimers) await vi.runAllTimersAsync()
        await work
      } catch (error) { actionError = error }
    }
  } })
  const html = await renderToString(app)
  if (actionError) throw actionError
  return { html, rvm, state }
}
const saved = { success: true, item_id: 81, transaction_id: 91, status: 'credited',
  credited_points: 0, simulated_points: 0, total_points: 0, code: 'transaction_completed', material: 'plastic' }

it('a kiosk member keeps the session opening balance while browser auth is suspended', async () => {
  const {rvm}=await exercise(RvmSessionView,()=>nextTick(),undefined,false)
  expect(rvm.localSummary.start_points).toBe(100)
})

it('demo session resumes after reload via the lookup', async () => {
  const storage = new Map()
  vi.stubGlobal('sessionStorage', { getItem: key => storage.get(key) ?? null,
    setItem: (key, value) => storage.set(key, value), removeItem: key => storage.delete(key) })
  // Save through the real store, then discard the first app/store instance.
  await exercise(DemoKioskSessionView, () => nextTick(), rvm => {
    rvm.guestMachineCode = 'RVM-A'
    rvm.currentStep = 'receipt_pending'
    rvm.currentItem = { item_id: 81, material: 'paper', accepted: true, quoteReady: true }
  }, false)
  api.get.mockImplementation(async path => {
    if (path !== '/kiosk/machines/RVM-A') throw new Error('Use the per-code lookup')
    return { data: { id: 1, machine_code: 'RVM-A', is_demo: true, status: 'active' } }
  })
  api.post.mockResolvedValue({ data: { ...saved, material: 'paper', simulated_points: 5, code: 'item_simulated' } })
  const { html, rvm } = await exercise(DemoKioskSessionView, state => state.checkReceipt(), rvm => {
    rvm.session = null
    expect(rvm.restoreKioskSession('RVM-A')).toBe(true)
  }, false)
  expect(api.get).toHaveBeenCalledExactlyOnceWith('/kiosk/machines/RVM-A')
  expect(api.post).toHaveBeenCalledExactlyOnceWith('/transactions/complete', { session_code: 'S-8', item_id: 81 })
  expect(rvm.session.session_code).toBe('S-8')
  expect(rvm.currentStep).toBe('complete')
  expect(html).toContain('Simulated, not added to your balance')
})

it('failed weigh shows pending and never sends complete or records points', async () => {
  api.post.mockRejectedValue(new Error('offline'))
  const { html, rvm } = await exercise(RvmSessionView, s => s.awardPoints())
  expect(rvm.currentStep).toBe('receipt_pending')
  expect(api.post.mock.calls.filter(([path]) => path.endsWith('/complete'))).toHaveLength(0)
  expect(rvm.localSummary.transactions).toEqual([])
  expect(html).toContain('We are checking this item')
  expect(html).not.toContain('+15')
})
it('failed complete leaves totals unchanged and offers receipt-only recovery', async () => {
  api.post.mockResolvedValueOnce({ data: { success: true, quoted_points: 20, weight_grams: 0 } })
    .mockRejectedValue(new Error('timeout'))
  const { html, rvm, state } = await exercise(RvmSessionView, s => s.awardPoints())
  expect(rvm.currentStep).toBe('receipt_pending')
  expect(rvm.localSummary.transactions).toEqual([])
  expect(state.displayPoints).toBe(100)
  expect(html).toContain('Check receipt')
})
it('saved zero and server total zero replace the quote and balance', async () => {
  api.post.mockResolvedValueOnce({ data: { success: true, quoted_points: 20, weight_grams: 0 } })
    .mockResolvedValueOnce({ data: saved })
  const { html, state, rvm } = await exercise(RvmSessionView, s => s.awardPoints())
  expect(state.displayPoints).toBe(0)
  expect(rvm.localSummary.points_earned).toBe(0)
  expect(html).toContain('role="status"')
  expect(html).toMatch(/Points Earned: 0/)
  expect(html).not.toContain('+20')
})
it('demo sends the picked item to the server and shows the server material and simulated receipt', async () => {
  api.get.mockResolvedValue({ data: { id: 1, machine_code: 'RVM-A', is_demo: true, status: 'active' } })
  api.post.mockImplementation(async path => ({ data: path.endsWith('capture-image')
    ? { success: true, item_id: 81, image_path: null }
    : path.endsWith('/classify') ? { success: true, item_id: 81, accepted: true, material: 'paper', confidence: 0.9 }
      : path.endsWith('/weigh') ? { success: true, item_id: 81, quoted_points: 5, weight_grams: 0 }
        : { ...saved, material: 'paper', simulated_points: 5, total_points: 100, code: 'item_simulated' } }))
  const { html, rvm, state } = await exercise(DemoKioskSessionView, s => s.chooseItem({ id: 'paper', accepted: true }))
  expect(api.post.mock.calls.map(([path]) => path)).toEqual([
    '/transactions/capture-image', '/transactions/classify', '/transactions/weigh', '/transactions/complete',
  ])
  expect(api.post.mock.calls[1][1]).toMatchObject({ demo_material: 'paper', item_id: 81 })
  expect(state.chosenId).toBe('paper')
  expect(state.displayPoints).toBe(100)
  expect(rvm.localSummary.points_earned).toBe(0)
  expect(html).toContain('Simulated, not added to your balance')
  expect(html).toContain('5')
})

it.each(['plastic', 'aluminum', 'paper', 'glass'])('reload before demo classification preserves the %s tile for Check receipt', async material => {
  const storage = new Map()
  vi.stubGlobal('sessionStorage', {
    getItem: key => storage.get(key) ?? null,
    setItem: (key, value) => storage.set(key, value), removeItem: key => storage.delete(key),
  })
  api.get.mockResolvedValue({ data: { id: 1, machine_code: 'RVM-A', is_demo: true, status: 'active' } })
  api.post.mockImplementation(async path => ({ data: path.endsWith('capture-image')
    ? { success: true, item_id: 81, image_path: null }
    : path.endsWith('/classify') ? { success: true, item_id: 81, accepted: material !== 'glass', material,
      reason: material === 'glass' ? 'not_supported' : null }
      : path.endsWith('/weigh') ? { success: true, item_id: 81, quoted_points: 5, weight_grams: 0 }
        : path.endsWith('/reject') ? { success: true, item_id: 81, transaction_id: 91, status: 'rejected',
          credited_points: 0, simulated_points: 0, total_points: 100, reason: 'not_supported', material }
          : { ...saved, material, simulated_points: 5, total_points: 100, code: 'item_simulated' } }))
  await exercise(DemoKioskSessionView, async state => {
    const work = state.chooseItem({ id: material })
    await vi.advanceTimersByTimeAsync(3000)
    await nextTick()
    const persisted = JSON.parse(storage.get('rvm_kiosk_state'))
    expect(persisted.currentItem).toMatchObject({ item_id: 81, demo_material: material })
    expect(api.post.mock.calls.map(([path]) => path)).toEqual(['/transactions/capture-image'])
    for (const stop of unmountHooks) stop()
    await vi.advanceTimersByTimeAsync(400)
    await work
  }, rvm => { rvm.guestMachineCode = 'RVM-A' }, false)
  api.post.mockClear()
  const { rvm } = await exercise(DemoKioskSessionView, state => state.checkReceipt(), rvm => {
    expect(rvm.restoreKioskSession('RVM-A')).toBe(true)
  })
  expect(api.post.mock.calls[0]).toEqual(['/transactions/classify', {
    session_code: 'S-8', item_id: 81, demo_material: material,
  }])
  expect(rvm.currentStep).toBe(material === 'glass' ? 'receipt_rejected' : 'complete')
  expect(rvm.localSummary.points_earned).toBe(0)
})

it('receipt recovery retries complete for the same item without another physical deposit', async () => {
  api.post.mockImplementation(async path => ({ data: path.endsWith('/weigh')
    ? { success: true, quoted_points: 5, weight_grams: 0 } : saved }))
  const { rvm } = await exercise(RvmSessionView, async s => {
    await s.checkReceipt()
    await s.checkReceipt()
  }, rvm => {
    rvm.currentItem = { item_id: 81, material: 'plastic', accepted: true, quoteReady: true, depositStarted: true }
    rvm.currentStep = 'receipt_pending'
  })
  expect(api.post.mock.calls.map(([path]) => path)).toEqual(['/transactions/complete', '/transactions/complete'])
  expect(api.post.mock.calls.every(([, body]) => body.item_id === 81)).toBe(true)
  expect(depositItem).not.toHaveBeenCalled()
  expect(rvm.localSummary.transactions).toHaveLength(1)
})

it('2-bin gets its quote before a bound deposit and waits for a server receipt', async () => {
  getHardwareState.mockImplementation(async job => ({ profile: '2bin', chamber_material: null,
    chamber_count: 0, job: job ? { status: 'dropped' } : null }))
  api.post.mockImplementation(async path => ({ data: path.endsWith('capture-image')
    ? { success: true, item_id: 81, image_path: 'captures/server.jpg' }
    : path.endsWith('/classify') ? { success: true, item_id: 81, accepted: true, material: 'plastic', confidence: 0.9 }
      : path.endsWith('/weigh') ? { success: true, item_id: 81, quoted_points: 5, weight_grams: 0 }
        : saved }))
  depositItem.mockImplementation(async () => {
    expect(api.post.mock.calls.map(([path]) => path)).toEqual([
      '/transactions/capture-image', '/transactions/classify', '/transactions/weigh',
    ])
    return { accepted: true, job_id: 'job8', status: 'deposit_pending' }
  })
  const { rvm } = await exercise(RvmSessionView, s => s.simulateInsert())
  expect(depositItem).toHaveBeenCalledWith('plastic', false, { sessionCode: 'S-8', itemId: 81 })
  expect(rvm.currentStep).toBe('complete')
  expect(rvm.localSummary.points_earned).toBe(0)
})

it('guest entry waits for the server session before navigating', async () => {
  api.get.mockResolvedValue({ data: { success: true, token: 'qr8', qr_svg: '', machine: { id: 1 } } })
  let finish
  api.post.mockReturnValue(new Promise(resolve => { finish = resolve }))
  await exercise(KioskQrView, async state => {
    await state.generateQr()
    const starting = state.startAsGuest()
    expect(push).not.toHaveBeenCalled()
    finish({ data: { success: true, session_code: 'G-8' } })
    await starting
    expect(push).toHaveBeenCalledTimes(1)
  }, undefined, false)
})

it('summary fallback uses the last server balance and labels stored simulation separately', async () => {
  api.get.mockRejectedValue(new Error('offline'))
  const { html, state } = await exercise(SessionSummaryView, async () => {
    for (const mounted of mountedHooks) await mounted()
  }, rvm => {
    rvm.session.current_points = 0
    rvm.session.start_points = 100
    rvm.localSummary.start_points = 100
    rvm.recordReceipt({ ...saved, code: 'item_simulated', credit_currency: 'none', simulated_points: 5 })
  }, false)
  expect(state.finalPoints).toBe(0)
  expect(state.earnedPoints).toBe(0)
  expect(html).toContain('Simulated, not added to your balance')
})

it.each(['demo', 'none'])('summary receipt distinguishes credited DEMO from no credit (%s)', async currency => {
  api.get.mockRejectedValue(new Error('offline'))
  const { html } = await exercise(SessionSummaryView, async () => {
    for (const mounted of mountedHooks) await mounted()
  }, rvm => {
    rvm.session.credit_currency = currency
    rvm.recordReceipt({ ...saved, code: 'item_simulated', credit_currency: currency,
      simulated_points: 18, demo_credited_points: currency === 'demo' ? 18 : 0, demo_total_points: 118 })
  }, false)
  expect(html.includes(messages.en.receipt.simulated)).toBe(currency === 'none')
  if (currency === 'demo') expect(html).toContain(messages.en.demoRole.awardSaved)
})

it('server-loaded DEMO summary renders populated transaction awards', async () => {
  api.get.mockResolvedValue({ data: { summary: { credit_currency: 'demo', start_points: 900,
    end_points: 900, points_earned: 0, demo_start_points: 100, demo_end_points: 118,
    demo_points_earned: 18, transactions: [{ material: 'plastic', is_valid: true,
      points_earned: 0, demo_points_earned: 18, carbon_saved: 0.01 }] } } })
  const { html, state } = await exercise(SessionSummaryView, async () => {
    for (const mounted of mountedHooks) await mounted()
  }, rvm => { rvm.session.credit_currency = 'demo' }, false)
  expect(state.earnedPoints).toBe(18)
  expect(html).toMatch(/txn-pts[^>]*>\s*\+18/)
})

it('guest donation header shows this session saved points rather than the shared account balance', async () => {
  api.post.mockResolvedValue({ data: { ...saved, credited_points: 5, total_points: 9000 } })
  const { html } = await exercise(RvmSessionView, s => s.checkReceipt(), rvm => {
    rvm.isGuest = true
    rvm.guestSessionIsReal = true
    rvm.currentItem = { item_id: 81, material: 'plastic', accepted: true, quoteReady: true }
  })
  expect(html).not.toContain('>9000<')
  expect(html).toContain('>5<')
})

it('leaving during the camera countdown never captures an item for the next session', async () => {
  const { rvm } = await exercise(RvmSessionView, s => {
    const work = s.simulateInsert()
    setTimeout(() => { for (const stop of unmountHooks) stop() }, 100)
    return work
  })
  expect(api.post).not.toHaveBeenCalled()
  expect(rvm.currentTransaction).toBeNull()
})

it('failed guest admission restores QR polling and shows retry guidance', async () => {
  api.get.mockResolvedValue({ data: { success: true, token: 'qr8', qr_svg: '', machine: { id: 1 } } })
  api.post.mockRejectedValue(new Error('offline'))
  const { html } = await exercise(KioskQrView, async state => {
    await state.generateQr()
    await state.startAsGuest()
  }, undefined, false)
  expect(api.get.mock.calls.filter(([path]) => path.includes('/qr/generate/'))).toHaveLength(2)
  expect(push).not.toHaveBeenCalled()
  expect(html).toContain('role="alert"')
  expect(html).toContain('Could not start a guest session')
})

it('leaving while guest start is in flight prevents late navigation', async () => {
  api.get.mockResolvedValue({ data: { success: true, token: 'qr8', qr_svg: '', machine: { id: 1 } } })
  let finish
  api.post.mockReturnValue(new Promise(resolve => { finish = resolve }))
  await exercise(KioskQrView, async state => {
    await state.generateQr()
    const starting = state.startAsGuest()
    for (const stop of unmountHooks) stop()
    finish({ data: { success: true, session_code: 'G-8' } })
    await starting
    expect(push).not.toHaveBeenCalled()
  }, undefined, false)
})


it.each(['demo','none'])('kiosk receipt shows the demo award only for demo accounts (%s)',async currency=>{
 const receipt={...saved,credit_currency:currency,demo_credited_points:currency==='demo'?18:0,simulated_points:18,demo_total_points:118,code:'item_simulated'}
 const {html,state}=await exercise(DemoKioskSessionView,s=>{s.rvm.currentTransaction=receipt;s.rvm.recordReceipt(receipt);s.applyReceipt(receipt)},undefined,false)
 expect(state.outcome.creditedPoints).toBe(currency==='demo'?18:0)
 expect(html).toContain(currency==='demo'?'Demo points':messages.en.session.pointsEarned)
 if(currency==='demo')expect(html).not.toContain(messages.en.receipt.simulated)
})
