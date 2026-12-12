import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import SkeletonList from './SkeletonList.vue'

const component = withClientRender(SkeletonList, readFileSync(new URL('./SkeletonList.vue', import.meta.url), 'utf8'))
let view
const nodes = cls => view.all().filter(n => String(n.props.class || '').split(' ').includes(cls))
const mount = props => { view = mountHost(component, { props: { label: 'Loading history', ...props } }); return view }
beforeEach(() => vi.useFakeTimers())
afterEach(() => { view?.unmount(); view = null; vi.useRealTimers() })

it('reserves space with hidden blocks until 300 ms, then reveals them', async () => {
  mount({ variant: 'station', count: 2 })
  expect(nodes('skeleton-item')).toHaveLength(2)
  expect(nodes('skeleton-shapes')[0].props.style.visibility).toBe('hidden')
  await vi.advanceTimersByTimeAsync(299)
  expect(nodes('skeleton-shapes')[0].props.style.visibility).toBe('hidden')
  await vi.advanceTimersByTimeAsync(1)
  expect(nodes('skeleton-shapes')[0].props.style.visibility).toBe('visible')
})

it('announces the supplied loading text as busy status and hides decoration from assistive technology', () => {
  mount({ label: 'Locating stations' })
  expect(view.find(n => n.props.role === 'status').props['aria-busy']).toBe('true')
  expect(nodes('skeleton-label')[0].text).toBe('Locating stations')
  expect(nodes('skeleton-shapes')[0].props['aria-hidden']).toBe('true')
})

it('cancels the pending reveal when unmounted before the delay', async () => {
  mount({})
  expect(vi.getTimerCount()).toBe(1)
  view.unmount(); view = null
  expect(vi.getTimerCount()).toBe(0)
  await vi.advanceTimersByTimeAsync(500)
  expect(vi.getTimerCount()).toBe(0)
})

it.each(['station', 'reward', 'activity', 'voucher', 'cashout'])('renders the requested count for %s without interactive placeholders', variant => {
  mount({ variant, count: 3 })
  expect(nodes('skeleton-item')).toHaveLength(3)
  expect(nodes('skeleton-list')[0].props.class).toContain(variant)
  expect(view.find(n => ['button', 'a', 'input'].includes(n.type))).toBeUndefined()
})

it('reserves a band, two-line name, points, progress and full action for each reward', () => {
  mount({ variant: 'reward', count: 2 })
  expect(nodes('reward-image')).toHaveLength(2)
  expect(nodes('reward-name')).toHaveLength(2)
  expect(nodes('reward-meta')).toHaveLength(2)
  expect(nodes('reward-progress')).toHaveLength(2)
  expect(nodes('reward-action')).toHaveLength(2)
  expect(nodes('reward-description')).toHaveLength(0)
})
