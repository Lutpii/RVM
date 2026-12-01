<script setup>
import {ref,onMounted} from 'vue'
import {useI18n} from 'vue-i18n'
import api,{isKioskMode} from '@/services/api'
import {useAuthStore} from '@/store/auth'
import {saveCashOutDraft} from '@/utils/cashOutDraft'
import ManageDestinations from './ManageDestinations.vue'
import DestinationPicker from './DestinationPicker.vue'
const emit=defineEmits(['back'])
const {t}=useI18n(),auth=useAuthStore()
const accounts=ref([]),config=ref(null),adding=ref(false),loading=ref(true),busy=ref(false),error=ref('')
async function loadAccounts(){accounts.value=(await api.get('/user/payout-accounts')).data.accounts||[]}
async function save(destination){
 if(busy.value||isKioskMode())return
 busy.value=true;error.value=''
 try {await api.post('/user/payout-accounts',{destination_type:destination.type,provider:destination.provider,account:destination.account});await loadAccounts();adding.value=false;saveCashOutDraft(auth.user?.id,{picker:null},undefined,config.value?.simulated ? 'demo' : 'real')}
 catch(e){error.value=e.response?.data?.message||t('cashOut.errors.generic')}
 finally{busy.value=false}
}
onMounted(async()=>{
 if(isKioskMode()){loading.value=false;return}
 try{config.value=(await api.get('/user/cash-out/config')).data;await loadAccounts()}
 catch(e){error.value=e.response?.data?.message||t('cashOut.errors.generic')}
 finally{loading.value=false}
})
</script>
<template>
 <p v-if="isKioskMode()" role="alert">{{t('cashOut.ownAccountOnly')}}</p>
 <div v-else :aria-busy="busy||loading">
  <p v-if="error" role="alert">{{error}}</p>
  <p v-if="loading" role="status">{{t('cashOut.confirm.busy')}}</p>
  <DestinationPicker v-else-if="adding && config" :simulated="config.simulated" :ewallets="config.ewallets" :banks="config.banks" :saved-count="accounts.length" :draft-user-id="auth.user?.id" :always-save="true" :busy="busy" @use="save" @back="adding=false" />
  <ManageDestinations v-else :simulated="config?.simulated" :accounts="accounts" :show-back="false" @back="emit('back')" @changed="loadAccounts">
   <template #actions><button data-add-recipient type="button" class="add-recipient" :disabled="!config || accounts.length>=5" @click="adding=true">{{t('cashOut.addAnother')}}</button></template>
  </ManageDestinations>
 </div>
</template>
<style scoped>
.add-recipient{min-height:44px;padding:10px 14px;background:var(--bg-card);color:var(--text-primary);border:1px solid var(--border);border-radius:8px;font-weight:700;cursor:pointer}.add-recipient:focus-visible{outline:2px solid var(--text-primary);outline-offset:2px}.add-recipient:disabled{opacity:.55;cursor:not-allowed}
</style>
