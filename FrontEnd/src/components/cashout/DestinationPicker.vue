<template>
  <div class="picker">
    <button type="button" class="back-btn" @click="$emit('back')">
      <PhCaretLeft :size="18" weight="bold" aria-hidden="true" /> {{ $t('cashOut.add.back') }}
    </button>
    <h3 class="title">{{ $t('cashOut.add.title') }}</h3>

    <div class="seg" role="group" :aria-label="$t('cashOut.add.title')">
      <button type="button" :class="['seg-btn', { on: type === 'ewallet' }]" :aria-pressed="type === 'ewallet'" @click="setType('ewallet')">
        <PhWallet :size="18" aria-hidden="true" /> {{ $t('cashOut.add.ewallet') }}
      </button>
      <button type="button" :class="['seg-btn', { on: type === 'bank' }]" :aria-pressed="type === 'bank'" @click="setType('bank')">
        <PhBank :size="18" aria-hidden="true" /> {{ $t('cashOut.add.bankAccount') }}
      </button>
    </div>

    <template v-if="type === 'ewallet'">
      <p class="label" id="ew-label">{{ $t('cashOut.add.chooseEwallet') }}</p>
      <div class="tiles" role="group" aria-labelledby="ew-label">
        <button v-for="p in ewallets" :key="p" type="button" :class="['tile', { on: provider === p }]"
          :aria-pressed="provider === p" @click="provider = p">
          <ProviderLogo :provider="p" :size="28" />
          <span>{{ EWALLET_SHORT[p] || p }}</span>
          <PhCheckCircle v-if="provider === p" class="tile-check" weight="fill" :size="18" aria-hidden="true" />
        </button>
      </div>

      <label class="label" for="co-mobile">{{ $t('cashOut.add.mobileFor', { provider: EWALLET_SHORT[provider] || '…' }) }}</label>
      <div :class="['tel', { err: showErrors && !mobileOk }]">
        <span class="tel-prefix">+60</span>
        <input id="co-mobile" v-model="mobile" type="tel" inputmode="numeric" autocomplete="tel-national"
          placeholder="12-345 6789" :aria-invalid="showErrors && !mobileOk" aria-describedby="co-mobile-help" @blur="touched = true" />
      </div>
      <p id="co-mobile-help" :class="['help', { 'help-err': showErrors && !mobileOk }]">
        <PhWarningCircle v-if="showErrors && !mobileOk" :size="14" weight="bold" aria-hidden="true" />
        {{ showErrors && !mobileOk ? $t('cashOut.add.invalidMobile') : $t('cashOut.add.mobileHint') }}
      </p>
    </template>

    <template v-else>
      <label class="label" for="co-bank-search">{{ $t('cashOut.add.bankLabel') }}</label>
      <div class="bank-box">
        <div class="search">
          <PhMagnifyingGlass :size="18" aria-hidden="true" />
          <input id="co-bank-search" v-model="query" type="search" :placeholder="$t('cashOut.add.searchBank')" autocomplete="off" />
        </div>
        <div class="bank-list" role="listbox" :aria-label="$t('cashOut.add.chooseBank')">
          <template v-if="!query.trim()">
            <p class="group">{{ $t('cashOut.add.popular') }}</p>
            <button v-for="b in popularBanks" :key="'p-' + b.key" type="button" role="option" :aria-selected="bankKey === b.key"
              :class="['bank', { on: bankKey === b.key }]" @click="bankKey = b.key">
              <PhBank :size="18" aria-hidden="true" /> <span>{{ b.name }}</span>
              <PhCheck v-if="bankKey === b.key" :size="18" weight="bold" class="bank-check" aria-hidden="true" />
            </button>
            <p class="group">{{ $t('cashOut.add.allBanks') }}</p>
          </template>
          <button v-for="b in filteredBanks" :key="b.key" type="button" role="option" :aria-selected="bankKey === b.key"
            :class="['bank', { on: bankKey === b.key }]" @click="bankKey = b.key">
            <PhBank :size="18" aria-hidden="true" /> <span>{{ b.name }}</span>
            <PhCheck v-if="bankKey === b.key" :size="18" weight="bold" class="bank-check" aria-hidden="true" />
          </button>
          <p v-if="!filteredBanks.length" class="empty">{{ $t('cashOut.add.noBank', { q: query.trim() }) }}</p>
        </div>
      </div>
      <p v-if="showErrors && !bankKey" class="help help-err">
        <PhWarningCircle :size="14" weight="bold" aria-hidden="true" /> {{ $t('cashOut.add.chooseBank') }}
      </p>

      <label class="label" for="co-account">{{ $t('cashOut.add.accountNumber') }}</label>
      <input id="co-account" v-model="account" :class="['input', { err: showErrors && !accountOk }]" type="text" inputmode="numeric"
        autocomplete="off" placeholder="7012 3456 4821" :aria-invalid="showErrors && !accountOk" aria-describedby="co-account-help" @blur="touched = true" />
      <p id="co-account-help" :class="['help', { 'help-err': showErrors && !accountOk }]">
        <PhWarningCircle v-if="showErrors && !accountOk" :size="14" weight="bold" aria-hidden="true" />
        {{ showErrors && !accountOk ? $t('cashOut.add.invalidAccount') : $t('cashOut.add.accountHint') }}
      </p>
    </template>

    <label :class="['save', { disabled: full }]">
      <input v-model="save" type="checkbox" :disabled="full" />
      <span>{{ $t('cashOut.add.save') }}</span>
    </label>
    <p v-if="full" class="help">{{ $t('cashOut.add.saveFull') }}</p>

    <button type="button" class="primary" @click="submit">{{ $t('cashOut.add.use') }}</button>
  </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { PhBank, PhCaretLeft, PhCheck, PhCheckCircle, PhMagnifyingGlass, PhWallet, PhWarningCircle } from '@phosphor-icons/vue'
import { normalizeBankAccount, normalizeMobile } from '@/utils/payout'
import { EWALLET_SHORT } from './providers'
import ProviderLogo from './ProviderLogo.vue'

const props = defineProps({
  ewallets: { type: Array, required: true },
  banks: { type: Array, required: true },
  savedCount: { type: Number, default: 0 },
})
const emit = defineEmits(['use', 'back'])

const type = ref('ewallet')
const provider = ref(props.ewallets[0] || '')
const mobile = ref('')
const query = ref('')
const bankKey = ref('')
const account = ref('')
const full = computed(() => props.savedCount >= 5)
const save = ref(!full.value)
const touched = ref(false)
const submitted = ref(false)
const showErrors = computed(() => submitted.value || touched.value)

watch(full, (v) => { if (v) save.value = false })

const mobileOk = computed(() => normalizeMobile(mobile.value) !== null)
const accountOk = computed(() => normalizeBankAccount(account.value) !== null)
const popularBanks = computed(() => props.banks.filter(b => b.popular))
const filteredBanks = computed(() => {
  const q = query.value.trim().toLowerCase()
  const all = [...props.banks].sort((a, b) => a.name.localeCompare(b.name))
  return q ? all.filter(b => b.name.toLowerCase().includes(q)) : all
})

function setType(t) {
  type.value = t
  touched.value = false
  submitted.value = false
}

function submit() {
  submitted.value = true
  if (type.value === 'ewallet') {
    const value = normalizeMobile(mobile.value)
    if (!provider.value || !value) return
    emit('use', { type: 'ewallet', provider: provider.value, account: value, save: save.value && !full.value })
  } else {
    const value = normalizeBankAccount(account.value)
    if (!bankKey.value || !value) return
    emit('use', { type: 'bank', provider: bankKey.value, account: value, save: save.value && !full.value })
  }
}
</script>

<style scoped>
.picker { display: flex; flex-direction: column; gap: 10px; padding-bottom: calc(96px + env(safe-area-inset-bottom)); }
.back-btn { align-self: flex-start; display: inline-flex; align-items: center; gap: 6px; min-height: 44px; padding: 0 4px; background: none; border: none; color: var(--text-secondary); font-size: 15px; font-weight: 600; cursor: pointer; }
.title { margin: 0; font-family: 'Plus Jakarta Sans', sans-serif; font-size: 18px; color: var(--text-primary); }
.seg { display: flex; gap: 4px; padding: 4px; border-radius: 12px; background: var(--bg-hover); border: 1px solid var(--border); }
.seg-btn { flex: 1; min-height: 44px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; border: none; border-radius: 9px; background: transparent; color: var(--text-secondary); font-size: 15px; font-weight: 700; cursor: pointer; }
.seg-btn.on { background: var(--bg-card); color: #16a34a; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.12); }
.label { margin: 6px 0 0; font-size: 14px; font-weight: 600; color: var(--text-primary); }
.tiles { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; }
.tile { position: relative; min-height: 72px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; border: 1.5px solid var(--border); border-radius: 10px; background: var(--bg-card); color: var(--text-primary); font-size: 14px; font-weight: 600; cursor: pointer; }
.tile.on { border-color: #16a34a; background: rgba(22, 163, 74, 0.08); }
.tile-logo { height: 28px; max-width: 64px; object-fit: contain; }
.tile-check { position: absolute; top: 6px; right: 6px; color: #16a34a; }
.tel { display: flex; min-height: 48px; border: 1.5px solid var(--border); border-radius: 10px; overflow: hidden; background: var(--bg-card); }
.tel:focus-within, .input:focus { border-color: #16a34a; outline: none; }
.tel.err, .input.err { border-color: var(--accent-red); }
.tel-prefix { display: flex; align-items: center; padding: 0 12px; background: var(--bg-hover); border-right: 1px solid var(--border); font-size: 16px; font-weight: 700; color: var(--text-secondary); }
.tel input, .input, .search input { flex: 1; min-width: 0; border: none; background: transparent; color: var(--text-primary); font-size: 16px; padding: 0 12px; outline: none; }
.input { min-height: 48px; border: 1.5px solid var(--border); border-radius: 10px; background: var(--bg-card); }
.help { margin: 0; font-size: 13px; color: var(--text-muted); display: flex; align-items: center; gap: 4px; }
.help-err { color: var(--accent-red); }
.bank-box { border: 1.5px solid var(--border); border-radius: 10px; background: var(--bg-card); overflow: hidden; }
.search { display: flex; align-items: center; gap: 4px; padding-left: 12px; min-height: 46px; border-bottom: 1px solid var(--border); color: var(--text-muted); }
.bank-list { max-height: 260px; overflow-y: auto; }
.group { margin: 0; padding: 8px 12px 4px; font-size: 12px; font-weight: 800; letter-spacing: 0.05em; text-transform: uppercase; color: var(--text-muted); background: var(--bg-hover); }
.bank { width: 100%; min-height: 46px; display: flex; align-items: center; gap: 10px; padding: 0 12px; border: none; border-bottom: 1px solid var(--border); background: transparent; color: var(--text-primary); font-size: 15px; text-align: left; cursor: pointer; }
.bank.on { background: rgba(22, 163, 74, 0.08); font-weight: 700; }
.bank span { flex: 1; }
.bank-check { color: #16a34a; }
.empty { margin: 0; padding: 14px 12px; font-size: 14px; color: var(--text-muted); }
.save { display: flex; align-items: center; gap: 10px; min-height: 44px; font-size: 15px; color: var(--text-primary); cursor: pointer; }
.save input { width: 20px; height: 20px; accent-color: #16a34a; }
.save.disabled { color: var(--text-muted); cursor: not-allowed; }
.primary { min-height: 48px; border: none; border-radius: 10px; background: #16a34a; color: #fff; font-size: 15px; font-weight: 700; cursor: pointer; margin-top: 4px; }
.primary:focus-visible, .tile:focus-visible, .seg-btn:focus-visible, .bank:focus-visible, .back-btn:focus-visible { outline: 2px solid #16a34a; outline-offset: 2px; }
</style>
