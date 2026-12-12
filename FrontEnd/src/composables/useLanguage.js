import { computed, ref, watch, onUnmounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import { LANGUAGES, PUBLIC_LANGUAGES, effectiveLanguage, isKioskLanguageRoute, browserStorage, applyLanguage } from '@/utils/languagePreference'
export * from '@/utils/languagePreference'

export function useLanguage({ account = false, sync = false } = {}) {
  const { locale } = useI18n()
  const route = useRoute()
  const auth = useAuthStore()
  const saving = ref(false)
  const error = ref(false)
  let alive = true
  onUnmounted(() => { alive = false })
  const context = computed(() => isKioskLanguageRoute(route) ? 'kiosk' : auth.isLoggedIn ? 'account' : 'public')
  const languages = computed(() => account && context.value === 'account' ? LANGUAGES : PUBLIC_LANGUAGES)
  const currentLanguage = computed(() => LANGUAGES.find(l => l.code === locale.value) || LANGUAGES[0])
  const doc = () => typeof document === 'undefined' ? undefined : document
  watch(() => [route?.fullPath, auth.user?.id, auth.user?.preferred_language, auth.isLoggedIn], () => {
    applyLanguage(effectiveLanguage({ route, user: auth.isLoggedIn ? auth.user : null }), { locale, doc: doc(), context: 'account' })
    saving.value = false
    error.value = false
  }, { immediate: sync, flush: 'sync' })
  async function setLanguage(code) {
    if (saving.value || !languages.value.some(l => l.code === code)) return false
    error.value = false
    if (context.value !== 'account') return applyLanguage(code, { locale, storage: browserStorage(), doc: doc(), context: context.value })
    saving.value = true
    const path = route.fullPath
    const result = await auth.saveLanguage(code, path)
    if (!alive || result.stale || route.fullPath !== path) return null
    saving.value = false
    error.value = !!result.error
    return result.success === true
  }
  return { locale, languages, currentLanguage, setLanguage, saving, error }
}
