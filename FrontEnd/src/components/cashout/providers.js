import tng from '@/assets/ewallet/tng.png'
import shopeepay from '@/assets/ewallet/shopeepay.png'
import grabpay from '@/assets/ewallet/grabpay.png'
import boost from '@/assets/ewallet/boost.svg'

// Keys are the exact provider strings the backend stores (config/payout.php).
export const EWALLET_LOGOS = {
  "Touch 'n Go eWallet": tng,
  ShopeePay: shopeepay,
  GrabPay: grabpay,
  Boost: boost,
}

export const EWALLET_SHORT = {
  "Touch 'n Go eWallet": "Touch 'n Go",
  ShopeePay: 'ShopeePay',
  GrabPay: 'GrabPay',
  Boost: 'Boost',
}

export function rm(sen) {
  return (Number(sen || 0) / 100).toFixed(2)
}
