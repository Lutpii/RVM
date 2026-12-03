<template>
  <article class="station-card" :data-station-id="station.id">
    <header class="station-card-header">
      <div>
        <h3>{{ station.name }}</h3>
        <div class="station-card-summary">
          <span v-if="station.capacityWarningCount">{{ t('binAlerts.count', { n: station.capacityWarningCount }) }}</span>
          <span>{{
            t('adminUi.stationCards.machines', { n: station.machineCount }, station.machineCount)
          }}</span
          ><span v-if="station.places.length > 1">
            ·
            {{
              t(
                'adminUi.stationCards.locations',
                { n: station.places.length },
                station.places.length
              )
            }}</span
          ><span class="station-health" :class="{ warning: station.attentionCount }"
            ><PhWarning v-if="station.attentionCount" aria-hidden="true" /><PhCheck
              v-else
              aria-hidden="true"
            />{{
              station.attentionCount
                ? t('adminUi.stationCards.needsAttention', { n: station.attentionCount })
                : t('adminUi.stationCards.allOk')
            }}</span
          >
        </div>
      </div>
      <div ref="menuRoot" class="station-menu" @focusout="closeIfOutside">
        <button
          ref="menuButton"
          type="button"
          class="machine-icon-button"
          :aria-label="t('adminUi.stationCards.stationActions') + ': ' + station.name"
          aria-haspopup="menu"
          :aria-expanded="menuOpen"
          :disabled="busy"
          @click="toggleMenu"
          @keydown.down.prevent="openMenu"
        >
          <PhDotsThree aria-hidden="true" />
        </button>
        <div v-if="menuOpen" class="station-menu-popup" role="menu" @keydown="menuKeys">
          <button type="button" role="menuitem" :disabled="!canUp || busy" @click="move(-1)">
            <PhArrowUp aria-hidden="true" />{{ t('adminUi.stationCards.moveUp') }}
          </button>
          <button type="button" role="menuitem" :disabled="!canDown || busy" @click="move(1)">
            <PhArrowDown aria-hidden="true" />{{ t('adminUi.stationCards.moveDown') }}
          </button>
        </div>
      </div>
    </header>
    <section v-for="place in station.places" :key="place.key" class="station-place">
      <div class="station-place-name">
        <PhMapPin aria-hidden="true" />{{ place.name || t('adminUi.noLocation') }}
      </div>
      <MachineRow
        v-for="row in place.machines"
        :key="row.machine.id"
        :row="row"
        :selected="selectedId === row.machine.id"
        @open="$emit('open', row)"
      />
    </section>
  </article>
</template>
<script setup>
import { ref, nextTick } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  PhDotsThree,
  PhCheck,
  PhWarning,
  PhMapPin,
  PhArrowUp,
  PhArrowDown
} from '@phosphor-icons/vue'
import MachineRow from './MachineRow.vue'
defineProps({
  station: { type: Object, required: true },
  selectedId: Number,
  canUp: Boolean,
  canDown: Boolean,
  busy: Boolean
})
const emit = defineEmits(['open', 'move'])
const { t } = useI18n()
const menuRoot = ref(null),
  menuButton = ref(null),
  menuOpen = ref(false)
async function openMenu() {
  menuOpen.value = true
  await nextTick()
  menuRoot.value?.querySelector('[role=menuitem]:not(:disabled)')?.focus()
}
function toggleMenu() {
  if (menuOpen.value) menuOpen.value = false
  else openMenu()
}
function closeIfOutside(event) {
  if (!menuRoot.value?.contains(event.relatedTarget)) menuOpen.value = false
}
function move(direction) {
  menuOpen.value = false
  emit('move', direction)
  menuButton.value?.focus()
}
function menuKeys(event) {
  if (event.key === 'Escape') {
    event.preventDefault()
    event.stopPropagation()
    menuOpen.value = false
    menuButton.value?.focus()
    return
  }
  if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return
  event.preventDefault()
  const items = [...menuRoot.value.querySelectorAll('[role=menuitem]:not(:disabled)')]
  const index = items.indexOf(document.activeElement)
  items[
    event.key === 'Home'
      ? 0
      : event.key === 'End'
        ? items.length - 1
        : (index + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length
  ]?.focus()
}
</script>
