<template>
  <span :class="['plogo', { dark: needsDark, bank: !src }]" :style="{ '--h': size + 'px' }" aria-hidden="true">
    <img v-if="src" :src="src" alt="" />
    <PhBank v-else :size="Math.round(size * 0.75)" />
  </span>
</template>

<script setup>
import { computed } from 'vue'
import { PhBank } from '@phosphor-icons/vue'
import { EWALLET_LOGOS } from './providers'

// The Boost file is the white logo (made for the dark landing page), so it sits
// on its brand red here; the other logos are dark on transparent.
const DARK_BG = new Set(['Boost'])

const props = defineProps({
  type: { type: String, default: 'ewallet' },
  provider: { type: String, default: '' },
  size: { type: Number, default: 26 },
})
const src = computed(() => (props.type === 'bank' ? null : EWALLET_LOGOS[props.provider] || null))
const needsDark = computed(() => !!src.value && DARK_BG.has(props.provider))
</script>

<style scoped>
.plogo { display: inline-flex; align-items: center; justify-content: center; height: var(--h); min-width: calc(var(--h) * 1.45); border-radius: 6px; flex: none; }
.plogo img { height: 100%; max-width: calc(var(--h) * 2.4); object-fit: contain; }
.plogo.dark { background: #ee3124; padding: 3px 6px; box-sizing: border-box; }
.plogo.bank { background: var(--bg-hover); color: var(--text-secondary); }
</style>
