<!-- Admin Overview: one switch for the public landing page showcase (real + labelled demo data). -->
<script setup>
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhPresentationChart, PhArrowSquareOut } from '@phosphor-icons/vue'
import api from '@/services/api'
import { intlLocale } from '@/composables/useLanguage'

const { t, locale } = useI18n()
const state = ref(null)
const pending = shallowRef(false)
const error = shallowRef('')
const notice = shallowRef('')
const uid = `landing-showcase-${Math.random().toString(36).slice(2, 9)}`
let active = true

const valid = data => data?.success === true && typeof data.showcase?.enabled === 'boolean'

async function load() {
  if (pending.value) return
  pending.value = true
  error.value = ''
  try {
    const { data } = await api.get('/admin/landing-showcase')
    if (!active) return
    if (!valid(data)) throw new Error('Invalid showcase')
    state.value = data.showcase
  } catch {
    if (active) error.value = 'loadFailed'
  } finally {
    if (active) pending.value = false
  }
}

async function toggle() {
  if (pending.value || !state.value) return
  const next = !state.value.enabled
  pending.value = true
  error.value = ''
  notice.value = ''
  try {
    const { data } = await api.put('/admin/landing-showcase', { enabled: next })
    if (!active) return
    if (!valid(data)) throw new Error('Invalid showcase')
    state.value = data.showcase
    notice.value = data.showcase.enabled ? 'savedOn' : 'savedOff'
  } catch {
    if (active) error.value = 'saveFailed'
  } finally {
    if (active) pending.value = false
  }
}

const changedText = computed(() => {
  const s = state.value
  if (!s?.changed_at) return t('landingShowcase.neverChanged')
  const when = new Date(s.changed_at).toLocaleString(intlLocale(locale.value), { dateStyle: 'medium', timeStyle: 'short' })
  return s.changed_by_name
    ? t('landingShowcase.lastChanged', { when, name: s.changed_by_name })
    : t('landingShowcase.lastChangedNoName', { when })
})

onMounted(load)
onBeforeUnmount(() => { active = false })
</script>

<template>
  <section class="landing-showcase section-card" :aria-labelledby="`${uid}-title`" :aria-busy="pending">
    <div class="ls-head">
      <span class="ls-icon" aria-hidden="true"><PhPresentationChart :size="22" /></span>
      <div class="ls-copy">
        <h3 :id="`${uid}-title`" class="ls-title">{{ t('landingShowcase.title') }}</h3>
        <p :id="`${uid}-help`" class="ls-help">{{ t('landingShowcase.help') }}</p>
      </div>
    </div>

    <p v-if="error" class="ls-error" role="alert">{{ t(`landingShowcase.${error}`) }}</p>

    <div v-if="state" class="ls-row">
      <button type="button" role="switch" class="ls-switch" :class="{ on: state.enabled }"
        :aria-checked="state.enabled" :disabled="pending" :aria-describedby="`${uid}-help`" @click="toggle">
        <span class="ls-track" aria-hidden="true"><span class="ls-thumb"></span></span>
        <span class="ls-switch-label">{{ t('landingShowcase.switchLabel') }}</span>
        <span class="ls-state">{{ state.enabled ? t('landingShowcase.on') : t('landingShowcase.off') }}</span>
      </button>
      <a href="/" target="_blank" rel="noopener" class="ls-open">
        {{ t('landingShowcase.openLanding') }} <PhArrowSquareOut :size="16" aria-hidden="true" />
      </a>
    </div>
    <button v-else-if="error" type="button" class="ls-retry" :disabled="pending" @click="load">{{ t('landingShowcase.retry') }}</button>
    <p v-else class="ls-meta" role="status">{{ t('landingShowcase.loading') }}</p>

    <p v-if="state" class="ls-meta">{{ changedText }}</p>
    <p class="ls-notice" role="status">{{ notice ? t(`landingShowcase.${notice}`) : '' }}</p>
  </section>
</template>

<style scoped>
.landing-showcase { margin: 0; display: flex; flex-direction: column; gap: 10px; }
.ls-head { display: flex; gap: 12px; align-items: flex-start; }
.ls-icon { width: 40px; height: 40px; border-radius: 10px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; background: rgba(245, 158, 11, 0.14); color: #b45309; }
.ls-copy { min-width: 0; }
.ls-title { margin: 0; font-size: 16px; font-weight: 700; color: var(--text-primary); }
.ls-help { margin: 4px 0 0; font-size: 13px; line-height: 1.5; color: var(--text-muted); max-width: 70ch; }
.ls-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.ls-switch { display: inline-flex; align-items: center; gap: 10px; min-height: 44px; padding: 4px 14px 4px 6px; border: 1px solid var(--border); border-radius: 10px; background: var(--bg-card); color: var(--text-primary); font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; text-align: left; }
.ls-switch:disabled { cursor: progress; opacity: 0.7; }
.ls-track { position: relative; width: 44px; height: 24px; border-radius: 999px; background: var(--border); flex-shrink: 0; transition: background-color 0.2s; }
.ls-thumb { position: absolute; top: 3px; left: 3px; width: 18px; height: 18px; border-radius: 50%; background: #fff; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.3); transition: transform 0.2s; }
.ls-switch.on .ls-track { background: #16a34a; }
.ls-switch.on .ls-thumb { transform: translateX(20px); }
.ls-state { margin-left: 4px; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 700; background: var(--bg-hover); color: var(--text-secondary); }
.ls-switch.on .ls-state { background: rgba(22, 163, 74, 0.14); color: #15803d; }
[data-theme="dark"] .ls-switch.on .ls-state { color: #4ade80; }
.ls-open, .ls-retry { min-height: 44px; display: inline-flex; align-items: center; gap: 6px; padding: 0 12px; border-radius: 10px; color: var(--accent-blue); font-size: 14px; font-weight: 600; text-decoration: none; }
.ls-retry { border: 1px solid var(--border); background: var(--bg-card); font: inherit; cursor: pointer; align-self: flex-start; }
.ls-open:hover { text-decoration: underline; }
.ls-meta { margin: 0; font-size: 12px; color: var(--text-muted); }
.ls-error { margin: 0; font-size: 13px; color: #dc2626; }
.ls-notice { margin: 0; font-size: 13px; color: var(--text-secondary); }
.landing-showcase :is(button, a):focus-visible { outline: 2px solid var(--accent-green, #16a34a); outline-offset: 3px; }
@media (prefers-reduced-motion: reduce) { .ls-track, .ls-thumb { transition: none; } }
</style>
