<script setup>
import { ref, watch, nextTick } from 'vue'
import { PhX } from '@phosphor-icons/vue'
import { useModalFocus } from '@/composables/useModalFocus'
const props = defineProps({ title: String, busy: Boolean, initialFocus: String })
const emit = defineEmits(['close'])
const root = ref(null)
const onKey = useModalFocus(root, () => true, () => props.initialFocus ? root.value?.querySelector?.(props.initialFocus) : null)
watch(() => props.busy, async busy => {
 const active = globalThis.document?.activeElement
 await nextTick()
 if (busy && (active?.disabled || active?.matches?.(':disabled') || !root.value?.contains(active))) root.value?.focus()
})
</script>
<template>
 <Teleport to="body"><div class="account-overlay" @click.self="!busy && emit('close')">
  <section ref="root" class="account-sheet" role="dialog" aria-modal="true" aria-labelledby="account-sheet-title" tabindex="-1" @keydown="onKey" @keydown.esc="!busy && emit('close')">
   <header><h2 id="account-sheet-title">{{ title }}</h2><button type="button" :disabled="busy" :aria-label="$t('common.close')" @click="emit('close')"><PhX :size="20" aria-hidden="true" /></button></header>
   <p class="account-saving" role="status" aria-live="polite" aria-atomic="true">{{ busy ? $t('settings.saving') : '' }}</p>
   <slot />
  </section>
 </div></Teleport>
</template>
<style>
.account-overlay { position:fixed; inset:0; z-index:1500; background:rgba(0,0,0,.5); display:flex; align-items:flex-end; justify-content:center; padding:8px; }
.account-sheet { box-sizing:border-box; width:min(100%,520px); max-height:94dvh; overflow:auto; border-radius:18px; padding:20px; background:var(--bg-card); color:var(--text-primary); font-size:14px; overflow-wrap:anywhere; }
.account-saving:empty { margin:0; }
.account-sheet header { display:flex; justify-content:space-between; align-items:center; gap:8px; } .account-sheet h2 { font-size:20px; margin:0; }
.account-sheet form,.account-sheet fieldset { display:flex; flex-direction:column; gap:8px; } .account-sheet fieldset { min-width:0; border:1px solid var(--border); border-radius:10px; margin:8px 0; }
.account-sheet label { display:block; font-size:14px; } .account-sheet input:not([type=radio]),.account-sheet select { box-sizing:border-box; width:100%; min-height:44px; font-size:16px; padding:8px; border:1px solid var(--border); border-radius:8px; color:var(--text-primary); background:var(--bg-primary); }
.account-sheet button { min-height:44px; min-width:44px; padding:8px 12px; border:1px solid var(--border); border-radius:8px; background:var(--bg-card); color:var(--text-primary); cursor:pointer; font-size:14px; }
.account-sheet .primary { background:#15803d; color:white; } .account-sheet .danger { background:#b91c1c; color:white; } .account-sheet button:disabled { opacity:.6; cursor:not-allowed; }
.account-sheet :is(button,input,select):focus-visible { outline:3px solid #15803d; outline-offset:2px; }
.account-sheet .error { color:var(--accent-red); margin:0; font-size:14px; } .account-sheet p { line-height:1.5; } .account-sheet .role-option { display:grid; grid-template-columns:24px 1fr; gap:8px; align-items:start; min-height:44px; }
.account-sheet .password-row { display:flex; gap:8px; } .account-sheet .spinner { display:inline-block; width:14px; height:14px; border:2px solid currentColor; border-right-color:transparent; border-radius:50%; animation:account-spin .8s linear infinite; }
.account-sheet .password-row input { min-width:0; flex:1; } .account-sheet .password-row button { max-width:50%; overflow-wrap:anywhere; }
@keyframes account-spin { to { transform:rotate(360deg); } } @media(prefers-reduced-motion:reduce) { .account-sheet .spinner { animation:none; } } @media(min-width:640px) { .account-overlay { align-items:center; } }
</style>
