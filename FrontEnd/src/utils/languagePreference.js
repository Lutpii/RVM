import { isKioskFlowRoute } from './kioskFlow'

export const LANGUAGES = [
  { code: 'en', short: 'EN', label: 'English' },
  { code: 'my', short: 'MY', label: 'Bahasa Melayu' },
  { code: 'zh-Hans', short: 'CN', label: '简体中文' },
  { code: 'ta', short: 'TA', label: 'தமிழ்' },
  { code: 'id', short: 'ID', label: 'Bahasa Indonesia' },
]
export const PUBLIC_LANGUAGES = LANGUAGES.filter(l => l.code !== 'id')
export const isLanguage = code => LANGUAGES.some(l => l.code === code)
const isDeviceLanguage = code => PUBLIC_LANGUAGES.some(l => l.code === code)
export const browserStorage = () => { try { return globalThis.localStorage } catch { return undefined } }
export const isKioskLanguageRoute = route => isKioskFlowRoute(route) || /^\/(demo-)?kiosk\//.test(route?.path || '')
const visitChoices = new WeakMap()
const unavailableStorageChoices = {}
function visit(storage) {
  if (!storage || typeof storage !== 'object') return unavailableStorageChoices
  if (!visitChoices.has(storage)) visitChoices.set(storage, {})
  return visitChoices.get(storage)
}

export function resolveStoredLanguage(storage = browserStorage(), context = 'public') {
  if (visit(storage)[context]) return visit(storage)[context]
  try {
    const legacy = storage?.getItem('rvm_lang')
    for (const key of ['rvm_lang_public', 'rvm_lang_kiosk']) {
      if (storage?.getItem(key) == null) {
        try { storage?.setItem(key, isDeviceLanguage(legacy) ? legacy : 'en') } catch { /* do not lose readable choices */ }
      }
    }
    const value = storage?.getItem(context === 'kiosk' ? 'rvm_lang_kiosk' : 'rvm_lang_public')
    return isDeviceLanguage(value) ? value : 'en'
  } catch { return 'en' }
}
export function effectiveLanguage({ route, user, storage = browserStorage() } = {}) {
  if (isKioskLanguageRoute(route)) return resolveStoredLanguage(storage, 'kiosk')
  return isLanguage(user?.preferred_language) ? user.preferred_language : resolveStoredLanguage(storage)
}
const INTL = { en: 'en-GB', my: 'ms-MY', id: 'id-ID', 'zh-Hans': 'zh-Hans-MY', ta: 'ta-MY' }
export const intlLocale = code => INTL[code] || INTL.en
export const htmlLang = code => code === 'my' ? 'ms' : isLanguage(code) ? code : 'en'
export function applyLanguage(code, { locale, storage, doc, context = 'public' } = {}) {
  if (!(context === 'account' ? isLanguage(code) : isDeviceLanguage(code))) return false
  if (context !== 'account') {
    try {
      if (!storage) throw new Error('Storage unavailable')
      storage.setItem(context === 'kiosk' ? 'rvm_lang_kiosk' : 'rvm_lang_public', code)
      delete visit(storage)[context]
    } catch { visit(storage)[context] = code }
  }
  locale.value = code
  if (doc?.documentElement) doc.documentElement.lang = htmlLang(code)
  return true
}
