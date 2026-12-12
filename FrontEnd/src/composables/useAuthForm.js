import { onUnmounted, watch } from 'vue'
import { useAuthStore } from '@/store/auth'

// Each continuation belongs to the component, its route visit and one attempt.
// In particular, finally is a write just like success/error/navigation.
export function useAuthForm(route) {
  const auth = useAuthStore()
  let alive = true
  let lastTicket = null
  const context = () => route.fullPath || route.path || ''
  watch(context, value => auth.setAuthContext(value), { flush: 'sync' })
  const begin = () => { lastTicket = auth.beginAuthAttempt(context()); return lastTicket }
  const current = ticket => alive && auth.isAuthAttemptCurrent(ticket, context())
  onUnmounted(() => {
    if (lastTicket && current(lastTicket)) auth.invalidateAuthAttempts()
    alive = false
  })
  return { begin, current }
}
