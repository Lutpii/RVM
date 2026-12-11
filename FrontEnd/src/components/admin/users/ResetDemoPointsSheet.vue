<script setup>
import {computed,inject} from 'vue'
import {useI18n} from 'vue-i18n'
import {useAuthStore} from '@/store/auth'
import {usePointIntent} from '@/composables/usePointIntent'
import AccountSheet from './AccountSheet.vue'
defineProps({count:{type:Number,required:true}})
const emit=defineEmits(['close','changed'])
const {t}=useI18n(),toast=inject('showToast',()=>{}),auth=useAuthStore()
const {pending,busy,error:failure,send}=usePointIntent(
 ()=>({actor:auth.user?.id,token:auth.token,enabled:!!auth.token&&(auth.user?.account_role??auth.user?.role)==='admin'}),
 s=>`rvm_pending_demo_reset:${s.actor}`,value=>Object.keys(value).length===1)
const error=computed(()=>{
 const d=failure.value?.data
 if(d?.code==='simulated_cash_outs_open')return t('adminAccounts.openRequests',{n:d.open??d.count})
 return failure.value?t(`pointChanges.${failure.value.kind==='storage'?'storage':failure.value.kind==='unresolved'?'unresolved':'failed'}`):''
})
async function reset(){const result=await send({},()=>'/admin/demo/reset-points');if(result){toast(t('adminAccounts.resetDone'));emit('changed');emit('close')}}
</script>
<template><AccountSheet :title="$t('adminAccounts.reset')" :busy="busy" @close="emit('close')"><form :aria-busy="busy" @submit.prevent="reset"><p>{{ $t('adminAccounts.resetQuestion',{n:count}) }}</p><p v-if="pending" role="status">{{ $t('pointChanges.unresolved') }}</p><p v-if="error" class="error" role="alert">{{ error }}</p><button type="submit" class="danger" :disabled="busy || failure?.kind==='storage'"><span v-if="busy" class="spinner" aria-hidden="true" />{{ pending ? $t('pointChanges.reconcile') : $t('adminAccounts.resetZero') }}</button></form></AccountSheet></template>
