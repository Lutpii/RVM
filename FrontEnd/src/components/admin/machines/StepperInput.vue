<template>
  <div :class="['stepper-row', { changed: hasChanged, invalid }]">
    <label :for="id" class="stepper-label">
      {{ label }} <span v-if="hint" class="stepper-hint">{{ hint }}</span>
    </label>
    <span v-if="hasChanged" class="stepper-was">{{ t('adminUi.machineSettings.was', { value: was }) }}</span>
    <div class="stepper-control">
      <button type="button" class="stepper-btn" :aria-label="t('adminUi.machineSettings.decrease', { label })"
        :disabled="disabled || atMin" @click="nudge(-1)">−</button>
      <input :id="id" class="stepper-input" type="number" inputmode="decimal" :min="min" :max="max" :step="step"
        :value="modelValue" :disabled="disabled" :aria-invalid="invalid ? 'true' : null"
        @input="$emit('update:modelValue', $event.target.value)" />
      <button type="button" class="stepper-btn" :aria-label="t('adminUi.machineSettings.increase', { label })"
        :disabled="disabled || atMax" @click="nudge(1)">+</button>
    </div>
    <span class="stepper-unit">{{ unit }}</span>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
  modelValue: { type: [Number, String], default: '' },
  id: { type: String, required: true },
  label: { type: String, required: true },
  hint: { type: String, default: '' },
  unit: { type: String, default: '' },
  min: { type: Number, required: true },
  max: { type: Number, required: true },
  step: { type: Number, default: 1 },
  was: { type: [Number, String], default: null },
  disabled: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue'])
const { t } = useI18n()

const value = computed(() => (props.modelValue === '' ? NaN : Number(props.modelValue)))
const hasChanged = computed(() => props.was !== null && Number(props.was) !== value.value)
const invalid = computed(() => !Number.isFinite(value.value) || value.value < props.min || value.value > props.max
  || (Number.isInteger(props.step) && !Number.isInteger(value.value)))
const atMin = computed(() => Number.isFinite(value.value) && value.value <= props.min)
const atMax = computed(() => Number.isFinite(value.value) && value.value >= props.max)

// Steps of 0.001 must not drift into 0.30000000000000004.
function nudge(direction) {
  const base = Number.isFinite(value.value) ? value.value : props.min
  const next = Math.min(props.max, Math.max(props.min, base + direction * props.step))
  emit('update:modelValue', Number(next.toFixed(3)))
}
</script>
