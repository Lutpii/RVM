<template>
  <section class="card">
    <h3 class="card-title">{{ $t('adminUi.cashOut.settings.title') }}</h3>
    <p :class="['notice', settings.confirmed ? 'ok' : 'warn']" role="status">
      <component :is="settings.confirmed ? PhCheckCircle : PhLock" :size="16" weight="bold" aria-hidden="true" />
      {{ settings.confirmed ? $t('adminUi.cashOut.settings.openNotice', { version: settings.version }) : $t('adminUi.cashOut.settings.closedNotice') }}
    </p>
    <div class="grid">
      <label class="field"><span>{{ $t('adminUi.cashOut.settings.pointsPerUnit') }}</span>
        <input v-model.number="form.points_per_unit" type="number" min="1" inputmode="numeric" /></label>
      <label class="field"><span>{{ $t('adminUi.cashOut.settings.rmPerUnit') }}</span>
        <input v-model.number="form.rm_per_unit" type="number" min="0.01" step="0.01" inputmode="decimal" /></label>
      <label class="field"><span>{{ $t('adminUi.cashOut.settings.minPoints') }}</span>
        <input v-model.number="form.min_points" type="number" min="1" inputmode="numeric" /></label>
      <label class="field"><span>{{ $t('adminUi.cashOut.settings.dailyMax') }}</span>
        <input v-model.number="dailyMaxRm" type="number" min="1" step="1" inputmode="decimal" /></label>
    </div>
    <p class="preview">{{ $t('adminUi.cashOut.settings.preview', { points: form.points_per_unit || 0, rm: Number(form.rm_per_unit || 0).toFixed(2) }) }}</p>
    <p v-if="error" class="error" role="alert"><PhWarningCircle :size="14" weight="bold" aria-hidden="true" /> {{ error }}</p>
    <button type="button" class="primary" :disabled="saving" @click="save">
      {{ saving ? $t('adminUi.cashOut.settings.saving') : $t('adminUi.cashOut.settings.save') }}
    </button>
  </section>
</template>

<script setup>
import { ref, reactive, computed, onMounted, inject } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhCheckCircle, PhLock, PhWarningCircle } from '@phosphor-icons/vue'
import api from '@/services/api'

const { t } = useI18n()
const showToast = inject('showToast', null)
const settings = ref({ confirmed: false, version: 1 })
const form = reactive({ points_per_unit: 100, rm_per_unit: 0.1, min_points: 500, daily_max_sen: 5000 })
const dailyMaxRm = computed({
  get: () => form.daily_max_sen / 100,
  set: (v) => { form.daily_max_sen = Math.round(Number(v || 0) * 100) },
})
const saving = ref(false)
const error = ref('')

function apply(s) {
  settings.value = s
  Object.assign(form, { points_per_unit: s.points_per_unit, rm_per_unit: s.rm_per_unit, min_points: s.min_points, daily_max_sen: s.daily_max_sen })
}

async function save() {
  saving.value = true
  error.value = ''
  try {
    const res = await api.put('/admin/cash-out-settings', { ...form })
    apply(res.data.settings)
    showToast?.(t('adminUi.cashOut.settings.saved'))
  } catch (e) {
    const errors = e.response?.data?.errors
    error.value = errors ? Object.values(errors).flat()[0] : (e.response?.data?.message || t('adminUi.cashOut.settings.failed'))
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  try {
    const res = await api.get('/admin/cash-out-settings')
    apply(res.data.settings)
  } catch { error.value = t('adminUi.cashOut.settings.failed') }
})
</script>

<style scoped>
.card { background: var(--bg-card); border: 1px solid var(--border); border-radius: 10px; padding: 16px; display: flex; flex-direction: column; gap: 10px; }
.card-title { margin: 0; font-size: 16px; color: var(--text-primary); }
.notice { margin: 0; display: flex; align-items: center; gap: 6px; padding: 8px 10px; border-radius: 8px; font-size: 13px; }
.notice.warn { background: rgba(245, 158, 11, 0.12); color: var(--text-primary); border: 1px solid rgba(245, 158, 11, 0.35); }
.notice.ok { background: rgba(22, 163, 74, 0.1); color: var(--text-primary); border: 1px solid rgba(22, 163, 74, 0.3); }
.grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; }
.field { display: flex; flex-direction: column; gap: 4px; font-size: 13px; color: var(--text-secondary); }
.field input { min-height: 44px; padding: 0 10px; border: 1px solid var(--border); border-radius: 8px; background: var(--bg-primary); color: var(--text-primary); font-size: 16px; }
.field input:focus { outline: none; border-color: #16a34a; }
.preview { margin: 0; font-size: 13px; color: var(--text-muted); }
.error { margin: 0; display: flex; align-items: center; gap: 4px; color: var(--accent-red); font-size: 13px; }
.primary { align-self: flex-start; min-height: 44px; padding: 0 18px; border: none; border-radius: 8px; background: #16a34a; color: #fff; font-size: 14px; font-weight: 700; cursor: pointer; }
.primary:disabled { opacity: 0.6; cursor: not-allowed; }
.primary:focus-visible { outline: 2px solid #16a34a; outline-offset: 2px; }
</style>
