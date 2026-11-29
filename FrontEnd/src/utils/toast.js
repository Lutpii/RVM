import { ref } from 'vue'

export function createToast() {
  const toastState = ref({ show: false, message: '', type: 'success' })
  let timer = null
  function hideToast() {
    clearTimeout(timer)
    timer = null
    toastState.value.show = false
  }
  function showToast(message, type = 'success') {
    clearTimeout(timer)
    toastState.value = { show: true, message, type }
    timer = setTimeout(hideToast, 4000)
  }
  return { toastState, showToast, hideToast }
}
