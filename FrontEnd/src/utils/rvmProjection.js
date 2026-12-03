// Apply only to RVM payloads. Composter weight_kg is an independent reading.
export function rvmProjection(value) {
  if (Array.isArray(value)) return value.map(rvmProjection)
  if (!value || typeof value !== 'object') return value
  return Object.fromEntries(Object.entries(value)
    .filter(([key]) => key !== 'weight' && key !== 'weight_grams')
    .map(([key, item]) => [key, rvmProjection(item)]))
}
