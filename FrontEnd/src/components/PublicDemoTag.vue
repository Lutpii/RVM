<!-- Small "Demo" pill for the simulated part of a public landing-page figure. -->
<template>
  <span class="public-demo-tag" data-public-demo-tag>
    <PhFlask weight="bold" aria-hidden="true" />{{ $t('landingShowcase.demoTag') }}
  </span>
</template>

<script setup>
import { PhFlask } from '@phosphor-icons/vue'
</script>

<style scoped>
.public-demo-tag {
  display: inline-flex; align-items: center; gap: 3px; vertical-align: middle;
  padding: 1px 7px; border-radius: 999px;
  background: #fef3c7; color: #92400e; border: 1px solid #fcd34d;
  font-size: 11px; font-weight: 700; line-height: 1.4; white-space: nowrap;
}
.public-demo-tag svg { width: 11px; height: 11px; flex-shrink: 0; }
</style>
