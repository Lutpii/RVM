<template>
  <div :class="['toast', type]" :role="type === 'error' ? 'alert' : 'status'">
    <component :is="type === 'error' ? PhWarningCircle : PhCheckCircle" class="toast-icon" :size="22" aria-hidden="true" />
    <div class="toast-message">{{ message }}<slot /></div>
    <button type="button" class="toast-close" :aria-label="$t('common.close')" @click="$emit('close')">
      <PhX :size="20" aria-hidden="true" />
    </button>
  </div>
</template>

<script setup>
import { PhCheckCircle, PhWarningCircle, PhX } from '@phosphor-icons/vue'
defineProps({ message: { type: String, required: true }, type: { type: String, default: 'success' } })
defineEmits(['close'])
</script>
