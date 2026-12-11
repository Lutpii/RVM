<script setup>
import { useI18n } from 'vue-i18n'
defineProps({ from: String, to: String, error: String })
defineEmits(['update:from', 'update:to', 'clear'])
const { t } = useI18n()
</script>
<template>
  <div class="history-filters">
    <p class="date-note">{{ t('rewardHistory.mytDates') }}</p>
    <div class="date-fields">
      <label for="history-from">{{ t('rewardHistory.from') }}<input id="history-from" type="date" :value="from" :aria-invalid="!!error" :aria-describedby="error ? 'history-date-error' : undefined" @input="$emit('update:from', $event.target.value)" /></label>
      <label for="history-to">{{ t('rewardHistory.to') }}<input id="history-to" type="date" :value="to" :aria-invalid="!!error" :aria-describedby="error ? 'history-date-error' : undefined" @input="$emit('update:to', $event.target.value)" /></label>
      <slot />
      <button type="button" data-history-clear @click="$emit('clear')">{{ t('rewardHistory.clear') }}</button>
    </div>
    <p v-if="error" id="history-date-error" role="alert">{{ t(error) }}</p>
  </div>
</template>
<style scoped>
.history-filters { margin:16px 0; color:var(--text-primary); }
.date-note { color:var(--text-secondary); font-size:14px; }
.date-fields { display:flex; flex-wrap:wrap; gap:12px; align-items:end; }
.date-fields label { display:flex; flex-direction:column; gap:6px; min-width:0; flex:1 1 160px; }
.date-fields input, .date-fields button { box-sizing:border-box; min-height:44px; max-width:100%; border:1px solid var(--border); border-radius:8px; padding:8px 12px; color:var(--text-primary); background:var(--bg-card); font:inherit; color-scheme:light dark; }
.date-fields button { cursor:pointer; }
.date-fields input:focus-visible, .date-fields button:focus-visible { outline:2px solid var(--text-primary); outline-offset:2px; }
</style>
