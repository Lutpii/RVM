import { describe, it, expect } from 'vitest'
import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { messages } from './index.js'
import { createI18n } from 'vue-i18n'
import { baseCompile } from '@intlify/message-compiler'

function leaves(tree, prefix = '') {
  return Object.fromEntries(Object.entries(tree).flatMap(([key, value]) => {
    const name = prefix ? `${prefix}.${key}` : key
    return value && typeof value === 'object' ? Object.entries(leaves(value, name)) : [[name, value]]
  }))
}

// Compare each plural form independently: a missing interpolation in just one
// branch must not hide behind another branch that still has it.
function forms(text) {
  return text.split('|').map(part => [...part.replace(/\{'[^']*'\}/g, '').matchAll(/\{[^{}]+\}|@(?:\.[\w-]+)?:[\w.]+/g)].map(m => m[0]).sort())
}

describe('complete registered interfaces', () => {
  it('registers Tamil and renders critical instructions without English fallback', () => {
    expect(Object.keys(messages)).toContain('ta')
    const { t } = createI18n({ legacy: false, locale: 'ta', fallbackLocale: false, messages }).global
    expect(t('activity.itemsCount', { n: 2 }, 2)).toBe('2 பொருட்கள்')
    expect(t('rewards.cashOutValue', { rm: '5.00' })).toBe('உங்கள் புள்ளிகள் = RM 5.00')
    expect(t('rewards.validityForfeiture')).toContain('336')
    expect(t('rewards.validityForfeiture')).toContain('திரும்ப')
    expect(t('adminUi.egEmail')).toBe('எ.கா. swcorp@example.com')
  })

  it('Tamil interface prose is translated, with only the existing brand/unit exceptions', () => {
    expect(messages.ta).toBeDefined()
    const unchanged = new Set(['Ultra RVM', '{grams} g', '{factor} kg CO2e/kg'])
    const english = leaves(messages.en)
    for (const [key, text] of Object.entries(leaves(messages.ta || {}))) {
      if (!unchanged.has(text)) expect(text, key).toMatch(/[\u0B80-\u0BFF]/u)
      if (text === english[key]) expect(unchanged.has(text), key).toBe(true)
    }
  })

  it('renders Tamil actions and deposit, forfeiture and payout safeguards in their own contexts', () => {
    const { t } = createI18n({ legacy: false, locale: 'ta', fallbackLocale: false, messages }).global
    expect(t('adminUi.cashOut.open')).toBe('திற')
    expect(t('adminUi.mhOpen')).toBe('தீர்க்கப்படவில்லை')
    expect(t('pointChanges.remove')).toBe('கழி')
    expect(t('cashOut.manage.remove')).toBe('அகற்று')
    expect(t('adminUi.rewardTransName')).toBe('வெகுமதிப் பெயர்')
    const terms = t('rewards.validityForfeiture')
    for (const text of ['14', '336', 'இழக்கப்படும்', 'திரும்ப வழங்கப்படாது']) expect(terms).toContain(text)
    expect(t('receipt.pending')).toContain('மீண்டும் இட வேண்டாம்')
    expect(t('session.machineFaultHint')).toContain('பொருளைத் திரும்ப எடுத்து')
    expect(t('receipt.simulated')).toContain('இருப்பில் சேர்க்கப்படவில்லை')
    expect(t('demoRole.noMoney')).toBe('பணம் அனுப்பப்படாது.')
    expect(t('cashOut.confirm.warningBank')).toContain('மீட்க முடியாது')
  })

  it('registers Simplified Chinese with its exact identifier', () => {
    expect(Object.keys(messages)).toContain('zh-Hans')
    expect(messages).not.toHaveProperty('zh')
  })

  for (const [locale, tree] of Object.entries(messages)) {
    it(`all message forms compile without broken literal or linked syntax (${locale})`, () => {
      const errors = []
      for (const [key, text] of Object.entries(leaves(tree))) {
        baseCompile(text, { onError: error => errors.push(`${key}: ${error.message}`) })
      }
      expect(errors).toEqual([])
    })
    it(`all_merged_namespace_leaf_keys_placeholders_match (${locale})`, () => {
      const english = leaves(messages.en)
      const translated = leaves(tree)
      expect(Object.keys(translated).sort()).toEqual(Object.keys(english).sort())
      for (const [key, text] of Object.entries(translated)) {
        expect(typeof text, `${locale}.${key}`).toBe('string')
        expect(text.trim(), `${locale}.${key}`).not.toBe('')
        expect(text, `${locale}.${key}`).not.toMatch(/\uFFFD|Ã[\u0080-\u00BF]|Â[\u0080-\u00BF]|â[€™œž“”–—]/u)
        expect(forms(text), `${locale}.${key}`).toEqual(forms(english[key]))
      }
    })
  }

  it('renders Chinese plural/interpolation and critical cash/voucher instructions without English fallback', () => {
    const i18n = createI18n({ legacy: false, locale: 'zh-Hans', fallbackLocale: false, messages })
    expect(i18n.global.t('activity.itemsCount', { n: 2 }, 2)).toBe('2 件物品')
    expect(i18n.global.t('rewards.cashOutValue', { rm: '5.00' })).toBe('您的积分 = RM 5.00')
    expect(i18n.global.t('rewards.validityForfeiture')).toContain('336')
    expect(i18n.global.t('rewards.validityForfeiture')).toContain('不退还')
  })

  it('Chinese interface prose is translated, with a small explicit brand/unit allowlist', () => {
    const unchanged = new Set(['Ultra RVM', '{grams} g', '{factor} kg CO₂e/kg'])
    const english = leaves(messages.en)
    for (const [key, text] of Object.entries(leaves(messages['zh-Hans'] || {}))) {
      if (text === english[key]) expect(unchanged.has(text), key).toBe(true)
    }
  })

  it('uses context-specific Chinese for payout rejection, destination removal and reward names', () => {
    const { t } = createI18n({ legacy: false, locale: 'zh-Hans', fallbackLocale: false, messages }).global
    expect(t('pointChanges.remove')).toBe('扣除')
    expect(t('cashOut.manage.remove')).toBe('移除')
    expect(t('adminUi.cashOut.open')).toBe('打开')
    expect(t('adminUi.mhOpen')).toBe('待解决')
    for (const key of ['adminUi.cashOut.tabs.rejected', 'cashOut.tracker.rejected', 'cashOut.status.rejected']) {
      expect(t(key), key).toBe('已拒绝')
    }
    expect(t('adminUi.rewardTransName')).toBe('奖励名称')
    expect(t('adminUi.nameReq')).toBe('奖励名称 *')
    expect(t('adminUi.nameRequired')).toBe('奖励名称为必填。')
    expect(t('adminUi.egEmail')).toBe('例如 swcorp@example.com')
  })
})

const __dirname = path.dirname(fileURLToPath(import.meta.url))

describe('settings.* translation keys used in UserSettingsView.vue', () => {
  const vueSource = fs.readFileSync(
    path.resolve(__dirname, '../views/UserSettingsView.vue'),
    'utf-8'
  )
  const usedKeys = [...new Set(
    [...vueSource.matchAll(/settings\.[A-Za-z]+/g)].map((m) => m[0])
  )]

  it('finds at least one settings.* key referenced in the view (sanity check)', () => {
    expect(usedKeys.length).toBeGreaterThan(0)
  })

  for (const locale of Object.keys(messages)) {
    it(`are all defined in the "${locale}" locale`, () => {
      const missing = usedKeys.filter((key) => {
        const [, subKey] = key.split('.')
        return messages[locale].settings?.[subKey] === undefined
      })
      expect(missing, `locale "${locale}" is missing: ${missing.join(', ')}`).toEqual([])
    })
  }
})
