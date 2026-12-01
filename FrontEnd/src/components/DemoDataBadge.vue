<!-- FrontEnd/src/components/DemoDataBadge.vue -->
<!-- Optional data pill for demo accounts only, even on demo-labelled deploys. -->
<template>
  <span v-if="demoDataLabel && auth.isDemo" class="demo-badge" role="note">
    <PhFlask weight="bold" aria-hidden="true" />
    {{ $t('demo.badge') }}
  </span>
</template>

<script setup>
import { PhFlask } from '@phosphor-icons/vue'
import { demoDataLabel } from '@/utils/featureFlags'
import { useAuthStore } from '@/store/auth'
const auth = useAuthStore()
</script>

<style scoped>
.demo-badge {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 3px 10px; border-radius: 999px;
  background: #FEF3C7; color: #92400E; border: 1px solid #FCD34D;
  font-size: 12px; font-weight: 700; line-height: 1.4; flex-wrap: wrap;
}
.demo-badge svg { width: 12px; height: 12px; flex-shrink: 0; }
</style>
