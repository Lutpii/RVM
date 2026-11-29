// Cash-out screens: every cashOut.* key exists in en/my/id with the same
// placeholders, every key the components use is defined, and the
// "request received" texts never claim the money was sent.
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

describe('cashOut messages', () => {
  const en = Object.fromEntries(leaves(messages.en.cashOut))

  for (const lang of ['en', 'my', 'id']) {
    it(`defines typed amount guidance and errors in ${lang}`, () => {
      const entries = Object.fromEntries(leaves(messages[lang].cashOut))
      for (const key of ['amountLabel', 'amountHelp', 'amountPoints', 'amountErrors.empty', 'amountErrors.not_unit', 'amountErrors.below_min', 'amountErrors.above_balance', 'amountErrors.above_daily', 'notice.paidTitle', 'notice.returnedTitle']) {
        expect(entries[key], key).toBeTruthy()
      }
      // Points are shown separately, only for a valid amount (no "= 0 pts" on an empty field).
      expect(placeholders(entries.amountHelp)).toEqual(['max', 'min'])
      expect(placeholders(entries.amountPoints)).toEqual(['points'])
      // The step error names the unit instead of the jargon "conversion unit".
      expect(placeholders(entries['amountErrors.not_unit'])).toEqual(['unit'])
      expect(entries['amountErrors.not_unit']).not.toMatch(/conversion|penukaran|konversi/i)
    })
  }

  it('exist in English', () => {
    expect(Object.keys(en).length).toBeGreaterThan(20)
  })

  for (const lang of ['my', 'id']) {
    it(`have the same keys and placeholders in "${lang}"`, () => {
      const other = Object.fromEntries(leaves(messages[lang].cashOut))
      expect(Object.keys(other).sort()).toEqual(Object.keys(en).sort())
      const bad = Object.entries(en).filter(([k, v]) =>
        typeof other[k] !== 'string' || !other[k].trim() ||
        JSON.stringify(placeholders(other[k])) !== JSON.stringify(placeholders(v)))
      expect(bad.map(([k]) => k)).toEqual([])
    })
  }

  it('never say "sent" in the received texts', () => {
    const received = Object.entries(en).filter(([k]) => k.startsWith('received'))
    expect(received.length).toBeGreaterThan(0)
    expect(received.filter(([, v]) => /\bsent\b/i.test(v)).map(([k]) => k)).toEqual([])
  })

  it('define every cashOut.* key used by the cash-out components and the settings view', () => {
    const dir = path.resolve(__dirname, '../components/cashout')
    const files = fs.readdirSync(dir).filter((f) => f.endsWith('.vue')).map((f) => path.join(dir, f))
    files.push(path.resolve(__dirname, '../views/UserSettingsView.vue'))
    const used = new Set(files.flatMap((f) =>
      [...fs.readFileSync(f, 'utf-8').matchAll(/['"`]cashOut\.([A-Za-z0-9_.]+)['"`]/g)].map((m) => m[1])))
    expect(used.size).toBeGreaterThan(0)
    expect([...used].filter((k) => en[k] === undefined)).toEqual([])
  })
})
