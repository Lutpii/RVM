<script setup>
import {ref,computed,inject,watch,nextTick} from 'vue'
import {useI18n} from 'vue-i18n'
import api from '@/services/api'
import AccountSheet from './AccountSheet.vue'
const props=defineProps({user:{type:Object,required:true},demoEnabled:Boolean})
const emit=defineEmits(['close','changed'])
const {t}=useI18n(),toast=inject('showToast',()=>{})
const current=computed(()=>props.user.account_role??props.user.role)
const role=ref(current.value==='demo'?'user':current.value==='admin'?'user':'admin'),busy=ref(false),error=ref('')
const roleControl=ref(null)
const currencyChanges=computed(()=>current.value!==role.value&&(current.value==='demo'||role.value==='demo'))
const blocked=computed(()=>role.value===current.value || (role.value==='demo'&&!props.demoEnabled) || ((current.value==='demo'&&role.value==='admin')||(current.value==='admin'&&role.value==='demo')))
watch(role,()=>{error.value=''})
async function submit() {
 if(busy.value||blocked.value||error.value)return
 busy.value=true
 try { await api.put(`/admin/users/${props.user.id}`,{role:role.value});toast(t('adminAccounts.roleSaved'));emit('changed');emit('close') }
 catch(e) {const code=e.response?.data?.code;error.value=code&&t('adminAccounts.'+code)!=='adminAccounts.'+code?t('adminAccounts.'+code,{n:props.user.total_points}):e.response?.data?.message||t('adminAccounts.failed');toast(error.value,'error')}
 finally {busy.value=false;await nextTick();if(error.value)roleControl.value?.focus()}
}
</script>
<template>
 <AccountSheet :title="$t('adminAccounts.changeRole')" :busy="busy" @close="emit('close')">
  <form :aria-busy="busy" @submit.prevent="submit"><p>{{ user.name }} — {{ $t('adminAccounts.current') }}: {{ $t('adminAccounts.'+current) }}</p>
   <label for="change-role">{{ $t('adminAccounts.newRole') }}</label>
   <select id="change-role" ref="roleControl" v-model="role" :aria-describedby="error?'role-error':'role-consequence'" :aria-invalid="!!error"><option v-for="r in ['user','admin','demo']" :key="r" :value="r" :disabled="r==='demo'&&!demoEnabled">{{ $t('adminAccounts.'+r) }}</option></select>
   <p v-if="!demoEnabled" >{{ $t('adminAccounts.paused') }}</p>
   <p id="role-consequence">
    {{ $t('adminAccounts.'+role+'Help') }}
    <template v-if="current==='demo'&&role==='user'">{{ $t('adminAccounts.demoToUser',{n:user.demo_total_points}) }}</template>
    <template v-if="current==='user'&&role==='demo'">{{ $t('adminAccounts.userToDemo',{n:user.total_points}) }}</template>
    <template v-if="currencyChanges">{{ $t('adminAccounts.recipients',{r:user.saved_recipients_count}) }}</template>
    {{ $t('adminAccounts.signOut') }}
   </p>
   <p v-if="error" id="role-error" class="error" role="alert">{{ error }}</p>
   <p v-if="blocked" class="error">{{ $t('adminAccounts.role_change_not_allowed') }}</p>
   <button type="submit" class="primary" :disabled="busy||blocked||!!error">{{ $t('adminAccounts.confirm') }}</button>
  </form>
 </AccountSheet>
</template>
