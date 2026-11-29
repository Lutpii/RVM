// Admin Cash-out tab: adminUi.cashOut.* exists in en/my/id with the same
// placeholders, and every key the admin cash-out components use is defined.
import { describe, it, expect } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { messages } from './index.js'

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const leaves = (obj, prefix = '') =>
  Object.entries(obj ?? {}).flatMap(([k, v]) =>
    v && typeof v === 'object' ? leaves(v, `${prefix}${k}.`) : [[`${prefix}${k}`, v]])
const placeholders = (s) => [...String(s).matchAll(/\{(\w+)\}/g)].map((m) => m[1]).sort()

describe('adminUi.cashOut messages', () => {
  const en = Object.fromEntries(leaves(messages.en.adminUi.cashOut))

  it.each(['en', 'my', 'id'])('defines inactive email wording in %s', lang => {
    expect(messages[lang].adminUi.cashOut.detail.notifInactive).toBeTruthy()
  })

  it('exist in English', () => {
    expect(Object.keys(en).length).toBeGreaterThan(30)
  })

  for (const lang of ['my', 'id']) {
    it(`have the same keys and placeholders in "${lang}"`, () => {
      const other = Object.fromEntries(leaves(messages[lang].adminUi.cashOut))
      expect(Object.keys(other).sort()).toEqual(Object.keys(en).sort())
      const bad = Object.entries(en).filter(([k, v]) => typeof other[k] !== 'string' || !other[k].trim()
        || JSON.stringify(placeholders(other[k])) !== JSON.stringify(placeholders(v)))
      expect(bad.map(([k]) => k)).toEqual([])
    })
  }

  it('define every adminUi.cashOut.* key used by the admin cash-out components and AdminView', () => {
    const dir = path.resolve(__dirname, '../components/admin/cashout')
    const files = fs.readdirSync(dir).filter((f) => f.endsWith('.vue')).map((f) => path.join(dir, f))
    files.push(path.resolve(__dirname, '../views/AdminView.vue'), path.resolve(__dirname, '../utils/admin/platformNav.js'))
    const used = new Set(files.flatMap((f) =>
      [...fs.readFileSync(f, 'utf-8').matchAll(/['"`]adminUi\.cashOut\.([A-Za-z0-9_.]+)['"`]/g)].map((m) => m[1])))
    expect(used.size).toBeGreaterThan(10)
    // 'adminUi.cashOut.tabs.' + s: dynamic prefixes, checked by the tabs object itself
    expect([...used].filter((k) => !k.endsWith('.') && en[k] === undefined)).toEqual([])
  })
})
