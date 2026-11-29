<template>
  <span :class="['plogo', { bank: !src }]" :style="{ width: size + 'px', height: size + 'px', background: needsDark ? '#ee3124' : '#fff' }" aria-hidden="true">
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
  size: { type: Number, default: 40 },
})
const src = computed(() => (props.type === 'bank' ? null : EWALLET_LOGOS[props.provider] || null))
const needsDark = computed(() => !!src.value && DARK_BG.has(props.provider))
</script>

<style scoped>
.plogo { display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; border: 1px solid var(--border); box-sizing: border-box; flex: none; overflow: hidden; }
.plogo img { max-width: 78%; max-height: 78%; object-fit: contain; }
.plogo.bank { color: var(--text-secondary); }
</style>
