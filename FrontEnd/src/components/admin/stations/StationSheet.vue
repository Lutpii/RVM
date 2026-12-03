<script setup>
import { computed, reactive, ref, nextTick } from 'vue'
import { useI18n } from 'vue-i18n'
import { useModalFocus } from '@/composables/useModalFocus'
import api from '@/services/api'
const props = defineProps({ stations: { type: Array, default: () => [] }, ready: Boolean, initialId: { type: Number, default: null } })
const emit = defineEmits(['changed', 'selected', 'close'])
const { t } = useI18n()
const panel = ref(null), errorPanel = ref(null), error = ref(''), busy = ref(false), selectedId = ref(null), targetId = ref(null), confirmAction = ref(null)
const form = reactive({ name: '', spot: '', latitude: '', longitude: '' })
const targets = computed(() => props.stations.filter(station => station.id !== selectedId.value))
function choose(id) {
  if (busy.value) return
  selectedId.value = id
  const station = props.stations.find(station => station.id === id)
  Object.assign(form, { name: station?.name || '', spot: station?.spot || '', latitude: station?.latitude ?? '', longitude: station?.longitude ?? '' })
  targetId.value = null; error.value = ''; confirmAction.value = null
}
choose(props.initialId)
const trapKeys = useModalFocus(panel, () => true)
function close() { if (!busy.value) emit('close') }
async function mutate(action) {
  if (!props.ready || busy.value) return
  busy.value = true; error.value = ''
  try { await action() }
  catch (e) {
    const data = e.response?.data
    error.value = data?.errors ? Object.values(data.errors).flat().join(' ') : data?.message || t('adminStations.failed')
    await nextTick(); errorPanel.value?.focus()
  } finally { busy.value = false; confirmAction.value = null }
}
async function save() {
  return mutate(async () => {
    const payload = { name: form.name.trim(), spot: form.spot.trim() || null, latitude: form.latitude === '' ? null : form.latitude, longitude: form.longitude === '' ? null : form.longitude }
    const { data } = selectedId.value == null ? await api.post('/admin/locations', payload) : await api.put(`/admin/locations/${selectedId.value}`, payload)
    emit('selected', data.location.id); emit('changed', { location: data.location }); emit('close')
  })
}
async function merge() {
  if (selectedId.value == null || !targetId.value || targetId.value === selectedId.value) return
  return mutate(async () => {
    const sourceId = selectedId.value, target = targetId.value
    const { data } = await api.post(`/admin/locations/${sourceId}/merge`, { target_id: target })
    emit('selected', target); emit('changed', { sourceId, targetId: target, location: data.location }); emit('close')
  })
}
async function remove() {
  if (selectedId.value == null) return
  return mutate(async () => {
    const sourceId = selectedId.value
    await api.delete(`/admin/locations/${sourceId}`)
    emit('selected', null); emit('changed', { sourceId, targetId: null }); emit('close')
  })
}
</script>
<template>
  <div class="station-scrim" @click.self="close">
    <section ref="panel" class="station-sheet" role="dialog" aria-modal="true" aria-labelledby="station-sheet-title" tabindex="-1" :aria-busy="busy" @keydown="trapKeys" @keydown.esc.stop.prevent="close">
      <header class="station-sheet-header"><h2 id="station-sheet-title">{{ t('adminStations.manage') }}</h2><button type="button" :disabled="busy" @click="close">{{ t('adminStations.close') }}</button></header>
      <p v-if="!ready" role="status">{{ t('adminStations.unavailable') }}</p>
      <p v-if="error" ref="errorPanel" role="alert" tabindex="-1">{{ error }}</p>
      <form @submit.prevent="save">
        <fieldset :disabled="busy || !ready">
          <label for="station-sheet-selection">{{ t('adminStations.station') }}</label>
          <select id="station-sheet-selection" :value="selectedId ?? ''" @change="choose($event.target.value === '' ? null : Number($event.target.value))"><option value="">{{ t('adminStations.create') }}</option><option v-for="station in stations" :key="station.id" :value="station.id">{{ station.name }} #{{ station.id }}</option></select>
          <label for="station-name">{{ t('adminStations.name') }}</label><input id="station-name" v-model="form.name" required maxlength="255" />
          <label for="station-spot">{{ t('adminStations.spot') }}</label><input id="station-spot" v-model="form.spot" maxlength="160" />
          <label for="station-latitude">{{ t('adminStations.latitude') }}</label><input id="station-latitude" v-model="form.latitude" type="number" step="any" min="-90" max="90" />
          <label for="station-longitude">{{ t('adminStations.longitude') }}</label><input id="station-longitude" v-model="form.longitude" type="number" step="any" min="-180" max="180" />
          <p>{{ t('adminStations.pinHint') }}</p>
          <button type="submit">{{ t(busy ? 'adminStations.saving' : 'adminStations.save') }}</button>
        </fieldset>
      </form>
      <fieldset v-if="selectedId !== null" :disabled="busy || !ready">
        <legend>{{ t('adminStations.merge') }}</legend>
        <label for="station-merge-target">{{ t('adminStations.target') }}</label>
        <select id="station-merge-target" v-model="targetId"><option :value="null">{{ t('adminStations.selectTarget') }}</option><option v-for="station in targets" :key="station.id" :value="station.id">{{ station.name }} #{{ station.id }}</option></select>
        <p>{{ t('adminStations.mergeHint') }}</p>
        <button type="button" :disabled="!targetId" @click="confirmAction = 'merge'">{{ t('adminStations.merge') }}</button>
        <button type="button" @click="confirmAction = 'delete'">{{ t('adminStations.delete') }}</button>
        <div v-if="confirmAction" role="group" :aria-label="t('adminStations.confirm')"><p>{{ t(confirmAction === 'merge' ? 'adminStations.confirmMerge' : 'adminStations.confirmDelete') }}</p><button type="button" @click="confirmAction === 'merge' ? merge() : remove()">{{ t('adminStations.confirm') }}</button><button type="button" @click="confirmAction = null">{{ t('adminStations.cancel') }}</button></div>
      </fieldset>
    </section>
  </div>
</template>
<style scoped>
.station-scrim { position: fixed; inset: 0; z-index: 1200; background: var(--overlay-bg, rgb(0 0 0 / .5)); display: flex; justify-content: flex-end; }
.station-sheet { width: min(100%, 480px); padding: 24px; overflow-y: auto; background: var(--bg-card); color: var(--text-primary); }
.station-sheet-header { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.station-sheet fieldset { display: grid; gap: 8px; margin-block: 16px; border: 1px solid var(--border); padding: 16px; min-width: 0; }
.station-sheet input, .station-sheet select, .station-sheet button { min-height: 44px; padding: 8px 12px; font: inherit; color: var(--text-primary); background: var(--bg-card); border: 1px solid var(--border); border-radius: 8px; max-width: 100%; }
.station-sheet button { cursor: pointer; }
.station-sheet p { color: var(--text-secondary); }
.station-sheet [role=alert] { color: var(--accent-red); }
.station-sheet :focus-visible { outline: 2px solid var(--accent-blue); outline-offset: 2px; }
.station-sheet :disabled { cursor: not-allowed; opacity: .6; }
</style>
