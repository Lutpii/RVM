import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { vi } from 'vitest'
import { mountHost, withClientRender } from './mountHost'
import { messages } from '@/locales'
import DateFilters from '@/components/HistoryDateFilters.vue'
import List from '@/components/cashout/CashOutHistoryList.vue'
import Logo from '@/components/cashout/ProviderLogo.vue'
import Receipt from '@/components/cashout/CashOutReceiptSheet.vue'
export const flushHistory = async () => { for (let i=0;i<16;i++) await nextTick() }
export const nodeText = n => n ? [n.text, ...n.children.map(nodeText)].join(' ') : ''
export function historyGlobals() {
  const win = new EventTarget(), doc = new EventTarget()
  doc.visibilityState = 'visible'; doc.activeElement = null
  vi.stubGlobal('window', win); vi.stubGlobal('document', doc)
  vi.stubGlobal('localStorage', { getItem: () => null, setItem: vi.fn() })
  return { win, doc }
}
export async function mountHistory(component, name, locale='en', provides={}) {
  DateFilters.render = withClientRender(DateFilters, readFileSync(new URL('../components/HistoryDateFilters.vue', import.meta.url),'utf8')).render
  List.render = withClientRender(List, readFileSync(new URL('../components/cashout/CashOutHistoryList.vue', import.meta.url),'utf8')).render
  Logo.render = withClientRender(Logo, readFileSync(new URL('../components/cashout/ProviderLogo.vue', import.meta.url),'utf8')).render
  Receipt.render = withClientRender(Receipt, readFileSync(new URL('../components/cashout/CashOutReceiptSheet.vue', import.meta.url),'utf8')).render
  const wrapper = mountHost(withClientRender(component, readFileSync(new URL(`../views/${name}.vue`,import.meta.url),'utf8')),
    { plugins: [createI18n({legacy:false,locale,messages}), {install:app=>{for(const [key,value] of Object.entries(provides)) app.provide(key,value)}}] })
  await flushHistory(); return wrapper
}
export async function setHistoryField(w, id, value) {
  const n = w.find(n => n.props.id === id)
  expectField(n, id)
  if (n.props.onInput) n.props.onInput({target:{value}})
  else n.props['onUpdate:modelValue'](value)
  await flushHistory()
}
function expectField(n, id) { if (!n) throw new Error(`Missing history field: ${id}`) }
export const cashRow = (id=1, extra={}) => ({ id, simulated:false, status:'paid', amount_sen:500, points_spent:500,
  destination:{type:'bank',provider:'Maybank',bank_code:'maybank',masked:'•••• 4821'}, payout_reference:'REF-11A',
  reject_reason:null, claimed_at:'2026-12-02T16:00:00Z', refunded_at:null, paid_at:'2026-12-03T15:59:59Z',
  due_at:'2026-12-04T00:00:00+08:00', created_at:'2026-12-02T16:00:00Z', provenance:'live', ...extra })
