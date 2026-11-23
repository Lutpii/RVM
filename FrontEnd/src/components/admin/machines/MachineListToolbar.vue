<template>
  <div class="machine-list-toolbar">
    <label class="machine-search"
      ><PhMagnifyingGlass aria-hidden="true" /><span class="machine-sr-only">{{
        t('adminUi.stationCards.search')
      }}</span
      ><input
        ref="searchInput"
        type="search"
        :value="query"
        :placeholder="t('adminUi.stationCards.search')"
        @input="$emit('update:query', $event.target.value)"
    /></label>
    <div class="machine-filter-chips" role="group" :aria-label="t('adminUi.platform.machineType')">
      <button
        v-for="item in chips"
        :key="item.key"
        type="button"
        :class="{ active: chip === item.key, warning: item.key === 'attention' }"
        :aria-pressed="chip === item.key"
        @click="$emit('update:chip', item.key)"
      >
        <PhWarning v-if="item.key === 'attention'" aria-hidden="true" />{{ item.label
        }}<span v-if="item.key !== 'demo'"> · {{ counts[item.key] || 0 }}</span>
      </button>
    </div>
  </div>
</template>
<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhMagnifyingGlass, PhWarning } from '@phosphor-icons/vue'
import { platformMode } from '@/utils/featureFlags'
defineProps({ query: String, chip: String, counts: { type: Object, required: true } })
defineEmits(['update:query', 'update:chip'])
const { t } = useI18n(),
  searchInput = ref(null)
const chips = computed(() => [
  { key: 'all', label: t('adminUi.stationCards.all') },
  { key: 'attention', label: t('adminUi.stationCards.attention') },
  ...(platformMode
    ? ['rvm', 'compactor', 'composter'].map((key) => ({ key, label: t('platform.machine.' + key) }))
    : []),
  { key: 'demo', label: t('adminUi.stationCards.demo') }
])
defineExpose({ focus: () => searchInput.value?.focus() })
</script>
