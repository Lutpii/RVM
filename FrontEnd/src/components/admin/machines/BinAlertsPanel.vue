<script setup>
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import MaterialIcon from '@/components/MaterialIcon.vue'
const props = defineProps({ alerts: { type: Array, default: () => [] }, loading: Boolean, busy: Boolean, error: Boolean })
const emit = defineEmits(['acknowledge', 'reset', 'retry'])
const { t } = useI18n()
const confirming = ref(null)
const key = row => `${row.episode_id}:${row.machine_id}:${row.material}`
watch(() => props.alerts, () => { confirming.value = null })
function confirm(row) {
  confirming.value = null
  emit('reset', { machine_id: row.machine_id, materials: [row.material] })
}
</script>

<template>
  <section class="bin-alerts section-card" aria-labelledby="bin-alerts-title">
    <h3 id="bin-alerts-title">{{ t('binAlerts.title') }}</h3>
    <p class="bin-alerts-hint">{{ t('binAlerts.estimated') }}</p>
    <p v-if="error" role="alert">{{ t('binAlerts.failed') }} <button type="button" class="machine-secondary-button" data-action="retry" :disabled="busy" @click="emit('retry')">{{ t('binAlerts.retry') }}</button></p>
    <p v-if="loading" role="status">{{ t('binAlerts.loading') }}</p>
    <p v-else-if="!alerts.length">{{ t('binAlerts.empty') }}</p>
    <ul v-if="alerts.length" class="bin-alerts-list">
      <li v-for="row in alerts" :key="key(row)" class="bin-alerts-row">
        <div class="bin-alerts-reading">
          <strong>{{ row.machine_name }} · {{ row.machine_code }}</strong>
          <span><MaterialIcon :material="row.material" size="sm" /> {{ t('session.' + row.material) }} · {{ row.level }}% · {{ t('platform.status.' + ({80:'almost_full',90:'collection_due',100:'full'}[row.band])) }}</span>
          <span v-if="row.acknowledged_at">{{ t('binAlerts.acknowledged') }}</span>
        </div>
        <div class="bin-alerts-actions">
          <button type="button" class="machine-secondary-button" data-action="ack" :disabled="busy || !row.episode_id || !!row.acknowledged_at" :aria-label="t('binAlerts.ackFor', { name: row.machine_code, material: t('session.' + row.material) })" @click="emit('acknowledge', row)">{{ t('binAlerts.ack') }}</button>
          <button type="button" class="machine-secondary-button" data-action="reset" :disabled="busy" :aria-label="t('binAlerts.emptyFor', { name: row.machine_code, material: t('session.' + row.material) })" @click="confirming = key(row)">{{ t('binAlerts.reset') }}</button>
        </div>
        <div v-if="confirming === key(row)" class="bin-alerts-confirm" role="group" :aria-label="t('binAlerts.confirm')">
          <p>{{ t('binAlerts.confirmFor', { name: row.machine_code, material: t('session.' + row.material) }) }}</p>
          <button type="button" class="machine-primary-button" data-action="confirm-reset" :disabled="busy" @click="confirm(row)">{{ t('binAlerts.confirm') }}</button>
          <button type="button" class="machine-secondary-button" @click="confirming = null">{{ t('binAlerts.cancel') }}</button>
        </div>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.bin-alerts { color: var(--text-primary); }
.bin-alerts-hint { color: var(--text-secondary); }
.bin-alerts-list { list-style: none; padding: 0; margin: 0; }
.bin-alerts-row { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 12px 0; border-top: 1px solid var(--border); }
.bin-alerts-reading { display: flex; flex: 1 1 220px; min-width: 0; flex-direction: column; gap: 6px; overflow-wrap: anywhere; }
.bin-alerts-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.bin-alerts-confirm { flex-basis: 100%; }
.bin-alerts button { min-height: 44px; min-width: 44px; }
.bin-alerts button:focus-visible { outline: 2px solid var(--accent-green); outline-offset: 3px; }
</style>
