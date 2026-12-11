<script setup>
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhArrowClockwise, PhQuestion } from '@phosphor-icons/vue'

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
  <div class="gps-prompt" :class="{ compact: state === 'ok' }">
    <div class="gps-row">
      <p class="gps-status" role="status">{{ t(state === 'ok' ? 'gps.okShort' : `gps.${state}`) }}</p>
      <button v-if="state === 'ok'" type="button" class="gps-request gps-icon" :aria-label="t('gps.refresh')" :title="t('gps.refresh')" @click="request"><PhArrowClockwise :size="20" weight="bold" aria-hidden="true" /></button>
      <button v-else type="button" class="gps-request gps-primary" :disabled="state === 'asking'" @click="request">
        {{ t(state === 'idle' ? 'gps.showDistance' : state === 'asking' ? 'gps.asking' : 'gps.retry') }}
      </button>
      <button type="button" class="gps-help-toggle gps-icon" :aria-expanded="helpOpen" :aria-label="t('gps.help')" :title="t('gps.help')" @click="helpOpen = !helpOpen"><PhQuestion :size="20" weight="bold" aria-hidden="true" /></button>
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
.gps-prompt.compact { padding: 4px 4px 4px 12px; }
.gps-row { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
.gps-status { flex: 1 1 200px; margin: 0; font-size: .875rem; line-height: 1.5; overflow-wrap: anywhere; }
.gps-help { font-size: .875rem; line-height: 1.5; overflow-wrap: anywhere; margin-top: 8px; }
.gps-request, .gps-help-toggle, .gps-dismiss { min-height: 44px; padding: 10px 14px; border: 1px solid var(--border); border-radius: var(--radius); background: var(--bg-card); color: var(--text-primary); font: inherit; cursor: pointer; }
.gps-primary { font-weight: 700; background: var(--accent-blue); border-color: var(--accent-blue); color: #fff; border-radius: 99px; }
.gps-icon { display: inline-grid; place-items: center; min-width: 44px; padding: 0; border-color: transparent; background: transparent; color: var(--text-secondary); }
button:focus-visible { outline: 2px solid var(--accent-blue); outline-offset: 3px; }
button:disabled { cursor: wait; }
.gps-help ul { padding-inline-start: 20px; }
.gps-help li + li { margin-top: 8px; }
</style>
