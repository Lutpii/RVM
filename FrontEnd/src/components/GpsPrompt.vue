<script setup>
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({ state: { type: String, required: true } })
const emit = defineEmits(['request'])
const { t } = useI18n()
const helpOpen = ref(false)
watch(() => props.state, state => {
  if (state === 'blocked') helpOpen.value = true
  if (state === 'ok') helpOpen.value = false
})
function request() {
  if (props.state === 'blocked') helpOpen.value = true
  emit('request')
}
</script>

<template>
  <div class="gps-prompt">
    <p class="gps-status" role="status">{{ t(`gps.${state}`) }}</p>
    <div class="gps-actions">
      <button type="button" class="gps-request" :disabled="state === 'asking'" @click="request">
        {{ t(state === 'idle' ? 'gps.showDistance' : state === 'asking' ? 'gps.asking' : state === 'ok' ? 'gps.refresh' : 'gps.retry') }}
      </button>
      <button type="button" class="gps-help-toggle" :aria-expanded="helpOpen" @click="helpOpen = !helpOpen">{{ t('gps.help') }}</button>
    </div>
    <div v-if="helpOpen" class="gps-help">
      <p>{{ t('gps.settingsIntro') }}</p>
      <ul><li>{{ t('gps.chrome') }}</li><li>{{ t('gps.edge') }}</li><li>{{ t('gps.safari') }}</li></ul>
      <p>{{ t('gps.settingsRetry') }}</p>
      <button type="button" class="gps-dismiss" @click="helpOpen = false">{{ t('gps.dismiss') }}</button>
    </div>
  </div>
</template>

<style scoped>
.gps-prompt { margin-bottom: 14px; padding: 12px; border: 1px solid var(--border); border-radius: var(--radius); background: var(--bg-card); color: var(--text-primary); }
.gps-status, .gps-help { font-size: .875rem; line-height: 1.5; overflow-wrap: anywhere; }
.gps-status { margin: 0 0 8px; }
.gps-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.gps-request, .gps-help-toggle, .gps-dismiss { min-height: 44px; padding: 10px 14px; border: 1px solid var(--border); border-radius: var(--radius); background: var(--bg-card); color: var(--text-primary); font: inherit; cursor: pointer; }
.gps-request { font-weight: 700; }
button:focus-visible { outline: 2px solid var(--accent-blue); outline-offset: 3px; }
button:disabled { cursor: wait; }
.gps-help ul { padding-inline-start: 20px; }
.gps-help li + li { margin-top: 8px; }
</style>
