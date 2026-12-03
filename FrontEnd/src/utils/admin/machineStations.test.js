import { describe, it, expect } from 'vitest'
import {
  toStations,
  mergeMachineTelemetry,
  filterStations,
  chipCounts,
  balanceColumns,
  moveStation
} from './machineStations.js'
const m = (id, name, extra = {}) => ({
  id,
  name,
  machine_code: `RVM-${id}`,
  status: 'active',
  location_id: {Pekan:1, "RVM DSME":2, Demo:3, UMY:4, Gambang:5}[name] ?? 1,
  station: {name},
  location_name: 'Main Lobby',
  ...extra
})
const fixture = () => [
  m(1, 'Pekan', { is_demo: true }),
  m(2, 'Pekan', { machine_type: 'compactor', is_demo: true, display_status: 'almost_full' }),
  m(3, 'Pekan', { machine_type: 'composter', is_demo: true }),
  m(4, 'Pekan', { location_name: '2nd Floor' }),
  m(5, 'RVM DSME', {
    machine_code: 'RVM-DSME',
    location_name: 'DSME Engineering',
    aluminum_level: 39,
    plastic_level: 36
  }),
  m(6, 'RVM DSME', {
    machine_type: 'compactor',
    location_name: 'DSME Puchong',
    is_demo: true
  }),
  m(7, 'Demo', { is_demo: true }),
  m(8, 'UMY'),
  m(9, 'Gambang')
]
describe('station grouping', () => {
  it('groups station IDs then machine spots in original order', () => {
    const s = toStations(fixture())
    expect(s).toHaveLength(5)
    expect(s[0]).toMatchObject({ name: 'Pekan', machineCount: 4, attentionCount: 1 })
    expect(s[0].places.map((p) => p.machines.map((r) => r.machine.id))).toEqual([[1, 2, 3], [4]])
    expect(s[1].places).toHaveLength(2)
  })
  it('keeps missing locations and never-reported machines', () => {
    const [s] = toStations([m(1, 'Legacy', { location_id: null, location_name: null })])
    expect(s.places[0]).toMatchObject({ key: '', name: null })
    expect(s.attentionCount).toBe(0)
  })
  it('shows fullest accepted bin and ignores glass', () => {
    expect(toStations(fixture())[1].places[0].machines[0].fullestBin).toEqual({
      material: 'aluminum',
      level: 39
    })
    expect(
      toStations([m(1, 'A', { glass_level: 100, paper_level: 25 })])[0].places[0].machines[0]
        .fullestBin
    ).toEqual({ material: 'paper', level: 25 })
    expect(toStations(fixture())[0].places[0].machines[1].fullestBin).toBeNull()
  })
  it('merges telemetry by id without changing editable status or order', () => {
    const raw = [m(2, 'A', { machine_type: 'compactor' }), m(1, 'B')]
    const merged = mergeMachineTelemetry(raw, [
      { id: 2, status: 'almost_full', telemetry: { fill_level: 85 } }
    ])
    expect(merged.map((x) => x.id)).toEqual([2, 1])
    expect(merged[0]).toMatchObject({
      status: 'active',
      display_status: 'almost_full',
      fill_level: 85
    })
    expect(toStations(merged)[0].attentionCount).toBe(1)
    expect(raw[0].display_status).toBeUndefined()
  })
  it('does not invent a compactor fill value without telemetry', () => {
    expect(
      mergeMachineTelemetry([m(1, 'A', { machine_type: 'compactor' })], [])[0].fill_level
    ).toBeUndefined()
  })
})
describe('search, filters, columns and order', () => {
  it('normalizes query case and whitespace and matches machine codes', () => {
    const [s] = filterStations(toStations(fixture()), { query: '  rvm-dsme  ' })
    expect(s.name).toBe('RVM DSME')
    expect(s.places.map((p) => p.name)).toEqual(['DSME Engineering'])
    expect(s.machineCount).toBe(1)
    expect(
      filterStations(toStations(fixture()), { query: '  dsme   engineering ' })[0].machineCount
    ).toBe(1)
    expect(filterStations(toStations(fixture()), { query: 'PEKAN' })[0].machineCount).toBe(4)
  })
  it('filters rows and drops empty groups without mutating input', () => {
    const s = toStations(fixture())
    expect(filterStations(s, { chip: 'compactor' }).map((x) => x.machineCount)).toEqual([1, 1])
    expect(filterStations(s, { chip: 'attention' })[0].places[0].machines[0].machine.id).toBe(2)
    expect(filterStations(s, { chip: 'demo' }).reduce((n, x) => n + x.machineCount, 0)).toBe(5)
    expect(s[0].machineCount).toBe(4)
    expect(filterStations(s, { query: 'kuantan' })).toEqual([])
  })
  it('counts machines rather than stations', () =>
    expect(chipCounts(toStations(fixture()))).toEqual({
      all: 9,
      attention: 1,
      rvm: 6,
      compactor: 2,
      composter: 1,
      demo: 5
    }))
  it('balances shortest columns with ties going left', () => {
    const s = [7, 5, 3, 3, 3].map((w, i) => ({
      name: String.fromCharCode(65 + i),
      places: [{ machines: Array(w - 2).fill({}) }]
    }))
    expect(balanceColumns(s, 3).map((c) => c.map((x) => x.name))).toEqual([
      ['A'],
      ['B', 'E'],
      ['C', 'D']
    ])
    expect(balanceColumns([], 1)).toEqual([[]])
  })
  it('moves whole ID stations including interleaved rows and shared prefixes', () => {
    const rows = [m(1, 'DSME'), m(2, 'DSME Annex', {location_id:2}), m(3, 'DSME'), m(4, 'Third', {location_id:3})]
    expect(moveStation(rows, 'location:2', -1).map((x) => x.id)).toEqual([2, 1, 3, 4])
    expect(moveStation(rows, 'location:1', 1).map((x) => x.id)).toEqual([2, 1, 3, 4])
    expect(moveStation(rows, 'location:1', -1)).toEqual(rows)
    expect(moveStation(rows, 'location:3', 1)).toEqual(rows)
    expect(rows.map((x) => x.id)).toEqual([1, 2, 3, 4])
  })
})

it('station_identity_matrix: duplicate names, renamed IDs, and null singletons', () => {
 const rows=[m(1,'A',{location_id:7,station:{id:7,name:'Same'}}),m(2,'B',{location_id:7,station:{id:7,name:'Same'}}),m(3,'A',{location_id:8,station:{id:8,name:'Same'}}),m(4,'A',{location_id:null}),m(5,'A',{location_id:null})]
 expect(toStations(rows).map(s=>[s.id,s.machineCount])).toEqual([['location:7',2],['location:8',1],['unassigned:4',1],['unassigned:5',1]])
 const renamed=rows.map(m=>m.location_id===7?{...m,station:{id:7,name:'Renamed'}}:m)
 expect(toStations(renamed).map(s=>s.id)).toEqual(toStations(rows).map(s=>s.id))
 expect(moveStation(renamed,'location:8',-1).map(m=>m.id)).toEqual([3,1,2,4,5])
})
