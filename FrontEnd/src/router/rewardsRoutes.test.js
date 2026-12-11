import { expect, it, vi } from 'vitest'
vi.mock('vue-router', async original => { const actual = await original(); return { ...actual, createWebHashHistory: actual.createMemoryHistory } })
import router from './index'
import { resolveLegacyAccountView } from '@/utils/accountViews'

it('history_links_redirects_and_filters: registers separate authenticated destinations', async () => {
  for (const [path, name, view] of [['/rewards','rewards','RewardsView.vue'], ['/rewards/vouchers','reward-vouchers','RewardsView.vue'],
    ['/rewards/vouchers/history','voucher-history','VoucherHistoryView.vue'], ['/cash-out','cash-out','CashOutView.vue'], ['/cash-out/history','cash-out-history','CashOutHistoryView.vue']]) {
    const route = router.resolve(path)
    expect(route.name).toBe(name)
    expect(route.meta).toMatchObject({ requiresAuth: true, showAppNav: true })
    expect((await route.matched[0].components.default()).default.__file.replaceAll('\\','/')).toContain(view)
  }
  expect(router.resolve('/voucher/RVM-ONE').name).toBe('voucher')
  expect(resolveLegacyAccountView('history')).toEqual({ path: '/cash-out/history' })
  expect(resolveLegacyAccountView('redeem')).toBe('/cash-out')
})
it('old vouchers URL opens the Rewards catalogue and keeps its query', () => {
  const to = router.resolve('/rewards/vouchers?category=food')
  expect(to.matched[0].beforeEnter(to)).toMatchObject({ path: '/rewards', query: { category: 'food' } })
})
it('redirects legacy history entries without losing date filters', () => {
  for (const [url, target] of [['/cash-out?section=history&from=2026-12-03', '/cash-out/history'],
    ['/cash-out#cash-out-history','/cash-out/history'], ['/rewards?section=history','/rewards/vouchers/history']]) {
    const to = router.resolve(url)
    const result = to.matched[0].beforeEnter?.(to)
    expect(result?.path).toBe(target)
    expect(result?.query?.section).toBeUndefined()
    if (to.query.from) expect(result.query.from).toBe('2026-12-03')
  }
})
