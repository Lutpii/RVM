export function tabbableControls(root) {
  const controls = [...(root?.querySelectorAll?.('button, input, select, textarea, a[href], [tabindex]') || [])]
    .filter(el => !el.disabled && el.tabIndex !== -1 && el.type !== 'hidden'
      && !el.closest?.('[hidden], [inert], [aria-hidden="true"]'))
  return controls.filter(el => {
    if (el.type !== 'radio' || !el.name) return true
    const group = controls.filter(other => other.type === 'radio' && other.name === el.name && other.form === el.form)
    return el === (group.find(other => other.checked) || group[0])
  })
}

export function trapFocus(event, root, active = globalThis.document?.activeElement) {
  if (event.key !== 'Tab') return
  const controls = tabbableControls(root), first = controls[0], last = controls.at(-1)
  if (!first) { event.preventDefault(); root?.focus(); return }
  if (!controls.includes(active) || (event.shiftKey ? active === first : active === last)) {
    event.preventDefault(); (event.shiftKey ? last : first).focus()
  }
}

// Inert every sibling branch up to the body, including teleported overlays.
export function isolateModal(root) {
  const previous = []
  for (let branch = root; branch?.parentElement; branch = branch.parentElement) {
    for (const sibling of branch.parentElement.children) {
      if (sibling !== branch) { previous.push([sibling, sibling.inert]); sibling.inert = true }
    }
  }
  return () => { for (const [element, inert] of previous) element.inert = inert }
}
