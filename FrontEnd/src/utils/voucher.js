// src/utils/voucher.js
import QRCode from 'qrcode'

// The QR on a redeemed reward opens the public check page (VoucherView.vue),
// so whoever scans it sees whether it is still valid.
export function voucherLink(code, origin = window.location.origin, pathname = window.location.pathname) {
  return `${origin}${pathname}#/voucher/${encodeURIComponent(code)}`
}

export function voucherQrDataUrl(code) {
  return QRCode.toDataURL(voucherLink(code), { width: 480, margin: 1, errorCorrectionLevel: 'M' })
}

function loadImage(src) {
  return new Promise((resolve, reject) => {
    const img = new Image()
    img.onload = () => resolve(img)
    img.onerror = reject
    img.src = src
  })
}

// Wraps text to the canvas width — reward names can be long
// ("Voucher Belanja RM10 (Jaya Grocer / 99 Speedmart)").
function wrapLines(ctx, text, maxWidth) {
  const words = String(text).split(/\s+/)
  const lines = []
  let line = ''
  for (const word of words) {
    const next = line ? `${line} ${word}` : word
    if (ctx.measureText(next).width > maxWidth && line) {
      lines.push(line)
      line = word
    } else {
      line = next
    }
  }
  if (line) lines.push(line)
  return lines
}

// One PNG with everything a shop needs (QR, code, reward, status, deadline,
// date), so the user can keep it in their gallery and show it offline. It is a
// snapshot: the server still decides whether the voucher can be used.
// statusText may be a function: it is read at the final draw, after the QR
// image has loaded, so a deadline passed meanwhile shows as Expired.
export async function voucherImageDataUrl({ code, rewardName, dateText, validityText = '', statusText = '', qrDataUrl, title, footer, simulated = false, demoBand = '' }) {
  const width = 600
  const canvas = document.createElement('canvas')
  const ctx = canvas.getContext('2d')
  ctx.font = 'bold 30px system-ui, sans-serif'
  const nameLines = wrapLines(ctx, rewardName, width - 80)
  const bandLines = simulated ? wrapLines(ctx, demoBand, width - 80) : []
  ctx.font = '20px system-ui, sans-serif'
  const validityLines = validityText ? wrapLines(ctx, validityText, width - 80) : []
  const height = 300 + nameLines.length * 38 + 420 + bandLines.length * 38 + 36 + validityLines.length * 28
  canvas.width = width
  canvas.height = height

  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, width, height)
  ctx.fillStyle = '#4f6ef7'
  ctx.fillRect(0, 0, width, 90)

  ctx.textAlign = 'center'
  ctx.fillStyle = '#ffffff'
  ctx.font = 'bold 30px system-ui, sans-serif'
  ctx.fillText(title, width / 2, 57)

  ctx.fillStyle = '#111827'
  let y = 145
  if (simulated) {
    ctx.fillStyle = '#dcfce7'
    ctx.fillRect(0, 100, width, bandLines.length * 38 + 25)
    ctx.fillStyle = '#14532d'
    for (const line of bandLines) { ctx.fillText(line, width / 2, y); y += 38 }
  }
  ctx.fillStyle = '#111827'
  for (const line of nameLines) {
    ctx.fillText(line, width / 2, y)
    y += 38
  }

  const qr = await loadImage(qrDataUrl)
  ctx.drawImage(qr, (width - 380) / 2, y, 380, 380)
  y += 420

  ctx.font = 'bold 34px ui-monospace, Menlo, monospace'
  ctx.fillText(code, width / 2, y)
  y += 40
  ctx.font = 'bold 24px system-ui, sans-serif'
  ctx.fillText(typeof statusText === 'function' ? statusText() : statusText, width / 2, y)
  y += 36
  ctx.font = '20px system-ui, sans-serif'
  for (const line of validityLines) { ctx.fillText(line, width / 2, y); y += 28 }
  ctx.fillStyle = '#6b7280'
  ctx.fillText(dateText, width / 2, y)
  y += 32
  if (!simulated) ctx.fillText(footer, width / 2, y)

  return canvas.toDataURL('image/png')
}
