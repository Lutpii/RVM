// Balances change exclusively through replay-safe delta adjustments.
const FIELDS = ['name', 'is_verified']

export function userEditRequests(original, edited) {
  const fields = {}
  for (const key of FIELDS) {
    if (original[key] !== edited[key]) fields[key] = edited[key]
  }
  const requests = Object.keys(fields).length ? [fields] : []
  if (edited.role !== original.role) requests.push({ role: edited.role })
  return requests
}
