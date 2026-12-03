<template>
  <div
    v-if="open && row"
    class="machine-detail-scrim"
    @click.self="!confirmDelete && $emit('close')"
  >
    <section
      ref="panel"
      class="machine-detail-panel"
      role="dialog"
      aria-modal="true"
      aria-labelledby="machine-detail-title"
      :aria-hidden="confirmDelete || suspended"
      :inert="confirmDelete || suspended"
      tabindex="-1"
    >
      <div class="machine-sheet-handle" aria-hidden="true" />
      <header class="machine-detail-header">
        <div>
          <p>
            {{ row.machine.name }} ·
            {{ row.machine.location || row.machine.location_name || t('adminUi.noLocation') }}
          </p>
          <h2 id="machine-detail-title">{{ t('platform.machine.' + row.type) }}</h2>
          <span>{{ row.machine.machine_code }}</span>
        </div>
        <button
          type="button"
          class="machine-icon-button"
          :aria-label="t('adminUi.closeModal')"
          @click="$emit('close')"
        >
          <PhX aria-hidden="true" />
        </button>
      </header>
      <div class="machine-detail-scroll">
        <dl class="machine-detail-status">
          <div>
            <dt>{{ t('adminUi.stationCards.status') }}</dt>
            <dd>
              <PhWarning v-if="row.attention" aria-hidden="true" /><PhCheck
                v-else
                aria-hidden="true"
              />{{
                row.attention
                  ? t('platform.status.' + row.status)
                  : t('adminUi.status_' + row.machine.status)
              }}
            </dd>
          </div>
          <div>
            <dt>{{ t('adminUi.stationCards.connection') }}</dt>
            <dd>{{ connection }}</dd>
          </div>
        </dl>
        <section v-if="row.type === 'rvm'" class="machine-detail-section">
          <h3>{{ t('adminUi.stationCards.bins') }}</h3>
          <p>{{ t('binAlerts.estimated') }}</p>
          <p v-if="capacityError" role="alert">{{ t('binAlerts.failed') }}</p>
          <div v-for="material in materials" :key="material" class="machine-detail-bin">
            <div>
              <span><MaterialIcon :material="material" size="sm" /> {{ t('session.' + material) }}</span
              ><strong>{{ binLevel(material) }}%</strong>
            </div>
            <div
              class="machine-bin-track"
              role="meter"
              aria-valuemin="0"
              aria-valuemax="100"
              :aria-valuenow="binLevel(material)"
              :aria-label="t('session.' + material)"
            >
              <span
                :class="{ warning: binLevel(material) >= 80, full: binLevel(material) >= 100 }"
                :style="{ width: binLevel(material) + '%' }"
              />
            </div>
            <span>{{ t('platform.status.' + capacityStatus({ bins: { [material]: binLevel(material) } })) }}</span>
            <button type="button" class="machine-secondary-button" :data-empty-material="material" :disabled="capacityBusy" :aria-label="t('binAlerts.emptyFor', { name: row.machine.machine_code, material: t('session.' + material) })" @click="emptyMaterial = material">{{ t('binAlerts.reset') }}</button>
            <div v-if="emptyMaterial === material" class="machine-bin-confirm" role="group" :aria-label="t('binAlerts.confirm')">
              <p>{{ t('binAlerts.confirmFor', { name: row.machine.machine_code, material: t('session.' + material) }) }}</p>
              <button type="button" class="machine-primary-button" data-confirm-empty :disabled="capacityBusy" @click="emit('reset', { machine: row.machine, materials: [material] }); emptyMaterial = null">{{ t('binAlerts.confirm') }}</button>
              <button type="button" class="machine-secondary-button" @click="emptyMaterial = null">{{ t('binAlerts.cancel') }}</button>
            </div>
          </div>
        </section>
        <section v-if="row.type === 'rvm'" class="machine-detail-section">
          <h3>{{ t('adminUi.stationCards.kiosk') }}</h3>
          <div class="machine-kiosk-copy">
            <code>{{ kioskLink(row.machine, origin) }}</code
            ><button
              type="button"
              class="machine-secondary-button"
              @click="$emit('copy', row.machine)"
            >
              {{ t('adminUi.stationCards.copy') }}
            </button>
          </div>
        </section>
        <section class="machine-detail-section">
          <h3>{{ t('adminUi.stationCards.actions') }}</h3>
          <div class="machine-detail-actions">
            <button
              type="button"
              class="machine-primary-button"
              @click="$emit('edit', row.machine)"
            >
              <PhPencilSimple aria-hidden="true" />{{ t('adminUi.edit') }}
            </button>
            <button
              v-if="row.type === 'rvm'"
              type="button"
              class="machine-secondary-button machine-maintenance"
              @click="$emit('maintenance', row.machine)"
            >
              <PhWrench aria-hidden="true" />{{ t('adminUi.maintenance') }}
            </button>
            <button
              v-if="row.type === 'rvm'"
              type="button"
              class="machine-secondary-button"
              @click="$emit('history', row.machine)"
            >
              <PhClockCounterClockwise aria-hidden="true" />{{ t('adminUi.serviceHistory') }}
            </button>
          </div>
        </section>
        <button
          type="button"
          class="machine-danger-button machine-delete-last"
          :disabled="deleting"
          @click="openDelete"
        >
          <PhTrash aria-hidden="true" />{{ t('adminUi.deleteMachine') }}
        </button>
      </div>
    </section>
    <div v-if="confirmDelete" class="machine-delete-scrim" @click.self="!deleting && closeDelete()">
      <section
        ref="deleteDialog"
        class="machine-delete-dialog"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="machine-delete-title"
        aria-describedby="machine-delete-hint"
        tabindex="-1"
      >
        <h3 id="machine-delete-title">
          {{ t('adminUi.stationCards.deleteTitle', { code: row.machine.machine_code }) }}
        </h3>
        <p id="machine-delete-hint">{{ t('adminUi.stationCards.deleteHint') }}</p>
        <div class="machine-delete-actions">
          <button
            ref="cancelDelete"
            type="button"
            class="machine-secondary-button"
            :disabled="deleting"
            @click="closeDelete"
          >
            {{ t('adminUi.cancel') }}</button
          ><button
            type="button"
            class="machine-danger-button filled"
            :disabled="deleting"
            @click="submitDelete"
          >
            {{ deleting ? t('adminUi.saving') : t('adminUi.deleteMachine') }}
          </button>
        </div>
      </section>
    </div>
  </div>
</template>
<script setup>
import MaterialIcon from '@/components/MaterialIcon.vue'
import { computed, ref, watch, nextTick, onUnmounted } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  PhX,
  PhCheck,
  PhWarning,
  PhPencilSimple,
  PhWrench,
  PhClockCounterClockwise,
  PhTrash
} from '@phosphor-icons/vue'
import { capacityStatus } from '@/utils/platform/machineStatus'
import { machineConnectivity } from '@/utils/machineConnectivity'
import { kioskLink } from '@/utils/admin/kioskLink'
const props = defineProps({ row: Object, open: Boolean, suspended: Boolean, deleting: Boolean, capacityBusy: Boolean, capacityError: Boolean })
const emit = defineEmits(['close', 'edit', 'maintenance', 'reset', 'history', 'copy', 'delete'])
const { t } = useI18n(),
  panel = ref(null),
  deleteDialog = ref(null),
  cancelDelete = ref(null),
  confirmDelete = ref(false)
const emptyMaterial = ref(null)
watch(() => [props.open, props.row?.machine.id], () => { emptyMaterial.value = null })
const materials = ['aluminum', 'plastic', 'paper'],
  origin = window.location.origin
let previousFocus = null,
  openerMachineId = null,
  previousOverflow = '',
  listening = false
const connection = computed(() => {
  if (props.row?.type !== 'rvm') return t('adminUi.stationCards.simulated')
  const state = machineConnectivity(props.row.machine)
  return state === 'never'
    ? t('adminUi.neverReported')
    : t('adminUi.' + (state === 'online' ? 'onlineWord' : 'offline'))
})
const binLevel = (material) =>
  Math.max(0, Math.min(100, Number(props.row.machine[`${material}_level`]) || 0))
async function openDelete() {
  confirmDelete.value = true
  await nextTick()
  cancelDelete.value?.focus()
}
async function closeDelete() {
  confirmDelete.value = false
  await nextTick()
  panel.value?.querySelector('.machine-delete-last')?.focus()
}
function submitDelete() {
  confirmDelete.value = false
  emit('delete', props.row.machine.id)
  nextTick(() => panel.value?.focus())
}
function handleKeys(event) {
  if (!props.open || props.suspended || event.defaultPrevented) return
  if (event.key === 'Escape') {
    event.preventDefault()
    event.stopPropagation()
    if (props.deleting) return
    if (confirmDelete.value) closeDelete()
    else emit('close')
  }
  if (event.key !== 'Tab') return
  const root = confirmDelete.value ? deleteDialog.value : panel.value
  const elements = [
    ...(root?.querySelectorAll(
      'button:not(:disabled), a[href], input:not(:disabled), [tabindex="0"]'
    ) || [])
  ].filter((el) => el.getClientRects().length)
  const first = elements[0],
    last = elements.at(-1)
  if (!first) {
    event.preventDefault()
    root?.focus()
    return
  }
  if (!root.contains(document.activeElement)) {
    event.preventDefault()
    first.focus()
  } else if (event.shiftKey && document.activeElement === first) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault()
    first.focus()
  }
}
function stopListening() {
  if (!listening) return
  document.removeEventListener('keydown', handleKeys)
  document.body.style.overflow = previousOverflow
  listening = false
}
watch(
  () => props.open && !!props.row,
  async (active, wasActive) => {
    if (active) {
      openerMachineId = props.row.machine.id
      previousFocus = document.activeElement
      previousOverflow = document.body.style.overflow
      document.body.style.overflow = 'hidden'
      document.addEventListener('keydown', handleKeys)
      listening = true
      await nextTick()
      panel.value?.querySelector('button')?.focus()
    } else {
      stopListening()
      confirmDelete.value = false
      if (!wasActive) return
      await nextTick()
      const rowButton = document.querySelector(`[data-machine-id="${Number(openerMachineId)}"]`)
      if (rowButton) rowButton.focus()
      else if (previousFocus?.isConnected) previousFocus.focus()
      else document.querySelector('.machine-search input')?.focus()
    }
  },
  { immediate: true }
)
watch(
  () => props.suspended,
  async (suspended, wasSuspended) => {
    if (!suspended && wasSuspended && props.open) {
      await nextTick()
      panel.value?.querySelector('button')?.focus()
    }
  }
)
onUnmounted(stopListening)
</script>
