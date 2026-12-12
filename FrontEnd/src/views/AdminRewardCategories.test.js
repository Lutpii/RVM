import { afterEach, expect, it, vi } from 'vitest'
import { createSSRApp, ref } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createI18n } from 'vue-i18n'
import { createPinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { messages } from '@/locales'
import AdminView from './AdminView.vue'

const api = vi.hoisted(() => ({ get: vi.fn(async () => ({ data: {} })),
  post: vi.fn(async () => ({ data: { reward_item: { id: 4, name: 'Coffee' } } })) }))
vi.mock('@/services/api', () => ({ default: api, registerClearAuth: vi.fn(), registerLanguageResolver:vi.fn(),registerPasswordRequired: vi.fn() }))
afterEach(() => { vi.unstubAllGlobals(); vi.clearAllMocks() })

// Exercise the real Admin form's HTTP/FormData seam. The separate CategoryCombobox
// tests mount its actual controls with a client renderer; this is not browser evidence.
async function adminForm() {
  vi.stubGlobal('localStorage', { getItem: key => key === 'rvm_user' ? JSON.stringify({ id: 1, role: 'admin' }) : null })
  vi.stubGlobal('sessionStorage', { getItem: () => null })
  vi.stubGlobal('window', { location: { origin: 'http://localhost' } })
  let state
  const app = createSSRApp(AdminView)
  app.provide('showToast', vi.fn()); app.provide('theme', ref('light')); app.provide('toggleTheme', vi.fn())
  app.directive('tap', {}); app.directive('swipe', {})
  app.use(createPinia()).use(createI18n({ legacy: false, locale: 'en', messages }))
    .use(createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { render: () => null } }] }))
  app.mixin({ created() { if (this.$.type.__name === 'AdminView') state = this.$.setupState } })
  await renderToString(app)
  return state
}

it('sends nullable numeric category FK via the actual reward form and preserves unrelated legacy text', async () => {
  const state = await adminForm()
  const legacy = { id: 4, name: 'Coffee', points_cost: 10, reward_category_id: null,
    category: ' Lama ', category_en: 'Old', category_id: 'Teks Indonesia', name_en: 'Coffee EN' }
  state.openEditRewardItem(legacy)
  await state.saveRewardItem()
  let data = api.post.mock.calls.at(-1)[1]
  expect(data.get('_method')).toBe('PUT')
  for (const key of ['category', 'category_en', 'category_id', 'reward_category_id']) expect(data.has(key)).toBe(false)
  expect(data.get('name_en')).toBe('Coffee EN')
  state.openEditRewardItem({ ...legacy, reward_category_id: 7, _categoryChanged: true })
  await state.saveRewardItem()
  data = api.post.mock.calls.at(-1)[1]
  expect(data.get('reward_category_id')).toBe('7')
  expect(data.has('category_id')).toBe(false)
  state.openEditRewardItem({ ...legacy, _categoryChanged: true })
  await state.saveRewardItem()
  expect(api.post.mock.calls.at(-1)[1].get('reward_category_id')).toBe('')
  state.openAddRewardItem()
  state.newRewardItem = { name: 'New', points_cost: 5, reward_category_id: 9 }
  await state.addRewardItem()
  expect(api.post.mock.calls.at(-1)[0]).toBe('/admin/reward-items')
  expect(api.post.mock.calls.at(-1)[1].get('reward_category_id')).toBe('9')
})

it('does not submit the reward while its category draft/request is pending', async () => {
  const state = await adminForm()
  state.openEditRewardItem({ id: 4, name: 'Coffee', points_cost: 10 })
  state.categoryPending = true
  await state.saveRewardItem()
  expect(api.post).not.toHaveBeenCalled()
  state.openAddRewardItem()
  state.newRewardItem.name = 'New'
  state.categoryPending = true
  await state.addRewardItem()
  expect(api.post).not.toHaveBeenCalled()
})
