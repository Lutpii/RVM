<script setup>
import { useI18n } from 'vue-i18n'
defineProps({
  id: { type: String, required: true }, modelValue: { type: Number, default: null },
  stations: { type: Array, default: () => [] }, ready: Boolean, loading: Boolean,
})
const emit = defineEmits(['update:modelValue', 'retry', 'manage'])
const { t } = useI18n()
function select(event) { emit('update:modelValue', event.target.value === '' ? null : Number(event.target.value)) }
</script>
<template>
  <div class="station-picker">
    <label :for="id">{{ t('adminStations.station') }}</label>
    <select :id="id" :value="modelValue ?? ''" :disabled="!ready || loading" :aria-describedby="id + '-hint'" @change="select">
      <option value="">{{ t('adminStations.unassigned') }}</option>
      <option v-for="station in stations" :key="station.id" :value="station.id">{{ station.name }} #{{ station.id }}</option>
    </select>
    <p :id="id + '-hint'" role="status">{{ t(ready ? 'adminStations.assignmentHint' : 'adminStations.unavailable') }}</p>
    <button v-if="!ready" type="button" data-station-retry="true" :disabled="loading" @click="emit('retry')">{{ t(loading ? 'adminStations.loading' : 'adminStations.retry') }}</button>
    <button type="button" :disabled="!ready || loading" @click="emit('manage')">{{ t('adminStations.manage') }}</button>
  </div>
</template>
<style scoped>
.station-picker { display: grid; gap: 8px; margin-block: 16px; }
.station-picker select, .station-picker button { min-height: 44px; padding: 8px 12px; border: 1px solid var(--border); border-radius: 8px; color: var(--text-primary); background: var(--bg-card); font: inherit; }
.station-picker p { margin: 0; color: var(--text-secondary); }
.station-picker :focus-visible { outline: 2px solid var(--accent-blue); outline-offset: 2px; }
.station-picker :disabled { opacity: .6; cursor: not-allowed; }
</style>
