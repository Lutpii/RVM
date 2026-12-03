<template>
  <button
    type="button"
    class="station-machine-row"
    :class="{ selected }"
    :aria-pressed="selected"
    :data-machine-id="row.machine.id"
    @click="$emit('open', row)"
  >
    <span class="machine-type-tile" :class="row.type"
      ><component :is="typeIcon" aria-hidden="true"
    /></span>
    <span class="machine-row-content">
      <span class="machine-row-title"
        ><strong>{{ t('platform.machine.' + row.type) }}</strong
        ><span class="machine-code">{{ row.machine.machine_code }}</span
        ><span v-if="row.machine.is_demo" class="machine-demo-tag">DEMO</span></span
      >
      <span class="machine-row-meta"><MaterialIcon v-if="row.type === 'rvm' && row.fullestBin.level" :material="row.fullestBin.material" size="sm" /> {{ meta }}</span>
    </span>
    <span v-if="row.attention" class="machine-attention"
      ><PhWarning aria-hidden="true" />{{ t('platform.status.' + row.status) }}</span
    >
    <span v-if="row.type === 'rvm' && capacityStatus(row.machine) !== 'available' && capacityStatus(row.machine) !== row.status" class="machine-capacity">{{ t('platform.status.' + capacityStatus(row.machine)) }}</span>
    <PhCaretRight class="machine-chevron" aria-hidden="true" />
  </button>
</template>
<script setup>
import MaterialIcon from '@/components/MaterialIcon.vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhRecycle, PhCube, PhLeaf, PhCaretRight, PhWarning } from '@phosphor-icons/vue'
import { capacityStatus } from '@/utils/platform/machineStatus'
import { machineConnectivity } from '@/utils/machineConnectivity'
const props = defineProps({ row: { type: Object, required: true }, selected: Boolean })
defineEmits(['open'])
const { t } = useI18n()
const typeIcon = computed(
  () => ({ rvm: PhRecycle, compactor: PhCube, composter: PhLeaf })[props.row.type]
)
const meta = computed(() => {
  if (props.row.type !== 'rvm') return t('adminUi.stationCards.simulated')
  const connectivity = machineConnectivity(props.row.machine)
  const connection =
    connectivity === 'never'
      ? t('adminUi.neverReported')
      : t('adminUi.' + (connectivity === 'online' ? 'onlineWord' : 'offline'))
  const bin = props.row.fullestBin
  return `${connection} · ${t('adminUi.stationCards.fullest', { material: bin.level ? t('session.' + bin.material) : '', level: bin.level })}`
})
</script>
