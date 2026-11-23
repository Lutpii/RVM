<template>
  <div
    v-if="state === 'loading'"
    class="machine-skeleton-grid"
    role="status"
    :aria-label="t('adminUi.stationCards.loading')"
  >
    <div v-for="n in 3" :key="n" class="machine-skeleton">
      <div />
      <div />
      <div />
    </div>
  </div>
  <div v-else class="machine-empty-state" role="status">
    <PhFactory v-if="state === 'empty'" aria-hidden="true" /><PhMagnifyingGlass
      v-else
      aria-hidden="true"
    />
    <h3>
      {{
        state === 'empty'
          ? t('adminUi.stationCards.empty')
          : t('adminUi.stationCards.noResults', { q: query })
      }}
    </h3>
    <p>{{ t('adminUi.stationCards.' + (state === 'empty' ? 'emptyHint' : 'noResultsHint')) }}</p>
    <button
      type="button"
      class="machine-primary-button"
      @click="$emit(state === 'empty' ? 'add' : 'clear')"
    >
      {{ state === 'empty' ? t('adminUi.addMachine') : t('adminUi.stationCards.clear') }}
    </button>
  </div>
</template>
<script setup>
import { useI18n } from 'vue-i18n'
import { PhFactory, PhMagnifyingGlass } from '@phosphor-icons/vue'
defineProps({ state: { type: String, required: true }, query: { type: String, default: '' } })
defineEmits(['add', 'clear'])
const { t } = useI18n()
</script>
