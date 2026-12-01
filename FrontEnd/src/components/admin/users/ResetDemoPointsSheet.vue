<script setup>
import {ref,inject} from 'vue'
import {useI18n} from 'vue-i18n'
import api from '@/services/api'
import AccountSheet from './AccountSheet.vue'
defineProps({count:{type:Number,required:true}})
const emit=defineEmits(['close','changed'])
const {t}=useI18n(),toast=inject('showToast',()=>{}),busy=ref(false),error=ref('')
async function reset() {if(busy.value)return;busy.value=true;error.value='';try{await api.post('/admin/demo/reset-points');toast(t('adminAccounts.resetDone'));emit('changed');emit('close')}catch(e){const d=e.response?.data;error.value=d?.code==='simulated_cash_outs_open'?t('adminAccounts.openRequests',{n:d.open??d.count}):d?.message||t('adminAccounts.failed');toast(error.value,'error')}finally{busy.value=false}}
</script>
<template><AccountSheet :title="$t('adminAccounts.reset')" :busy="busy" @close="emit('close')"><form :aria-busy="busy" @submit.prevent="reset"><p>{{ $t('adminAccounts.resetQuestion',{n:count}) }}</p><p v-if="error" class="error" role="alert">{{ error }}</p><button type="submit" class="danger" :disabled="busy"><span v-if="busy" class="spinner" aria-hidden="true" />{{ $t('adminAccounts.resetZero') }}</button></form></AccountSheet></template>
