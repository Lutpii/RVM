<template>
  <div class="manage">
    <button v-if="showBack" type="button" class="back-btn" @click="$emit('back')">
      <PhCaretLeft :size="18" weight="bold" aria-hidden="true" /> {{ $t('cashOut.add.back') }}
    </button>
    <h3 class="title">{{ $t(simulated ? 'demoRole.recipients' : 'cashOut.manage.title') }}</h3>

    <slot name="actions"></slot>
    <p v-if="!accounts.length" class="empty">{{ $t('cashOut.manage.empty') }}</p>
    <ul v-else class="list">
      <li v-for="a in accounts" :key="a.id" class="row">
        <ProviderLogo :type="a.destination_type" :provider="a.provider" :bank-code="a.bank_code" />
        <div class="info"><strong>{{ EWALLET_SHORT[a.provider] || a.provider }}</strong><small>{{ a.masked }} <span v-if="a.simulated">{{ $t('demoRole.simulated') }}</span></small></div>
        <button type="button" class="remove" :aria-label="`${$t('cashOut.manage.remove')} ${EWALLET_SHORT[a.provider] || a.provider} ${a.masked}`" @click="target = a">
          {{ $t('cashOut.manage.remove') }}
        </button>
      </li>
    </ul>
    <p class="note">{{ $t('cashOut.manage.limitNote') }}</p>

    <Teleport to="body">
      <div v-if="target" class="overlay" @click.self="!busy && (target = null)">
        <div ref="removeRoot" tabindex="-1" @keydown="onRemoveKey" class="sheet" role="dialog" aria-modal="true" aria-labelledby="co-remove-title" @keydown.esc="!busy && (target = null)">
          <h3 id="co-remove-title" class="sheet-title">
            {{ $t('cashOut.manage.removeTitle', { name: `${EWALLET_SHORT[target.provider] || target.provider} ${target.masked}` }) }}
          </h3>
          <p class="sheet-note">{{ $t('cashOut.manage.removeNote') }}</p>
          <p v-if="error" class="msg" role="alert">{{ error }}</p>
          <div class="actions">
            <button ref="cancelBtn" type="button" class="secondary" :disabled="busy" @click="target = null">{{ $t('cashOut.manage.cancel') }}</button>
            <button type="button" class="danger" :disabled="busy" @click="remove">{{ $t('cashOut.manage.remove') }}</button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script setup>
import { ref, watch, inject } from 'vue'
import { useModalFocus } from '@/composables/useModalFocus'
import { useI18n } from 'vue-i18n'
import { PhCaretLeft } from '@phosphor-icons/vue'
import api from '@/services/api'
import { EWALLET_SHORT } from './providers'
import ProviderLogo from './ProviderLogo.vue'

defineProps({ simulated: Boolean, accounts: { type: Array, default: () => [] }, showBack: { type: Boolean, default: true } })
const emit = defineEmits(['back', 'changed'])
const { t } = useI18n()
const showToast = inject('showToast', null)

const target = ref(null)
const busy = ref(false)
const error = ref('')
const cancelBtn = ref(null)

const removeRoot = ref(null)
const onRemoveKey = useModalFocus(removeRoot, () => !!target.value, () => cancelBtn.value)
watch(target, () => { error.value = '' })

async function remove() {
  busy.value = true
  try {
    await api.delete(`/user/payout-accounts/${target.value.id}`)
    target.value = null
    showToast?.(t('cashOut.manage.removed'))
    emit('changed')
  } catch (e) {
    error.value = e.response?.data?.message || t('cashOut.errors.generic')
  } finally {
    busy.value = false
  }
}
</script>

<style scoped>
.manage { display: flex; flex-direction: column; gap: 10px; padding-bottom: calc(96px + env(safe-area-inset-bottom)); }
.back-btn { align-self: flex-start; display: inline-flex; align-items: center; gap: 6px; min-height: 44px; padding: 0 4px; background: none; border: none; color: var(--text-secondary); font-size: 15px; font-weight: 600; cursor: pointer; }
.title { margin: 0; font-family: 'Plus Jakarta Sans', sans-serif; font-size: 18px; color: var(--text-primary); }
.empty { margin: 0; padding: 20px; text-align: center; color: var(--text-muted); background: var(--bg-card); border: 1px dashed var(--border); border-radius: 10px; }
.list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 8px; }
.row { display: flex; align-items: center; gap: 10px; min-height: 60px; padding: 0 6px 0 12px; background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px; }
.logo { width: 38px; height: 26px; object-fit: contain; flex: none; }
.logo.bank { display: inline-flex; align-items: center; justify-content: center; border-radius: 6px; background: var(--bg-hover); color: var(--text-secondary); }
.info { flex: 1; display: flex; flex-direction: column; font-size: 15px; color: var(--text-primary); }
.info small { font-size: 13px; color: var(--text-muted); }
.remove { min-height: 44px; min-width: 44px; padding: 0 12px; border: none; background: none; color: var(--accent-red); font-size: 14px; font-weight: 700; cursor: pointer; }
.note { margin: 0; font-size: 13px; color: var(--text-muted); }
.overlay { position: fixed; inset: 0; z-index: 1200; background: rgba(15, 23, 42, 0.45); display: flex; align-items: flex-end; justify-content: center; }
.sheet { width: min(480px, 100%); background: var(--bg-card); color: var(--text-primary); border-radius: 18px 18px 0 0; padding: 18px 18px max(18px, env(safe-area-inset-bottom)); }
@media (min-width: 640px) { .overlay { align-items: center; } .sheet { border-radius: 14px; } }
.sheet-title { margin: 0 0 6px; font-size: 17px; }
.sheet-note { margin: 0 0 12px; font-size: 14px; color: var(--text-secondary); }
.msg { margin: 0 0 10px; font-size: 14px; color: var(--accent-red); }
.actions { display: flex; gap: 8px; }
.secondary, .danger { flex: 1; min-height: 48px; border-radius: 10px; font-size: 15px; font-weight: 700; cursor: pointer; }
.secondary { border: 1px solid var(--border); background: var(--bg-card); color: var(--text-primary); }
.danger { border: none; background: var(--danger-button, #dc2626); color: #fff; }
.secondary:focus-visible, .danger:focus-visible, .remove:focus-visible, .back-btn:focus-visible { outline: 2px solid #16a34a; outline-offset: 2px; }
</style>
