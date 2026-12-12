<template>
  <!-- Machine disclosure inside a canonical station. -->
  <section class="location-card">
    <button class="location-toggle" type="button" :aria-expanded="expanded" @click="$emit('toggle')">
      <span v-if="location.location || !simple" class="location-heading">
        <span v-if="location.location" class="place-name"><PhMapPin :size="15" weight="bold" aria-hidden="true" /> {{ location.location }}</span>
        <PhCaretDown :class="{ turned: expanded }" :size="16" weight="bold" aria-hidden="true" />
      </span>
      <span v-for="machine in location.machines" :key="machine.id" class="location-machine">
        <span class="machine-name">
          <component :is="icons[machine.machine_type]" :size="17" weight="regular" aria-hidden="true" />
          {{ t('platform.machine.' + machine.machine_type) }}
          <span v-if="machine.name && (!simple || showName)" class="machine-title">{{ machine.name }}</span>
          <span v-if="machine.machine_code && !simple" class="machine-code">{{ machine.machine_code }}</span>
          <span v-if="machine.is_demo" class="simulation-chip">{{ t('platform.simulated') }}</span>
        </span>
        <span class="status-pill" :class="'tone-' + pillTone(statusPill(machine, now))">{{ t('platform.status.' + statusPill(machine, now)) }}</span>
        <span v-if="isRvmMachine(machine) && capacityStatus(machine) !== 'available' && capacityStatus(machine) !== statusPill(machine, now)" class="status-pill" :class="'tone-' + pillTone(capacityStatus(machine))">{{ t('platform.status.' + capacityStatus(machine)) }}</span>
        <PhCaretDown v-if="simple && !location.location" class="row-caret" :class="{ turned: expanded }" :size="16" weight="bold" aria-hidden="true" />
      </span>
    </button>

    <div v-if="expanded" class="location-details">
      <section v-for="machine in location.machines" :key="machine.id" class="machine-detail">
        <strong>{{ t('platform.machine.' + machine.machine_type) }}</strong>
        <span v-if="machine.is_demo" class="simulation-chip">{{ t('platform.simulated') }}</span>
        <p v-if="isRvmMachine(machine)">{{ t('binAlerts.estimated') }}</p>
        <div v-for="(level, bin) in machine.bins || { fill: machine.fill_level }" :key="bin" class="bin-level">
          <label :for="'level-' + machine.id + '-' + bin"><MaterialIcon :material="bin" size="sm" /> {{ t(bin === 'fill' ? 'platform.fillLevel' : 'session.' + bin) }}</label>
          <progress :id="'level-' + machine.id + '-' + bin" :value="level" max="100" :class="'tone-' + levelTone(level)" />
          <span>{{ level }}%</span>
        </div>
      </section>
      <slot />
    </div>
  </section>
</template>

<script setup>
import MaterialIcon from '@/components/MaterialIcon.vue'
import { PhCaretDown, PhCube, PhLeaf, PhMapPin, PhRecycle } from '@phosphor-icons/vue'
import { useI18n } from 'vue-i18n'
import { pillTone, statusPill, capacityStatus, isRvmMachine } from '@/utils/platform/machineStatus'

defineProps({ location: { type: Object, required: true }, expanded: Boolean, now: { type: Date, default: () => new Date() }, simple: Boolean, showName: Boolean })
defineEmits(['toggle'])
const { t } = useI18n()
const icons = { rvm: PhRecycle, compactor: PhCube, composter: PhLeaf }
const levelTone = level => level >= 100 ? 'bad' : level >= 80 ? 'warn' : 'ok'
</script>

<style scoped>
.location-card { background: var(--bg-secondary); border: 1px solid var(--border); border-radius: 8px; overflow: hidden; margin-bottom: 8px; }
.location-toggle { appearance: none; display: block; width: 100%; border: 0; background: transparent; color: var(--text-primary); text-align: start; padding: 10px 12px 3px; cursor: pointer; min-height: 44px; }
.location-toggle:focus-visible { outline: 2px solid var(--accent-green); outline-offset: -3px; }
.machine-title, .machine-code, .place-name { overflow-wrap: anywhere; }
.machine-code { color: var(--text-secondary); }
.location-heading, .location-machine { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.location-heading { font-weight: 700; margin-bottom: 4px; }
.place-name { display: flex; align-items: center; gap: 4px; font-size: .875rem; }
.place-name > svg { color: var(--accent-green); flex-shrink: 0; }
.machine-name { display: flex; flex: 1 1 auto; align-items: center; flex-wrap: wrap; gap: 5px; min-width: 0; }
.machine-name > svg { color: var(--accent-green); flex-shrink: 0; }
.location-machine { font-size: .8125rem; padding: 7px 0; border-top: 1px dashed var(--border); }
.turned { transform: rotate(180deg); }
.row-caret { flex-shrink: 0; margin-inline-start: -2px; }
.location-toggle:has(.row-caret) { padding-top: 3px; }
.location-toggle:has(.row-caret) .location-machine:first-of-type { border-top: 0; }
.status-pill, .simulation-chip { border-radius: 99px; padding: 2px 7px; font-size: .72rem; font-weight: 700; }
.status-pill { text-align: center; }
.simulation-chip, .tone-warn { background: #fef3c7; color: #854d0e; }
.tone-ok { background: #dcfce7; color: #166534; }
.tone-bad { background: #fee2e2; color: #991b1b; }
.tone-muted { background: var(--bg-hover); color: var(--text-muted); }
.location-details { padding: 0 12px 12px; }
.machine-detail { padding: 10px 0; border-top: 1px solid var(--border); font-size: .8125rem; }
.machine-detail > strong { margin-inline-end: 6px; }
.bin-level { display: grid; grid-template-columns: minmax(62px, 30%) 1fr 36px; gap: 6px; align-items: center; margin-top: 5px; }
.bin-level > span { text-align: end; font-variant-numeric: tabular-nums; }
progress { width: 100%; height: .55rem; accent-color: var(--accent-green); }
progress.tone-warn { accent-color: #b45309; }
progress.tone-bad { accent-color: #b91c1c; }
</style>
