<!-- FrontEnd/src/components/VoucherModal.vue -->
<template>
 <Teleport to="body">
  <div class="modal-overlay" @click.self="$emit('close')">
    <div ref="sheet" class="voucher-modal" role="dialog" aria-modal="true" aria-labelledby="voucher-modal-title" @keydown="onKey">
      <h3 id="voucher-modal-title" class="voucher-title">{{ fresh ? $t('rewards.voucherReady') : rewardName }}</h3>
      <p v-if="isSimulated(current)" class="demo-band"><PhFlask aria-hidden="true" /> {{ $t('demoRole.voucherBand') }}</p>
      <p v-if="fresh" class="voucher-reward">{{ rewardName }}</p>

      <div :class="['qr-box', { used: inactive }]">
        <img v-if="qrDataUrl" :src="qrDataUrl" class="qr-img" :alt="current.voucher_code" />
        <div v-else class="spinner-sm"></div>
        <span v-if="inactive" class="used-stamp">{{ $t(status.labelKey) }}</span>
      </div>

      <strong class="voucher-code">{{ current.voucher_code }}</strong>
      <p :class="['voucher-state', status.state]">{{ $t(status.labelKey) }}</p>
      <p class="voucher-validity">{{ validityText }}</p>
      <p class="voucher-date">{{ $t('rewards.redeemedOn', { date: formatDate(current.created_at) }) }}</p>
      <p v-if="saveError" class="save-error" role="alert">{{ saveError }}</p>

      <div class="voucher-actions">
        <button ref="closeBtn" type="button" class="cancel-btn" @click="$emit('close')">{{ $t('rewards.close') }}</button>
        <button type="button" class="save-btn" :disabled="!qrDataUrl || saving" @click="saveImage">
          <PhDownloadSimple weight="bold" aria-hidden="true" /> {{ $t('rewards.saveImage') }}
        </button>
      </div>
    </div>
  </div>
 </Teleport>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount, nextTick, inject } from 'vue'
import { useI18n } from 'vue-i18n'
import {isSimulated} from '@/utils/simulated'
import { PhDownloadSimple, PhFlask } from '@phosphor-icons/vue'
import { voucherQrDataUrl, voucherImageDataUrl } from '@/utils/voucher'
import { rewardText } from '@/utils/rewardText'
import { voucherStatus, voucherValidityText } from '@/utils/voucherStatus'
import { useVoucherValidity } from '@/composables/useVoucherValidity'
import api from '@/services/api'

const props = defineProps({
  voucher: { type: Object, required: true },
  // true right after redeeming: headline "your voucher is ready" instead of the reward name
  fresh: { type: Boolean, default: false },
})
const emit = defineEmits(['close'])
const closeBtn = ref(null)
const sheet = ref(null)
let returnFocus
function onKey(event) {
 if(event.key==='Escape'){event.preventDefault();emit('close')}
 if(event.key!=='Tab')return
 const buttons=[...sheet.value.querySelectorAll('button:not(:disabled)')],first=buttons[0],last=buttons[buttons.length-1]
 if(event.shiftKey&&document.activeElement===first){event.preventDefault();last?.focus()}
 else if(!event.shiftKey&&document.activeElement===last){event.preventDefault();first?.focus()}
}
onBeforeUnmount(()=>returnFocus?.focus?.())

const { t, locale } = useI18n()
const showToast = inject('showToast', null)
// Local copy: the status fields are refreshed from the public voucher check.
const current = ref({ ...props.voucher })
const rewardName = computed(() => rewardText(current.value, 'reward_name', locale.value))
const qrDataUrl = ref('')
const saving = ref(false)
const saveError = ref('')

async function refreshStatus(isCurrent = () => true) {
  const code = current.value.voucher_code
  const { data } = await api.get(`/vouchers/${encodeURIComponent(code)}`)
  const fresh = data?.voucher
  if (!fresh || !isCurrent() || code !== current.value.voucher_code) return
  const { status, used_at, expires_at, fulfillable, is_demo, notice } = fresh
  current.value = { ...current.value, status, used_at, expires_at, fulfillable, is_demo, notice }
}
const { nowMs } = useVoucherValidity(() => [current.value], isCurrent => refreshStatus(isCurrent).catch(() => {}))
const status = computed(() => voucherStatus(current.value, 'rewards', nowMs.value))
const inactive = computed(() => status.value.state !== 'valid')
const validityText = computed(() => voucherValidityText(current.value, t, locale.value))

function formatDate(value) {
  const d = new Date(value)
  return d.toLocaleDateString() + ' ' + d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
}

async function saveImage() {
  saving.value = true
  saveError.value = ''
  // The saved picture must show the current status: no download without it.
  try {
    await refreshStatus()
  } catch {
    saveError.value = t('voucherExpiry.refreshFailed')
    showToast?.(saveError.value, 'error')
    saving.value = false
    return
  }
  try {
    const dataUrl = await voucherImageDataUrl({
      simulated: isSimulated(current.value),
      demoBand: t('demoRole.voucherBand'),
      code: current.value.voucher_code,
      rewardName: rewardName.value,
      dateText: t('rewards.redeemedOn', { date: formatDate(current.value.created_at) }),
      validityText: validityText.value,
      // Read at the final draw, so a deadline passed while drawing shows Expired.
      statusText: () => t(voucherStatus(current.value, 'rewards', Date.now()).labelKey),
      qrDataUrl: qrDataUrl.value,
      title: t('rewards.voucherImageTitle'),
      footer: t('rewards.voucherImageFooter'),
    })
    const a = document.createElement('a')
    a.href = dataUrl
    a.download = `voucher-${current.value.voucher_code}.png`
    document.body.appendChild(a)
    a.click()
    a.remove()
    showToast?.(t('demoRole.saved'))
  } catch {
    saveError.value = t('rewards.saveImageFailed')
    showToast?.(saveError.value, 'error')
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  returnFocus = document.activeElement
  await nextTick()
  closeBtn.value?.focus()
  qrDataUrl.value = await voucherQrDataUrl(current.value.voucher_code)
})
</script>

<style scoped>
.demo-band { font-size:14px; color:var(--text-primary); border:2px solid currentColor; padding:10px; overflow-wrap:anywhere; }
.demo-band svg { width:20px; height:20px; vertical-align:middle; }
.modal-overlay {
  position: fixed; inset: 0; background: rgba(0,0,0,0.5);
  display: flex; align-items: center; justify-content: center; z-index: 1200; padding: 16px;
}
.voucher-modal {
  background: var(--bg-card); border-radius: var(--radius); max-width: 360px; width: 100%;
  max-height: calc(100dvh - 32px); overflow-y: auto;
  padding: 20px; display: flex; flex-direction: column; align-items: center; gap: 6px; text-align: center;
}
.voucher-title { font-size: 17px; color: var(--text-primary); }
.voucher-reward { font-size: 14px; color: var(--text-secondary); margin: 0; font-weight: 600; }
/* White behind the QR in both themes — scanners need the contrast. */
.qr-box {
  position: relative; width: 220px; height: 220px; margin: 8px 0; padding: 10px;
  background: #fff; border-radius: 12px; display: flex; align-items: center; justify-content: center;
}
.qr-box.used .qr-img { opacity: 0.25; }
.qr-img { width: 100%; height: 100%; display: block; }
.used-stamp {
  position: absolute; padding: 6px 14px; border: 2px solid var(--accent-red); border-radius: 8px;
  color: var(--accent-red); font-weight: 800; text-transform: uppercase; background: #fff; transform: rotate(-12deg);
}
.voucher-code { font-family: ui-monospace, Menlo, monospace; font-size: 18px; letter-spacing: 1px; color: var(--text-primary); }
.voucher-date { font-size: 12px; color: var(--text-muted); margin: 0; }
.voucher-state { font-size: 14px; font-weight: 700; margin: 0; color: var(--accent-green); }
.voucher-state.used, .voucher-state.expired, .voucher-state.unavailable { color: var(--text-secondary); }
.voucher-validity { font-size: 13px; color: var(--text-secondary); margin: 0; }
.save-error { color: var(--accent-red); font-weight: 600; font-size: 13px; margin: 4px 0 0; }
.voucher-actions { display: flex; gap: 8px; justify-content: center; margin-top: 12px; width: 100%; }
.cancel-btn, .save-btn { min-height:44px; min-width:44px; }
.cancel-btn:focus-visible, .save-btn:focus-visible { outline:2px solid var(--text-primary); outline-offset:2px; }
@media(prefers-reduced-motion:reduce) { .spinner-sm { animation:none; } }
.cancel-btn {
  padding: 8px 14px; border-radius: 8px; font-size: 13px; background: var(--bg-hover);
  color: var(--text-primary); border: 1px solid var(--border); cursor: pointer;
}
.save-btn {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 8px 14px; border: none; border-radius: 8px; font-size: 13px; font-weight: 700;
  background: var(--accent-blue); color: white; cursor: pointer;
}
.save-btn:disabled { opacity: 0.5; cursor: not-allowed; }
.spinner-sm { width: 20px; height: 20px; border: 2px solid #ddd; border-top-color: var(--accent-blue); border-radius: 50%; animation: spin 0.7s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }
</style>
