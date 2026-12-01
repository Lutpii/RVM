import api from '@/services/api'

// Fail closed: only a machine confirmed as is_demo === true counts.
export async function isDemoMachine(machineCode) {
  try {
    const { data: machine } = await api.get(`/kiosk/machines/${encodeURIComponent(machineCode)}`)
    return machine?.machine_code === machineCode && machine.is_demo === true && machine.status === 'active'
  } catch {
    return false
  }
}
