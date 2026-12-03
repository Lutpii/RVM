import { onScopeDispose, readonly, shallowRef } from 'vue'
import { haversineKm } from '@/utils/geo'
import { hasStationPin } from '@/utils/discoveryStations'

export function useNearestStation() {
  const state = shallowRef('idle')
  // Never export, persist or include the user's position in an outgoing request.
  const position = shallowRef(null)
  let active = true
  let attempted = false
  let permission = null
  let pending = null
  let cancel = null

  function permissionChanged() {
    if (!active) return
    if (permission.state === 'denied') {
      cancel?.()
      position.value = null
      if (attempted) state.value = 'blocked'
    } else if (permission.state === 'granted' && attempted && state.value !== 'ok') {
      void request()
    }
  }

  async function readPermission() {
    if (permission) return permission
    try {
      const result = await globalThis.navigator?.permissions?.query({ name: 'geolocation' })
      if (!active || !result) return null
      permission = result
      permission.addEventListener?.('change', permissionChanged)
    } catch { /* Safari/older browsers may not support this permission query. */ }
    return permission
  }

  function request() {
    if (!active) return Promise.resolve()
    if (pending) return pending
    attempted = true
    state.value = 'asking'
    pending = (async () => {
      const status = await readPermission()
      if (!active) return
      if (status?.state === 'denied') {
        position.value = null
        state.value = 'blocked'
        return
      }
      const geolocation = globalThis.navigator?.geolocation
      if (!geolocation) {
        position.value = null
        state.value = 'unavailable'
        return
      }
      await new Promise(resolve => {
        let finished = false
        let timer
        const finish = (nextState, coords = null) => {
          if (finished) return
          finished = true
          clearTimeout(timer)
          cancel = null
          if (active) {
            position.value = coords
            state.value = nextState
          }
          resolve()
        }
        cancel = () => finish('unavailable')
        timer = setTimeout(() => finish('unavailable'), 10000)
        try {
          geolocation.getCurrentPosition(
            result => {
              const coords = { latitude: result.coords.latitude, longitude: result.coords.longitude }
              finish(hasStationPin(coords) ? 'ok' : 'unavailable', hasStationPin(coords) ? coords : null)
            },
            error => finish(error.code === 1 ? (permission?.state === 'denied' ? 'blocked' : 'denied') : 'unavailable'),
            { timeout: 10000, maximumAge: 0, enableHighAccuracy: false },
          )
        } catch { finish('unavailable') }
      })
    })().finally(() => { pending = null })
    return pending
  }

  function distanceKm(station) {
    return position.value && hasStationPin(station) ? haversineKm(position.value, station) : null
  }

  function sortStations(list) {
    // Sorting a copy retains server order before permission and for equal/unknown distances.
    return [...list].sort((a, b) => (distanceKm(a) ?? Infinity) - (distanceKm(b) ?? Infinity))
  }

  onScopeDispose(() => {
    active = false
    cancel?.()
    position.value = null
    permission?.removeEventListener?.('change', permissionChanged)
  })
  return { state: readonly(state), request, distanceKm, sortStations }
}
