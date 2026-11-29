import { describe, it, expect } from 'vitest'
import { toForm, changedFields, isValidForm, buildSettingsSaves, settingsSummary } from './machineSettings'

const raw = {
  reward: { plastic: 5, aluminum: 8, glass: 5, paper: 3 },
  compactor: { plastic: 3, aluminum: 3, points_plastic: 5, points_aluminum: 8 },
  platform: { composter_points_per_kg: 10, composter_kg_co2_per_kg: 0.44 },
  carbon: { aluminum: 0.226, plastic: 0.012, paper: 0.01, glass: 0.15, food_waste: 0.44 },
}
const clone = (form) => JSON.parse(JSON.stringify(form))

describe('toForm', () => {
  it('maps the four GET responses into one form', () => {
    expect(toForm(raw)).toEqual({
      rvm: { plastic: 5, aluminum: 8, paper: 3, glass: 5 },
      compactor: { points_plastic: 5, points_aluminum: 8, plastic: 3, aluminum: 3 },
      composter: { points_per_kg: 10 },
      carbon: { aluminum: 0.226, plastic: 0.012, paper: 0.01, glass: 0.15, food_waste: 0.44 },
    })
  })

  it('leaves Composter out when the platform is off', () => {
    expect(toForm({ ...raw, platform: null }).composter).toBeNull()
  })
})

describe('changedFields', () => {
  it('lists one edited value with its old and new value', () => {
    const saved = toForm(raw)
    const edited = clone(saved)
    edited.rvm.plastic = 6
    expect(changedFields(saved, edited)).toEqual([{ group: 'rvm', key: 'plastic', was: 5, now: 6 }])
  })

  it('is empty when nothing changed, even if a number came back as a string', () => {
    const saved = toForm(raw)
    const edited = clone(saved)
    edited.rvm.plastic = '5'
    expect(changedFields(saved, edited)).toEqual([])
  })
})

describe('isValidForm', () => {
  const withEdit = (group, key, value) => {
    const form = toForm(raw)
    form[group][key] = value
    return form
  }

  it('accepts the current values', () => {
    expect(isValidForm(toForm(raw))).toBe(true)
  })

  it.each([
    ['rvm', 'plastic', 2.5],
    ['rvm', 'plastic', ''],
    ['rvm', 'plastic', -1],
    ['compactor', 'plastic', 11],
    ['compactor', 'points_aluminum', 10000],
    ['composter', 'points_per_kg', 0],
    ['carbon', 'aluminum', 6],
    ['carbon', 'food_waste', 0],
    ['carbon', 'plastic', 'abc'],
  ])('rejects %s.%s = %p', (group, key, value) => {
    expect(isValidForm(withEdit(group, key, value))).toBe(false)
  })
})

describe('buildSettingsSaves', () => {
  it('sends nothing when nothing changed', () => {
    const saved = toForm(raw)
    expect(buildSettingsSaves(saved, clone(saved))).toEqual([])
  })

  it('sends only the compactor group for a compactor edit', () => {
    const saved = toForm(raw)
    const edited = clone(saved)
    edited.compactor.points_plastic = 4
    expect(buildSettingsSaves(saved, edited)).toEqual([
      { url: '/admin/compactor-settings', payload: { plastic: 3, aluminum: 3, points_plastic: 4, points_aluminum: 8 } },
    ])
  })

  it('always sends all four materials to reward-config', () => {
    const saved = toForm(raw)
    const edited = clone(saved)
    edited.rvm.paper = 4
    expect(buildSettingsSaves(saved, edited)).toEqual([
      { url: '/admin/reward-config', payload: { plastic: 5, aluminum: 8, glass: 5, paper: 4 } },
    ])
  })

  it('sends Composter points only, leaving its CO₂ factor to the CO₂ tab', () => {
    const saved = toForm(raw)
    const edited = clone(saved)
    edited.composter.points_per_kg = 12
    expect(buildSettingsSaves(saved, edited)).toEqual([
      { url: '/admin/platform/settings', payload: { composter_points_per_kg: 12 } },
    ])
  })

  it('sends all five CO₂ factors as numbers', () => {
    const saved = toForm(raw)
    const edited = clone(saved)
    edited.carbon.aluminum = '0.25'
    expect(buildSettingsSaves(saved, edited)).toEqual([
      { url: '/admin/carbon-factors', payload: { aluminum: 0.25, plastic: 0.012, paper: 0.01, glass: 0.15, food_waste: 0.44 } },
    ])
  })
})

describe('settingsSummary', () => {
  it('reads plastic · aluminium · paper and leaves glass out', () => {
    expect(settingsSummary(toForm(raw))).toEqual({ rvm: '5 · 8 · 3', compactor: '5 · 8', limits: '3 · 3', composter: '10' })
  })

  it('has no Composter part when the platform is off', () => {
    expect(settingsSummary(toForm({ ...raw, platform: null })).composter).toBeNull()
  })
})
