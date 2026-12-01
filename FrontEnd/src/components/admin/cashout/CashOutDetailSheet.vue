<template>
  <Teleport to="body">
    <div class="overlay" @click.self="!busy && $emit('close')">
      <div ref="sheet" class="sheet" role="dialog" aria-modal="true" aria-labelledby="co-admin-title" tabindex="-1" @keydown="onKey" @keydown.esc="!busy && $emit('close')">
        <div class="head">
          <h3 id="co-admin-title">{{ $t('adminUi.cashOut.detail.title', { id }) }}</h3>
          <button ref="closeBtn" type="button" class="icon-btn" :aria-label="$t('adminUi.cashOut.detail.close')" :disabled="busy" @click="$emit('close')">
            <PhX :size="20" weight="bold" aria-hidden="true" />
          </button>
        </div>

        <div v-if="loading" class="loading" aria-busy="true"><span class="spinner" aria-hidden="true"></span></div>
        <p v-else-if="!r" class="msg err" role="alert">{{ message || $t('adminUi.cashOut.detail.error') }}</p>
        <template v-else>
          <p v-if="simulated" class="hint">{{ $t('adminAccounts.demoDetail') }}</p>
          <div class="info">
            <div class="row"><span class="k">{{ $t('adminUi.cashOut.detail.user') }}</span><span>{{ r.user?.name }}</span></div>
            <div v-if="!simulated" class="row"><span class="k">{{ $t('adminUi.cashOut.detail.sendTo') }}</span>
              <span class="prov"><ProviderLogo :type="r.destination.type" :provider="r.destination.provider" :bank-code="r.destination.bank_code" :size="20" /> {{ providerName }}</span></div>
            <div v-if="!simulated" class="row big">
              <label class="k" for="cashout-recipient-number">{{ r.destination.type === 'bank' ? $t('adminUi.cashOut.detail.account') : $t('adminUi.cashOut.detail.number') }}</label>
              <span class="val recipient-value"><input id="cashout-recipient-number" class="recipient-number" :value="accountDisplay" readonly @focus="$event.target.select()" />
                <button v-if="canPay" type="button" :class="['copy', { done: copied === 'account' }]" :aria-label="$t('adminUi.cashOut.detail.copyRecipient')" @click="copy('account', copyAccount)">
                  <component :is="copied === 'account' ? PhCheck : PhCopy" :size="16" weight="bold" aria-hidden="true" />
                  {{ copied === 'account' ? $t('adminUi.cashOut.detail.copied') : $t('adminUi.cashOut.detail.copy') }}
                </button>
                <span class="sr-only" role="status" aria-live="polite">{{ copied === 'account' ? $t('adminUi.cashOut.detail.copied') : '' }}</span>
              </span></div>
            <div class="row big"><span class="k">{{ $t('adminUi.cashOut.detail.amount') }}</span>
              <span class="val money">{{ simulated ? $t('demoRole.simulatedRm') : 'RM' }} {{ rm(r.amount_sen) }}
                <button v-if="canPay" type="button" :class="['copy', { done: copied === 'amount' }]" @click="copy('amount', rm(r.amount_sen))">
                  <component :is="copied === 'amount' ? PhCheck : PhCopy" :size="16" weight="bold" aria-hidden="true" />
                  {{ copied === 'amount' ? $t('adminUi.cashOut.detail.copied') : $t('adminUi.cashOut.detail.copy') }}
                </button>
              </span></div>
            <div class="row"><span class="k">{{ $t('adminUi.cashOut.detail.points') }}</span><span>{{ r.points_spent }} {{ simulated ? $t('demoRole.points') : 'pts' }}</span></div>
            <div class="row"><span class="k">{{ $t('adminUi.cashOut.detail.requested') }}</span>
              <span>{{ when(r.created_at) }} <span v-if="r.overdue && isOpenState" class="tag late"><PhWarning :size="13" weight="bold" aria-hidden="true" /> {{ $t('adminUi.cashOut.overdue', { time: waitingLabel(r.created_at) }) }}</span></span></div>
            <div class="row"><span class="k">{{ $t('adminUi.cashOut.cols.status') }}</span>
              <span :class="['tag', meta.tone]"><component :is="icons[meta.icon]" :size="13" weight="bold" aria-hidden="true" /> {{ statusText }}</span></div>
          </div>

          <p v-if="slow" class="hint" role="status" aria-live="polite">{{ $t('adminUi.cashOut.detail.slowHint') }}</p>
          <p v-if="message" :class="['msg', messageTone]" role="alert">{{ message }}</p>

          <!-- Gateway requests: admin cannot act (X19) -->
          <template v-if="simulated">
            <p v-if="isOpenState" id="demo-no-money" class="hint">{{ $t('adminAccounts.noMoney') }}</p>
            <button v-if="r.status==='pending'" type="button" class="primary" :disabled="busy" aria-describedby="demo-no-money" @click="act('claim')">{{ $t('adminAccounts.startDemo') }}</button>
            <button v-if="holder" type="button" class="primary" :disabled="busy" aria-describedby="demo-no-money" @click="act('paid')">{{ $t('adminAccounts.completeDemo') }}</button>
            <button v-if="r.status==='pending'" type="button" class="danger" :disabled="busy" aria-describedby="demo-no-money" @click="act('reject',{reason_code:'other',reason_text:t('adminAccounts.rejectDemo')})">{{ $t('adminAccounts.rejectDemo') }}</button>
            <button v-if="holder" type="button" class="secondary" :disabled="busy" aria-describedby="demo-no-money" @click="act('release')">{{ $t('adminUi.cashOut.detail.release') }}</button>
            <p v-if="r.status==='paid'" class="ok-note">{{ $t('adminAccounts.demoDone') }}</p>
            <p v-else-if="r.status==='processing'&&!holder" class="hint">{{ $t('adminUi.cashOut.detail.claimedByOther',{name:r.claimed_by?.name || ''}) }}</p>
          </template>
          <p v-else-if="r.payout_method !== 'manual' && isOpenState" class="hint">{{ $t('adminUi.cashOut.detail.gateway') }}</p>

          <!-- Awaiting: claim or reject -->
          <template v-else-if="r.status === 'pending' && mode !== 'reject'">
            <p class="hint">{{ $t('adminUi.cashOut.detail.nameHint') }}</p>
            <button type="button" class="primary" :disabled="busy" @click="act('claim')"><span v-if="busy && (busyAction === 'claim')" class="spinner" aria-hidden="true"></span>{{ busy && (busyAction === 'claim') ? $t('adminUi.cashOut.detail.saving') : $t('adminUi.cashOut.detail.startTransfer') }}</button>
            <p class="sub">{{ $t('adminUi.cashOut.detail.startHint') }}</p>
            <button type="button" class="link-danger" :disabled="busy" @click="mode = 'reject'">{{ $t('adminUi.cashOut.detail.reject') }}</button>
          </template>

          <!-- Reject form (only from Awaiting) -->
          <div v-else-if="r.status === 'pending' && mode === 'reject'" class="form">
            <p class="form-title">{{ $t('adminUi.cashOut.detail.rejectTitle') }}</p>
            <p class="label" id="co-reason">{{ $t('adminUi.cashOut.detail.rejectReason') }}</p>
            <div role="radiogroup" aria-labelledby="co-reason" class="opts">
              <label v-for="o in reasonOptions" :key="o.value" :class="['opt', { on: reasonCode === o.value }]">
                <input v-model="reasonCode" type="radio" name="co-reason" :value="o.value" /> {{ o.label }}
              </label>
            </div>
            <template v-if="reasonCode === 'other'">
              <label class="label" for="co-reason-text">{{ $t('adminUi.cashOut.detail.reasonOtherText') }}</label>
              <input id="co-reason-text" v-model="reasonText" class="input" :class="{ err: tried && !reasonText.trim() }" maxlength="255" />
              <p v-if="tried && !reasonText.trim()" class="field-err"><PhWarningCircle :size="14" weight="bold" aria-hidden="true" /> {{ $t('adminUi.cashOut.detail.reasonOtherRequired') }}</p>
            </template>
            <p class="hint">{{ $t('adminUi.cashOut.detail.refundNote', { points: r.points_spent, name: r.user?.name }) }}</p>
            <div class="actions">
              <button type="button" class="secondary" :disabled="busy" @click="mode = null">{{ $t('adminUi.cashOut.detail.cancel') }}</button>
              <button type="button" class="danger" :disabled="busy || !reasonCode" @click="submitReject"><span v-if="busy && (busyAction === 'reject')" class="spinner" aria-hidden="true"></span>{{ busy && (busyAction === 'reject') ? $t('adminUi.cashOut.detail.saving') : $t('adminUi.cashOut.detail.rejectConfirm') }}</button>
            </div>
          </div>

          <!-- In transfer by someone else (or another tab without the token) -->
          <p v-else-if="r.status === 'processing' && !holder" class="hint">
            {{ $t('adminUi.cashOut.detail.claimedByOther', { name: r.claimed_by?.name || '…' }) }}
          </p>

          <!-- Holder: pay, then record -->
          <template v-else-if="r.status === 'processing' && holder">
            <p class="ok-note">{{ $t('adminUi.cashOut.detail.resume') }}</p>
            <div class="how"><b>{{ $t('adminUi.cashOut.detail.howToPay') }}</b><span>{{ r.destination.how_to_pay }}</span></div>
            <p class="hint">{{ $t('adminUi.cashOut.detail.nameHint') }}</p>

            <div v-if="mode === 'paid' || mode === 'resolvePaid'" class="form">
              <label class="label" for="co-ref">{{ $t('adminUi.cashOut.detail.reference') }}</label>
              <input id="co-ref" v-model="reference" class="input" :class="{ err: tried && !reference.trim() }" maxlength="255" autocomplete="off" />
              <p v-if="tried && !reference.trim()" class="field-err"><PhWarningCircle :size="14" weight="bold" aria-hidden="true" /> {{ $t('adminUi.cashOut.detail.referenceRequired') }}</p>
              <p v-else class="sub">{{ $t('adminUi.cashOut.detail.referenceHint') }}</p>
              <div class="actions">
                <button type="button" class="secondary" :disabled="busy" @click="mode = null">{{ $t('adminUi.cashOut.detail.cancel') }}</button>
                <button type="button" class="primary" :disabled="busy" @click="submitPaid"><span v-if="busy && (busyAction === 'paid' || busyAction === 'resolve')" class="spinner" aria-hidden="true"></span>{{ busy && (busyAction === 'paid' || busyAction === 'resolve') ? $t('adminUi.cashOut.detail.saving') : $t('adminUi.cashOut.detail.confirmPaid') }}</button>
              </div>
            </div>

            <div v-else-if="mode === 'release' || mode === 'resolveRelease'" class="form">
              <p class="form-title">{{ $t('adminUi.cashOut.detail.releaseConfirm') }}</p>
              <div class="actions">
                <button type="button" class="secondary" :disabled="busy" @click="mode = null">{{ $t('adminUi.cashOut.detail.cancel') }}</button>
                <button type="button" class="danger" :disabled="busy" @click="submitRelease"><span v-if="busy && (busyAction === 'release' || busyAction === 'resolve')" class="spinner" aria-hidden="true"></span>{{ busy && (busyAction === 'release' || busyAction === 'resolve') ? $t('adminUi.cashOut.detail.saving') : $t('adminUi.cashOut.detail.releaseYes') }}</button>
              </div>
            </div>

            <div v-else-if="mode === 'needs'" class="form">
              <label class="label" for="co-note">{{ $t('adminUi.cashOut.detail.needsCheckNote') }}</label>
              <textarea id="co-note" v-model="note" class="input area" maxlength="2000" rows="3"></textarea>
              <div class="actions">
                <button type="button" class="secondary" :disabled="busy" @click="mode = null">{{ $t('adminUi.cashOut.detail.cancel') }}</button>
                <button type="button" class="primary" :disabled="busy" @click="act('needs-check', { note: note.trim() || null })"><span v-if="busy && (busyAction === 'needs-check')" class="spinner" aria-hidden="true"></span>{{ busy && (busyAction === 'needs-check') ? $t('adminUi.cashOut.detail.saving') : $t('adminUi.cashOut.detail.needsCheckSave') }}</button>
              </div>
            </div>

            <template v-else-if="r.needs_reconciliation">
              <p class="form-title">{{ $t('adminUi.cashOut.detail.resolveTitle') }}</p>
              <p v-if="r.reconciliation_note" class="sub">“{{ r.reconciliation_note }}”</p>
              <button type="button" class="primary" :disabled="busy" @click="startForm('resolvePaid')">{{ $t('adminUi.cashOut.detail.resolvePaid') }}</button>
              <button type="button" class="secondary" :disabled="busy" @click="startForm('resolveRelease')">{{ $t('adminUi.cashOut.detail.resolveRelease') }}</button>
            </template>

            <template v-else>
              <button type="button" class="primary" :disabled="busy" @click="startForm('paid')">{{ $t('adminUi.cashOut.detail.markPaid') }}</button>
              <button type="button" class="secondary" :disabled="busy" @click="startForm('release')">{{ $t('adminUi.cashOut.detail.release') }}</button>
              <button type="button" class="link" :disabled="busy" @click="startForm('needs')">{{ $t('adminUi.cashOut.detail.needsCheck') }}</button>
            </template>
          </template>

          <!-- Settled -->
          <template v-else>
            <p v-if="r.status === 'paid'" class="ok-note">{{ $t('adminUi.cashOut.detail.paidInfo', { date: when(r.paid_at), ref: r.payout_reference }) }}</p>
            <p v-else-if="r.status === 'rejected'" class="hint">{{ $t('adminUi.cashOut.detail.rejectedInfo', { reason: reasonLabel(r.reject_reason) }) }}</p>
          </template>

          <!-- Delivery state in every status (X40); retry never changes the payout state -->
          <div v-if="!simulated && hasNotifications(r.notifications)" class="notif">
            <b>{{ $t('adminUi.cashOut.detail.notifications') }}</b>
            <span>{{ $t('adminUi.cashOut.detail.telegram') }}: {{ notifText(r.notifications.telegram) }}</span>
            <span>{{ $t('adminUi.cashOut.detail.email') }}: {{ notifText(r.notifications.email, 'email') }}</span>
            <button v-if="canRetryNotifications(r.notifications)" type="button" class="secondary small" :disabled="busy" @click="act('resend-notification')"><span v-if="busy && (busyAction === 'resend-notification')" class="spinner" aria-hidden="true"></span>{{ busy && (busyAction === 'resend-notification') ? $t('adminUi.cashOut.detail.saving') : $t('adminUi.cashOut.detail.resend') }}</button>
          </div>
        </template>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount, inject, nextTick } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhArrowsLeftRight, PhCheck, PhCheckCircle, PhCopy, PhHourglassMedium, PhWarning, PhWarningCircle, PhX, PhXCircle } from '@phosphor-icons/vue'
import api from '@/services/api'
import { trackSlow } from '@/utils/slowAction'
import { useAuthStore } from '@/store/auth'
import { formatMobile, newOperationId, statusMeta, waitingLabel } from '@/utils/payout'
import { cashOutStatusKey } from '@/utils/simulated'
import { notificationLabelKey, canRetryNotifications, hasNotifications } from '@/utils/admin/cashOutNotifications'
import ProviderLogo from '@/components/cashout/ProviderLogo.vue'
import { EWALLET_SHORT, rm } from '@/components/cashout/providers'

const props = defineProps({ id: { type: Number, required: true } })
const emit = defineEmits(['close', 'changed'])
const { t, te, locale } = useI18n()
const auth = useAuthStore()
const showToast = inject('showToast', null)
const icons = { PhArrowsLeftRight, PhCheckCircle, PhHourglassMedium, PhWarningCircle, PhXCircle }

const r = ref(null)
const claimToken = ref('')
const loading = ref(true)
const busy = ref(false)
const slow = ref(false)
const busyAction = ref('')
const message = ref('')
const messageTone = ref('err')
const mode = ref(null)
const reference = ref('')
const note = ref('')
const reasonCode = ref('not_registered')
const reasonText = ref('')
const tried = ref(false)
const copied = ref('')
const closeBtn = ref(null)
const sheet = ref(null)
let opener
function onKey(event) {
  if(event.key!=='Tab')return
  const controls=[...(sheet.value?.querySelectorAll?.('button:not(:disabled), input:not(:disabled), textarea:not(:disabled)') || [])]
  const first=controls[0],last=controls.at(-1)
  if(!first){event.preventDefault();sheet.value?.focus();return}
  if(event.shiftKey&&globalThis.document?.activeElement===first){event.preventDefault();last.focus()}
  else if(!event.shiftKey&&globalThis.document?.activeElement===last){event.preventDefault();first.focus()}
}
// One action id per intended action: reused on a network retry, renewed after a result.
const pendingIds = {}
let copyTimer = null

const holder = computed(() => r.value?.status === 'processing' && r.value?.claimed_by?.id === auth.user?.id && !!claimToken.value)
const simulated = computed(() => r.value?.payout_method==='simulated' || r.value?.is_demo===true || r.value?.simulated===true)
const canPay = computed(() => holder.value && !simulated.value)
const isOpenState = computed(() => ['pending', 'processing'].includes(r.value?.status))
const meta = computed(() => statusMeta(r.value?.status))
const statusText = computed(() => {
  if (simulated.value) return t(cashOutStatusKey(r.value))
  if (r.value?.status === 'processing' && r.value?.needs_reconciliation) return t('adminUi.cashOut.needsCheckTag')
  return t(meta.value.labelKey)
})
const providerName = computed(() => EWALLET_SHORT[r.value?.destination.provider] || r.value?.destination.provider)
const accountDisplay = computed(() => {
  const d = r.value?.destination
  if (!d) return ''
  return d.type === 'bank' ? d.account : formatMobile(d.account)
})
const copyAccount = computed(() => {
  const d = r.value?.destination
  return d?.type === 'bank' ? d.account : '0' + String(d?.account || '').slice(2)
})
const reasonOptions = computed(() => [
  { value: 'not_registered', label: t('adminUi.cashOut.detail.reasonNotRegistered') },
  { value: 'name_mismatch', label: t('adminUi.cashOut.detail.reasonNameMismatch') },
  { value: 'other', label: t('adminUi.cashOut.detail.reasonOther') },
])

function when(value) {
  if (!value) return ''
  const tag = { en: 'en-MY', my: 'ms-MY', id: 'id-ID' }[locale.value] || 'en-MY'
  return new Intl.DateTimeFormat(tag, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).format(new Date(value))
}
function reasonLabel(code) {
  return code && te(`cashOut.reasons.${code}`) ? t(`cashOut.reasons.${code}`) : (code || '')
}
function notifText(state, channel = 'telegram') {
  const key = notificationLabelKey(state, channel, r.value?.email_enabled)
  return t(`adminUi.cashOut.detail.${key}`)
}

async function load() {
  try {
    const res = await api.get(`/admin/cash-outs/${props.id}`)
    r.value = res.data.cash_out
    if (res.data.cash_out.claim_token) claimToken.value = res.data.cash_out.claim_token
    else if (res.data.cash_out.status !== 'processing') claimToken.value = ''
  } catch (e) {
    r.value = null
    message.value = e.response?.data?.message || t('adminUi.cashOut.detail.error')
  } finally {
    loading.value = false
  }
}

function startForm(m) {
  mode.value = m
  tried.value = false
  message.value = ''
}

async function copy(which, text) {
  try {
    await navigator.clipboard.writeText(String(text))
    copied.value = which
    clearTimeout(copyTimer)
    copyTimer = setTimeout(() => { copied.value = '' }, 2000)
  } catch { /* clipboard blocked: the number stays visible to copy by hand */ }
}

async function act(path, extra = {}) {
  if (busy.value) return
  busyAction.value = path
  const key = path + JSON.stringify(extra)
  pendingIds[key] ||= newOperationId()
  busy.value = true
  message.value = ''
  try {
    const body = { action_id: pendingIds[key], ...extra }
    if (claimToken.value && path !== 'claim' && path !== 'reject') body.claim_token = claimToken.value
    const res = await trackSlow(api.post(`/admin/cash-outs/${props.id}/${path}`, body), value => { slow.value = value })
    delete pendingIds[key]
    if (res.data.claim_token) claimToken.value = res.data.claim_token
    if (path !== 'resend-notification') mode.value = null // a resend must not discard an open form (X40)
    await load()
    emit('changed')
    toastFor(path, res.data)
  } catch (e) {
    if (!e.response) {
      message.value = t('adminUi.cashOut.detail.network')
      if (path === 'claim') await load() // lost claim response: the holder gets the token back from the detail
      messageTone.value = 'err'
      showToast?.(message.value, 'error')
      return
    }
    delete pendingIds[key]
    message.value = e.response.status === 409 ? t('adminUi.cashOut.detail.conflict') : (e.response.data?.message || t('adminUi.cashOut.detail.error'))
    messageTone.value = 'err'
    showToast?.(message.value, 'error')
    if (e.response.status === 409) { mode.value = null; await load(); emit('changed') }
  } finally {
    busy.value = false
    busyAction.value = ''
  }
}

function toastFor(path, data) {
  if(simulated.value) {showToast?.(t(path==='paid'?'adminAccounts.demoDone':'adminAccounts.demoUpdated'));return}
  if (path === 'claim') showToast?.(t('adminUi.cashOut.toast.claimed'))
  else if (path === 'paid' || (path === 'resolve' && data.status === 'paid')) {
    showToast?.(t('adminUi.cashOut.toast.paid', { rm: rm(r.value?.amount_sen), email: notifText(r.value?.notifications?.email, 'email') }))
  } else if (path === 'release' || path === 'resolve') showToast?.(t('adminUi.cashOut.toast.released'))
  else if (path === 'reject') showToast?.(t('adminUi.cashOut.toast.rejected', { points: data.refunded_points ?? r.value?.points_spent }))
  else if (path === 'needs-check') showToast?.(t('adminUi.cashOut.toast.needsCheck'))
  else if (path === 'resend-notification') showToast?.(t('adminUi.cashOut.detail.resent'))
}

function submitPaid() {
  tried.value = true
  if (!reference.value.trim()) return
  if (mode.value === 'resolvePaid') act('resolve', { resolution: 'paid', reference: reference.value.trim() })
  else act('paid', { reference: reference.value.trim() })
}
function submitRelease() {
  if (mode.value === 'resolveRelease') act('resolve', { resolution: 'release' })
  else act('release')
}
function submitReject() {
  tried.value = true
  if (reasonCode.value === 'other' && !reasonText.value.trim()) return
  act('reject', { reason_code: reasonCode.value, reason_text: reasonCode.value === 'other' ? reasonText.value.trim() : null })
}

onMounted(async () => { opener=globalThis.document?.activeElement; await nextTick(); closeBtn.value?.focus(); await load() })
onBeforeUnmount(() => {clearTimeout(copyTimer);opener?.focus?.()})
</script>

<style scoped>
.overlay { position: fixed; inset: 0; z-index: 1200; background: rgba(15, 23, 42, 0.45); display: flex; align-items: flex-end; justify-content: center; }
.sheet { width: min(520px, 100%); max-height: 92vh; overflow-y: auto; background: var(--bg-card); color: var(--text-primary); border-radius: 18px 18px 0 0; padding: 16px 18px max(18px, env(safe-area-inset-bottom)); display: flex; flex-direction: column; gap: 10px; }
@media (min-width: 768px) { .overlay { align-items: center; } .sheet { border-radius: 14px; } }
.head { display: flex; align-items: center; justify-content: space-between; }
.head h3 { margin: 0; font-size: 17px; }
.icon-btn { min-width: 44px; min-height: 44px; border: none; background: none; color: var(--text-secondary); cursor: pointer; border-radius: 8px; }
.loading { display: flex; justify-content: center; padding: 24px; }
.spinner { width: 22px; height: 22px; border: 2px solid var(--border); border-top-color: #16a34a; border-radius: 50%; animation: spin 0.7s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }
.info { border: 1px solid var(--border); border-radius: 10px; padding: 4px 12px; }
.row { display: flex; justify-content: space-between; align-items: center; gap: 10px; min-height: 40px; font-size: 14px; border-bottom: 1px solid var(--border); flex-wrap: wrap; }
.row:last-child { border-bottom: none; }
.row.big .val { font-size: 18px; font-weight: 800; display: inline-flex; align-items: center; gap: 8px; }
.k { color: var(--text-secondary); }
.money { color: #16a34a; }
.prov { display: inline-flex; align-items: center; gap: 6px; }
.recipient-value { width:100%; min-width:0; }
.recipient-number { min-width:0; flex:1; width:100%; min-height:44px; padding:8px; box-sizing:border-box; border:1px solid var(--border); border-radius:8px; background:var(--bg-primary); color:var(--text-primary); font:inherit; user-select:text; }
.recipient-number:focus-visible { outline:2px solid var(--text-primary); outline-offset:2px; }
.copy { display: inline-flex; align-items: center; gap: 4px; min-height: 44px; min-width: 76px; padding: 0 10px; border: 1px solid var(--border); border-radius: 8px; background: var(--bg-card); color: var(--text-primary); font-size: 13px; font-weight: 700; cursor: pointer; }
.copy.done { border-color: #16a34a; color: #15803d; background: rgba(22, 163, 74, 0.1); }
.tag { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 700; }
.tag.late { background: rgba(239, 68, 68, 0.14); color: #b91c1c; margin-left: 6px; }
.tag.amber { background: rgba(245, 158, 11, 0.16); color: #92400e; } .tag.blue { background: rgba(59, 130, 246, 0.16); color: #1e40af; }
.tag.green { background: rgba(22, 163, 74, 0.16); color: #166534; } .tag.red { background: rgba(239, 68, 68, 0.16); color: #991b1b; }
.msg { margin: 0; padding: 10px 12px; border-radius: 10px; font-size: 14px; }
.msg.err { background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.3); color: var(--accent-red); }
.hint { margin: 0; padding: 9px 11px; border-radius: 10px; background: rgba(59, 130, 246, 0.08); border: 1px solid rgba(59, 130, 246, 0.25); font-size: 13px; color: var(--text-primary); }
.ok-note { margin: 0; padding: 9px 11px; border-radius: 10px; background: rgba(22, 163, 74, 0.1); border: 1px solid rgba(22, 163, 74, 0.3); font-size: 13px; }
.how { display: flex; flex-direction: column; gap: 2px; padding: 10px 12px; border-radius: 10px; background: var(--bg-hover); font-size: 14px; }
.sub { margin: -4px 0 0; font-size: 13px; color: var(--text-muted); text-align: center; }
.form { display: flex; flex-direction: column; gap: 8px; }
.form-title { margin: 0; font-weight: 700; font-size: 15px; }
.label { margin: 0; font-size: 14px; font-weight: 600; }
.input { min-height: 46px; padding: 0 12px; border: 1.5px solid var(--border); border-radius: 10px; background: var(--bg-primary); color: var(--text-primary); font-size: 16px; }
.input.area { min-height: 80px; padding: 10px 12px; resize: vertical; font-family: inherit; }
.input:focus { outline: none; border-color: #16a34a; } .input.err { border-color: var(--accent-red); }
.field-err { margin: 0; display: flex; align-items: center; gap: 4px; color: var(--accent-red); font-size: 13px; }
.opts { display: flex; flex-direction: column; gap: 8px; }
.opt { display: flex; align-items: center; gap: 10px; min-height: 46px; padding: 0 12px; border: 1.5px solid var(--border); border-radius: 10px; font-size: 14px; cursor: pointer; }
.opt.on { border-color: #dc2626; background: rgba(239, 68, 68, 0.06); }
.opt input { accent-color: #dc2626; width: 18px; height: 18px; }
.notif { display: flex; flex-direction: column; gap: 4px; font-size: 14px; margin-top: 8px; padding-top: 12px; border-top: 1px solid var(--border); }
.actions { display: flex; gap: 8px; }
.primary, .secondary, .danger { min-height: 48px; border-radius: 10px; font-size: 15px; font-weight: 700; cursor: pointer; padding: 0 14px; }
.actions > * { flex: 1; }
.primary, .danger, .secondary { display: inline-flex; align-items: center; justify-content: center; gap: 8px; }
@media (prefers-reduced-motion: reduce) { .spinner { animation: none; } }
.primary { border: none; background: #15803d; color: #fff; }
.secondary { border: 1px solid var(--border); background: var(--bg-card); color: var(--text-primary); }
.secondary.small { min-height: 44px; align-self: flex-start; }
.danger { border: none; background: var(--danger-button, #dc2626); color: #fff; }
.link, .link-danger { min-height: 44px; border: none; background: none; font-size: 14px; font-weight: 700; cursor: pointer; }
.link { color: var(--text-secondary); } .link-danger { color: var(--accent-red); }
button:disabled { opacity: 0.55; cursor: not-allowed; }
button:focus-visible { outline: 2px solid #16a34a; outline-offset: 2px; }
[data-theme="dark"] .tag.amber { color:#fbbf24; }
[data-theme="dark"] .tag.blue { color:#93c5fd; }
[data-theme="dark"] .tag.green { color:#4ade80; }
[data-theme="dark"] .tag.red, [data-theme="dark"] .tag.late { color:#fca5a5; }
.tag { min-width:0; max-width:100%; white-space:normal; overflow-wrap:anywhere; }
.tag svg { flex-shrink:0; }
</style>
