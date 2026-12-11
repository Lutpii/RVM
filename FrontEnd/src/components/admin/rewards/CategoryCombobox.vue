<script setup>
import { computed, onBeforeUnmount, reactive, ref, shallowRef, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/store/auth'
import api from '@/services/api'

const props = defineProps({ modelValue: { type: [Number, String], default: null }, legacy: { type: Object, default: () => ({}) } })
const emit = defineEmits(['update:modelValue', 'changed', 'pending'])
const { t, locale } = useI18n()
const auth = useAuthStore()
const id = useId()
const rows = ref([])
const query = shallowRef('')
const loading = shallowRef(false)
const loadFailed = shallowRef(false)
const busy = shallowRef(false)
const error = shallowRef('')
const status = shallowRef('')
const selectionChanged = shallowRef(false)
const editing = shallowRef(null)
const target = shallowRef('')
const draft = reactive({ name: '', name_en: '', name_id: '' })
let generation = 0
let loadSequence = 0
const current = computed(() => rows.value.find(row => row.id === Number(props.modelValue)))
const label = row => row?.[`name_${locale.value}`] || row?.name || ''
const options = computed(() => rows.value.filter(row => row.id === Number(props.modelValue)
  || [row.name, row.name_en, row.name_id].some(text => text?.toLocaleLowerCase().includes(query.value.trim().toLocaleLowerCase()))))
const targets = computed(() => rows.value.filter(row => row.id !== Number(props.modelValue)))
const selected = computed({ get: () => props.modelValue ?? '', set: value => choose(value) })
const valid = computed(() => draft.name.trim().length > 0 && [draft.name, draft.name_en, draft.name_id].every(text => text.trim().length <= 50))

function choose(value) {
  selectionChanged.value = true
  emit('update:modelValue', value === '' || value === null ? null : Number(value))
  target.value = ''
  editing.value = null
  error.value = ''
}
function clear() { choose(null); status.value = t('rewardCategories.cleared') }
function startEdit(create) {
  error.value = ''; status.value = ''
  editing.value = create ? 'new' : current.value?.id
  Object.assign(draft, create ? { name: query.value.trim(), name_en: '', name_id: '' }
    : { name: current.value.name, name_en: current.value.name_en || '', name_id: current.value.name_id || '' })
}
async function load(stamp = generation) {
  const sequence = ++loadSequence
  loading.value = true; loadFailed.value = false
  try {
    const response = await api.get('/admin/reward-categories')
    if (stamp === generation && sequence === loadSequence) rows.value = response.data.categories || []
  } catch {
    if (stamp === generation && sequence === loadSequence) loadFailed.value = true
  } finally {
    if (stamp === generation && sequence === loadSequence) loading.value = false
  }
}
async function mutate(operation, success) {
  if (busy.value || loading.value || loadFailed.value) return
  const stamp = generation
  busy.value = true; error.value = ''; status.value = ''
  try {
    const response = await operation()
    if (stamp !== generation) return
    success(response.data)
    emit('changed')
    await load(stamp)
  } catch (e) {
    if (stamp === generation) error.value = t(e.response?.status === 409 ? 'rewardCategories.conflict' : 'rewardCategories.saveFailed')
  } finally {
    if (stamp === generation) busy.value = false
  }
}
function save() {
  if (!valid.value) { error.value = t('rewardCategories.invalid'); return }
  const fields = Object.fromEntries(Object.entries(draft).map(([key, value]) => [key, value.trim() || null]))
  const editId = editing.value
  return mutate(() => editId === 'new' ? api.post('/admin/reward-categories', fields) : api.put(`/admin/reward-categories/${editId}`, fields), data => {
    choose(data.category.id); query.value = ''
    status.value = t(data.reused ? 'rewardCategories.reused' : 'rewardCategories.saved')
  })
}
function remove() {
  const sourceId = current.value?.id
  if (!sourceId) return
  return mutate(() => api.delete(`/admin/reward-categories/${sourceId}`), () => {
    clear(); query.value = ''
  })
}
function reassign() {
  const sourceId = current.value?.id
  const targetId = Number(target.value)
  if (!sourceId || !targetId || sourceId === targetId) return
  return mutate(() => api.post(`/admin/reward-categories/${sourceId}/reassign`, { target_id: targetId }), () => {
    choose(targetId); query.value = ''; status.value = t('rewardCategories.reassigned')
  })
}
watch(() => [auth.user?.id, auth.user?.account_role, auth.token], () => {
  generation++; rows.value = []; query.value = ''; editing.value = null; target.value = ''
  error.value = ''; status.value = ''; busy.value = false; selectionChanged.value = false
  load(generation)
}, { immediate: true, flush: 'sync' })
watch(() => loading.value || busy.value || editing.value !== null, pending => emit('pending', pending), { immediate: true, flush: 'sync' })
onBeforeUnmount(() => { generation++; emit('pending', false) })
</script>

<template>
  <fieldset class="category-picker" :disabled="busy">
    <legend>{{ t('rewardCategories.title') }}</legend>
    <p class="category-hint">{{ t('rewardCategories.sharedHint') }}</p>
    <p v-if="!selectionChanged && !modelValue && legacy.category" class="category-hint">{{ t('rewardCategories.legacy', { name: legacy.category }) }}</p>
    <p v-if="loading" role="status">{{ t('rewardCategories.loading') }}</p>
    <div v-if="loadFailed" role="alert">
      <p>{{ t('rewardCategories.loadFailed') }}</p>
      <button type="button" data-testid="category-retry" @click="load()">{{ t('rewardCategories.retry') }}</button>
    </div>
    <label :for="`${id}-search`">{{ t('rewardCategories.search') }}</label>
    <input :id="`${id}-search`" v-model="query" data-testid="category-search" type="search" maxlength="50" :disabled="loading || loadFailed" />
    <label :for="`${id}-select`">{{ t('rewardCategories.select') }}</label>
    <select :id="`${id}-select`" v-model="selected" data-testid="category-select" :disabled="loading || loadFailed">
      <option value="">{{ t('rewardCategories.none') }}</option>
      <option v-for="row in options" :key="row.id" :value="row.id">{{ label(row) }}</option>
    </select>
    <div class="category-actions">
      <button type="button" data-testid="category-create" :disabled="loading || loadFailed" @click="startEdit(true)">{{ t('rewardCategories.create') }}</button>
      <button v-if="current" type="button" data-testid="category-edit" @click="startEdit(false)">{{ t('rewardCategories.edit') }}</button>
      <button type="button" data-testid="category-clear" @click="clear">{{ t('rewardCategories.clear') }}</button>
    </div>
    <div v-if="editing !== null" class="category-editor">
      <label :for="`${id}-name`">{{ t('rewardCategories.name') }}</label>
      <input :id="`${id}-name`" v-model="draft.name" data-testid="category-name" maxlength="50" required :aria-invalid="!!error" :aria-describedby="error ? `${id}-error` : undefined" />
      <label :for="`${id}-en`">{{ t('rewardCategories.nameEn') }}</label>
      <input :id="`${id}-en`" v-model="draft.name_en" data-testid="category-name-en" maxlength="50" />
      <label :for="`${id}-id`">{{ t('rewardCategories.nameId') }}</label>
      <input :id="`${id}-id`" v-model="draft.name_id" data-testid="category-name-id" maxlength="50" />
      <div class="category-actions">
        <button type="button" data-testid="category-save" :disabled="!valid || busy" @click="save">{{ t(busy ? 'rewardCategories.saving' : 'rewardCategories.save') }}</button>
        <button type="button" @click="editing = null">{{ t('rewardCategories.cancel') }}</button>
      </div>
    </div>
    <details v-if="current" class="category-manage">
      <summary>{{ t('rewardCategories.manage') }}</summary>
      <p class="category-hint">{{ t('rewardCategories.reassignHint') }}</p>
      <label :for="`${id}-target`">{{ t('rewardCategories.target') }}</label>
      <select :id="`${id}-target`" v-model="target" data-testid="category-target">
        <option value="">{{ t('rewardCategories.select') }}</option>
        <option v-for="row in targets" :key="row.id" :value="row.id">{{ label(row) }}</option>
      </select>
      <button type="button" data-testid="category-reassign" :disabled="!target || busy" @click="reassign">{{ t('rewardCategories.reassign') }}</button>
      <p class="category-hint">{{ t('rewardCategories.deleteHint') }}</p>
      <button type="button" data-testid="category-delete" @click="remove">{{ t('rewardCategories.delete') }}</button>
    </details>
    <p v-if="error" :id="`${id}-error`" class="category-error" role="alert">{{ error }}</p>
    <p v-if="status" role="status">{{ status }}</p>
  </fieldset>
</template>

<style scoped>
.category-picker { border: 1px solid var(--border); border-radius: 12px; padding: 16px; margin: 12px 0; min-width: 0; display: grid; gap: 8px; color: var(--text-primary); }
.category-picker legend { font-weight: 700; }
.category-picker label { font-size: 14px; font-weight: 600; }
.category-hint { font-size: 13px; line-height: 1.5; color: var(--text-secondary); margin: 0; overflow-wrap: anywhere; }
.category-picker input, .category-picker select, .category-picker button, .category-manage summary { min-height: 44px; box-sizing: border-box; font: inherit; }
.category-picker input, .category-picker select { width: 100%; min-width: 0; padding: 10px 12px; border: 1px solid var(--border); border-radius: 8px; background: var(--bg-card); color: var(--text-primary); }
.category-picker button { padding: 8px 12px; border: 1px solid var(--border); border-radius: 8px; background: var(--bg-card); color: var(--accent-blue); cursor: pointer; white-space: normal; overflow-wrap: anywhere; }
.category-picker :focus-visible { outline: 2px solid var(--accent-blue); outline-offset: 3px; }
.category-picker :disabled { opacity: .6; cursor: wait; }
.category-actions { display: flex; gap: 8px; flex-wrap: wrap; }
.category-editor { display: grid; gap: 8px; }
.category-manage summary { cursor: pointer; padding: 12px 0; }
.category-manage > * { margin-bottom: 8px; }
.category-error { color: var(--accent-red, var(--text-primary)); }
</style>
