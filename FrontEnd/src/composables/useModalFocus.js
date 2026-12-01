import { watch, nextTick, onBeforeUnmount } from 'vue'
import { isolateModal, tabbableControls, trapFocus } from '@/utils/modalFocus'

export function useModalFocus(root, open, initialFocus) {
  let opener, restoreBackground
  function restore() {
    restoreBackground?.(); restoreBackground = null
    opener?.focus?.(); opener = null
  }
  watch(open, async value => {
    if (!value) { restore(); return }
    opener = globalThis.document?.activeElement
    await nextTick()
    if (!open() || !root.value) return
    restoreBackground = isolateModal(root.value)
    ;(initialFocus?.() || tabbableControls(root.value)[0] || root.value).focus()
  }, { immediate: true })
  onBeforeUnmount(restore)
  return event => trapFocus(event, root.value)
}
