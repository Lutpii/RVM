// The "Points & machine settings" panel: one form over four admin endpoints.
// Save sends only the groups the admin changed, each as the full payload its
// endpoint validates.

const RANGES = {
  rvm: { plastic: [0, 9999], aluminum: [0, 9999], paper: [0, 9999], glass: [0, 9999] },
  compactor: { points_plastic: [0, 9999], points_aluminum: [0, 9999], plastic: [1, 10], aluminum: [1, 10] },
  composter: { points_per_kg: [1, 1000] },
  carbon: { aluminum: [0, 5], plastic: [0, 5], paper: [0, 5], glass: [0, 5], food_waste: [0.01, 5] },
}
const INTEGER_GROUPS = ['rvm', 'compactor', 'composter']
const GROUPS = Object.keys(RANGES)

const pick = (source, keys) => Object.fromEntries(keys.map((key) => [key, source?.[key]]))
const asNumber = (value) => (value === '' || value === null || value === undefined ? NaN : Number(value))

export function toForm({ reward, compactor, platform, carbon }) {
  return {
    rvm: pick(reward, Object.keys(RANGES.rvm)),
    compactor: pick(compactor, Object.keys(RANGES.compactor)),
    composter: platform ? { points_per_kg: platform.composter_points_per_kg } : null,
    carbon: pick(carbon, Object.keys(RANGES.carbon)),
  }
}

export function changedFields(saved, edited) {
  const changes = []
  for (const group of GROUPS) {
    if (!saved[group] || !edited[group]) continue
    for (const key of Object.keys(RANGES[group])) {
      const was = saved[group][key]
      const now = edited[group][key]
      if (asNumber(was) !== asNumber(now)) changes.push({ group, key, was, now })
    }
  }
  return changes
}

export function isValidForm(form) {
  return GROUPS.every((group) => {
    if (!form[group]) return true
    return Object.entries(RANGES[group]).every(([key, [min, max]]) => {
      const value = asNumber(form[group][key])
      if (!Number.isFinite(value) || value < min || value > max) return false
      return INTEGER_GROUPS.includes(group) ? Number.isInteger(value) : true
    })
  })
}

const numbers = (values) => Object.fromEntries(Object.entries(values).map(([k, v]) => [k, asNumber(v)]))

const SAVES = {
  rvm: (form) => ({ url: '/admin/reward-config', payload: numbers(form.rvm) }),
  compactor: (form) => ({ url: '/admin/compactor-settings', payload: numbers(pick(form.compactor, ['plastic', 'aluminum', 'points_plastic', 'points_aluminum'])) }),
  composter: (form) => ({ url: '/admin/platform/settings', payload: { composter_points_per_kg: asNumber(form.composter.points_per_kg) } }),
  carbon: (form) => ({ url: '/admin/carbon-factors', payload: numbers(form.carbon) }),
}

export function buildSettingsSaves(saved, edited) {
  const groups = new Set(changedFields(saved, edited).map((change) => change.group))
  return GROUPS.filter((group) => groups.has(group)).map((group) => SAVES[group](edited))
}

export function settingsSummary(form) {
  const join = (...values) => values.join(' · ')
  return {
    rvm: join(form.rvm.plastic, form.rvm.aluminum, form.rvm.paper),
    compactor: join(form.compactor.points_plastic, form.compactor.points_aluminum),
    limits: join(form.compactor.plastic, form.compactor.aluminum),
    composter: form.composter ? String(form.composter.points_per_kg) : null,
  }
}

/**
 * The draft to show after saving one section (X42). part is 'points' (rvm/compactor/composter)
 * or 'carbon'. The other section keeps its unsaved draft. The saved section takes the fresh
 * server values, unless the admin edited it while the save was running (draft differs from sent).
 */
export function draftAfterSave(part, fresh, draft, sent) {
  const copy = (value) => JSON.parse(JSON.stringify(value))
  const split = ({ carbon, ...points }) => ({ carbon, points })
  const same = (a, b) => JSON.stringify(a) === JSON.stringify(b)
  const [f, d, s] = [split(fresh), split(draft), split(sent)]
  if (part === 'carbon') {
    return copy({ ...d.points, carbon: same(d.carbon, s.carbon) ? f.carbon : d.carbon })
  }
  return copy({ ...(same(d.points, s.points) ? f.points : d.points), carbon: d.carbon })
}
