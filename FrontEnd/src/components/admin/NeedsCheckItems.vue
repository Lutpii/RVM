<script setup>
import { computed, onBeforeUnmount, onMounted, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhWarningCircle } from '@phosphor-icons/vue'
import api from '@/services/api'
import { intlLocale } from '@/composables/useLanguage'

const { t, te, locale } = useI18n()
const key = 'adminUi.cashOut.itemReview.'
const rows = shallowRef([])
const loading = shallowRef(false)
const error = shallowRef(false)
const page = shallowRef(1)
const lastPage = shallowRef(1)
let controller

const unknown = () => t(key + 'unknown')
const dateFormat = computed(() => new Intl.DateTimeFormat(intlLocale(locale.value), {
  dateStyle: 'medium', timeStyle: 'medium', timeZone: 'Asia/Kuala_Lumpur',
}))
function date(value) {
  return value ? dateFormat.value.format(new Date(value)) : unknown()
}
const items = computed(() => rows.value.map(row => ({
  ...row,
  fields: [
    ['machine', row.machine ? `${row.machine.name} (${row.machine.machine_code})` : unknown()],
    ['user', row.user?.name ?? unknown()],
    ['material', row.material ? (te('adminUi.tx_mat_' + row.material) ? t('adminUi.tx_mat_' + row.material) : row.material) : unknown()],
    ['job', row.deposit_job_id ?? unknown()],
    ['created', date(row.created_at)],
    ['reserved', date(row.deposit_reserved_at)],
    ['updated', date(row.updated_at)],
  ],
})))

async function loadItems(targetPage = page.value) {
  if (loading.value) return
  loading.value = true
  error.value = false
  controller = new AbortController()
  const fetchPage = async number => {
    const response = await api.get('/admin/session-items', {
      params: { status: 'needs_check', page: number, per_page: 20 }, signal: controller.signal,
    })
    return response.data.items
  }
  try {
    let result = await fetchPage(targetPage)
    if (result.current_page > result.last_page) result = await fetchPage(result.last_page)
    rows.value = result.data
    page.value = result.current_page
    lastPage.value = result.last_page
  } catch {
    if (!controller.signal.aborted) error.value = true
  } finally {
    loading.value = false
  }
}
onMounted(() => loadItems())
onBeforeUnmount(() => controller?.abort())
</script>

<template>
  <section class="review-items" :aria-label="t(key + 'title')" :aria-busy="loading">
    <div class="review-header">
      <h3 class="review-title"><PhWarningCircle :size="20" weight="bold" aria-hidden="true" />{{ t(key + 'title') }}</h3>
      <button type="button" class="review-button" :disabled="loading" @click="loadItems()">{{ t(key + 'refresh') }}</button>
    </div>
    <p class="review-copy">{{ t(key + 'guidance') }}</p>
    <p class="review-copy">{{ t(key + 'timezone') }}</p>
    <p v-if="loading" class="review-copy" role="status">{{ t(key + 'loading') }}</p>
    <div v-else-if="error" class="review-error" role="alert">
      <p>{{ t(key + 'loadError') }}</p>
      <button type="button" class="review-button" @click="loadItems()">{{ t(key + 'retry') }}</button>
    </div>
    <p v-else-if="!items.length" class="review-copy" role="status">{{ t(key + 'empty') }}</p>
    <template v-else>
      <ul class="review-list">
        <li v-for="item in items" :key="item.id" class="review-item">
          <h4 class="item-title">{{ t(key + 'item', { id: item.id }) }} · {{ t(key + 'session', { id: item.session_id }) }}</h4>
          <dl class="evidence">
            <div v-for="[label, value] in item.fields" :key="label" class="evidence-field">
              <dt class="evidence-label">{{ t(key + label) }}</dt><dd class="evidence-value">{{ value }}</dd>
            </div>
          </dl>
        </li>
      </ul>
      <nav v-if="lastPage > 1" class="review-pages" :aria-label="t(key + 'title')">
        <button type="button" class="review-button" :disabled="page <= 1" @click="loadItems(page - 1)">{{ t(key + 'previous') }}</button>
        <span role="status" aria-atomic="true">{{ t(key + 'page', { page, pages: lastPage }) }}</span>
        <button type="button" class="review-button" :disabled="page >= lastPage" @click="loadItems(page + 1)">{{ t(key + 'next') }}</button>
      </nav>
    </template>
  </section>
</template>

<style scoped>
.review-items { min-width: 0; padding: 16px; margin-bottom: 16px; border: 1px solid var(--border); border-radius: 12px; background: var(--bg-card); color: var(--text-primary); }
.review-header, .review-title, .review-pages { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.review-header { justify-content: space-between; }
.review-title { margin: 0; font-size: 18px; }
.review-title svg { flex-shrink: 0; }
.review-copy { margin: 12px 0; line-height: 1.6; }
.review-list { display: grid; gap: 12px; list-style: none; margin: 16px 0; padding: 0; }
.review-item { min-width: 0; border: 1px solid var(--border); border-radius: 8px; padding: 12px; }
.item-title { margin: 0 0 12px; font-size: 16px; }
.evidence { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: 12px; margin: 0; }
.evidence-field { min-width: 0; }
.evidence-label { font-size: 14px; }
.evidence-value { margin: 4px 0 0; font-weight: 600; overflow-wrap: anywhere; }
.review-button { min-height: 44px; min-width: 44px; padding: 8px 12px; border: 1px solid currentColor; border-radius: 8px; background: var(--bg-card); color: var(--text-primary); font: inherit; cursor: pointer; }
.review-button:hover:not(:disabled), .review-button:active:not(:disabled) { background: var(--bg-hover); }
.review-button:disabled { opacity: 0.5; cursor: default; }
.review-button:focus-visible { outline: 2px solid currentColor; outline-offset: 3px; }
.review-pages { justify-content: space-between; }
.review-error { border-left: 4px solid currentColor; padding-left: 12px; }
</style>
