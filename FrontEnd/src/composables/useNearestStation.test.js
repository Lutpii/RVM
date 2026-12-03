import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { effectScope } from 'vue'
import { useNearestStation } from './useNearestStation'

let scope, gps, success, fail, permission, listener
const settle = async () => { for (let i = 0; i < 6; i++) await Promise.resolve() }
beforeEach(() => {
  permission = { state: 'prompt', addEventListener: vi.fn((_, cb) => { listener = cb }), removeEventListener: vi.fn() }
  vi.stubGlobal('navigator', { permissions: { query: vi.fn(async () => permission) }, geolocation: {
    getCurrentPosition: vi.fn((ok, bad) => { success = ok; fail = bad }),
  } })
  scope = effectScope()
  gps = scope.run(() => useNearestStation())
})
afterEach(() => { scope.stop(); vi.unstubAllGlobals(); vi.useRealTimers() })

it('unknown_distance_last', async () => {
  const list = [{ id: 'far', latitude: 0, longitude: 2 }, { id: 'unknown', latitude: null, longitude: null }, { id: 'near', latitude: 0, longitude: 0 }, { id: 'tie', latitude: '0', longitude: '0' }]
  expect(gps.sortStations(list).map(s => s.id)).toEqual(['far', 'unknown', 'near', 'tie'])
  const request = gps.request(); await settle()
  success({ coords: { latitude: 0, longitude: 0 } }); await request
  expect(gps.state.value).toBe('ok')
  expect(gps.distanceKm(list[2])).toBe(0)
  expect(gps.distanceKm(list[1])).toBeNull()
  expect(gps.sortStations(list).map(s => s.id)).toEqual(['near', 'tie', 'far', 'unknown'])
  expect(list.map(s => s.id)).toEqual(['far', 'unknown', 'near', 'tie'])
})

it('one shot, duplicate click and ten second timeout', async () => {
  vi.useFakeTimers()
  const pending = gps.request(); await settle()
  gps.request(); await settle()
  expect(navigator.geolocation.getCurrentPosition).toHaveBeenCalledTimes(1)
  expect(navigator.geolocation.getCurrentPosition.mock.calls[0][2]).toMatchObject({ timeout: 10000 })
  await vi.advanceTimersByTimeAsync(10000); await pending
  expect(gps.state.value).toBe('unavailable')
  success({ coords: { latitude: 0, longitude: 0 } })
  expect(gps.state.value).toBe('unavailable')
})

it('permission revocation forgets the position; listener and late callbacks stop with scope', async () => {
  const pending = gps.request(); await settle()
  success({ coords: { latitude: 0, longitude: 0 } }); await pending
  permission.state = 'denied'; listener(); await settle()
  expect(gps.state.value).toBe('blocked')
  expect(gps.distanceKm({ latitude: 0, longitude: 0 })).toBeNull()
  scope.stop()
  expect(permission.removeEventListener).toHaveBeenCalledWith('change', listener)
  permission.state = 'granted'; listener(); await settle()
  expect(navigator.geolocation.getCurrentPosition).toHaveBeenCalledTimes(1)
})

it('permission API failure falls back and invalid positions stay unavailable', async () => {
  navigator.permissions.query.mockRejectedValue(new Error('unsupported'))
  const pending = gps.request(); await settle()
  success({ coords: { latitude: NaN, longitude: 1 } }); await pending
  expect(gps.state.value).toBe('unavailable')
  expect(gps.distanceKm({ latitude: 0, longitude: 0 })).toBeNull()
})

it('unmount settles an in-flight request and ignores its completion', async () => {
  const pending = gps.request(); await settle()
  scope.stop(); await pending
  success({ coords: { latitude: 0, longitude: 0 } })
  expect(gps.distanceKm({ latitude: 0, longitude: 0 })).toBeNull()
})
