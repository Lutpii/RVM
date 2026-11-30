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

// Parse decimal currency without floating-point rounding or partial matches.
export function parseRmInput(text) {
  const match = String(text ?? '').trim().match(/^(?:RM\s*)?(\d+)(?:[.,](\d{1,2}))?$/i)
  if (!match) return null
  const sen = Number(match[1]) * 100 + Number((match[2] || '').padEnd(2, '0'))
  return Number.isSafeInteger(sen) ? sen : null
}

export function validateAmount(settings, balancePoints, remainingSen, sen) {
  const unit = senPerUnit(settings)
  const points = sen === null ? 0 : sen / unit * settings.points_per_unit
  let error = null
  if (sen === null || !Number.isSafeInteger(sen) || sen < 0) error = 'empty'
  else if (sen % unit !== 0) error = 'not_unit'
  else if (points < settings.min_points) error = 'below_min'
  else if (points > balancePoints) error = 'above_balance'
  else if (sen > remainingSen) error = 'above_daily'
  return { sen, points, error }
}

export async function refreshCashOutAmount(loadConfig, balancePoints, text) {
  const config = await loadConfig()
  return { config, amount: validateAmount(config.settings, balancePoints, config.remaining_today_sen, parseRmInput(text)) }
}

// Only valid shortcuts; All always represents the largest whole-unit amount.
export function amountChips(settings, balancePoints, remainingSen) {
  const allSen = Math.min(senForPoints(settings, balancePoints), Math.floor(remainingSen / senPerUnit(settings)) * senPerUnit(settings))
  const fixed = [500, 1000].filter(sen => sen !== allSen).map(sen => ({ key: `rm${sen / 100}`, label: rmLabel(sen), ...validateAmount(settings, balancePoints, remainingSen, sen) }))
  return [...fixed, { key: 'all', label: 'All', ...validateAmount(settings, balancePoints, remainingSen, allSen) }]
    .filter(c => c.error === null)
    .map(({ error, ...chip }) => chip)
}

export function maxCashOutSen(settings, balancePoints, remainingSen) {
  if (!settings || !(settings.points_per_unit > 0) || !(senPerUnit(settings) > 0)) return null
  return amountChips(settings, balancePoints, remainingSen).find(chip => chip.key === 'all')?.sen ?? null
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
