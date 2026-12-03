// Normalize only the audience-filtered rows returned by the server. Display names
// and machine coordinates never identify a station or supply its navigation pin.
function numericId(value) {
  const text = String(value ?? '')
  return /^[1-9]\d*$/.test(text) && Number.isSafeInteger(Number(text)) ? Number(text) : null
}

export function hasStationPin(station) {
  return station?.latitude != null && station?.longitude != null
    && station.latitude !== '' && station.longitude !== ''
    && Number.isFinite(Number(station.latitude)) && Math.abs(Number(station.latitude)) <= 90
    && Number.isFinite(Number(station.longitude)) && Math.abs(Number(station.longitude)) <= 180
}

function stationRow(id, source) {
  const pin = id.startsWith('location:') && hasStationPin(source)
  return { id, name: source.name, spot: source.spot ?? null,
    latitude: pin ? Number(source.latitude) : null, longitude: pin ? Number(source.longitude) : null, machines: [] }
}

function machineRow(machine, spot) {
  const type = machine.machine_type || 'rvm'
  return { ...machine, machine_type: type, location_name: machine.location_name ?? spot ?? null,
    ...(type === 'rvm' ? { bins: machine.bins ?? {
      aluminum: machine.aluminum_level ?? 0, plastic: machine.plastic_level ?? 0, paper: machine.paper_level ?? 0,
    } } : {}) }
}

export function normalizeDiscovery(payload = {}) {
  const stations = new Map()
  const append = (id, source, machines, spot) => {
    if (!stations.has(id)) stations.set(id, stationRow(id, source))
    stations.get(id).machines.push(...machines.map(machine => machineRow(machine, spot)))
  }

  if (payload.schema_version === 2) {
    for (const station of payload.stations || []) {
      append(station.id, station, station.machines || [])
    }
    return { schemaVersion: 2, stations: [...stations.values()] }
  }

  if (Array.isArray(payload.machines)) {
    for (const machine of payload.machines) {
      const locationId = numericId(machine.location_id)
      const canonical = locationId !== null && numericId(machine.station?.id) === locationId
      const id = canonical ? `location:${locationId}` : `unassigned:${machine.id}`
      append(id, canonical ? machine.station : { name: machine.name, spot: machine.location_name }, [machine])
    }
  } else {
    for (const station of payload.stations || []) {
      for (const place of station.places || []) {
        const prefix = /^([1-9]\d*):.+$/.exec(String(place.id))
        const locationId = prefix ? numericId(prefix[1]) : null
        const id = locationId !== null ? `location:${locationId}` : `place:${place.id}`
        // V1's pin can be a machine pin and its title is a machine-name group.
        // Its place label is the only known station title; neither pin is canonical.
        append(id, { name: place.location || station.name }, place.machines || [], place.location)
      }
    }
  }
  return { schemaVersion: 1, stations: [...stations.values()] }
}
