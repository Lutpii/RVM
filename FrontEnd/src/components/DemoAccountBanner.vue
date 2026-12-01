<script setup>
import { PhFlask } from '@phosphor-icons/vue'
import { useAuthStore } from '@/store/auth'
const auth = useAuthStore()
</script>

<template>
  <div v-if="auth.isDemo" class="demo-account-banner">
    <PhFlask :size="20" weight="bold" aria-hidden="true" />
    <span>{{ $t('demoRole.banner') }}</span>
  </div>
</template>

<style scoped>
.demo-account-banner { display:flex; align-items:center; gap:8px; padding:12px 16px; background:#14532d; color:#fff; font-size:14px; line-height:1.5; overflow-wrap:anywhere; }
.demo-account-banner svg { flex-shrink:0; }
</style>
