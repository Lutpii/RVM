import { computed, ref, shallowRef, watch, onUnmounted, readonly } from 'vue'
import api, { isKioskMode } from '@/services/api'
import { pointBalance } from '@/utils/pointIntegers'

export function usePointNotices(auth, blocked = () => false) {
  const rows = ref([]), error = shallowRef(false)
  const visible = shallowRef(globalThis.document?.visibilityState !== 'hidden')
  const scope = computed(() => JSON.stringify([auth.user?.id,auth.token,auth.user?.account_role ?? auth.user?.role,auth.mustChangePassword,blocked()]))
  const currency = () => (auth.user?.account_role ?? auth.user?.role) === 'demo' ? 'demo' : 'real'
  // Admins never receive point notices, so they do not poll for them.
  const enabled = () => !!auth.user?.id && !!auth.token && !auth.mustChangePassword && (auth.user?.account_role ?? auth.user?.role) !== 'admin' && !blocked() && !isKioskMode()
  let generation = 0, fetching = false, acknowledged = new Set()
  const current = (ticket, identity) => ticket === generation && identity === scope.value && enabled()
  async function refresh() {
    if (!enabled() || fetching) return
    const ticket = generation, identity = scope.value
    fetching = true
    try {
      const {data} = await api.get('/user/point-notices')
      if (!current(ticket,identity)) return
      if (!data?.success || !Array.isArray(data.notices)) throw Error('Invalid notice response')
      const next = data.notices.filter(n => n.currency === currency() && ['add','remove'].includes(n.direction) && Number.isSafeInteger(n.id) && n.id > 0 && !acknowledged.has(n.id)).map(n=>({
        id:n.id,currency:n.currency,direction:n.direction,points:pointBalance(n.points),reason_code:n.reason_code,reason_text:n.reason_text,
      }))
      const known = new Set(rows.value.map(row=>row.id))
      rows.value = next; error.value = false
      // Canonical refresh replaces cached balances, without adding deltas locally.
      // Only when a new notice arrived: the 30 s poll must not reload /me each time.
      if (next.some(row=>!known.has(row.id))) auth.fetchMe?.()
    } catch { if (current(ticket,identity) && rows.value.length === 0) error.value = true }
    finally { if (current(ticket,identity)) fetching = false }
  }
  async function ack(ids, displayedScope) {
    if (!enabled() || displayedScope !== scope.value || ids.length === 0) return false
    const ticket = generation, identity = scope.value
    try {
      const {data} = await api.post('/user/point-notices/seen',{ids:[...ids]})
      if (!current(ticket,identity) || !data?.success) return false
      ids.forEach(id=>acknowledged.add(id))
      rows.value = rows.value.filter(row=>!acknowledged.has(row.id))
      return true
    } catch { return false }
  }
  watch(scope,()=>{
    const ticket=++generation
    fetching=false;acknowledged=new Set();rows.value=[];error.value=false
    // Invalidate immediately, but coalesce one principal's synchronous auth updates.
    Promise.resolve().then(()=>{if(ticket===generation)refresh()})
  }, {immediate:true,flush:'sync'})
  const onReturn = () => { visible.value = globalThis.document?.visibilityState !== 'hidden'; if (visible.value) refresh() }
  globalThis.window?.addEventListener('focus',onReturn)
  globalThis.window?.addEventListener('pageshow',onReturn)
  globalThis.document?.addEventListener('visibilitychange',onReturn)
  const timer = setInterval(()=>{if(visible.value)refresh()},30000)
  onUnmounted(()=>{
    generation++;clearInterval(timer)
    globalThis.window?.removeEventListener('focus',onReturn)
    globalThis.window?.removeEventListener('pageshow',onReturn)
    globalThis.document?.removeEventListener('visibilitychange',onReturn)
  })
  return {rows:readonly(rows),error:readonly(error),visible:readonly(visible),scope,refresh,ack}
}
