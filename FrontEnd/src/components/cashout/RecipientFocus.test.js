import { afterEach, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Picker from './DestinationPicker.vue'
import Manage from './ManageDestinations.vue'
vi.mock('@/services/api', () => ({ default: { delete: vi.fn() } }))
import Logo from './ProviderLogo.vue'
Logo.render=withClientRender(Logo,readFileSync(new URL('./ProviderLogo.vue',import.meta.url),'utf8')).render
let w
const tick = async () => { for (let i = 0; i < 5; i++) await nextTick() }
afterEach(() => { w?.unmount(); vi.unstubAllGlobals() })
it.each([['discard', Picker], ['remove', Manage]])('%s recipient dialog contains Tab and restores the actual opener on Escape', async (name, component) => {
  vi.stubGlobal('Document', class {}); vi.stubGlobal('ShadowRoot', class {})
  vi.stubGlobal('document', { activeElement: null })
  vi.stubGlobal('sessionStorage', { getItem: () => null, setItem() {} })
  w = mountHost(withClientRender(component, readFileSync(new URL(`./${component.__name}.vue`, import.meta.url), 'utf8')), {
    props: { ewallets: ['GrabPay'], banks: [], accounts: [{ id: 1, provider: 'GrabPay', masked: '1234' }] },
    plugins: [createI18n({ legacy: false, locale: 'en', messages })], onFocus: n => { document.activeElement = n },
  })
  if (component === Picker) w.find(n => n.props.id === 'co-mobile').props['onUpdate:modelValue']('1234')
  const opener = w.find(n => n.props.class === (component === Picker ? 'back-btn' : 'remove'))
  document.activeElement = opener; await opener.props.onClick(); await tick()
  const dialog = w.find(n => n.props.role === 'dialog')
  const controls = w.all().filter(n => n.type === 'button' && ['secondary', 'danger'].includes(n.props.class))
  dialog.querySelectorAll = () => controls
  document.activeElement = controls.at(-1)
  const event = { key: 'Tab', preventDefault: vi.fn() }
  for (const handler of [dialog.props.onKeydown].flat()) handler(event)
  expect(event.preventDefault).toHaveBeenCalled(); expect(document.activeElement).toBe(controls[0])
  for (const handler of [dialog.props.onKeydown].flat()) handler({ key: 'Escape', preventDefault() {} })
  await tick(); expect(w.find(n => n.props.role === 'dialog')).toBeUndefined()
  expect(document.activeElement).toBe(opener)
})
