// One status determines copy, icon and styling for public and saved vouchers.
// Same precedence as the server (App\Support\VoucherPolicy):
// unavailable > used > expired (now >= deadline) > valid. The deadline turns a
// stale "valid" into "expired" on an open screen; it never revives an expired,
// used or unavailable voucher. Rows from before the 14-day rule have no deadline.
export const VOUCHER_TIME_ZONE = 'Asia/Kuala_Lumpur'
const KNOWN = ['valid', 'used', 'expired', 'simulated', 'simulated_used', 'simulated_expired']

export function voucherDeadlineMs(row) {
  const ms = row?.expires_at ? Date.parse(row.expires_at) : NaN
  return Number.isFinite(ms) ? ms : null
}

export function voucherStatus(row, labels = 'voucher', nowMs = Date.now()) {
  const status = row?.status
  if (status === 'unavailable' || (status && !KNOWN.includes(status))) {
    return { state: 'unavailable', labelKey: 'demoRole.voucherUnavailable' }
  }
  if (row?.used_at || status === 'used' || status === 'simulated_used') {
    return { state: 'used', labelKey: `${labels}.statusUsed` }
  }
  const deadline = voucherDeadlineMs(row)
  if (status === 'expired' || status === 'simulated_expired' || (deadline !== null && nowMs >= deadline)) {
    return { state: 'expired', labelKey: 'voucherExpiry.statusExpired' }
  }
  return { state: 'valid', labelKey: `${labels}.statusValid` }
}

const LOCALE_TAGS = { en: 'en-GB', my: 'ms-MY', id: 'id-ID' }

// Always Malaysia time, whatever zone the browser is in.
export function formatVoucherDeadline(iso, locale = 'en') {
  return new Intl.DateTimeFormat(LOCALE_TAGS[locale] || 'en-GB', {
    timeZone: VOUCHER_TIME_ZONE, day: 'numeric', month: 'short', year: 'numeric',
    hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
  }).format(new Date(iso))
}

export function voucherValidityText(row, t, locale) {
  return voucherDeadlineMs(row) === null ? t('voucherExpiry.noExpiry')
    : t('voucherExpiry.validUntil', { date: formatVoucherDeadline(row.expires_at, locale) })
}
