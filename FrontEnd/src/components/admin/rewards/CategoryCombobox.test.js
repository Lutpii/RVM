import { afterEach, expect, it, vi } from 'vitest'
import { defineComponent, nextTick, ref } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import CategoryCombobox from './CategoryCombobox.vue'

const state = vi.hoisted(() => ({ rows: [], calls: [], fail: false }))
vi.mock('@/store/auth', () => ({ useAuthStore: () => ({ user: { id: 1 }, token: 'admin' }) }))
vi.mock('@/services/api', () => ({ default: {
  get: async () => { if (state.fail) throw Error('offline'); return { data: { categories: state.rows } } },
  post: async (path, payload) => {
    state.calls.push(['POST', path, payload])
    if (state.fail) throw { response: { status: 409 } }
    if (path.endsWith('/reassign')) return { data: { success: true, reassigned: 2 } }
    const existing = state.rows.find(row => row.name === payload.name)
    const category = existing || { id: 9, ...payload, items_count: 0 }
    if (!existing) state.rows.push(category)
    return { data: { category, reused: !!existing } }
  },
  put: async (path, payload) => {
    state.calls.push(['PUT', path, payload])
    const category = state.rows.find(row => path.endsWith('/' + row.id))
    Object.assign(category, payload)
    return { data: { category } }
  },
  delete: async path => { state.calls.push(['DELETE', path]); state.rows = state.rows.filter(row => !path.endsWith('/' + row.id)); return { data: { success: true } } },
} }))
let wrapper
const flush = async () => { for (let i = 0; i < 20; i++) await nextTick() }
afterEach(() => { wrapper?.unmount(); wrapper = null; state.calls = []; state.rows = []; state.fail = false; vi.unstubAllGlobals() })
async function mount(locale = 'en', initial = null) {
  vi.stubGlobal('document', { activeElement: null })
  vi.stubGlobal('Document', class {})
  vi.stubGlobal('ShadowRoot', class {})
  const component = withClientRender(CategoryCombobox, readFileSync(new URL('./CategoryCombobox.vue', import.meta.url), 'utf8'))
  const Host = defineComponent({ components: { CategoryCombobox: component }, setup: () => ({ selected: ref(initial), pending: ref(false) }),
    template: '<CategoryCombobox v-model="selected" :legacy="{category: \'Lama\', category_id: \'Teks ID\'}" @pending="pending = $event" /><output>{{ selected }}</output><button data-testid="save-reward" :disabled="pending">Save reward</button>' })
  wrapper = mountHost(Host, { plugins: [createI18n({ legacy: false, locale, messages })] })
  await flush()
  return wrapper
}
const control = id => wrapper.find(n => n.props['data-testid'] === id)
async function input(id, value) {
  await control(id).props['onUpdate:modelValue'](value)
  await flush()
}
async function click(id) { await control(id).props.onClick(); await flush() }

it.each(['en', 'my', 'id'])('category_crud_payloads (%s)', async locale => {
  state.rows = [{ id: 2, name: 'Hadiah', name_en: 'Gifts', name_id: 'Hadiah', items_count: 2 }]
  const w = await mount(locale)
  expect(w.text()).toContain('Lama')
  await input('category-search', '  Makanan  ')
  await click('category-create')
  expect(control('save-reward').props.disabled).toBe(true)
  await input('category-name-en', ' Food ')
  await input('category-name-id', ' Pangan ')
  await click('category-save')
  expect(state.calls[0]).toEqual(['POST', '/admin/reward-categories', { name: 'Makanan', name_en: 'Food', name_id: 'Pangan' }])
  expect(w.find(n => n.type === 'output').text).toBe('9')
  expect(control('save-reward').props.disabled).toBe(false)
  expect(w.text()).toContain({ en: 'Food', my: 'Makanan', id: 'Pangan' }[locale])
  await click('category-edit')
  await input('category-name', 'Minuman')
  await input('category-name-en', '')
  await click('category-save')
  expect(state.calls[1]).toEqual(['PUT', '/admin/reward-categories/9', { name: 'Minuman', name_en: null, name_id: 'Pangan' }])
  expect(w.text()).toContain(locale === 'id' ? 'Pangan' : 'Minuman')
  await input('category-target', 2)
  await click('category-reassign')
  expect(state.calls[2]).toEqual(['POST', '/admin/reward-categories/9/reassign', { target_id: 2 }])
  expect(w.find(n => n.type === 'output').text).toBe('2')
  await input('category-select', 9)
  await click('category-delete')
  expect(state.calls[3]).toEqual(['DELETE', '/admin/reward-categories/9'])
  expect(w.find(n => n.type === 'output').text).toBe('')
  expect(w.text()).toContain(messages[locale].rewardCategories.cleared)
})

it('reuses the server category and preserves legacy selection until an explicit choice', async () => {
  state.rows = [{ id: 2, name: 'Hadiah', name_en: null, name_id: null }]
  const w = await mount('en', undefined)
  expect(w.find(n => n.type === 'output').text).toBe('')
  await input('category-search', 'Hadiah')
  await click('category-create')
  await click('category-save')
  expect(w.find(n => n.type === 'output').text).toBe('2')
  expect(w.text()).toContain(messages.en.rewardCategories.reused)
  await click('category-clear')
  expect(w.find(n => n.type === 'output').text).toBe('')
  expect(w.text()).not.toContain('Legacy category: Lama')
})

it('keeps the draft on conflict and offers a retry after list failure', async () => {
  state.fail = true
  const w = await mount()
  expect(w.text()).toContain(messages.en.rewardCategories.loadFailed)
  state.fail = false
  await click('category-retry')
  await input('category-search', 'New')
  await click('category-create')
  state.fail = true
  await click('category-save')
  expect(w.text()).toContain(messages.en.rewardCategories.conflict)
  expect(control('category-name').value).toBe('New')
  expect(w.find(n => n.type === 'output').text).toBe('')
})
