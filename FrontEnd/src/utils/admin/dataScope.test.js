import { describe, it, expect } from 'vitest'
import { DATA_SCOPES, DATA_SCOPE_KEY, isStaleScope, readDataScope, writeDataScope } from './dataScope.js'

function memoryStorage(initial = {}) {
  const data = { ...initial }
  return { getItem: (k) => (k in data ? data[k] : null), setItem: (k, v) => { data[k] = String(v) } }
}

describe('dataScope', () => {
  it('lists the three scopes', () => {
    expect(DATA_SCOPES).toEqual(['real', 'demo', 'quarantine'])
  })
  it('defaults to real on empty storage', () => {
    expect(readDataScope(memoryStorage())).toBe('real')
  })
  it('reads back what was written', () => {
    const s = memoryStorage()
    writeDataScope('demo', s)
    expect(readDataScope(s)).toBe('demo')
  })
  it('falls back to real for an invalid stored value', () => {
    expect(readDataScope(memoryStorage({ [DATA_SCOPE_KEY]: 'foo' }))).toBe('real')
  })
  it('does not store an invalid scope', () => {
    const s = memoryStorage()
    writeDataScope('foo', s)
    expect(readDataScope(s)).toBe('real')
  })
  it('does not throw with null storage', () => {
    expect(readDataScope(null)).toBe('real')
    expect(() => writeDataScope('real', null)).not.toThrow()
  })
  it('does not throw when storage throws', () => {
    const bad = { getItem() { throw new Error('x') }, setItem() { throw new Error('x') } }
    expect(readDataScope(bad)).toBe('real')
    expect(() => writeDataScope('real', bad)).not.toThrow()
  })
})

describe('isStaleScope', () => {
  it('is stale only when the scope changed since the request started', () => {
    expect(isStaleScope('all', 'demo')).toBe(true)
    expect(isStaleScope('demo', 'demo')).toBe(false)
  })
})
