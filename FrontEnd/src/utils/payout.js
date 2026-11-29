// Cash-out helpers shared by the user and admin screens. The backend
// (App\Services\CashOut\PayoutDestination) applies the same rules; these exist
// so the form can validate and preview before a request is sent.

export function normalizeMobile(input) {
  let value = String(input ?? '').replace(/[\s-]+/g, '')
  if (value.startsWith('+60')) value = value.slice(1)
  else if (value.startsWith('0')) value = '60' + value.slice(1)
  else if (value.startsWith('1')) value = '60' + value
  return /^601[0-9]{8,9}$/.test(value) ? value : null
}

export function normalizeBankAccount(input) {
  const value = String(input ?? '').replace(/[\s-]+/g, '')
  return /^[0-9]{6,20}$/.test(value) ? value : null
}

// 60123456789 -> "+60 12-345 6789"; 601112345678 -> "+60 11-1234 5678".
export function formatMobile(normalized) {
  const local = String(normalized ?? '').slice(2)
  const tail = local.slice(-4)
  return `+60 ${local.slice(0, 2)}-${local.slice(2, local.length - 4)} ${tail}`
}

export function maskAccount(type, account) {
  const value = String(account ?? '')
  if (type === 'bank') return '•••• ' + value.slice(-4)
  return '+60 ' + value.slice(2, 4) + '-' + '•'.repeat(Math.max(0, value.length - 8)) + ' ' + value.slice(-4)
}

function senPerUnit(settings) {
  return Math.round(Number(settings.rm_per_unit) * 100)
}

export function pointsForSen(settings, sen) {
  return Math.ceil(sen / senPerUnit(settings)) * settings.points_per_unit
}

function senForPoints(settings, points) {
  return Math.floor(points / settings.points_per_unit) * senPerUnit(settings)
}

function rmLabel(sen) {
  return 'RM ' + (sen % 100 === 0 ? String(sen / 100) : (sen / 100).toFixed(2))
}

// RM 1 / 5 / 10 / All. "All" is the largest multiple of points_per_unit that both
// the balance and today's remaining allowance can cover. A fixed chip rounds its points
// up to whole units, so its amount is derived back from those points (X36): at
// 100 pts = RM 0.30 the "RM 1" chip is 400 pts = RM 1.20, exactly what the backend records.
// `key` stays stable when a rate change alters the label.
export function amountChips(settings, balancePoints, remainingSen) {
  const fixed = [100, 500, 1000].map(requested => {
    const points = pointsForSen(settings, requested)
    const sen = senForPoints(settings, points)
    return { key: `rm${requested / 100}`, label: rmLabel(sen), points, sen, disabled: points > balancePoints || sen > remainingSen }
  })
  const unitsByBalance = Math.floor(balancePoints / settings.points_per_unit)
  const unitsByAllowance = Math.floor(remainingSen / senPerUnit(settings))
  const allPoints = Math.min(unitsByBalance, unitsByAllowance) * settings.points_per_unit
  const all = { key: 'all', label: 'All', points: allPoints, sen: senForPoints(settings, allPoints), disabled: allPoints <= 0 }
  return [...fixed, all]
}

const STATUS = {
  pending: { labelKey: 'cashOut.status.awaitingTransfer', icon: 'PhHourglassMedium', tone: 'amber' },
  processing: { labelKey: 'cashOut.status.inTransfer', icon: 'PhArrowsLeftRight', tone: 'blue' },
  paid: { labelKey: 'cashOut.status.paid', icon: 'PhCheckCircle', tone: 'green' },
  rejected: { labelKey: 'cashOut.status.rejected', icon: 'PhXCircle', tone: 'red' },
  failed: { labelKey: 'cashOut.status.failed', icon: 'PhWarningCircle', tone: 'red' },
}

export function statusMeta(status) {
  return STATUS[status] ?? STATUS.pending
}

export function newOperationId() {
  return crypto.randomUUID()
}

// Admin queue "waiting" column: 20 min, 3 h, 1 d 4 h (wall-clock time since the request).
export function waitingLabel(createdAt, now = new Date()) {
  const minutes = Math.max(0, Math.floor((now - new Date(createdAt)) / 60000))
  if (minutes < 60) return `${minutes} min`
  const hours = Math.floor(minutes / 60)
  if (hours < 24) return `${hours} h`
  return `${Math.floor(hours / 24)} d ${hours % 24} h`
}
