import { computed, onScopeDispose, ref, watch } from 'vue'
import api from '@/services/api'

// One owner per admin page: sidebars, Overview and Machines consume the same projection.
export function useBinAlerts(scope) {
  const projection = ref(null)
  const loading = ref(false)
  const busy = ref(false)
  const error = ref(false)
  let generation = 0
  let request = 0
  let disposed = false
  const alerts = computed(() => projection.value?.alerts ?? [])
  const warningCount = computed(() => projection.value?.warning_count ?? 0)
  const current = (epoch, id) => !disposed && epoch === generation && id === request
  function accept(data, selected) {
    if (data?.success !== true || data.scope !== selected || !Array.isArray(data.alerts)
      || !Number.isInteger(data.warning_count) || data.warning_count !== data.alerts.length) throw new Error('Invalid capacity response')
    projection.value = data
  }
  async function refresh() {
    if (busy.value) return
    const selected = scope.value, epoch = generation, id = ++request
    loading.value = true
    error.value = false
    try {
      const { data } = await api.get('/admin/bin-alerts', { params: { scope: selected } })
      if (current(epoch, id)) accept(data, selected)
    } catch {
      if (current(epoch, id)) error.value = true
    } finally {
      if (current(epoch, id)) loading.value = false
    }
  }
  async function mutate(url, payload) {
    if (busy.value) return
    const selected = scope.value, epoch = generation, id = ++request
    busy.value = true
    loading.value = false
    error.value = false
    try {
      const { data } = await api.post(url, { ...payload, scope: selected })
      if (current(epoch, id)) {
        accept(data, selected)
        return true
      }
    } catch {
      if (current(epoch, id)) error.value = true
    } finally {
      if (current(epoch, id)) busy.value = false
    }
    return false
  }
  function acknowledge(row) {
    if (!row.episode_id || !alerts.value.some(alert => alert.episode_id === row.episode_id)) return
    return mutate(`/admin/bin-alerts/${row.episode_id}/ack`, {})
  }
  function reset({ machine_id, materials }) {
    return mutate(`/admin/machines/${machine_id}/bins/reset`, { materials })
  }
  watch(scope, () => {
    generation++
    projection.value = null
    busy.value = false
    refresh()
  }, { immediate: true, flush: 'sync' })
  onScopeDispose(() => { disposed = true; generation++; request++ })
  return { alerts, warningCount, loading, busy, error, refresh, acknowledge, reset }
}
