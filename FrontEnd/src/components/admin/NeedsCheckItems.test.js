import { afterEach, expect, it, vi } from 'vitest'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createI18n } from 'vue-i18n'
import { messages } from '@/locales'
import api from '@/services/api'
import NeedsCheckItems from './NeedsCheckItems.vue'

vi.mock('@/services/api', () => ({ default: { get: vi.fn() } }))
afterEach(() => vi.resetAllMocks())

async function render(targetPage) {
  const app = createSSRApp(NeedsCheckItems)
  app.use(createI18n({ legacy: false, locale: 'en', messages }))
  // Exercise the component's loader before SSR, where onMounted does not run.
  app.mixin({ async serverPrefetch() {
    if (this.$.type.__name === 'NeedsCheckItems') await this.$.setupState.loadItems(targetPage)
  } })
  return renderToString(app)
}
const page = data => ({ data: { items: { data, current_page: 1, last_page: 2, total: 21 } } })
const item = { id: 7, session_id: 3, material: 'plastic', machine: { name: 'Kiosk A', machine_code: 'RVM-7' },
  user: { name: 'Member A' }, deposit_job_id: 'job-7', deposit_reserved_at: '2026-11-29T12:00:00Z',
  created_at: '2026-11-29T11:59:00Z', updated_at: '2026-11-29T12:01:00Z' }

it('loads needs-check deposits and renders operator evidence and page navigation', async () => {
  api.get.mockResolvedValue(page([item]))
  const html = await render()
  expect(api.get).toHaveBeenCalledWith('/admin/session-items', {
    params: { status: 'needs_check', page: 1, per_page: 20 }, signal: expect.any(AbortSignal),
  })
  for (const value of ['Kiosk A', 'RVM-7', 'Member A', 'job-7', 'Plastic', 'Malaysia time', 'operator', 'Next', '20:00:00']) {
    expect(html).toContain(value)
  }
})

it('keeps load failures distinct from an empty list and offers retry', async () => {
  api.get.mockRejectedValue(new Error('offline'))
  const html = await render()
  expect(html).toContain('role="alert"')
  expect(html).toContain('Retry')
  expect(html).not.toContain('No deposits need review')
})

it('labels missing evidence unknown and escapes user names', async () => {
  api.get.mockResolvedValue(page([{ ...item, material: null, deposit_job_id: null, user: { name: '<script>alert(1)</script>' } }]))
  const html = await render()
  expect(html).toContain('Unknown')
  expect(html).not.toContain('job-7')
  expect(html).not.toContain('<script>')
  expect(html).toContain('&lt;script&gt;')
})

it('reloads the last available page after the list shrinks', async () => {
  api.get.mockResolvedValueOnce({ data: { items: { data: [], current_page: 3, last_page: 2, total: 21 } } })
    .mockResolvedValueOnce({ data: { items: { data: [item], current_page: 2, last_page: 2, total: 21 } } })
  const html = await render(3)
  expect(api.get).toHaveBeenLastCalledWith('/admin/session-items', {
    params: { status: 'needs_check', page: 2, per_page: 20 }, signal: expect.any(AbortSignal),
  })
  expect(html).toContain('job-7')
  expect(html).toContain('Page 2 of 2')
  expect(html).not.toContain('No deposits need review')
})
