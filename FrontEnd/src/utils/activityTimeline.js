// Presentation for canonical server Activity events; no client merging or filtering.
const DAY_MS = 24 * 60 * 60 * 1000
function time(ts) {
  const t = ts ? new Date(ts).getTime() : NaN
  return Number.isFinite(t) ? t : NaN
}

// Presentation only: ordering, filtering and canonical identities belong to the API.
export function presentActivityEvents(events = []) {
  return events.map(e => ({
    id:e.id, kind:e.kind, timestamp:e.occurred_at, pointsChange:e.points,
    materials:e.materials || [], material:e.materials?.[0] ?? null,
    simulated:e.simulated === true, isDemo:e.currency === 'demo', item:e.item,
    title:e.item?.reward_name ?? e.item?.description ?? '',
    publicReason:e.public_reason ? {code:e.public_reason.code ?? null,text:e.public_reason.text ?? null} : null,
    sessionCode:e.item?.session_code, machineName:e.item?.machine_name, itemCount:e.item?.total_items ?? 0,
    amountSen:e.item?.amount_sen, provider:e.item?.destination?.provider ?? null,
    destinationType:e.item?.destination?.type ?? null, status:e.item?.status,
  }))
}

// Groups by Malaysia calendar day, independently of the device timezone.
export function groupByDay(entries = [], now = new Date()) {
  const formatter = new Intl.DateTimeFormat('en-CA', { timeZone:'Asia/Kuala_Lumpur', year:'numeric', month:'2-digit', day:'2-digit' })
  const startOf = d => {
    const p = Object.fromEntries(formatter.formatToParts(d).map(part => [part.type, part.value]))
    return Date.parse(`${p.year}-${p.month}-${p.day}T00:00:00Z`)
  }
  const today = startOf(now)
  const groups = new Map()
  const unknown = []
  for (const e of entries) {
    const t = time(e.timestamp)
    if (!Number.isFinite(t)) { unknown.push(e); continue }
    const day = startOf(new Date(t))
    if (!groups.has(day)) groups.set(day, [])
    groups.get(day).push(e)
  }
  const out = [...groups.entries()].sort((a, b) => b[0] - a[0]).map(([day, list]) => ({
    key: String(day),
    kind: day === today ? 'today' : day === today - DAY_MS ? 'yesterday' : 'date',
    date: new Date(day),
    entries: list,
  }))
  if (unknown.length) out.push({ key: 'unknown', kind: 'unknown', date: null, entries: unknown })
  return out
}
