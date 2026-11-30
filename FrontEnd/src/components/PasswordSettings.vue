<script setup>
import {ref,reactive,computed,onBeforeUnmount} from 'vue'
import {useI18n} from 'vue-i18n'
import {PhEye,PhEyeSlash,PhLock,PhCheckCircle,PhCircle} from '@phosphor-icons/vue'
import api from '@/services/api'
import {passwordChecklist,passwordChangeErrorKey} from '@/utils/passwordRules'
defineProps({hasPassword:{type:Boolean,default:false}})
const {t}=useI18n()
const editing=ref(false),busy=ref(false),message=ref(''),success=ref(false)
const form=reactive({current:'',newPw:'',confirm:''})
const visible=reactive({current:false,newPw:false,confirm:false})
const touched=reactive({current:false,newPw:false,confirm:false})
const fields=[{key:'current',id:'pw-cur',label:'settings.currentPassword',autocomplete:'current-password'},{key:'newPw',id:'pw-new',label:'settings.newPassword',autocomplete:'new-password'},{key:'confirm',id:'pw-conf',label:'settings.confirmNewPassword',autocomplete:'new-password'}]
const checks=computed(()=>passwordChecklist(form))
const canSubmit=computed(()=>!!form.current && Object.values(checks.value).every(Boolean))
const checklist=[{key:'length',label:'auth.passwordHint'},{key:'different',label:'settings.pwDifferent'},{key:'matches',label:'settings.pwMatches'}]
let timer
function error(field){
 if(!touched[field])return null
 if(field==='newPw')return !checks.value.length?'settings.pwTooShort':!checks.value.different?'settings.pwSame':null
 if(field==='confirm'&&!checks.value.matches)return 'settings.pwMismatch'
 return null
}
function cancel(){clearTimeout(timer);editing.value=false;for(const key of Object.keys(form)){form[key]='';visible[key]=false;touched[key]=false}message.value=''}
async function submit(){
 if(busy.value)return
 Object.keys(touched).forEach(k=>touched[k]=true)
 if(!canSubmit.value)return
 busy.value=true;message.value='';success.value=false
 try{
  const {data}=await api.put('/user/password',{current_password:form.current,new_password:form.newPw,new_password_confirmation:form.confirm})
  success.value=data.success===true;message.value=success.value?t('settings.pwUpdated'):(data.message||t('settings.savedFail'))
  if(success.value)timer=setTimeout(cancel,1500)
 }catch(e){message.value=e.response?.data?.code==='password_same_as_current'?t('settings.pwSame'):(e.response?.data?.message||t('settings.pwWrong'))}
 finally{busy.value=false}
}
onBeforeUnmount(()=>clearTimeout(timer))
</script>
<template>
 <div v-if="!hasPassword" class="form-card google-note"><PhLock :size="20" aria-hidden="true" />{{t('settings.googleSignIn')}}</div>
 <div v-else class="form-card">
  <div class="card-header"><h3>{{t('settings.changePassword')}}</h3><button v-if="!editing" type="button" class="edit-btn" @click="editing=true">{{t('settings.change')}}</button><button v-else type="button" :disabled="busy" @click="cancel">{{t('settings.cancel')}}</button></div>
  <p v-if="!editing">{{t('settings.password')}} <span aria-hidden="true">••••••••</span></p>
  <form v-else @submit.prevent="submit">
   <div v-for="field in fields" :key="field.key" class="form-group">
    <label :for="field.id">{{t(field.label)}}</label>
    <div class="password-field"><input :id="field.id" v-model="form[field.key]" :type="visible[field.key]?'text':'password'" :autocomplete="field.autocomplete" :aria-invalid="!!error(field.key)" :aria-describedby="error(field.key)?field.id+'-error':undefined" @blur="touched[field.key]=true" />
     <button type="button" :aria-pressed="visible[field.key]" :aria-label="t(visible[field.key]?'auth.hidePassword':'auth.showPassword')+': '+t(field.label)" @click="visible[field.key]=!visible[field.key]"><component :is="visible[field.key]?PhEyeSlash:PhEye" :size="20" aria-hidden="true" /></button>
    </div>
    <p v-if="error(field.key)" :id="field.id+'-error'" class="field-error" role="alert">{{t(error(field.key))}}</p>
    <ul v-if="field.key==='newPw'" class="checklist"><li v-for="check in checklist" :key="check.key"><component :is="checks[check.key]?PhCheckCircle:PhCircle" :size="18" aria-hidden="true" /><span class="sr-only">{{t(checks[check.key]?'settings.pwCheckMet':'settings.pwCheckNotMet')}}</span>{{t(check.label)}}</li></ul>
   </div>
   <p v-if="message" :role="success?'status':'alert'">{{message}}</p>
   <button type="submit" class="save-btn full-btn" :disabled="busy||!canSubmit">{{t(busy?'settings.saving':'settings.updatePassword')}}</button>
  </form>
 </div>
</template>
<style scoped>
.form-card{padding:16px;background:var(--bg-card);color:var(--text-primary);border:1px solid var(--border);border-radius:10px;margin-bottom:16px}.card-header{display:flex;align-items:center;justify-content:space-between;gap:12px}.card-header h3{font-size:16px;margin:0}.form-group{display:flex;flex-direction:column;gap:8px;margin-top:16px}label{font-weight:600;font-size:14px}.password-field{display:flex;align-items:center;border:1px solid var(--border);border-radius:8px;background:var(--bg-primary)}input{flex:1;min-width:0;min-height:46px;border:0;background:transparent;color:var(--text-primary);font-size:16px;padding:0 12px}button{min-height:44px;min-width:44px;border:1px solid var(--border);border-radius:8px;padding:8px 12px;background:var(--bg-card);color:var(--text-primary);cursor:pointer}.password-field button{border:0;display:flex;align-items:center;justify-content:center}button:focus-visible,input:focus-visible{outline:2px solid var(--text-primary);outline-offset:2px}.checklist{list-style:none;padding:0;margin:0;font-size:13px;color:var(--text-secondary)}.checklist li{display:flex;align-items:center;gap:6px;padding:4px 0}.field-error{color:var(--accent-red);font-size:13px;margin:0}.save-btn{width:100%;margin-top:16px;font-weight:700}button:disabled{opacity:.55;cursor:not-allowed}.google-note{display:flex;align-items:center;gap:10px}.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
</style>
