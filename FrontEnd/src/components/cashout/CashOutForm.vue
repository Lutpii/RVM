<template>
  <div class="cashout">
    <div v-if="loading" class="loading" aria-busy="true"><span class="spinner" aria-hidden="true"></span></div>

    <p v-else-if="loadError" class="msg" role="alert">{{ loadError }}</p>

    <CashOutStatus v-else-if="mode === 'status' && result" :redemption="result" @back="finish" />

    <DestinationPicker v-else-if="mode === 'add'" :simulated="simulated" :ewallets="config.ewallets" :banks="config.banks"
      :saved-count="accounts.length" :draft-user-id="auth.user?.id" :busy="busy" @back="mode = 'form'" @use="useNew" />

    <ManageDestinations v-else-if="mode === 'manage'" :simulated="simulated" :accounts="accounts" @back="mode = 'form'" @changed="reloadAccounts" />

    <template v-else>
      <p v-if="simulated" class="help">{{ $t('demoRole.noMoney') }}</p>
      <div class="stepper" aria-hidden="true"><i class="on"></i><i></i></div>
      <p class="step">{{ $t('cashOut.stepOf', { n: 1 }) }}</p>

      <div class="balance">
        <small>{{ $t(simulated ? 'demoRole.points' : 'cashOut.balance') }}</small>
        <b>{{ balance.toLocaleString('en-MY') }} {{ simulated ? $t('demoRole.points') : 'pts' }}</b>
        <small>{{ simulated ? `${$t('demoRole.simulatedRm')} ${rm(balanceSen)}` : $t('cashOut.balanceRm', { rm: rm(balanceSen) }) }} · {{ $t(simulated ? 'demoRole.rate' : 'cashOut.rate', { points: settings.points_per_unit, rm: Number(settings.rm_per_unit).toFixed(2) }) }}</small>
      </div>

      <p v-if="!config.open" class="block" role="status"><PhLock :size="18" aria-hidden="true" /> {{ $t('cashOut.closed') }}</p>
      <p v-else-if="config.active" class="block" role="status">
        <PhHourglassMedium :size="18" aria-hidden="true" /> {{ $t('cashOut.activeExists') }}
      </p>
      <button v-if="config.open && config.active" type="button" class="secondary" @click="router.push('/cash-out#cash-out-history')">
        {{ $t('cashOut.seeStatus') }}
      </button>

      <template v-else>
        <p v-if="balance < settings.min_points" class="block" role="status">{{ $t('cashOut.belowMinimum', {points: settings.min_points - balance}) }}</p>
        <p class="limit">{{ $t(simulated ? 'demoRole.dailyLimit' : 'cashOut.dailyLimit', { max: amountLabel(settings.daily_max_sen), left: amountLabel(config.remaining_today_sen) }) }}</p>

        <label class="label" for="co-amount">{{ $t(simulated ? 'demoRole.simulatedRm' : 'cashOut.amountLabel') }}</label>
        <div class="amount-input">
          <span aria-hidden="true">{{ simulated ? $t('demoRole.simulatedRm') : 'RM' }}</span>
          <input id="co-amount" v-model="amountText" type="text" inputmode="decimal"
            :disabled="balance < settings.min_points || !config.open" :aria-invalid="touched && !!amount.error"
            :aria-describedby="touched && amount.error ? 'co-amount-help co-amount-error' : 'co-amount-help'"
            @blur="touched = true" />
        </div>
        <p id="co-amount-help" class="help">{{ $t(simulated ? 'demoRole.amountHelp' : 'cashOut.amountHelp', { min: amountLabel(minSen), max: amountLabel(maxSen) }) }}<template v-if="!amount.error"> · {{ simulated ? `= ${amount.points.toLocaleString('en-MY')} ${$t('demoRole.points')}` : $t('cashOut.amountPoints', { points: amount.points.toLocaleString('en-MY') }) }}</template></p>
        <p v-if="touched && amount.error" id="co-amount-error" class="amount-error" role="alert">{{ $t(`cashOut.amountErrors.${amount.error}`, { unit: rm(Math.round(settings.rm_per_unit * 100)) }) }}</p>
        <div class="chips" role="group" aria-labelledby="co-amount">
          <button v-for="c in chips" :key="c.key" type="button" :class="['chip', { on: amount.sen === c.sen }]"
            :aria-pressed="amount.sen === c.sen" @click="amountText = rm(c.sen); touched = true">
            {{ simulated ? (c.key === 'all' ? $t('demoRole.allAmount', { amount: amountLabel(c.sen) }) : amountLabel(c.sen)) : (c.key === 'all' ? $t('cashOut.allAmount', { rm: rm(c.sen) }) : c.label) }}
          </button>
        </div>

        <div class="label-row">
          <p class="label" id="co-dest">{{ $t('cashOut.sendTo') }}</p>
          <button v-if="accounts.length" type="button" class="link" @click="mode = 'manage'">{{ $t('cashOut.manageLink') }}</button>
        </div>
        <div class="dests" role="radiogroup" aria-labelledby="co-dest">
          <button v-for="(a, i) in accounts" :key="a.id" type="button" role="radio" :aria-checked="dest?.id === a.id"
            :class="['dest', { on: dest?.id === a.id }]" @click="dest = { kind: 'saved', ...a }">
            <ProviderLogo :type="a.destination_type" :provider="a.provider" :bank-code="a.bank_code" />
            <span class="dest-text"><b>{{ EWALLET_SHORT[a.provider] || a.provider }}</b><small>{{ a.masked }}<template v-if="i === 0"> · {{ $t('cashOut.lastUsed') }}</template></small></span>
            <span class="radio" aria-hidden="true"></span>
          </button>
          <button v-if="dest?.kind === 'new'" type="button" role="radio" aria-checked="true" class="dest on">
            <ProviderLogo :type="dest.type" :provider="dest.provider" :bank-code="dest.bank_code || (dest.type === 'bank' ? dest.provider : null)" />
            <span class="dest-text"><b>{{ destLabel }}</b><small>{{ dest.type === 'bank' ? dest.account : formatMobile(dest.account) }}</small></span>
            <span class="radio" aria-hidden="true"></span>
          </button>
          <button type="button" class="add" @click="mode = 'add'">
            <span class="plus" aria-hidden="true"><PhPlus :size="16" weight="bold" /></span>{{ $t('cashOut.addAnother') }}
          </button>
        </div>

        <p v-if="blockReason" class="help reason"><PhInfo :size="14" weight="bold" aria-hidden="true" /> {{ blockReason }}</p>
        <button type="button" class="primary" :disabled="!!blockReason" @click="openSheet">{{ $t('cashOut.continue') }}</button>
      </template>
    </template>

    <CashOutConfirmSheet v-if="chosen && dest" :simulated="simulated" :open="sheetOpen" :destination="sheetDestination" :amount-sen="chosen.sen"
      :points="chosen.points" :balance="balance" :busy="busy" :slow="slow" :message="sheetMsg" @edit="closeSheet" @confirm="confirm" />
  </div>
</template>

<script setup>
import {cashOutCurrency} from '@/utils/simulated'
import { ref, computed, watch, onMounted, inject } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { PhHourglassMedium, PhInfo, PhLock, PhPlus } from '@phosphor-icons/vue'
import api from '@/services/api'
import { trackSlow } from '@/utils/slowAction'
import { useAuthStore } from '@/store/auth'
import {loadCashOutDraft,saveCashOutDraft,clearCashOutDraft} from '@/utils/cashOutDraft'
import { refreshCashOutAmount, parseRmInput, validateAmount, amountChips, formatMobile, newOperationId } from '@/utils/payout'
import { EWALLET_SHORT, rm } from './providers'
import ProviderLogo from './ProviderLogo.vue'
import DestinationPicker from './DestinationPicker.vue'
import CashOutConfirmSheet from './CashOutConfirmSheet.vue'
import CashOutStatus from './CashOutStatus.vue'
import ManageDestinations from './ManageDestinations.vue'

const emit = defineEmits(['changed', 'back'])
const cashOutCreated = inject('cashOutCreated', null)
const { t } = useI18n()
const auth = useAuthStore()
const router = useRouter()
const showToast = inject('showToast', null)

const loading = ref(true)
const loadError = ref('')
const config = ref(null)
const accounts = ref([])
let draftLoaded = false
const mode = ref('form')
const amountText = ref('')
const touched = ref(false)
const dest = ref(null)
const sheetOpen = ref(false)
const busy = ref(false)
const slow = ref(false)
const sheetMsg = ref('')
const result = ref(null)
// One id per intended request: kept across retries (network loss), renewed when
// the amount or destination changes, so a retry is never paid twice.
const operationId = ref(newOperationId())

const settings = computed(() => config.value?.settings ?? { points_per_unit: 100, rm_per_unit: 0.1, min_points: 0, daily_max_sen: 0 })
const simulated = computed(() => config.value?.simulated === true)
const amountLabel = sen => simulated.value ? `${t('demoRole.simulatedRm')} ${rm(sen)}` : rm(sen)
const currency = computed(() => cashOutCurrency(config.value))
const balance = computed(() => Number((simulated.value ? auth.user?.demo_total_points : auth.user?.total_points) || 0))
const balanceSen = computed(() => Math.floor(balance.value / settings.value.points_per_unit) * Math.round(settings.value.rm_per_unit * 100))
const remaining = computed(() => config.value?.remaining_today_sen ?? 0)
const unitSen = computed(() => Math.round(settings.value.rm_per_unit * 100))
const minSen = computed(() => Math.ceil(settings.value.min_points / settings.value.points_per_unit) * unitSen.value)
const maxSen = computed(() => Math.min(balanceSen.value, Math.floor(remaining.value / unitSen.value) * unitSen.value))
const chips = computed(() => amountChips(settings.value, balance.value, remaining.value))
const amount = computed(() => validateAmount(settings.value, balance.value, remaining.value, parseRmInput(amountText.value)))
const chosen = computed(() => amount.value.error === null ? amount.value : null)

const bankName = (key) => config.value?.banks.find(b => b.key === key)?.name || key
const destLabel = computed(() => {
  if (!dest.value) return ''
  if (dest.value.kind === 'saved') return EWALLET_SHORT[dest.value.provider] || dest.value.provider
  return dest.value.type === 'bank' ? bankName(dest.value.provider) : (EWALLET_SHORT[dest.value.provider] || dest.value.provider)
})
const sheetDestination = computed(() => {
  const d = dest.value
  const type = d.kind === 'saved' ? d.destination_type : d.type
  const account = d.kind === 'saved' ? d.masked : (type === 'bank' ? d.account : formatMobile(d.account))
  return { type, label: destLabel.value, account, provider: d.provider, bank_code: d.bank_code || (type === 'bank' ? d.provider : null) }
})

const blockReason = computed(() => {
  if (!config.value?.open) return t('cashOut.closed')
  if (balance.value < settings.value.min_points) return t('cashOut.reason.notEnough', { points: settings.value.min_points.toLocaleString('en-MY') })
  if (amount.value.error !== null) return t('cashOut.reason.noAmount')
  if (!dest.value) return t('cashOut.reason.noDestination')
  return ''
})

watch([amountText, dest], () => { operationId.value = newOperationId() })
watch([amountText,dest,mode], () => { if (draftLoaded) saveCashOutDraft(auth.user?.id,{amountText:amountText.value,destination:dest.value,mode:mode.value},undefined,currency.value) }, {deep:true,flush:'sync'})

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const [c, a] = await Promise.all([api.get('/user/cash-out/config'), api.get('/user/payout-accounts')])
    config.value = c.data
    accounts.value = a.data.accounts || []
    if (!draftLoaded) {
      const saved = loadCashOutDraft(auth.user?.id,undefined,currency.value)
      amountText.value = saved.amountText || ''
      dest.value = saved.destination || null
      mode.value = saved.mode === 'add' ? 'add' : 'form'
      draftLoaded = true
    }
    if (!dest.value && accounts.value.length) dest.value = { kind: 'saved', ...accounts.value[0] }
  } catch (e) {
    loadError.value = e.response?.data?.message || t('cashOut.errors.generic')
  } finally {
    loading.value = false
  }
}

async function reloadAccounts() {
  const a = await api.get('/user/payout-accounts')
  accounts.value = a.data.accounts || []
  if (dest.value?.kind === 'saved' && !accounts.value.some(x => x.id === dest.value.id)) {
    dest.value = accounts.value.length ? { kind: 'saved', ...accounts.value[0] } : null
  }
}

// Always sent as raw input: the backend matches it to an existing saved entry
// (no duplicate). Matching here on the masked text could pick another number.
async function useNew(d) {
  if (busy.value) return
  busy.value = true
  try {
    if (d.save) {
      const {data} = await api.post('/user/payout-accounts', {destination_type:d.type,provider:d.provider,account:d.account})
      await reloadAccounts()
      const saved = accounts.value.find(a => a.id === data.account_id)
      if (!saved) throw new Error('Saved destination not available')
      dest.value = {kind:'saved',...saved}
    } else dest.value = {kind:'new',...d}
    mode.value = 'form'
    saveCashOutDraft(auth.user?.id,{picker:null},undefined,currency.value)
    loadError.value = ''
  } catch (error) { showToast?.(error.response?.data?.message || t('cashOut.errors.generic'),'error') }
  finally { busy.value = false }
}

function openSheet() {
  touched.value = true
  if (blockReason.value) return
  sheetMsg.value = ''
  sheetOpen.value = true
}

function closeSheet() {
  if (busy.value) return
  sheetOpen.value = false
}

function payload() {
  const base = { operation_id: operationId.value, settings_version: settings.value.version, points: chosen.value.points }
  if (dest.value.kind === 'saved') return { ...base, payout_account_id: dest.value.id }
  return { ...base, destination_type: dest.value.type, provider: dest.value.provider, account: dest.value.account, save: dest.value.save }
}

async function confirm() {
  if (blockReason.value || busy.value) return
  busy.value = true
  sheetMsg.value = ''
  try {
    const res = await trackSlow(api.post('/user/redeem', payload()), value => { slow.value = value })
    auth.updatePoints(res.data.redemption?.simulated === true ? res.data.demo_total_points : res.data.total_points, cashOutCurrency(res.data.redemption))
    result.value = res.data.redemption
    cashOutCreated?.(res.data.redemption)
    sheetOpen.value = false
    mode.value = 'status'
    clearCashOutDraft(auth.user?.id,undefined,currency.value)
    operationId.value = newOperationId()
    showToast?.(res.data.message)
    emit('changed')
  } catch (e) {
    const data = e.response?.data
    if (!e.response) {
      sheetMsg.value = t('cashOut.errors.network') // same operation_id on retry
    } else if (data?.code === 'settings_changed') {
      try {
        const fresh = await refreshCashOutAmount(async () => (await api.get('/user/cash-out/config')).data, balance.value, amountText.value)
        config.value = fresh.config
        if (fresh.amount.error || !config.value.open || config.value.active) {
          touched.value = true
          sheetOpen.value = false
          return
        }
        sheetMsg.value = t('cashOut.confirm.rateChanged', { rm: rm(chosen.value.sen) })
      } catch (refreshError) {
        sheetOpen.value = false
        loadError.value = refreshError.response?.data?.message || t('cashOut.errors.generic')
      }
    } else if (['active_exists', 'daily_limit', 'closed'].includes(data?.code)) {
      sheetOpen.value = false
      showToast?.(data.message, 'error')
      await load()
    } else {
      sheetMsg.value = data?.message || t('cashOut.errors.generic')
    }
  } finally {
    busy.value = false
  }
}

function finish() {
  result.value = null
  amountText.value = ''
  touched.value = false
  mode.value = 'form'
  clearCashOutDraft(auth.user?.id,undefined,currency.value)
  emit('back')
}

onMounted(load)
</script>

<style scoped>
.cashout { display: flex; flex-direction: column; gap: 10px; padding-bottom: calc(96px + env(safe-area-inset-bottom)); }
@media (min-width: 900px) { .cashout { padding-bottom: 24px; } }
.loading { display: flex; justify-content: center; padding: 24px; }
.spinner { width: 22px; height: 22px; border: 2px solid var(--border); border-top-color: #16a34a; border-radius: 50%; animation: spin 0.7s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }
.stepper { display: flex; gap: 6px; } .stepper i { flex: 1; height: 4px; border-radius: 9px; background: var(--border); } .stepper i.on { background: #16a34a; }
.step { margin: -2px 0 0; font-size: 13px; color: var(--text-secondary); }
.balance { display: flex; flex-direction: column; padding: 14px 16px; border-radius: 12px; color: #fff; background: linear-gradient(135deg, #15803d, #166534); }
.balance b { font-size: 22px; } .balance small { font-size: 13px; opacity: 1; }
.block { display: flex; align-items: flex-start; gap: 8px; margin: 0; padding: 12px; border-radius: 10px; background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.35); color: var(--text-primary); font-size: 14px; }
.limit { margin: 0; font-size: 13px; color: var(--text-secondary); }
.label { margin: 4px 0 0; font-size: 14px; font-weight: 600; color: var(--text-primary); }
.label-row { display: flex; align-items: center; justify-content: space-between; }
.link { min-height: 44px; padding: 0 4px; border: none; background: none; color: #15803d; font-size: 14px; font-weight: 700; cursor: pointer; }
.amount-input { display: flex; align-items: center; gap: 10px; padding: 0 12px; border: 1px solid var(--border); border-radius: 10px; background: var(--bg-card); color: var(--text-secondary); }
.amount-input:focus-within { outline: 2px solid #15803d; outline-offset: 2px; }
.amount-input input { width: 100%; min-width: 0; min-height: 48px; border: 0; background: transparent; color: var(--text-primary); font: inherit; font-size: 20px; outline: none; }
.amount-error { margin: 0; color: #b91c1c; font-size: 14px; }
[data-theme="dark"] .amount-error { color: #fca5a5; }
@media (prefers-reduced-motion: reduce) { .spinner { animation: none; } }
.chips { display: flex; flex-wrap: wrap; gap: 8px; }
.chip { min-height: 44px; padding: 0 16px; border: 1.5px solid var(--border); border-radius: 999px; background: var(--bg-card); color: var(--text-primary); font-size: 15px; font-weight: 600; cursor: pointer; }
.chip.on { border-color: #16a34a; background: rgba(22, 163, 74, 0.1); color: #15803d; }
.chip:disabled { opacity: 0.45; cursor: not-allowed; }
.amount { margin: 2px 0 0; display: flex; align-items: baseline; gap: 8px; }
.amount b { font-size: 26px; color: var(--text-primary); } .amount span { font-size: 14px; color: var(--text-secondary); }
.help { margin: 0; font-size: 13px; color: var(--text-secondary); display: flex; align-items: center; gap: 4px; }
.reason { color: var(--text-secondary); }
.dests { display: flex; flex-direction: column; gap: 8px; }
.dest { display: flex; align-items: center; gap: 10px; min-height: 60px; padding: 0 12px; border: 1.5px solid var(--border); border-radius: 12px; background: var(--bg-card); color: var(--text-primary); text-align: left; cursor: pointer; }
.dest.on { border-color: #16a34a; background: rgba(22, 163, 74, 0.08); }
.logo { width: 38px; height: 26px; object-fit: contain; flex: none; }
.logo.bank { display: inline-flex; align-items: center; justify-content: center; border-radius: 6px; background: var(--bg-hover); color: var(--text-secondary); }
.dest-text { flex: 1; display: flex; flex-direction: column; font-size: 15px; } .dest-text small { font-size: 13px; color: var(--text-secondary); }
.radio { width: 18px; height: 18px; border-radius: 50%; border: 2px solid var(--text-muted); flex: none; }
.dest.on .radio { border: 6px solid #16a34a; }
.add { display: flex; align-items: center; gap: 10px; min-height: 52px; padding: 0 12px; border: 1.5px dashed var(--text-muted); border-radius: 12px; background: var(--bg-card); color: #15803d; font-size: 15px; font-weight: 700; cursor: pointer; }
.plus { width: 26px; height: 26px; border-radius: 50%; background: rgba(22, 163, 74, 0.15); display: inline-flex; align-items: center; justify-content: center; }
.primary { min-height: 48px; border: none; border-radius: 10px; background: #15803d; color: #fff; font-size: 15px; font-weight: 700; cursor: pointer; }
.primary:disabled { opacity: 0.5; cursor: not-allowed; }
.secondary { min-height: 48px; border: 1px solid var(--border); border-radius: 10px; background: var(--bg-card); color: var(--text-primary); font-size: 15px; font-weight: 700; cursor: pointer; }
.secondary:focus-visible { outline: 2px solid #16a34a; outline-offset: 2px; }
.chip:focus-visible, .dest:focus-visible, .add:focus-visible, .primary:focus-visible, .link:focus-visible { outline: 2px solid #16a34a; outline-offset: 2px; }
.msg { margin: 0; padding: 10px 12px; border-radius: 10px; background: rgba(239, 68, 68, 0.1); color: var(--accent-red); font-size: 14px; }
[data-theme="dark"] .link, [data-theme="dark"] .chip.on, [data-theme="dark"] .add { color: #4ade80; }
</style>
