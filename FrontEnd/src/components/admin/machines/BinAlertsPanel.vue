<script setup>
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import MaterialIcon from '@/components/MaterialIcon.vue'
import { PhCheckCircle, PhWarning } from '@phosphor-icons/vue'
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
  <p v-if="!error && !alerts.length" class="bin-alerts-ok" role="status" data-bin-alerts-ok>
    <PhCheckCircle v-if="!loading" :size="18" weight="fill" aria-hidden="true" />
    <span>{{ loading ? t('binAlerts.loading') : t('binAlerts.ok') }}</span>
  </p>
  <section v-else class="bin-alerts section-card" :class="{ 'has-alerts': alerts.length }" aria-labelledby="bin-alerts-title">
    <h3 id="bin-alerts-title"><PhWarning v-if="alerts.length" :size="20" weight="fill" aria-hidden="true" /> {{ t('binAlerts.title') }}<span v-if="alerts.length" class="bin-alerts-count"> · {{ alerts.length }}</span></h3>
    <p class="bin-alerts-hint">{{ t('binAlerts.estimated') }}</p>
    <p v-if="error" role="alert">{{ t('binAlerts.failed') }} <button type="button" class="machine-secondary-button" data-action="retry" :disabled="busy" @click="emit('retry')">{{ t('binAlerts.retry') }}</button></p>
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
.bin-alerts.has-alerts { border-left: 4px solid #d97706; background: color-mix(in srgb, #f59e0b 8%, var(--bg-card)); }
.bin-alerts h3 { display: flex; align-items: center; gap: 8px; }
.bin-alerts.has-alerts h3 svg { color: #d97706; }
.bin-alerts-count { color: var(--text-secondary); font-weight: 600; }
.bin-alerts-ok { display: inline-flex; align-items: center; gap: 6px; margin: 16px 24px 0; padding: 6px 12px; border-radius: 999px; font-size: 0.875rem; font-weight: 600;
  color: var(--accent-green); background: color-mix(in srgb, var(--accent-green) 10%, transparent); border: 1px solid color-mix(in srgb, var(--accent-green) 25%, transparent); }
.bin-alerts-hint { color: var(--text-secondary); }
.bin-alerts-list { list-style: none; padding: 0; margin: 0; }
.bin-alerts-row { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 12px 0; border-top: 1px solid var(--border); }
.bin-alerts-reading { display: flex; flex: 1 1 220px; min-width: 0; flex-direction: column; gap: 6px; overflow-wrap: anywhere; }
.bin-alerts-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.bin-alerts-confirm { flex-basis: 100%; }
.bin-alerts button { min-height: 44px; min-width: 44px; }
.bin-alerts button:focus-visible { outline: 2px solid var(--accent-green); outline-offset: 3px; }
</style>
