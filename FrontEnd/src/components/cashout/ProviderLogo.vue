<template>
  <span :class="['plogo', { 'plogo-fallback': !src }]" :style="{ width: size + 'px', height: size + 'px', background: needsDark ? '#ee3124' : (src ? '#fff' : 'var(--bg-hover)') }" aria-hidden="true">
    <img v-if="src" :src="src" alt="" @error="failed = true" />
    <PhBank v-else :size="Math.round(size * 0.75)" />
  </span>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { PhBank } from '@phosphor-icons/vue'
import { providerLogoSource } from './providers'

// The Boost file is the white logo (made for the dark landing page), so it sits
// on its brand red here; the other logos are dark on transparent.
const DARK_BG = new Set(['Boost'])

const props = defineProps({
  type: { type: String, default: 'ewallet' },
  provider: { type: String, default: '' },
  bankCode: { type: String, default: null },
  size: { type: Number, default: 40 },
})
const failed = ref(false)
watch(() => [props.type, props.provider, props.bankCode], () => { failed.value = false })
const src = computed(() => providerLogoSource(props.type, props.provider, props.bankCode, failed.value))
const needsDark = computed(() => !!src.value && DARK_BG.has(props.provider))
</script>

<style scoped>
.plogo { display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; border: 1px solid var(--border); box-sizing: border-box; flex: none; overflow: hidden; }
.plogo img { max-width: 78%; max-height: 78%; object-fit: contain; }
.plogo.plogo-fallback { color: var(--text-secondary); }
</style>
