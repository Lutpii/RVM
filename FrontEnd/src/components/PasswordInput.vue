<script setup>
import {computed,shallowRef} from 'vue'
import {useI18n} from 'vue-i18n'
import {PhEye,PhEyeSlash} from '@phosphor-icons/vue'

defineOptions({inheritAttrs:false})
const props=defineProps({
 modelValue:{type:String,default:''},
 id:{type:String,required:true},
 label:{type:String,required:true},
 autocomplete:{type:String,default:'current-password'},
 invalid:{type:Boolean,default:false},
 describedby:{type:String,default:undefined},
})
const emit=defineEmits(['update:modelValue','input','blur'])
const {t}=useI18n()
const visible=shallowRef(false),input=shallowRef(null)
const value=computed({get:()=>props.modelValue,set:value=>emit('update:modelValue',value)})
defineExpose({focus:()=>input.value?.focus()})
</script>

<template>
 <div class="password-field">
  <input v-bind="$attrs" :id="id" ref="input" v-model="value" class="password-input pr-12" :type="visible?'text':'password'" :aria-label="label" :autocomplete="autocomplete" :aria-invalid="invalid" :aria-describedby="describedby" @input="emit('input',$event)" @blur="emit('blur',$event)" />
  <button type="button" class="password-eye w-11 h-11 min-w-11 min-h-11 bg-transparent border-0 p-0 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2" :aria-controls="id" :aria-pressed="visible" :aria-label="t(visible?'auth.hidePassword':'auth.showPassword')+': '+label" @click="visible=!visible">
   <component :is="visible?PhEyeSlash:PhEye" :size="20" weight="regular" aria-hidden="true" />
  </button>
 </div>
</template>

<style scoped>
.password-field{position:relative;width:100%;min-width:0}
.password-input{box-sizing:border-box;width:100%;min-height:46px;padding:11px 48px 11px 12px;border:1px solid var(--border);border-radius:8px;background:var(--bg-primary);color:var(--text-primary);font-size:16px}
.password-input:focus-visible{outline:2px solid var(--text-primary);outline-offset:2px}
.password-eye{position:absolute;right:0;top:50%;transform:translateY(-50%);display:flex;align-items:center;justify-content:center;box-sizing:border-box;color:var(--text-primary);cursor:pointer;border-radius:6px}
</style>
