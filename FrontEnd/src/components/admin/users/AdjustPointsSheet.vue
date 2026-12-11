<script setup>
import { computed, reactive, watch, ref, nextTick } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/store/auth'
import { usePointIntent } from '@/composables/usePointIntent'
import { parseInteractivePoints } from '@/utils/pointIntegers'
import AccountSheet from './AccountSheet.vue'

const props = defineProps({user:{type:Object,required:true}})
const emit = defineEmits(['close','changed'])
const {t} = useI18n(), auth = useAuthStore()
const currency = computed(() => (props.user.account_role ?? props.user.role) === 'demo' ? 'demo' : 'real')
const scope = () => ({actor:auth.user?.id,target:props.user.id,currency:currency.value,token:auth.token,
  enabled:!!auth.token && (auth.user?.account_role ?? auth.user?.role) === 'admin' && ['user','demo','admin'].includes(props.user.account_role ?? props.user.role)})
const reasons = ['deposit_correction','event_bonus','misuse','demo_reset','other']
const validStored = (value,s) => value.actor_id === s.actor && value.target_id === s.target && ['real','demo'].includes(value.currency)
  && ['add','remove'].includes(value.direction) && parseInteractivePoints(value.amount) > 0
  && (value.reason_code === null || reasons.includes(value.reason_code))
  && (value.direction !== 'remove' || !!value.reason_code)
  && (value.reason_code === 'other' ? typeof value.reason_text === 'string' && !!value.reason_text.trim() && [...value.reason_text].length <= 160 : value.reason_text === null)
  && (value.internal_note === null || typeof value.internal_note === 'string' && [...value.internal_note].length <= 1000)
const {pending,busy,error,send} = usePointIntent(scope, s=>`rvm_pending_point_adjustment:${s.actor}:${s.target}`,validStored)
const form = reactive({direction:'add',amount:'',reason:'',text:'',note:''}), attempted = ref(false), errorRoot = ref(null)
let formGeneration = 0
watch(() => JSON.stringify(scope()), () => {
  formGeneration++
  const saved = pending.value
  Object.assign(form,{direction:saved?.direction ?? 'add',amount:saved?.amount ?? '',reason:saved?.reason_code ?? '',text:saved?.reason_text ?? '',note:saved?.internal_note ?? ''})
  attempted.value = false
}, {immediate:true,flush:'sync'})
const balance = computed(() => props.user[currency.value === 'demo' ? 'demo_total_points' : 'total_points'] ?? 0)
// Same grouping as the users table (toLocaleString); BigInt keeps huge stored balances exact.
const grouped = value => /^\d+$/.test(String(value)) ? BigInt(String(value)).toLocaleString() : String(value)
const amount = computed(() => parseInteractivePoints(form.amount))
const current = computed(() => parseInteractivePoints(String(balance.value)))
const preview = computed(() => {
  if (current.value === null || amount.value === null) return null
  const next = BigInt(current.value) + (form.direction === 'remove' ? -BigInt(amount.value) : BigInt(amount.value))
  const max = currency.value === 'real' ? 2147483647n : 9007199254740991n
  return next < 0n || next > max ? null : next.toString()
})
const fields = computed(() => ({
  amount:amount.value === null || amount.value <= 0 ? t('pointChanges.amountInvalid') : preview.value === null ? t('pointChanges.unsafe') : '',
  reason:form.direction === 'remove' && !form.reason ? t('pointChanges.reasonRequired') : '',
  text:form.reason === 'other' && (!form.text.trim() || [...form.text.trim()].length > 160) ? t('pointChanges.otherRequired') : '',
  note:[...form.note.trim()].length > 1000 ? t('pointChanges.noteTooLong') : '',
}))
const invalid = computed(() => Object.values(fields.value).some(Boolean))
const errorMessage = computed(() => error.value ? t(`pointChanges.${error.value.kind === 'storage' ? 'storage' : error.value.kind === 'unresolved' ? 'unresolved' : 'failed'}`) : '')
async function submit() {
  if (!scope().enabled || busy.value) return
  const ticket = formGeneration
  attempted.value = true
  if (!pending.value && invalid.value) { await nextTick(); errorRoot.value?.focus(); return }
  const result = await send({actor_id:auth.user.id,target_id:props.user.id,currency:currency.value,direction:form.direction,amount:amount.value?.toString(),
    reason_code:form.reason || null,reason_text:form.reason === 'other' ? form.text.trim() : null,internal_note:form.note.trim() || null},
    intent=>`/admin/users/${intent.target_id}/points/adjust`, ({actor_id,target_id,...payload})=>payload)
  if (ticket !== formGeneration) return
  if (result) { emit('changed',result); emit('close') }
  else { await nextTick(); if (ticket === formGeneration) errorRoot.value?.focus() }
}
</script>
<template>
  <AccountSheet :title="t('pointChanges.adjust')" :busy="busy" initial-focus="#adjust-amount" @close="emit('close')">
    <form :aria-busy="busy" @submit.prevent="submit">
      <p>{{ user.name }} · {{ t('pointChanges.balance') }}: <strong>{{ grouped(balance) }}</strong> <span v-if="currency === 'demo'">{{ t('platform.simulated') }}</span></p>
      <p v-if="pending" role="status">{{ t('pointChanges.unresolved') }}</p>
      <div v-if="errorMessage || (attempted && !pending && invalid)" ref="errorRoot" role="alert" tabindex="-1" class="error">
        {{ errorMessage }}
        <a v-if="attempted && !pending && fields.amount" href="#adjust-amount">{{ fields.amount }}</a>
        <a v-if="attempted && !pending && fields.reason" href="#adjust-reason">{{ fields.reason }}</a>
        <a v-if="attempted && !pending && fields.text" href="#adjust-reason-text">{{ fields.text }}</a>
        <a v-if="attempted && !pending && fields.note" href="#adjust-note">{{ fields.note }}</a>
      </div>
      <fieldset :disabled="busy || !!pending || error?.kind === 'storage'">
        <legend>{{ t('pointChanges.change') }}</legend>
        <label for="adjust-direction">{{ t('pointChanges.direction') }}</label>
        <select id="adjust-direction" v-model="form.direction" :disabled="busy || !!pending"><option value="add">{{ t('pointChanges.add') }}</option><option value="remove">{{ t('pointChanges.remove') }}</option></select>
        <label for="adjust-amount">{{ t('pointChanges.amount') }}</label>
        <input id="adjust-amount" v-model="form.amount" :disabled="busy || !!pending" type="text" inputmode="numeric" autocomplete="off" :aria-invalid="(attempted || !!form.amount) && !!fields.amount" aria-describedby="adjust-amount-help" />
        <p id="adjust-amount-help" :class="{'error':(attempted || !!form.amount) && fields.amount}">{{ (attempted || form.amount) && fields.amount ? fields.amount : t('pointChanges.amountHint') }}</p>
        <label for="adjust-reason">{{ t('pointChanges.reason') }}</label>
        <select id="adjust-reason" v-model="form.reason" :disabled="busy || !!pending" :aria-invalid="!!fields.reason" :aria-describedby="fields.reason ? 'adjust-reason-error' : undefined"><option value="">{{ t('pointChanges.optional') }}</option><option v-for="code in reasons.filter(c => c !== 'demo_reset')" :key="code" :value="code">{{ t('pointChanges.reasons.'+code) }}</option></select>
        <p v-if="fields.reason" id="adjust-reason-error" class="error">{{ fields.reason }}</p>
        <label v-if="form.reason === 'other'" for="adjust-reason-text">{{ t('pointChanges.publicReason') }}</label>
        <input v-if="form.reason === 'other'" id="adjust-reason-text" v-model="form.text" :disabled="busy || !!pending" maxlength="160" :aria-invalid="!!fields.text" :aria-describedby="fields.text ? 'adjust-text-error' : undefined" />
        <p v-if="fields.text" id="adjust-text-error" class="error">{{ fields.text }}</p>
        <label for="adjust-note">{{ t('pointChanges.note') }}</label>
        <input id="adjust-note" v-model="form.note" :disabled="busy || !!pending" maxlength="1000" :aria-invalid="!!fields.note" aria-describedby="adjust-note-help" />
        <p id="adjust-note-help" :class="{'error':!!fields.note}">{{ fields.note || t('pointChanges.noteHint') }}</p>
      </fieldset>
      <p v-if="!pending" aria-live="polite">{{ t('pointChanges.preview') }}: {{ preview === null ? '—' : grouped(preview) }}</p>
      <p v-if="current === null && !pending" class="error">{{ t('pointChanges.unsafe') }}</p>
      <button type="submit" class="primary" :disabled="!scope().enabled || busy || error?.kind === 'storage' || (!pending && invalid)">{{ pending ? t('pointChanges.reconcile') : t('pointChanges.adjust') }}</button>
    </form>
  </AccountSheet>
</template>
<style scoped>
fieldset { padding:12px; } legend { padding:0 4px; font-weight:600; }
fieldset p { margin:0 0 8px; } .error a { display:block; min-height:44px; color:inherit; }
</style>
