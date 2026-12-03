<template>
  <section class="machine-settings" :class="{ open }" :aria-labelledby="ids.title">
    <!-- Collapsed: one line with the values in force -->
    <button v-if="!open" type="button" class="settings-summary" aria-expanded="false" :aria-controls="ids.body" @click="open = true">
      <span class="settings-icon"><PhSlidersHorizontal weight="regular" aria-hidden="true" /></span>
      <strong :id="ids.title">{{ t('adminUi.machineSettings.title') }}</strong>
      <span v-if="summary" class="settings-chips">
        <span class="settings-chip">{{ t('adminUi.machineSettings.summaryRvm', { value: summary.rvm }) }}</span>
        <span class="settings-chip">{{ t('adminUi.machineSettings.summaryCompactor', { value: summary.compactor, limits: summary.limits }) }}</span>
        <span v-if="summary.composter" class="settings-chip">{{ t('adminUi.machineSettings.summaryComposter', { value: summary.composter }) }}</span>
        <span class="settings-chip">{{ t('adminUi.machineSettings.summaryCarbon') }}</span>
      </span>
      <span v-else-if="loadError" class="settings-error" role="alert">{{ t('adminUi.machineSettings.loadFailed') }}</span>
      <span class="settings-edit">{{ t('adminUi.machineSettings.edit') }} <PhCaretDown weight="bold" aria-hidden="true" /></span>
    </button>

    <div v-else :id="ids.body" class="settings-body">
      <div class="settings-head">
        <span class="settings-icon"><PhSlidersHorizontal weight="regular" aria-hidden="true" /></span>
        <strong :id="ids.title" class="settings-title">{{ t('adminUi.machineSettings.title') }}</strong>
        <button type="button" class="settings-icon-btn" :aria-label="t('adminUi.machineSettings.collapse')" aria-expanded="true" @click="collapse">
          <PhCaretUp weight="bold" aria-hidden="true" />
        </button>
      </div>

      <div role="tablist" class="settings-tabs" :aria-label="t('adminUi.machineSettings.title')">
        <button v-for="tab in tabs" :id="ids.tab + tab" :key="tab" type="button" role="tab" class="settings-tab"
          :aria-selected="activeTab === tab" :aria-controls="ids.panel + tab" :tabindex="activeTab === tab ? 0 : -1"
          @click="activeTab = tab" @keydown.right.prevent="switchTab(1)" @keydown.left.prevent="switchTab(-1)">
          {{ t(tab === 'points' ? 'adminUi.machineSettings.tabPoints' : 'adminUi.machineSettings.tabCarbon') }}
        </button>
      </div>

      <p v-if="loadError" class="settings-error" role="alert">{{ t('adminUi.machineSettings.loadFailed') }}</p>

      <!-- Points & limits -->
      <div v-if="edited && activeTab === 'points'" :id="ids.panel + 'points'" role="tabpanel" :aria-labelledby="ids.tab + 'points'">
        <div class="settings-groups">
          <div class="settings-group">
            <div class="settings-group-head">
              <span class="type-tile type-rvm">RVM</span>
              <div><h3>Ultra RVM</h3><p>{{ t('adminUi.machineSettings.rvmSubtitle') }}</p></div>
            </div>
            <StepperInput :disabled="saving" v-for="m in rvmFields" :id="ids.field + 'rvm-' + m.key" :key="m.key" v-model="edited.rvm[m.key]"
              :label="m.label" unit="pts" :min="0" :max="9999" :was="wasValue('rvm', m.key)" />
            <BinSimulationSettings @saved="emit('saved')" />
          </div>

          <div class="settings-group">
            <div class="settings-group-head">
              <span class="type-tile type-cmp">CMP</span>
              <div><h3>Compactor</h3><p>{{ t('adminUi.machineSettings.compactorSubtitle') }}</p></div>
            </div>
            <StepperInput :disabled="saving" :id="ids.field + 'cmp-pl'" v-model="edited.compactor.points_plastic" :label="t('adminUi.rewardPlastic')"
              unit="pts" :min="0" :max="9999" :was="wasValue('compactor', 'points_plastic')" />
            <StepperInput :disabled="saving" :id="ids.field + 'cmp-al'" v-model="edited.compactor.points_aluminum" :label="t('adminUi.rewardAluminium')"
              unit="pts" :min="0" :max="9999" :was="wasValue('compactor', 'points_aluminum')" />
            <h4 class="settings-subhead">{{ t('adminUi.compactorSettings') }}</h4>
            <p class="settings-note">{{ t('adminUi.compactorHint') }}</p>
            <StepperInput :disabled="saving" :id="ids.field + 'cmp-max-pl'" v-model="edited.compactor.plastic" :label="t('adminUi.maxPlastic')"
              hint="1–10" :min="1" :max="10" :was="wasValue('compactor', 'plastic')" />
            <StepperInput :disabled="saving" :id="ids.field + 'cmp-max-al'" v-model="edited.compactor.aluminum" :label="t('adminUi.maxAluminum')"
              hint="1–10" :min="1" :max="10" :was="wasValue('compactor', 'aluminum')" />
          </div>

          <div v-if="edited.composter" class="settings-group">
            <div class="settings-group-head">
              <span class="type-tile type-cps">CPS</span>
              <div><h3>Composter</h3><p>{{ t('adminUi.machineSettings.composterSubtitle') }}</p></div>
            </div>
            <StepperInput :disabled="saving" :id="ids.field + 'cps-kg'" v-model="edited.composter.points_per_kg" :label="t('adminUi.platform.pointsPerKg')"
              hint="1–1000" unit="pts/kg" :min="1" :max="1000" :was="wasValue('composter', 'points_per_kg')" />
            <p class="settings-note">{{ t('adminUi.machineSettings.composterCarbonNote') }}</p>
          </div>
        </div>

        <div class="settings-savebar">
          <span v-if="pointsChanges.length" class="settings-unsaved">
            <span class="dot" aria-hidden="true"></span>{{ t('adminUi.machineSettings.unsaved', { n: pointsChanges.length }, pointsChanges.length) }}
          </span>
          <span v-if="pointsChanges.length && !pointsValid" class="settings-error" role="alert">{{ t('adminUi.machineSettings.invalid') }}</span>
          <button type="button" class="settings-btn" :disabled="!pointsChanges.length || saving" @click="cancelPoints">{{ t('adminUi.machineSettings.cancel') }}</button>
          <button type="button" class="settings-btn primary" :disabled="!pointsChanges.length || !pointsValid || saving" @click="save('points')">
            {{ t(saving ? 'adminUi.saving' : 'adminUi.save') }}
          </button>
        </div>
      </div>

      <!-- CO₂ factors: locked until the admin unlocks -->
      <div v-if="edited && activeTab === 'carbon'" :id="ids.panel + 'carbon'" role="tabpanel" :aria-labelledby="ids.tab + 'carbon'" class="settings-carbon">
        <div v-if="!unlocked" class="carbon-locked">
          <PhLock weight="regular" aria-hidden="true" />
          <p>{{ t('adminUi.machineSettings.lockedNote') }}</p>
          <button type="button" class="settings-btn" @click="unlocked = true">{{ t('adminUi.machineSettings.unlock') }}</button>
        </div>
        <div v-else class="carbon-warning" role="alert">
          <PhWarning weight="bold" aria-hidden="true" />
          <div>
            <strong>{{ t('adminUi.machineSettings.warningTitle') }}</strong>
            <p>{{ t('adminUi.machineSettings.warningText') }}</p>
          </div>
        </div>

        <div class="carbon-table-wrap">
          <table class="carbon-table">
            <thead>
              <tr>
                <th scope="col">{{ t('adminUi.machineSettings.colMaterial') }}</th>
                <th scope="col">{{ t('adminUi.machineSettings.colUsedBy') }}</th>
                <th scope="col">{{ t('adminUi.machineSettings.colMass') }}</th>
                <th scope="col">{{ t('adminUi.machineSettings.colFactor') }}</th>
                <th scope="col">{{ t('adminUi.machineSettings.colSource') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in carbonRows" :key="row.key">
                <th scope="row">{{ row.label }}</th>
                <td>{{ row.usedBy }}</td>
                <td>{{ row.mass }}</td>
                <td>
                  <template v-if="!unlocked"><strong>{{ edited.carbon[row.key] }}</strong> {{ row.unit }}</template>
                  <label v-else class="carbon-field">
                    <span class="sr-only">{{ t('adminUi.machineSettings.colFactor') }} · {{ row.label }}</span>
                    <input type="number" inputmode="decimal" :class="{ changed: wasValue('carbon', row.key) !== null }"
                      :min="row.min" max="5" step="0.001" v-model="edited.carbon[row.key]" :disabled="saving" />
                    {{ row.unit }}
                  </label>
                  <span v-if="unlocked && wasValue('carbon', row.key) !== null" class="stepper-was">{{ t('adminUi.machineSettings.was', { value: wasValue('carbon', row.key) }) }}</span>
                </td>
                <td>{{ row.reference }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="unlocked" class="settings-savebar">
          <span v-if="carbonChanges.length" class="settings-unsaved">
            <span class="dot" aria-hidden="true"></span>{{ t('adminUi.machineSettings.unsaved', { n: carbonChanges.length }, carbonChanges.length) }}
          </span>
          <span v-if="carbonChanges.length && !carbonValid" class="settings-error" role="alert">{{ t('adminUi.machineSettings.invalid') }}</span>
          <button type="button" class="settings-btn" :disabled="saving" @click="cancelCarbon">{{ t('adminUi.machineSettings.cancelLock') }}</button>
          <button type="button" class="settings-btn caution" :disabled="!carbonChanges.length || !carbonValid || saving" @click="save('carbon')">
            {{ t(saving ? 'adminUi.saving' : 'adminUi.machineSettings.saveFactors') }}
          </button>
        </div>
      </div>
    </div>
  </section>
</template>

<script setup>
import { computed, inject, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhCaretDown, PhCaretUp, PhLock, PhSlidersHorizontal, PhWarning } from '@phosphor-icons/vue'
import api from '@/services/api'
import StepperInput from './StepperInput.vue'
import BinSimulationSettings from './BinSimulationSettings.vue'
import { toForm, changedFields, isValidForm, buildSettingsSaves, settingsSummary, draftAfterSave } from '@/utils/admin/machineSettings'

const props = defineProps({ platformMode: { type: Boolean, default: false } })
const emit = defineEmits(['saved'])
const { t } = useI18n()
const showToast = inject('showToast', () => {})

const uid = Math.random().toString(36).slice(2, 8)
const ids = { title: `ms-title-${uid}`, body: `ms-body-${uid}`, tab: `ms-tab-${uid}-`, panel: `ms-panel-${uid}-`, field: `ms-${uid}-` }
const tabs = ['points', 'carbon']
const open = ref(false)
const activeTab = ref('points')
const unlocked = ref(false)
const saving = ref(false)
const loadError = ref(false)
const saved = ref(null)
const edited = ref(null)
const sources = ref({})

const clone = (value) => JSON.parse(JSON.stringify(value))
const withCarbon = (form, carbon) => ({ ...form, carbon })

const changes = computed(() => (saved.value && edited.value ? changedFields(saved.value, edited.value) : []))
const pointsChanges = computed(() => changes.value.filter((c) => c.group !== 'carbon'))
const carbonChanges = computed(() => changes.value.filter((c) => c.group === 'carbon'))
const pointsValid = computed(() => edited.value && isValidForm(withCarbon(edited.value, saved.value.carbon)))
const carbonValid = computed(() => edited.value && isValidForm({ ...saved.value, carbon: edited.value.carbon }))
const summary = computed(() => (saved.value ? settingsSummary(saved.value) : null))

function wasValue(group, key) {
  const change = changes.value.find((c) => c.group === group && c.key === key)
  return change ? change.was : null
}

const rvmFields = computed(() => [
  { key: 'plastic', label: t('adminUi.rewardPlastic') },
  { key: 'aluminum', label: t('adminUi.rewardAluminium') },
  { key: 'paper', label: t('adminUi.rewardPaper') },
])

const USED_BY = { aluminum: ['rvm', 'compactor'], plastic: ['rvm', 'compactor'], paper: ['rvm'], glass: ['rvm'], food_waste: ['composter'] }
const LABEL = { aluminum: 'matAluminum', plastic: 'matPlastic', paper: 'matPaper', glass: 'matGlass', food_waste: 'matFoodWaste' }
const carbonRows = computed(() => Object.keys(USED_BY).map((key) => {
  const source = sources.value[key] || {}
  return {
    key,
    label: t(`adminUi.machineSettings.${LABEL[key]}`),
    usedBy: USED_BY[key].map((type) => t(`platform.machine.${type}`)).join(', '),
    mass: source.mass_g ? `${source.mass_g} g` : '—',
    unit: t(key === 'food_waste' ? 'adminUi.machineSettings.perKg' : 'adminUi.machineSettings.perItem'),
    min: key === 'food_waste' ? 0.01 : 0,
    reference: source.reference || '',
  }
}))

async function load() {
  loadError.value = false
  try {
    const [reward, compactor, carbon, platform] = await Promise.all([
      api.get('/admin/reward-config'),
      api.get('/admin/compactor-settings'),
      api.get('/admin/carbon-factors'),
      // Composter settings are optional: if the platform API is off or fails,
      // its column is hidden instead of taking the whole panel down.
      props.platformMode ? api.get('/admin/platform/settings').catch(() => null) : Promise.resolve(null),
    ])
    sources.value = carbon.data.sources || {}
    saved.value = toForm({
      reward: reward.data.config,
      compactor: compactor.data.settings,
      carbon: carbon.data.factors,
      platform: platform ? platform.data.settings : null,
    })
    edited.value = clone(saved.value)
  } catch {
    loadError.value = true
  }
}

async function save(part) {
  // A deep copy: edits made while the save runs must not change what was sent (X42).
  const target = clone(part === 'carbon'
    ? { ...saved.value, carbon: edited.value.carbon }
    : withCarbon(edited.value, saved.value.carbon))
  saving.value = true
  try {
    // One request per changed group; stop at the first failure.
    for (const { url, payload } of buildSettingsSaves(saved.value, target)) {
      await api.put(url, payload)
    }
    const draft = clone(edited.value)
    showToast(t('adminUi.machineSettings.saved'))
    await load()
    // X42: keep the other section's unsaved draft. Inputs are disabled while saving (X56), so the
    // draft cannot change between the copy above and this reconciliation.
    edited.value = draftAfterSave(part, saved.value, draft, target)
    if (part === 'carbon') unlocked.value = false
    emit('saved')
  } catch (error) {
    showToast(error.response?.data?.message || t('adminUi.machineSettings.saveFailed'), 'error')
  } finally {
    saving.value = false
  }
}

function cancelPoints() {
  edited.value = withCarbon(clone(saved.value), edited.value.carbon)
}
function cancelCarbon() {
  edited.value.carbon = clone(saved.value.carbon)
  unlocked.value = false
}
function collapse() {
  open.value = false
}
function switchTab(direction) {
  const next = (tabs.indexOf(activeTab.value) + direction + tabs.length) % tabs.length
  activeTab.value = tabs[next]
  document.getElementById(ids.tab + tabs[next])?.focus()
}

onMounted(load)
</script>
