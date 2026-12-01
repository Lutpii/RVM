// Admin "Edit user" form: the server refuses a role change and a balance
// change in one request, so send only what changed, balance first, role last.
// (Setting real points to 0 first is also what user -> demo requires.)
const FIELDS = ['name', 'total_points', 'is_verified']

const same = (key, a, b) => (key === 'total_points' ? Number(a) === Number(b) : a === b)

export function userEditRequests(original, edited) {
  const fields = {}
  for (const key of FIELDS) {
    if (!same(key, original[key], edited[key])) fields[key] = key === 'total_points' ? Number(edited[key]) : edited[key]
  }
  const requests = Object.keys(fields).length ? [fields] : []
  if (edited.role !== original.role) requests.push({ role: edited.role })
  return requests
}
