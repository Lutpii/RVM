<template>
  <span class="carbon-sources">
    <button type="button" class="carbon-info-btn" :aria-label="t('platform.sources.title')" :title="t('platform.sources.title')" aria-haspopup="dialog" @click="openDialog">
      <PhInfo :size="20" weight="bold" aria-hidden="true" />
    </button>
    <dialog ref="dialog" class="co2-dialog" aria-labelledby="co2-dialog-title" @click="onBackdrop" @close="open = false">
      <div class="source-note">
        <header class="co2-head">
          <strong id="co2-dialog-title">{{ t('platform.sources.title') }}</strong>
          <button type="button" class="co2-close" :aria-label="t('platform.sources.close')" @click="closeDialog"><PhX :size="20" weight="bold" aria-hidden="true" /></button>
        </header>
        <p v-if="loading" role="status">{{ t('platform.sources.loading') }}</p>
        <p v-else-if="error" role="status">{{ t('platform.sources.error') }}</p>
        <template v-else-if="sources">
          <p class="co2-intro">{{ t('platform.sources.intro') }}</p>
          <ul class="co2-plain">
            <li v-for="(source, material) in sources" :key="material">
              <span class="co2-material"><MaterialIcon :material="material" size="sm" /> {{ materialName(material) }}</span>
              <span class="co2-amount">{{ plainLine(displayedSource(material, source)) }}</span>
            </li>
          </ul>
          <details class="co2-refs">
            <summary>{{ t('platform.sources.references') }}</summary>
            <dl>
              <template v-for="(source, material) in sources" :key="material">
                <dt>{{ materialName(material) }}</dt>
                <dd>{{ formatSourceLine(displayedSource(material, source), t) }}</dd>
              </template>
            </dl>
          </details>
        </template>
      </div>
    </dialog>
  </span>
</template>

<script setup>
import MaterialIcon from '@/components/MaterialIcon.vue'
import { ref } from 'vue'
import { PhInfo, PhX } from '@phosphor-icons/vue'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'
import { formatSourceLine } from '@/utils/platform/carbonSources'

const { t, locale } = useI18n()
const dialog = ref(null)
const open = ref(false)
const sources = ref(null)
const loading = ref(false)
const error = ref(false)

function displayedSource(material, source) {
  if (material === 'food_waste' && source.kg_co2e_per_kg !== 0.44) {
    return { ...source, reference: t('platform.sources.adjusted') }
  }
  return source
}

function materialName(material) {
  return t(material === 'food_waste' ? 'platform.sources.food_waste' : 'session.' + material)
}

// Plain language first: grams of CO2 per item (mass x factor), or kg per kg for food waste.
function plainLine(source) {
  const factor = Number(source.kg_co2e_per_kg)
  if (!Number.isFinite(factor)) return ''
  if (source.mass_g == null) return t('platform.sources.perKgPlain', { kg: factor.toLocaleString(locale.value === 'en' ? 'en-MY' : 'ms-MY') })
  return t('platform.sources.perItem', { grams: Math.round(Number(source.mass_g) * factor) })
}

function openDialog() {
  open.value = true
  dialog.value?.showModal?.()
  load()
}
function closeDialog() { dialog.value?.close?.(); open.value = false }
// A click on the dimmed area outside the panel closes the dialog.
function onBackdrop(event) { if (event.target === dialog.value) closeDialog() }

async function load() {
  if (sources.value || loading.value) return

  loading.value = true
  error.value = false
  try {
    const { data } = await api.get('/carbon/sources')
    sources.value = data.sources
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}
</script>

<style scoped>
.carbon-sources { display: inline-block; }
.carbon-info-btn { display: inline-grid; place-items: center; min-width: 44px; min-height: 44px; margin: -10px 0; padding: 0; border: 0; background: transparent; color: inherit; cursor: pointer; border-radius: 99px; }
.carbon-info-btn:focus-visible { outline: 2px solid currentColor; outline-offset: -4px; }
.co2-dialog { margin: auto; width: min(440px, calc(100vw - 32px)); max-height: min(80dvh, 640px); padding: 0; border: 0; border-radius: 16px; background: var(--bg-card); color: var(--text-primary); box-shadow: 0 20px 50px rgba(0,0,0,.25); }
.co2-dialog::backdrop { background: rgba(15, 23, 42, .5); }
@media (max-width: 600px) {
  .co2-dialog { width: 100vw; max-width: 100vw; margin: auto 0 0; border-radius: 16px 16px 0 0; padding-bottom: env(safe-area-inset-bottom); }
}
.source-note { padding: 16px 20px 20px; text-align: start; font-size: .9375rem; line-height: 1.5; }
.co2-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 4px; }
.co2-head strong { font-size: 1.0625rem; }
.co2-close { display: inline-grid; place-items: center; min-width: 44px; min-height: 44px; margin-inline-end: -10px; border: 0; background: transparent; color: var(--text-secondary); cursor: pointer; border-radius: 99px; }
.co2-close:focus-visible, .co2-refs summary:focus-visible { outline: 2px solid var(--accent-blue); outline-offset: 2px; }
.co2-intro { margin: 0 0 8px; color: var(--text-secondary); }
.co2-plain { list-style: none; margin: 0; padding: 0; }
.co2-plain li { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 10px 0; border-top: 1px solid var(--border); }
.co2-material { display: inline-flex; align-items: center; gap: 6px; font-weight: 650; }
.co2-amount { color: var(--text-primary); text-align: end; font-variant-numeric: tabular-nums; }
.co2-refs { margin-top: 12px; }
.co2-refs summary { min-height: 44px; display: flex; align-items: center; cursor: pointer; color: var(--accent-blue); font-weight: 600; }
dl { margin: 4px 0 0; font-size: .8125rem; }
dt { font-weight: 650; }
dd { margin: 0 0 8px; color: var(--text-muted); overflow-wrap: anywhere; }
p { margin-bottom: 0; }
</style>
