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

// Files may be supplied later; unrecognised or missing files use the building icon.
const bankFiles = import.meta.glob('@/assets/banks/*.{svg,png}', { eager: true, import: 'default' })
export const BANK_LOGOS = Object.fromEntries(Object.entries(bankFiles).map(([path, url]) => [path.split('/').pop().replace(/\.(svg|png)$/, ''), url]))
export const BANK_KEY_BY_NAME = {
  "Maybank": "maybank",
  "CIMB": "cimb",
  "Public Bank": "public_bank",
  "RHB": "rhb",
  "Hong Leong Bank": "hong_leong",
  "AmBank": "ambank",
  "Bank Islam": "bank_islam",
  "BSN": "bsn",
  "Bank Rakyat": "bank_rakyat",
  "Affin Bank": "affin",
  "Alliance Bank": "alliance",
  "OCBC": "ocbc",
  "UOB": "uob",
  "HSBC": "hsbc",
  "Standard Chartered": "standard_chartered",
  "Agrobank": "agrobank",
  "Bank Muamalat": "muamalat",
  "MBSB Bank": "mbsb",
  "Bank of China (Malaysia)": "bank_of_china",
  "ICBC": "icbc",
  "Co-opbank Pertama": "coopbank_pertama",
  "GXBank": "gxbank",
  "AEON Bank": "aeon_bank",
  "Boost Bank": "boost_bank",
  "KAF Digital Bank": "kaf_digital",
  "Ryt Bank": "ryt_bank"
}
export function providerLogoSource(type, provider, bankCode = null, failed = false, bankLogos = BANK_LOGOS) {
  if (failed) return null
  return type === 'bank' ? bankLogos[bankCode || BANK_KEY_BY_NAME[provider]] || null : EWALLET_LOGOS[provider] || null
}
