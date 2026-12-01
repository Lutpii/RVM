<script setup>
import { reactive, ref, inject, nextTick } from 'vue'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'
import AccountSheet from './AccountSheet.vue'
const props=defineProps({demoEnabled:Boolean})
const emit=defineEmits(['close','created'])
const {t}=useI18n(), toast=inject('showToast',()=>{})
const form=reactive({name:'',email:'',phone:'',password:'',password_confirmation:'',role:'user'})
const errors=ref({}), inputs={}, busy=ref(false), shown=reactive({password:false,password_confirmation:false})
const fields=['name','email','phone','password','password_confirmation']
function errorText(key) { const e=errors.value[key]; return Array.isArray(e)?e[0]:e }
async function submit() {
 if(busy.value)return
 errors.value={}
 for(const key of fields.filter(k=>k!=='phone')) if(!form[key].trim()) errors.value[key]=[t('adminAccounts.required')]
 if(form.password_confirmation!==form.password) errors.value.password_confirmation=[t('adminAccounts.mismatch')]
 if(!Object.keys(errors.value).length) {
  busy.value=true
  try { const res=await api.post('/admin/users',{...form,phone:form.phone.trim()||null});toast(t('adminAccounts.created'));emit('created',res.data.user);emit('close') }
  catch(e) { errors.value=e.response?.data?.errors || {role:[e.response?.data?.message || t('adminAccounts.failed')]};toast(t('adminAccounts.failed'),'error') }
  finally { busy.value=false }
 }
 await nextTick(); inputs[fields.find(k=>errors.value[k]) || 'role']?.focus()
}
</script>
<template>
 <AccountSheet :title="$t('adminAccounts.create')" :busy="busy" @close="emit('close')">
  <form :aria-busy="busy" novalidate @submit.prevent="submit">
   <div v-for="key in fields" :key="key">
    <label :for="'create-'+key">{{ $t('adminAccounts.'+key) }}</label>
    <div :class="{'password-row':key.startsWith('password')}">
     <input :id="'create-'+key" :ref="el=>inputs[key]=el" v-model="form[key]" :type="key.startsWith('password') ? (shown[key]?'text':'password') : key==='email'?'email':key==='phone'?'tel':'text'" :autocomplete="key.startsWith('password')?'new-password':key==='name'?'name':key==='phone'?'tel':'email'" :aria-invalid="!!errors[key]" :aria-describedby="errors[key]?'create-'+key+'-error':undefined" />
     <button v-if="key.startsWith('password')" type="button" :aria-label="$t('adminAccounts.'+(shown[key]?'hide':'show'),{field:$t('adminAccounts.'+key)})" @click="shown[key]=!shown[key]">{{ $t('adminAccounts.'+(shown[key]?'hide':'show'),{field:$t('adminAccounts.'+key)}) }}</button>
    </div>
    <p v-if="errors[key]" :id="'create-'+key+'-error'" class="error">{{ errorText(key) }}</p>
   </div>
   <fieldset :aria-describedby="errors.role?'create-role-error':undefined"><legend>{{ $t('adminAccounts.role') }}</legend>
    <label v-for="role in ['user','admin','demo']" :key="role" class="role-option" :for="'create-role-'+role">
     <input :id="'create-role-'+role" :ref="el=>{if(role==='user')inputs.role=el}" v-model="form.role" type="radio" name="create-role" :value="role" :disabled="role==='demo'&&!props.demoEnabled" :aria-describedby="role==='demo'&&!demoEnabled?'demo-paused':undefined" />
     <span>{{ $t('adminAccounts.'+role) }}<br />{{ $t('adminAccounts.'+role+'Help') }}</span>
    </label>
    <p v-if="!demoEnabled" id="demo-paused">{{ $t('adminAccounts.paused') }}</p>
    <p v-if="errors.role" id="create-role-error" class="error">{{ errorText('role') }}</p>
   </fieldset>
   <p>{{ $t('adminAccounts.passwordNote') }}</p>
   <button class="primary" type="submit" :disabled="busy"><span v-if="busy" class="spinner" aria-hidden="true" />{{ $t('adminAccounts.save') }}</button>
  </form>
 </AccountSheet>
</template>
