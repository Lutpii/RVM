// Security fix #10: a browser request carries exactly one identity, either the kiosk grant
// (X-Kiosk-Token) or this browser's own login (Authorization), never both.

// Leaving the kiosk flow: drop the kiosk grant first, then restore the browser's own login,
// so no request can go out with the restored bearer while the old kiosk header still applies.
export function leaveKioskFlow({ clearKioskToken, rehydrate }) {
  clearKioskToken()
  rehydrate()
}

// A counter that changes whenever the signed-in identity changes. A request started under an
// older value (e.g. /auth/me before a kiosk scan or logout) must not write its answer back.
export function createIdentityGuard() {
  let generation = 0
  return {
    current: () => generation,
    bump: () => { generation += 1 },
    isCurrent: (ticket) => ticket === generation,
  }
}

function drop(headers, name) {
  if (typeof headers.delete === 'function') headers.delete(name)
  else delete headers[name]
}

// Keeps the kiosk header in kiosk mode and the bearer otherwise; mutates and returns `headers`.
export function oneIdentityHeaders(headers, kioskMode) {
  if (headers['X-Kiosk-Token'] && headers.Authorization) {
    drop(headers, kioskMode ? 'Authorization' : 'X-Kiosk-Token')
  }
  return headers
}
