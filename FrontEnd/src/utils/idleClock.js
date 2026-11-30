export const IDLE_TIMEOUT_MS = 30 * 60 * 1000

export function createIdleClock({ timeoutMs = IDLE_TIMEOUT_MS, readLast, writeLast, onExpire, throttleMs = 5000, now = () => Date.now() }) {
  let timer = null
  let running = false
  let expired = false
  let lastWrite = -Infinity
  const clear = () => { clearTimeout(timer); timer = null }
  function check() {
    if (!running || expired) return false
    const last = readLast()
    if (last == null || now() - last >= timeoutMs) {
      expired = true; clear(); onExpire(last == null); return false
    }
    return true
  }
  function schedule() {
    clear()
    if (check()) timer = setTimeout(schedule, Math.max(1, timeoutMs - (now() - readLast())))
  }
  return {
    start() {
      if (running) return
      running = true; expired = false
      if (readLast() == null) { writeLast(now()); lastWrite = now() }
      schedule()
    },
    stop() { running = false; clear() },
    activity() {
      if (!check()) return
      if (now() - lastWrite >= throttleMs) { writeLast(now()); lastWrite = now() }
      schedule()
    },
    resume() { schedule() },
  }
}
