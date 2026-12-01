// One status determines copy, icon and styling for public and saved vouchers.
export function voucherStatus(row, labels = 'voucher') {
  const status = row?.status
  if (status === 'unavailable' || (status && !['valid', 'used', 'simulated', 'simulated_used'].includes(status))) {
    return { state: 'unavailable', labelKey: 'demoRole.voucherUnavailable' }
  }
  const used = !!row?.used_at || ['used', 'simulated_used'].includes(status)
  return { state: used ? 'used' : 'valid', labelKey: `${labels}.${used ? 'statusUsed' : 'statusValid'}` }
}
