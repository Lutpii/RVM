<script setup>
import { onMounted, onUnmounted, ref } from 'vue'

defineProps({
  variant: { type: String, default: 'activity', validator: value => ['station', 'reward', 'activity', 'voucher', 'cashout'].includes(value) },
  count: { type: Number, default: 4 },
  label: { type: String, required: true },
})
const visible = ref(false)
let timer
onMounted(() => { timer = setTimeout(() => { visible.value = true }, 300) })
onUnmounted(() => clearTimeout(timer))
</script>

<template>
  <div :class="['skeleton-list', variant]" role="status" aria-busy="true">
    <span class="skeleton-label">{{ label }}</span>
    <!-- Reserve the content footprint immediately, but never flash grey blocks. -->
    <div class="skeleton-shapes" aria-hidden="true" :style="{ visibility: visible ? 'visible' : 'hidden' }">
      <div v-if="variant === 'activity'" class="skeleton-block activity-day" />
      <div class="skeleton-items">
        <div v-for="n in count" :key="n" class="skeleton-item">
          <template v-if="variant === 'station'">
            <div class="skeleton-block station-title" />
            <div class="skeleton-block station-spot" />
            <div class="station-machine"><span class="skeleton-block skeleton-icon" /><span class="skeleton-block skeleton-line" /><span class="skeleton-block skeleton-badge" /></div>
            <div class="skeleton-block station-directions" />
          </template>
          <template v-else-if="variant === 'reward'">
            <div class="skeleton-block reward-image" />
            <div class="reward-body">
              <span class="skeleton-block reward-category" /><span class="skeleton-block reward-name" />
              <span class="skeleton-block reward-meta" /><span class="skeleton-block reward-progress" />
              <span class="skeleton-block reward-action" />
            </div>
          </template>
          <template v-else>
            <span class="skeleton-block skeleton-icon" />
            <div class="skeleton-info"><span class="skeleton-block skeleton-line" /><span class="skeleton-block skeleton-subline" /><span v-if="variant === 'voucher'" class="skeleton-block skeleton-subline" /></div>
            <span class="skeleton-block skeleton-badge" />
          </template>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.skeleton-label { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
.skeleton-items { display: grid; gap: 12px; }
.skeleton-item { min-width: 0; background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; }
.skeleton-block { display: block; background: var(--bg-hover); border-radius: 6px; animation: skeleton-pulse 1.5s ease-in-out infinite alternate; }
.skeleton-icon { width: 32px; height: 32px; border-radius: 50%; flex: none; }
.skeleton-info { display: flex; flex-direction: column; gap: 2px; flex: 1; min-width: 0; }
.skeleton-line { width: 65%; height: 21px; }
.skeleton-subline { width: 45%; height: 18px; }
.skeleton-badge { width: 60px; max-width: 25%; height: 22px; border-radius: 99px; flex: none; }
.station .skeleton-item { padding: 12px 12px 4px; }
.station-title { width: 60%; height: 19.2px; margin: 0 2px 8px; }
.station-spot { width: 45%; height: 21px; margin: 0 2px 8px; }
.station-machine { display: flex; align-items: center; gap: 8px; min-height: 44px; padding: 3px 12px; margin-bottom: 8px; background: var(--bg-secondary); border: 1px solid var(--border); border-radius: 8px; }
.station-machine .skeleton-icon { width: 18px; height: 18px; }
.station-machine .skeleton-line { flex: 1; height: 18px; }
.station-directions { width: 150px; max-width: 100%; height: 44px; margin: 4px 2px 8px; border-radius: 99px; }
.reward .skeleton-items { grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); }
.reward-image { width: 100%; height: 92px; border-radius: 0; }
.reward-body { padding: 12px 14px 14px; display: flex; flex-direction: column; gap: 6px; }
.reward-category { width: 40%; height: 18px; }
.reward-name { width: 80%; height: 39px; }
.reward-meta { width: 65%; height: 22.5px; }
.reward-progress { width: 100%; height: 6px; border-radius: 99px; }
.reward-action { width: 100%; height: 44px; margin-top: 6px; border-radius: 99px; }
.activity .skeleton-items, .cashout .skeleton-items { gap: 0; background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; }
.activity .skeleton-shapes { padding-bottom: 16px; }
.activity-day { width: 72px; height: 14.4px; margin: 0 0 8px 4px; }
.activity .skeleton-item, .voucher .skeleton-item, .cashout .skeleton-item { display: flex; align-items: center; gap: 12px; padding: 12px 14px; min-height: 56px; }
.activity .skeleton-item, .cashout .skeleton-item { border: 0; border-bottom: 1px solid var(--border); border-radius: 0; }
.activity .skeleton-item:last-child, .cashout .skeleton-item:last-child { border-bottom: 0; }
.voucher .skeleton-items { gap: 10px; padding-bottom: 10px; }
.voucher .skeleton-item { padding: 14px; border-radius: 10px; min-height: 44px; }
.voucher .skeleton-icon { width: 24px; height: 24px; }
.voucher .skeleton-info { gap: 4px; }
.voucher .skeleton-line { height: 24px; }
.voucher .skeleton-subline { height: 19.5px; }
.cashout .skeleton-items { border-radius: 10px; }
.cashout .skeleton-item { gap: 10px; min-height: 44px; }
.cashout .skeleton-icon { width: 40px; height: 40px; border-radius: 10px; }
.cashout .skeleton-info { gap: 0; }
.cashout .skeleton-line { height: 22.5px; }
.cashout .skeleton-subline { height: 19.5px; }
@media (min-width: 769px) { .station .skeleton-items { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 768px) {
  .reward .skeleton-items { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .reward-image { height: 64px; }
}
@keyframes skeleton-pulse { from { opacity: .5; } to { opacity: 1; } }
@media (prefers-reduced-motion: reduce) { .skeleton-block { animation: none; } }
</style>
