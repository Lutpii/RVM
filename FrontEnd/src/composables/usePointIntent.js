import { shallowRef, watch, onUnmounted } from 'vue'
import api from '@/services/api'

export const isRequestKey = key => typeof key === 'string' && /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(key)

// A single outstanding intent owns its storage slot until a proven outcome.
// Scope changes invalidate continuations, never delete another principal's proof.
export function usePointIntent(getScope, storageKey, validate) {
  const pending = shallowRef(null), busy = shallowRef(false), error = shallowRef(null)
  let generation = 0
  const signature = () => JSON.stringify(getScope())
  function read(key, scope) {
    const raw = sessionStorage.getItem(key)
    if (raw === null) return null
    const value = JSON.parse(raw)
    if (!isRequestKey(value?.request_key) || !validate(value, scope)) throw Error('Invalid stored intent')
    return value
  }
  watch(signature, () => {
    generation++; busy.value = false; pending.value = null; error.value = null
    const scope = getScope()
    if (!scope.enabled) return
    try { pending.value = read(storageKey(scope), scope) }
    catch { error.value = {kind:'storage'} }
  }, {immediate:true, flush:'sync'})
  onUnmounted(() => { generation++ })

  async function send(payload, endpoint, toWire = value => value) {
    const scope = getScope()
    if (!scope.enabled || busy.value || error.value?.kind === 'storage') return null
    const ticket = generation, identity = signature(), key = storageKey(scope)
    const current = () => ticket === generation && signature() === identity
    let intent
    try {
      intent = read(key, scope)
      if (!intent) {
        intent = {...payload, request_key:crypto.randomUUID()}
        if (!validate(intent, scope)) throw Error('Invalid intent')
        const serialized = JSON.stringify(intent)
        sessionStorage.setItem(key, serialized)
        if (sessionStorage.getItem(key) !== serialized) throw Error('Storage did not persist')
      }
      pending.value = intent
    } catch { error.value = {kind:'storage'}; return null }
    busy.value = true; error.value = null
    function clear() {
      // Compare before deletion, even though sessionStorage is tab-local.
      if (sessionStorage.getItem(key) !== JSON.stringify(intent)) throw Error('Intent changed')
      sessionStorage.removeItem(key)
      if (sessionStorage.getItem(key) !== null) throw Error('Intent retained')
      pending.value = null
    }
    try {
      const {data} = await api.post(endpoint(intent), toWire(intent))
      if (!current()) return null
      if (data?.success !== true) { error.value = {kind:'unresolved'}; return null }
      try { clear() } catch { error.value = {kind:'storage'}; return null }
      return data
    } catch (cause) {
      if (!current()) return null
      const status = cause.response?.status
      // Conflicts, aborts, timeouts, maintenance and all server errors retain proof.
      const noWriteConflict = status === 409 && cause.response?.data?.code === 'simulated_cash_outs_open'
      if ([400,401,403,404,422].includes(status) || noWriteConflict) {
        try { clear() } catch { error.value = {kind:'storage'}; return null }
        error.value = {kind:'rejected', data:cause.response?.data}
      } else error.value = {kind:'unresolved', data:cause.response?.data}
      return null
    } finally { if (current()) busy.value = false }
  }
  return {pending,busy,error,send}
}
