import { defineStore } from 'pinia'
import { ref, watch } from 'vue'
import api from '@/services/api'
import { getHardwareState } from '@/services/compactor'
import { rvmProjection } from '@/utils/rvmProjection'
import { receiptOutcome } from '@/utils/kioskReceipt'

const KIOSK_STATE_STORAGE_KEY = 'rvm_kiosk_state'

const HARDWARE_PROFILE_STORAGE_KEY = 'rvm_hardware_profile'

// Project server snapshots into the session's display currency. Keep the
// explicit currency and DEMO fields for receipts, persistence and wallet writes.
function displaySession(value) {
  value = rvmProjection(value)
  if (value?.credit_currency !== 'demo') return value
  return { ...value, start_points: value.demo_start_points ?? 0,
    current_points: value.current_demo_points ?? value.demo_end_points ?? value.demo_start_points ?? 0,
    end_points: value.demo_end_points ?? null, points_earned: value.demo_points_earned ?? 0,
    ...(value.transactions ? { transactions: value.transactions.map(row => ({ ...row,
      points_earned: row.demo_points_earned ?? 0 })) } : {}) }
}

function readStoredProfile() {
  try {
    const profile = localStorage.getItem(HARDWARE_PROFILE_STORAGE_KEY)
    return profile === '2bin' || profile === 'legacy' ? profile : null
  } catch {
    return null
  }
}

function readKioskState() {
  if (typeof sessionStorage === 'undefined') return null
  try {
    return rvmProjection(JSON.parse(sessionStorage.getItem(KIOSK_STATE_STORAGE_KEY) || 'null'))
  } catch {
    return null
  }
}

export const useRvmStore = defineStore('rvm', () => {
  const session            = ref(null)
  const machine            = ref(null)
  const currentStep        = ref('landing')
  const selectedMaterial   = ref(null)
  const currentTransaction = ref(null)
  const currentItem        = ref(null)
  const lastError          = ref(null)
  const isGuest            = ref(false)
  const guestMachineCode   = ref(null)
  // True only after the server has created the guest session.
  const guestSessionIsReal = ref(false)

  // 'legacy' = 4-bin sorter: items are sorted via /hardware/sort.
  // '2bin' = DSME compactor: items go through /hardware/deposit and the view
  // runs the compactor flow instead. The last answer is remembered, so a
  // compactor whose service is briefly restarting ('unavailable') never
  // falls back to legacy, which would award points without the flap opening.
  const hardwareProfile = ref(readStoredProfile() || 'legacy')

  async function detectHardwareProfile() {
    const profile = (await getHardwareState())?.profile
    if (profile === '2bin' || profile === 'legacy') {
      hardwareProfile.value = profile
      try { localStorage.setItem(HARDWARE_PROFILE_STORAGE_KEY, profile) } catch { /* storage may be unavailable */ }
    }
    return hardwareProfile.value
  }

  // Saved server receipts retained for offline summaries and reloads.
  const localSummary = ref({
    total_items:   0,
    points_earned: 0,
    start_points:  0,
    transactions:  [],
  })

  const steps = [
    'landing', 'qr', 'selection', 'bin_check', 'lid',
    'insert', 'conveyor', 'camera', 'classify', 'validate',
    'weigh', 'complete', 'summary'
  ]

  function persistKioskSession() {
    if (!guestMachineCode.value || !session.value) return
    try {
      sessionStorage.setItem(KIOSK_STATE_STORAGE_KEY, JSON.stringify({
        machineCode: guestMachineCode.value,
        session: session.value,
        machine: machine.value,
        currentStep: currentStep.value,
        selectedMaterial: selectedMaterial.value,
        currentTransaction: currentTransaction.value,
        currentItem: currentItem.value,
        localSummary: localSummary.value,
        isGuest: isGuest.value,
        guestSessionIsReal: guestSessionIsReal.value,
      }))
    } catch { /* sessionStorage may be unavailable */ }
  }

  function restoreKioskSession(machineCode) {
    const saved = readKioskState()
    if (!saved?.session || saved.machineCode !== machineCode) return false

    session.value            = displaySession(saved.session)
    machine.value            = saved.machine || saved.session.machine || null
    currentStep.value        = saved.currentStep || 'bin_check'
    selectedMaterial.value   = saved.selectedMaterial || null
    currentTransaction.value = saved.currentTransaction || null
    currentItem.value        = saved.currentItem || null
    localSummary.value       = { total_items: 0, points_earned: 0, start_points: saved.localSummary?.start_points ?? 0, transactions: [] }
    for (const receipt of saved.localSummary?.transactions ?? []) recordReceipt(receipt)
    isGuest.value            = !!saved.isGuest
    guestMachineCode.value   = saved.machineCode
    guestSessionIsReal.value = !!saved.guestSessionIsReal
    return true
  }

  function clearKioskSession() {
    try { sessionStorage.removeItem(KIOSK_STATE_STORAGE_KEY) } catch { /* unavailable */ }
  }

  watch(
    [session, machine, currentStep, selectedMaterial, currentTransaction, currentItem, localSummary, isGuest, guestMachineCode, guestSessionIsReal],
    () => persistKioskSession(),
    { deep: true },
  )

  function setStep(step) { currentStep.value = step }
  function setMachine(d) { machine.value = d }
  function setSession(d) { session.value = displaySession(d) }
  function setSelectedMaterial(m) { selectedMaterial.value = m }

  async function startGuestSession(machineCode, machineData = null) {
    guestSessionIsReal.value = false
    if (!machineData?.id) throw new Error('Machine required')
    const previousCode = session.value?.session_code
    const res = await api.post('/hardware/session/start', { machine_id: machineData.id })
    if (session.value?.session_code !== previousCode) throw new Error('Session changed')
    if (!res.data?.success || !res.data.session_code) throw new Error('Session unavailable')
    isGuest.value = true
    guestMachineCode.value = machineCode
    guestSessionIsReal.value = true
    session.value = { session_code: res.data.session_code, status: 'active',
      machine: machineData, start_points: 0, current_points: null, points_earned: 0, total_items: 0 }
    localSummary.value = { total_items: 0, points_earned: 0, start_points: 0, transactions: [] }
    setStep('bin_check')
  }

  // The list contains only saved server receipts; replay replaces the same
  // item instead of adding it twice. Pending/unknown attempts never enter it.
  function recordReceipt(receipt) {
    receipt = rvmProjection(receipt)
    const outcome = receiptOutcome(receipt)
    if (outcome.kind === 'pending' || !receipt?.transaction_id || !receipt?.item_id) return outcome
    const txn = { ...receipt, material: receipt.material ?? receipt.ai_detected ?? receipt.material_selected,
      points_earned: outcome.creditedPoints,
      simulated_points: outcome.simulatedPoints, points_deducted: 0,
      is_valid: outcome.kind !== 'rejected', carbon_saved: receipt.carbon_saved ?? 0 }
    const index = localSummary.value.transactions.findIndex(t => t.item_id === receipt.item_id)
    if (index < 0) localSummary.value.transactions.push(txn)
    else localSummary.value.transactions[index] = txn
    localSummary.value.total_items = localSummary.value.transactions.filter(t => t.is_valid).length
    localSummary.value.points_earned = localSummary.value.transactions.reduce((sum, t) => sum + t.points_earned, 0)
    return outcome
  }

  async function checkBin(material) {
    if (isGuest.value) {
      return { success: true, bin_full: false, bin_level: 50, message: 'Bin has space.' }
    }
    const res = await api.post('/transactions/check-bin', {
      session_code:      session.value?.session_code,
      material_selected: material,
    })
    return res.data
  }

  async function startSession(machineId, qrToken) {
    const res = await api.post('/sessions/start', { machine_id: machineId, qr_token: qrToken })
    if (res.data.success) {
      session.value = displaySession(res.data.session)
      setStep('bin_check')
    }
    return res.data
  }

  async function endSession() {
    const txns = localSummary.value.transactions || []
    localSummary.value.total_items   = txns.filter(t => t.is_valid).length
    localSummary.value.points_earned = txns.reduce((sum, t) =>
      sum + (t.is_valid ? (t.points_earned || 0) : -(t.points_deducted || 0)), 0)

    if (isGuest.value) {
      if (guestSessionIsReal.value && session.value?.session_code) {
        api.post('/hardware/session/end', { session_code: session.value.session_code }).catch(() => {})
      }
      session.value = {
        ...session.value,
        status:       'completed',
        points_earned: localSummary.value.points_earned,
        total_items:   localSummary.value.total_items,
      }
      setStep('summary')
      return { success: true, session: session.value }
    }

    if (!session.value?.session_code) return
    const res = await api.post(`/sessions/${session.value.session_code}/end`)
    if (res.data.success) {
      session.value = displaySession(res.data.session)
      setStep('summary')
    }
    return { ...res.data, session: displaySession(res.data.session) }
  }

  async function getSummary() {
    if (!session.value?.session_code) return
    const res = await api.get(`/sessions/${session.value.session_code}/summary`)
    return { ...res.data, summary: displaySession(res.data.summary) }
  }

  async function processStep(stepName, payload = {}) {
    const endpoints = isGuest.value ? {
      capture: '/hardware/capture', classify: '/hardware/classify',
      complete: '/hardware/session/complete', reject: '/hardware/session/complete',
    } : {
      open_lid: '/transactions/open-lid', insert: '/transactions/insert-item',
      conveyor: '/transactions/process-conveyor', capture: '/transactions/capture-image',
      classify: '/transactions/classify', weigh: '/transactions/weigh',
      complete: '/transactions/complete', reject: '/transactions/reject',
    }
    // Guest classification already returns the server quote. Saving is a
    // separate complete call, after drop verification on 2-bin machines.
    if (isGuest.value && stepName === 'weigh') {
      if (currentItem.value?.accepted !== true || currentItem.value?.quoted_points == null) {
        throw new Error('Quote unavailable')
      }
      return currentItem.value
    }
    const endpoint = endpoints[stepName]
    if (!endpoint) throw new Error(`Unknown step: ${stepName}`)
    if (!session.value?.session_code || (isGuest.value && !guestSessionIsReal.value)) {
      throw new Error('Session unavailable')
    }
    const data = { ...payload, session_code: session.value.session_code }
    if (stepName !== 'capture') data.item_id = currentItem.value?.item_id ?? payload.item_id
    const res = await api.post(endpoint, data)
    res.data = rvmProjection(res.data)
    if (session.value?.session_code !== data.session_code) throw new Error('Session changed')
    if (stepName === 'capture') {
      if (!Number.isInteger(res.data?.item_id)) throw new Error('Item unavailable')
      currentItem.value = res.data
      currentTransaction.value = null
    } else if (['classify', 'weigh'].includes(stepName)) {
      currentItem.value = { ...currentItem.value, ...res.data }
    } else if (['complete', 'reject'].includes(stepName)) {
      currentTransaction.value = res.data
      const outcome = recordReceipt(res.data)
      if (outcome.totalPoints !== null) {
        session.value.current_points = outcome.totalPoints
        if (res.data.credit_currency === 'demo') session.value.current_demo_points = outcome.totalPoints
      }
    }
    return res.data
  }

  function resetTransaction() {
    currentTransaction.value = null
    currentItem.value        = null
    selectedMaterial.value   = null
    lastError.value          = null
    // The lid is opened once when the session starts. For every following
    // item, return directly to the insertion step and keep the lid open.
    setStep('insert')
  }

  function resetSession() {
    clearKioskSession()
    session.value            = null
    machine.value            = null
    currentStep.value        = 'landing'
    selectedMaterial.value   = null
    currentTransaction.value = null
    currentItem.value        = null
    lastError.value          = null
    isGuest.value            = false
    guestMachineCode.value   = null
    guestSessionIsReal.value = false
    localSummary.value       = { total_items: 0, points_earned: 0, start_points: 0, transactions: [] }
  }

  return {
    session, machine, currentStep, selectedMaterial, currentTransaction, currentItem, lastError, steps,
    localSummary, isGuest, guestMachineCode, guestSessionIsReal, hardwareProfile,
    setStep, setMachine, setSession, setSelectedMaterial, recordReceipt,
    startGuestSession, startSession, endSession, getSummary, checkBin, processStep,
    restoreKioskSession, resetTransaction, resetSession, detectHardwareProfile,
  }
})
