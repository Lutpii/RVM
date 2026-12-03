import { afterEach, expect, it } from 'vitest'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { materialIconSvg } from '@/utils/materialIcons'
import MaterialIcon from './MaterialIcon.vue'

const component = withClientRender(MaterialIcon, readFileSync(new URL('./MaterialIcon.vue', import.meta.url), 'utf8'))
let wrapper
afterEach(() => wrapper?.unmount())
function icon(props) {
  wrapper = mountHost(component, { props })
  return wrapper.find(node => node.type === 'svg')
}

it.each(['aluminum', 'plastic', 'glass', 'paper', 'food_waste'])('renders_same_svg_for_each_material (%s)', material => {
  const svg = icon({ material: material.toUpperCase() })
  expect(svg?.props['data-material-icon']).toBe(material)
  expect(svg.props.innerHTML).toBe(materialIconSvg(material))
  expect(svg.props.innerHTML).toContain('<path')
  expect(svg.props.innerHTML).not.toMatch(/stroke-width="(?!1\.5")/)
  expect(svg.props.viewBox).toBe('0 0 24 24')
  expect(svg.props.stroke).toBe('currentColor')
  expect(svg.props['stroke-width']).toBe('1.5')
  expect(svg.props['stroke-linecap']).toBe('round')
  expect(svg.props['stroke-linejoin']).toBe('round')
  expect(svg.props['aria-hidden']).toBe('true')
  expect(svg.props.role).toBeUndefined()
})
it.each(['styrofoam', 'constructor', '__proto__', '<svg onload=alert(1)>', null, undefined])('unknown_material_renders_nothing (%s)', material => {
  expect(icon({ material })).toBeUndefined()
})
it('label_makes_icon_accessible', () => {
  const svg = icon({ material: 'plastic', label: 'Plastic bottle' })
  expect(svg.props.role).toBe('img')
  expect(svg.props['aria-label']).toBe('Plastic bottle')
  expect(svg.props['aria-hidden']).toBeUndefined()
})
it.each([['sm', 16], ['md', 20], ['lg', 28], [undefined, 20], ['invalid', 20]])('sizes_are_fixed_tokens (%s)', (size, pixels) => {
  const svg = icon({ material: 'aluminum', size })
  expect(svg?.props.width).toBe(pixels)
  expect(svg.props.height).toBe(pixels)
  expect(svg.props.style.width).toBe(`${pixels}px`)
  expect(svg.props.style.height).toBe(`${pixels}px`)
})
