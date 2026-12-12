import { describe, expect, it } from 'vitest'
import { readFileSync } from 'node:fs'
import { parse as parseVue } from '@vue/compiler-sfc'
import postcss from 'postcss'

const styles = file => postcss.parse(parseVue(readFileSync(new URL(file, import.meta.url), 'utf8')).descriptor.styles.map(s => s.content).join('\n'))
const app = styles('../../App.vue')
const form = styles('./CashOutForm.vue')
const history = styles('./CashOutHistoryList.vue')
const skeleton = styles('../SkeletonList.vue')

// Evaluate the declarations relevant to these contrast/motion/layout contracts.
function declaration(css, selector, prop, { width = 375, reduced = false } = {}) {
  let value
  css.walkRules(rule => {
    if (!rule.selectors.includes(selector)) return
    for (let parent = rule.parent; parent; parent = parent.parent) {
      if (parent.type !== 'atrule' || parent.name !== 'media') continue
      const min = parent.params.match(/min-width:\s*(\d+)px/)
      if (min && width < Number(min[1])) return
      if (parent.params.includes('prefers-reduced-motion') && !reduced) return
    }
    rule.walkDecls(prop, d => { value = d.value })
  })
  return value
}
function color(value, theme) {
  const variable = value.match(/^var\((--[^)]+)\)$/)?.[1]
  if (!variable) return value
  return (theme === 'light' && declaration(app, '[data-theme="light"]', variable)) || declaration(app, ':root', variable)
}
function luminance(hex) {
  const rgb = hex.slice(1).match(/../g).map(part => parseInt(part, 16) / 255).map(n => n <= .04045 ? n / 12.92 : ((n + .055) / 1.055) ** 2.4)
  return .2126 * rgb[0] + .7152 * rgb[1] + .0722 * rgb[2]
}
function contrast(a, b) {
  const values = [luminance(a), luminance(b)].sort((x, y) => y - x)
  return (values[0] + .05) / (values[1] + .05)
}

describe('cash-out accessibility contracts', () => {
  it.each(['light', 'dark'])('keeps small help and history text readable in %s', theme => {
    const background = color('var(--bg-primary)', theme)
    const card = color('var(--bg-card)', theme)
    expect(contrast(color(declaration(form, '.help', 'color'), theme), background)).toBeGreaterThanOrEqual(4.5)
    expect(contrast(color(declaration(history, '.line2', 'color'), theme), card)).toBeGreaterThanOrEqual(4.5)
  })
  it('keeps white balance labels readable at every gradient stop', () => {
    const stops = declaration(form, '.balance', 'background').match(/#[\da-f]{6}/gi)
    for (const stop of stops) expect(contrast('#ffffff', stop)).toBeGreaterThanOrEqual(4.5)
  })
  it('keeps the manage link readable on light cards', () => {
    expect(contrast(declaration(form, '.link', 'color'), '#ffffff')).toBeGreaterThanOrEqual(4.5)
  })
  it('stops history loading motion when reduced motion is requested', () => {
    expect(declaration(skeleton, '.skeleton-block', 'animation', { reduced: true })).toBe('none')
  })
  it('keeps the toast above the bottom nav through the last mobile width', () => {
    expect(declaration(app, '.toast', 'bottom', { width: 768 })).toBe('calc(84px + env(safe-area-inset-bottom))')
    expect(declaration(app, '.toast', 'bottom', { width: 769 })).toBe('24px')
  })
})
