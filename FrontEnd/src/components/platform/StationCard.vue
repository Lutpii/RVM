<template>
  <article class="station-card" :data-station-id="station.id">
    <header class="station-head">
      <h4 class="station-name">{{ station.name }}</h4>
      <span class="station-count">{{ t('platform.machineCount', { n: station.machines.length }, station.machines.length) }}</span>
      <span v-if="distanceKm !== null" class="distance-chip">{{ t('gps.distance', { distance: distanceKm.toFixed(1) }) }}</span>
    </header>
    <p v-if="station.spot" class="station-spot">{{ station.spot }}</p>
    <LocationCard v-for="machine in station.machines" :key="machine.id" :data-machine-id="machine.id"
      :location="{ location: machine.location_name, machines: [machine] }"
      :expanded="expandedId === machine.id" :now="now" @toggle="$emit('toggle', machine)">
      <slot :station="station" :machine="machine" />
    </LocationCard>
  </article>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import LocationCard from './LocationCard.vue'

defineProps({ station: { type: Object, required: true }, expandedId: { type: [String, Number], default: null }, now: { type: Date, default: () => new Date() }, distanceKm: { type: Number, default: null } })
defineEmits(['toggle'])
const { t } = useI18n()
</script>

<style scoped>
.station-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius); padding: 12px 12px 4px; }.station-head { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; margin: 0 2px 8px; }
.station-name { margin: 0; font-size: 1rem; font-weight: 750; color: var(--text-primary); }
.station-head { flex-wrap: wrap; }
.station-name, .station-spot { overflow-wrap: anywhere; }
.station-spot { margin: 0 2px 8px; font-size: .875rem; color: var(--text-secondary); }
.station-count { flex-shrink: 0; font-size: .75rem; font-weight: 600; color: var(--text-muted); }
.distance-chip { font-size: .875rem; font-weight: 600; color: var(--text-primary); background: var(--bg-primary); border: 1px solid var(--border); border-radius: var(--radius); padding: 4px 8px; }
</style>
