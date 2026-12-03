<script setup>
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'

const emit = defineEmits(['saved'])
const { t } = useI18n()
const materials = ['aluminum', 'plastic', 'paper']
const draft = ref(null)
const saved = ref(null)
const pending = shallowRef(false)
const error = shallowRef('')
const complete = shallowRef(false)
let active = true
const uid = `bin-sim-${Math.random().toString(36).slice(2, 9)}`
const validValue = value => value !== '' && value !== null && /^\d+(?:\.\d{1,2})?$/.test(String(value)) && Number(value) > 0 && Number(value) <= 100
const valid = computed(() => draft.value && materials.every(key => validValue(draft.value[key])))
const changed = computed(() => draft.value && materials.some(key => Number(draft.value[key]) !== saved.value[key]))

async function load() {
  if (pending.value) return
  pending.value = true
  error.value = ''
  try {
    const { data } = await api.get('/admin/bin-simulation')
    if (!active) return
    if (!data.success || !materials.every(key => validValue(data.settings?.[key]))) throw new Error('Invalid settings')
    saved.value = { ...data.settings }
    draft.value = { ...data.settings }
  } catch {
    if (active) error.value = 'loadFailed'
  } finally {
    if (active) pending.value = false
  }
}

async function save() {
  if (pending.value || !valid.value || !changed.value) return
  pending.value = true
  error.value = ''
  complete.value = false
  const payload = Object.fromEntries(materials.map(key => [key, Number(draft.value[key])]))
  try {
    const { data } = await api.put('/admin/bin-simulation', payload)
    if (!active) return
    if (!data.success || !materials.every(key => validValue(data.settings?.[key]))) throw new Error('Invalid settings')
    saved.value = { ...data.settings }
    draft.value = { ...data.settings }
    complete.value = true
    emit('saved')
  } catch {
    if (active) error.value = 'saveFailed'
  } finally {
    if (active) pending.value = false
  }
}

function edit(key, event) {
  draft.value[key] = event.target.value
  complete.value = false
  error.value = ''
}
onMounted(load)
onBeforeUnmount(() => { active = false })
</script>
<template>
  <section class="bin-simulation" :aria-labelledby="`${uid}-title`" :aria-busy="pending">
    <h4 :id="`${uid}-title`">{{ t('binSimulation.title') }}</h4>
    <p :id="`${uid}-help`" class="settings-note">{{ t('binSimulation.estimated') }}</p>
    <p v-if="error" class="settings-error" role="alert">{{ t(`binSimulation.${error}`) }}</p>
    <form v-if="draft" @submit.prevent="save">
      <div v-for="material in materials" :key="material" class="bin-simulation-field">
        <label :for="`${uid}-${material}`">{{ t(`session.${material}`) }}</label>
        <input :id="`${uid}-${material}`" :name="material" type="number" inputmode="decimal" min="0.01" max="100" step="0.01" required
          :value="draft[material]" :disabled="pending" :aria-describedby="`${uid}-help ${uid}-unit`"
          :aria-invalid="!validValue(draft[material])" @input="edit(material, $event)">
      </div>
      <p :id="`${uid}-unit`" class="settings-note">{{ t('binSimulation.unit') }}</p>
      <p v-if="!valid" class="settings-error" role="alert">{{ t('binSimulation.invalid') }}</p>
      <button type="submit" class="settings-btn primary" :disabled="pending || !valid || !changed">{{ t(pending ? 'adminUi.saving' : 'adminUi.save') }}</button>
      <p v-if="complete" role="status">{{ t('binSimulation.saved') }}</p>
    </form>
    <button v-else-if="error" type="button" class="settings-btn" :disabled="pending" @click="load">{{ t('binSimulation.retry') }}</button>
    <p v-else role="status">{{ t('binSimulation.loading') }}</p>
  </section>
</template>

<style scoped>
.bin-simulation { margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--border); }
.bin-simulation-field { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin-block: 8px; }
.bin-simulation-field input { min-height: 44px; width: 100px; padding: 8px; border: 1px solid var(--border); border-radius: 8px; background: var(--bg-input, var(--bg-card)); color: var(--text-primary); }
.bin-simulation :is(button, input):focus-visible { outline: 2px solid var(--accent-green); outline-offset: 3px; }
.bin-simulation button { min-height: 44px; }
.bin-simulation h4 { color: var(--text-primary); }
</style>
