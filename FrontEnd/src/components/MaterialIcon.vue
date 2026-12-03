<script setup>
import { computed } from 'vue'
import { materialIconSvg } from '@/utils/materialIcons'

const props = defineProps({
  material: { type: String, default: '' },
  size: { type: String, default: 'md' },
  label: { type: String, default: '' },
})
const materialKey = computed(() => (props.material || '').toLowerCase())
const paths = computed(() => materialIconSvg(materialKey.value))
const sizes = { sm: 16, md: 20, lg: 28 }
const pixels = computed(() => Object.hasOwn(sizes, props.size) ? sizes[props.size] : sizes.md)
</script>

<template>
  <svg v-if="paths" class="material-icon" :data-material-icon="materialKey"
    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
    stroke-linecap="round" stroke-linejoin="round" :width="pixels" :height="pixels"
    :style="{ width: pixels + 'px', height: pixels + 'px', strokeWidth: 1.5 }"
    :aria-hidden="label ? undefined : 'true'" :role="label ? 'img' : undefined"
    :aria-label="label || undefined" v-html="paths" />
</template>

<style scoped>
.material-icon { display: inline-block; flex-shrink: 0; vertical-align: middle; }
</style>
