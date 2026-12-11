import { describe, it, expect } from 'vitest'
import { voucherLink } from './voucher.js'

describe('voucherLink', () => {
  it('points at the hash-routed voucher check page of the current deploy', () => {
    expect(voucherLink('RVM-ABCD-EFGH', 'https://rvm-eight.vercel.app', '/'))
      .toBe('https://rvm-eight.vercel.app/#/voucher/RVM-ABCD-EFGH')
  })

  it('keeps a sub-path deploy (e.g. the kiosk) in the link', () => {
    expect(voucherLink('RVM-ABCD-EFGH', 'https://192.168.0.100', '/app/'))
      .toBe('https://192.168.0.100/app/#/voucher/RVM-ABCD-EFGH')
  })
})

import { afterEach, vi } from 'vitest'
import { voucherImageDataUrl } from './voucher.js'

describe('png_status_deadline_text', () => {
  afterEach(() => vi.unstubAllGlobals())

  function fakeCanvas(onLoad = () => {}) {
    const drawn = []
    const ctx = { fillRect() {}, drawImage() {}, measureText: text => ({ width: String(text).length * 11 }),
      fillText(text, x, y) { drawn.push({ text, x, y, font: this.font }) } }
    const canvas = { width: 0, height: 0, getContext: () => ctx, toDataURL: () => 'data:image/png;base64,ok' }
    vi.stubGlobal('document', { createElement: () => canvas })
    vi.stubGlobal('Image', class { set src(_) { queueMicrotask(() => { onLoad(); this.onload() }) } })
    return { drawn, canvas }
  }

  it('draws the current status and deadline inside the canvas', async () => {
    const { drawn, canvas } = fakeCanvas()
    await voucherImageDataUrl({ code: 'RVM-AAAA-BBBB', rewardName: 'Coffee', dateText: 'Redeemed 4 Dec',
      validityText: 'Valid until 18 Dec 2026, 08:00 (MYT)', statusText: 'Valid', qrDataUrl: 'data:', title: 'Voucher', footer: 'Show this' })
    const texts = drawn.map(d => d.text)
    expect(texts).toEqual(expect.arrayContaining(['Valid', 'Valid until 18 Dec 2026, 08:00 (MYT)', 'Redeemed 4 Dec', 'Show this']))
    expect(texts.indexOf('Valid')).toBeGreaterThan(texts.indexOf('RVM-AAAA-BBBB'))
    // Nothing is drawn below the canvas.
    expect(Math.max(...drawn.map(d => d.y))).toBeLessThan(canvas.height)
    expect(canvas.width).toBe(600)
  })

  it('reads a status function only after the QR image loads', async () => {
    let state = 'Valid'
    const { drawn } = fakeCanvas(() => { state = 'Expired' })
    await voucherImageDataUrl({ code: 'DEMO-ABCDEF', rewardName: 'Coffee', dateText: 'd', validityText: 'No expiry date',
      statusText: () => state, qrDataUrl: 'data:', title: 'Voucher', footer: '', simulated: true, demoBand: 'Demo voucher' })
    expect(drawn.map(d => d.text)).toContain('Expired')
    expect(drawn.map(d => d.text)).not.toContain('Valid')
  })
})
