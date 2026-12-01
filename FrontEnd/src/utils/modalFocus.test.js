import { expect, it, vi } from 'vitest'
import { tabbableControls, trapFocus, isolateModal } from './modalFocus'

const control = (extra = {}) => ({ type: 'button', tabIndex: 0, focus: vi.fn(), ...extra })
it('only includes the checked radio in each named native group', () => {
  const a = control({ type: 'radio', name: 'role', checked: false })
  const b = control({ type: 'radio', name: 'role', checked: true })
  const c = control({ type: 'radio', name: 'role', checked: false })
  const save = control({ disabled: true }), first = control()
  expect(tabbableControls({ querySelectorAll: () => [first, a, b, c, save] })).toEqual([first, b])
  b.checked = false
  expect(tabbableControls({ querySelectorAll: () => [first, a, b, c] })).toEqual([first, a])
})
it('wraps from the sheet itself or a control that just became disabled', () => {
  const first = control(), last = control(), root = { querySelectorAll: () => [first, last] }
  const event = { key: 'Tab', preventDefault: vi.fn() }
  trapFocus(event, root, root); expect(first.focus).toHaveBeenCalled()
  trapFocus({ ...event, shiftKey: true }, root, control({ disabled: true }))
  expect(last.focus).toHaveBeenCalled()
})
it('makes background branches inert and restores their previous state', () => {
  const background = { inert: false }, alreadyInert = { inert: true }
  const body = { children: [background, alreadyInert] }, overlay = { parentElement: body, children: [] }
  body.children.push(overlay)
  const dialog = { parentElement: overlay }; overlay.children.push(dialog)
  const restore = isolateModal(dialog)
  expect(background.inert).toBe(true); restore()
  expect(background.inert).toBe(false); expect(alreadyInert.inert).toBe(true)
})
