import { isRvmMachine, statusPill, pillTone } from '../platform/machineStatus.js'

const MATERIALS = ['aluminum', 'plastic', 'paper']
const searchText = (value) =>
  String(value ?? '')
    .trim()
    .toLocaleLowerCase()
    .replace(/\s+/g, ' ')
const stationId = machine => machine.location_id == null ? `unassigned:${machine.id}` : `location:${machine.location_id}`
const stationName = machine => machine.station?.name || machine.name || machine.machine_code || String(machine.id)

// Telemetry describes health; the admin's editable active/inactive status stays intact.
export function mergeMachineTelemetry(machines, readings = []) {
  const byId = new Map(readings.map((reading) => [Number(reading.id), reading]))
  return machines.map((machine) => {
    const reading = byId.get(Number(machine.id))
    if (!reading) return { ...machine }
    return {
      ...machine,
      display_status: reading.status,
      ...(reading.telemetry?.fill_level != null
        ? { fill_level: reading.telemetry.fill_level }
        : {}),
      telemetry: reading.telemetry
    }
  })
}

function summarize(station, places) {
  const rows = places.flatMap((place) => place.machines)
  return {
    ...station,
    places,
    machineCount: rows.length,
    attentionCount: rows.filter((row) => row.attention).length,
    capacityWarningCount: rows.filter(row => row.type === 'rvm').reduce((sum, row) => sum + MATERIALS.filter(material => Number(row.machine[`${material}_level`]) >= 80).length, 0)
  }
}

export function toStations(machines = [], now = new Date()) {
  const stations = new Map()
  for (const machine of machines) {
    const name = stationName(machine)
    const id = stationId(machine)
    if (!stations.has(id)) stations.set(id, { id, name, places: [], placesById: new Map() })
    const station = stations.get(id)
    const key = machine.location_name || machine.location || ''
    if (!station.placesById.has(key)) {
      const place = { key, name: key || null, machines: [] }
      station.placesById.set(key, place)
      station.places.push(place)
    }
    const type = isRvmMachine(machine) ? 'rvm' : machine.machine_type
    const bins = Object.fromEntries(
      MATERIALS.map((material) => [
        material,
        Math.max(0, Math.min(100, Number(machine[`${material}_level`]) || 0))
      ])
    )
    const fullest = MATERIALS.reduce(
      (best, material) => (bins[material] > bins[best] ? material : best),
      MATERIALS[0]
    )
    const status = statusPill(
      { ...machine, status: machine.display_status ?? machine.status, bins },
      now
    )
    station.placesById
      .get(key)
      .machines.push({
        machine,
        type,
        status,
        attention: ['warn', 'bad'].includes(pillTone(status)) || (type === 'rvm' && bins[fullest] >= 80),
        fullestBin: type === 'rvm' ? { material: fullest, level: bins[fullest] } : null
      })
  }
  return [...stations.values()].map(({ placesById, ...station }) =>
    summarize(station, station.places)
  )
}

function matchesChip(row, chip) {
  if (chip === 'attention') return row.attention
  if (chip === 'demo') return row.machine.is_demo
  return chip === 'all' || row.type === chip
}

export function filterStations(stations, { query = '', chip = 'all' } = {}) {
  const queryText = searchText(query)
  return stations.flatMap((station) => {
    const stationMatches = searchText(station.name).includes(queryText)
    const places = station.places.flatMap((place) => {
      const placeMatches = stationMatches || searchText(place.name).includes(queryText)
      const machines = place.machines.filter(
        (row) =>
          matchesChip(row, chip) &&
          (placeMatches || searchText(row.machine.machine_code).includes(queryText))
      )
      return machines.length ? [{ ...place, machines }] : []
    })
    return places.length ? [summarize(station, places)] : []
  })
}

export function chipCounts(stations) {
  const counts = { all: 0, attention: 0, rvm: 0, compactor: 0, composter: 0, demo: 0 }
  for (const station of stations)
    for (const place of station.places)
      for (const row of place.machines) {
        counts.all++
        counts[row.type]++
        if (row.attention) counts.attention++
        if (row.machine.is_demo) counts.demo++
      }
  return counts
}

export function balanceColumns(stations, count) {
  const columns = Array.from({ length: Math.max(1, count) }, () => [])
  const weights = columns.map(() => 0)
  for (const station of stations) {
    const index = weights.indexOf(Math.min(...weights))
    columns[index].push(station)
    weights[index] +=
      1 + station.places.length + station.places.reduce((n, place) => n + place.machines.length, 0)
  }
  return columns
}

export function moveStation(machines, id, direction) {
  const groups = new Map()
  for (const machine of machines) {
    const key = stationId(machine)
    if (!groups.has(key)) groups.set(key, [])
    groups.get(key).push(machine)
  }
  const names = [...groups.keys()]
  const index = names.indexOf(id)
  const target = index + direction
  if (index < 0 || target < 0 || target >= names.length) return machines
  ;[names[index], names[target]] = [names[target], names[index]]
  return names.flatMap((key) => groups.get(key))
}
