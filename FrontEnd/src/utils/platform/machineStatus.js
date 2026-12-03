import { machineAvailability } from '../machineConnectivity.js'

const tones = {
  available: 'ok',
  almost_full: 'warn',
  full: 'bad',
  collection_due: 'warn',
  fault: 'bad',
  offline: 'muted',
  maintenance: 'muted',
}

// A row without machine_type comes from an OFF API or a legacy record: Ultra RVM.
export function isRvmMachine(machine) {
  return !machine?.machine_type || machine.machine_type === 'rvm'
}

export function statusPill(machine, now = new Date()) {
  if (Object.hasOwn(tones, machine.status)) return machine.status
  if (machine.status === 'inactive') return 'maintenance'

  const isRvm = isRvmMachine(machine)
  const availability = machineAvailability(machine, now)
  if (availability === 'fault' || (isRvm && availability === 'offline')) return availability

  const fill = isRvm && machine.bins
    ? Math.max(...Object.values(machine.bins).map(Number), 0)
    : Number(machine.fill_level)
  if (isRvm && fill >= 100) return 'full'
  if (isRvm && fill >= 90) return 'collection_due'
  if (!isRvm && fill >= 90) return 'full'
  if (fill >= 80) return 'almost_full'
  return 'available'
}

export function pillTone(status) {
  return tones[status] ?? 'muted'
}

// Capacity is independent of connectivity/operational status and excludes legacy glass.
export function capacityStatus(machine) {
  const levels = ['aluminum', 'plastic', 'paper'].map(material => Number(machine.bins?.[material] ?? machine[`${material}_level`] ?? 0))
  const fill = Math.max(0, ...levels)
  return fill >= 100 ? 'full' : fill >= 90 ? 'collection_due' : fill >= 80 ? 'almost_full' : 'available'
}
