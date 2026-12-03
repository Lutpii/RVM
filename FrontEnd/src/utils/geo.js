// Great-circle distance in kilometres; callers validate coordinates first.
export function haversineKm(a, b) {
  const radians = value => Number(value) * Math.PI / 180
  const latDelta = radians(b.latitude - a.latitude)
  const lonDelta = radians(b.longitude - a.longitude)
  const h = Math.sin(latDelta / 2) ** 2
    + Math.cos(radians(a.latitude)) * Math.cos(radians(b.latitude)) * Math.sin(lonDelta / 2) ** 2
  return 6371 * 2 * Math.asin(Math.sqrt(Math.min(1, Math.max(0, h))))
}
