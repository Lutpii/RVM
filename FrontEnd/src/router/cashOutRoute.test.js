import { describe, expect, it, vi } from 'vitest'

// Use the real router records/resolver; browser history alone needs a DOM.
vi.mock('vue-router', async importOriginal => {
  const actual = await importOriginal()
  return { ...actual, createWebHashHistory: actual.createMemoryHistory }
})
import router from './index'

describe('cash-out route', () => {
  it('scrolls active-request links to the history section', () => {
    expect(router.options.scrollBehavior({ path: '/cash-out', hash: '#cash-out-history' })).toMatchObject({ el: '#cash-out-history' })
    expect(router.options.scrollBehavior({ path: '/account', hash: '' })).toEqual({ top: 0 })
  })
  it('resolves to an authenticated app page', () => {
    const route = router.resolve('/cash-out')
    expect(route.name).toBe('cash-out')
    expect(route.meta.requiresAuth).toBe(true)
    expect(route.meta.showAppNav).toBe(true)
  })
})
