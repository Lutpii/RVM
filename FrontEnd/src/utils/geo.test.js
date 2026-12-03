import { expect, it } from 'vitest'
import { haversineKm } from './geo'

it('known_coordinate_distance', () => {
  // One degree on the equator is about 111.195 km.
  expect(haversineKm({ latitude: 0, longitude: 0 }, { latitude: 0, longitude: 1 })).toBeCloseTo(111.195, 3)
  expect(haversineKm({ latitude: 90, longitude: 0 }, { latitude: -90, longitude: 0 })).toBeCloseTo(20015.087, 3)
})

it('zero_coordinate_valid', () => {
  expect(haversineKm({ latitude: 0, longitude: 0 }, { latitude: 0, longitude: 0 })).toBe(0)
})
