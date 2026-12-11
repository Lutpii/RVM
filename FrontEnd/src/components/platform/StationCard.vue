<template>
  <article class="station-card" :data-station-id="station.id">
    <header class="station-head">
      <h4 class="station-name">{{ station.name }}</h4>
      <span v-if="nearest" class="nearest-chip" data-nearest>{{ t('gps.nearest') }}</span>
      <span v-if="station.machines.length > 1" class="station-count">{{ t('platform.machineCount', { n: station.machines.length }, station.machines.length) }}</span>
      <span v-if="distanceKm !== null" class="distance-chip">{{ t('gps.distance', { distance: distanceKm.toFixed(1) }) }}</span>
    </header>
    <p v-if="station.spot" class="station-spot">{{ station.spot }}</p>
    <LocationCard v-for="machine in station.machines" :key="machine.id" :data-machine-id="machine.id"
      :location="{ location: placeLabel(machine), machines: [machine] }" simple :show-name="station.machines.length > 1"
      :expanded="expandedId === machine.id" :now="now" @toggle="$emit('toggle', machine)">
      <slot :station="station" :machine="machine" />
    </LocationCard>
    <a v-if="directionsUrl" :href="directionsUrl" target="_blank" rel="noopener noreferrer" class="directions-btn">
      <PhNavigationArrow :size="18" weight="bold" aria-hidden="true" /> {{ t('dashboard.getDirections') }}
    </a>
  </article>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { PhNavigationArrow } from '@phosphor-icons/vue'
import LocationCard from './LocationCard.vue'

const props = defineProps({ station: { type: Object, required: true }, expandedId: { type: [String, Number], default: null }, now: { type: Date, default: () => new Date() }, distanceKm: { type: Number, default: null }, nearest: Boolean, directionsUrl: { type: String, default: '' } })
defineEmits(['toggle'])
const { t } = useI18n()
// The station spot already names the place (e.g. "FTKEE, 2nd Floor"), so a repeated place line is dropped.
const placeLabel = machine => {
  const place = (machine.location_name || '').trim()
  return place && !(props.station.spot || '').toLowerCase().includes(place.toLowerCase()) && place !== props.station.name ? place : ''
}
</script>

<style scoped>
.station-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius); padding: 12px 12px 4px; }.station-head { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; margin: 0 2px 8px; }
.station-name { margin: 0; margin-inline-end: auto; font-size: 1rem; font-weight: 750; color: var(--text-primary); }
.station-head { flex-wrap: wrap; }
.station-name, .station-spot { overflow-wrap: anywhere; }
.station-spot { margin: 0 2px 8px; font-size: .875rem; color: var(--text-secondary); }
.station-count { flex-shrink: 0; font-size: .75rem; font-weight: 600; color: var(--text-muted); }
.nearest-chip { font-size: .75rem; font-weight: 700; color: #166534; background: #dcfce7; border-radius: 99px; padding: 2px 8px; }
.directions-btn { display: inline-flex; align-items: center; gap: 6px; min-height: 44px; margin: 4px 2px 8px; padding: 8px 14px; border-radius: 99px; background: var(--accent-blue); color: #fff; font-weight: 700; font-size: .875rem; text-decoration: none; }
.directions-btn:focus-visible { outline: 2px solid var(--accent-blue); outline-offset: 3px; }
.distance-chip { font-size: .875rem; font-weight: 600; color: var(--text-primary); background: var(--bg-primary); border: 1px solid var(--border); border-radius: var(--radius); padding: 4px 8px; }
</style>
