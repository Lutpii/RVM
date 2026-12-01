import { describe, expect, it } from 'vitest'
import { dismissResult, loadSeen, latestUnseenResult, markSeen } from './cashOutNotice'

const item = (id, status, provenance = 'live') => ({ id, status, provenance })
const memoryStorage = () => {
  const values = new Map()
  return { getItem: key => values.get(key) ?? null, setItem: (key, value) => values.set(key, value) }
}

describe('settled cash-out notices', () => {
  it('dismisses only the displayed result, retaining older unseen results', () => {
    const storage = memoryStorage()
    const items = [item(5, 'rejected'), item(9, 'paid')]
    const remaining = dismissResult(1, items, items[1], storage)
    expect(loadSeen(1, storage)).toEqual({ 9: 'paid' })
    expect(latestUnseenResult(remaining, loadSeen(1, storage))).toEqual(item(5, 'rejected'))
    expect(items).toHaveLength(2)
  })
  it('returns an unseen paid item and hides the seen status', () => {
    const paid = item(7, 'paid')
    expect(latestUnseenResult([paid], {})).toEqual(paid)
    expect(latestUnseenResult([paid], { 7: 'paid' })).toBeNull()
  })
  it('ignores pending, processing and legacy results', () => {
    expect(latestUnseenResult([item(1, 'pending'), item(2, 'processing'), item(3, 'paid', 'legacy')], {})).toBeNull()
  })
  it('selects the newest numeric id without changing the input', () => {
    const items = [item('5', 'rejected'), item('9', 'paid'), item('10', 'failed')]
    expect(latestUnseenResult(items, {})).toEqual(item('10', 'failed'))
    expect(items.map(i => i.id)).toEqual(['5', '9', '10'])
    expect(latestUnseenResult(items.slice(0, 2), {})).toEqual(item('9', 'paid'))
  })
  it('shows a changed status even if the old status was seen', () => {
    expect(latestUnseenResult([item(9, 'paid')], { 9: 'processing' })).toEqual(item(9, 'paid'))
  })
  it('survives missing, malformed and throwing storage', () => {
    expect(loadSeen(1, { getItem() { throw Error('private') } })).toEqual({})
    for (const value of [null, '{', 'null', '[]', '42', '"paid"']) {
      expect(loadSeen(1, { getItem: () => value })).toEqual({})
    }
    expect(() => markSeen(1, [item(9, 'paid')], { getItem: () => null, setItem() { throw Error('quota') } })).not.toThrow()
  })
  it('round-trips settled live states and isolates users', () => {
    const storage = memoryStorage()
    markSeen(1, [item(9, 'paid'), item(5, 'rejected'), item(2, 'processing'), item(3, 'paid', 'legacy')], storage)
    expect(loadSeen(1, storage)).toEqual({ 9: 'paid', 5: 'rejected' })
    expect(loadSeen(2, storage)).toEqual({})
    markSeen(1, [item(11, 'failed')], storage)
    expect(loadSeen(1, storage)).toEqual({ 9: 'paid', 5: 'rejected', 11: 'failed' })
  })
  it('survives a throwing localStorage getter with the default argument', () => {
    const descriptor = Object.getOwnPropertyDescriptor(globalThis, 'localStorage')
    Object.defineProperty(globalThis, 'localStorage', { configurable: true, get() { throw Error('denied') } })
    try {
      expect(loadSeen(1)).toEqual({})
      expect(() => markSeen(1, [item(9, 'paid')])).not.toThrow()
    } finally {
      if (descriptor) Object.defineProperty(globalThis, 'localStorage', descriptor)
      else delete globalThis.localStorage
    }
  })
})

it('seen notices are separate per user and currency',()=>{
 const storage=memoryStorage();markSeen(1,[{...item(1,'paid'),simulated:true}],storage)
 expect(loadSeen(1,storage,'demo')).toEqual({'1':'paid'});expect(loadSeen(1,storage,'real')).toEqual({});expect(loadSeen(2,storage,'demo')).toEqual({})
})
