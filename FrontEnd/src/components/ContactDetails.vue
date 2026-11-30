<!-- Contact channels (phone, email, fax) and the company card with directions.
     Shared by the landing Contact section and Account > Help & contact. -->
<template>
  <div class="contact-grid">
    <ul class="channels">
      <li class="channel">
        <span class="channel-icon" aria-hidden="true"><PhPhone :size="20" /></span>
        <span class="channel-text">
          <span class="channel-label">{{ $t('landing.contact.phone') }}</span>
          <a class="channel-value" :href="telHref(contact.phone)">{{ contact.phone }}</a>
        </span>
        <button type="button" class="copy-btn" :aria-label="$t('landing.contact.copyItem', { item: $t('landing.contact.phone') })" @click="copy('phone', contact.phone)">
          <PhCheck v-if="copied === 'phone'" :size="18" aria-hidden="true" /><PhCopy v-else :size="18" aria-hidden="true" />
        </button>
      </li>
      <li class="channel">
        <span class="channel-icon" aria-hidden="true"><PhEnvelopeSimple :size="20" /></span>
        <span class="channel-text">
          <span class="channel-label">{{ $t('landing.contact.email') }}</span>
          <a class="channel-value" :href="'mailto:' + contact.email">{{ contact.email }}</a>
        </span>
        <button type="button" class="copy-btn" :aria-label="$t('landing.contact.copyItem', { item: $t('landing.contact.email') })" @click="copy('email', contact.email)">
          <PhCheck v-if="copied === 'email'" :size="18" aria-hidden="true" /><PhCopy v-else :size="18" aria-hidden="true" />
        </button>
      </li>
      <li v-if="contact.fax" class="channel">
        <span class="channel-icon" aria-hidden="true"><PhPrinter :size="20" /></span>
        <span class="channel-text">
          <span class="channel-label">{{ $t('landing.contact.fax') }}</span>
          <span class="channel-value plain">{{ contact.fax }}</span>
        </span>
      </li>
    </ul>

    <div class="company">
      <span class="company-icon" aria-hidden="true"><PhMapPin :size="20" /></span>
      <p class="company-name">{{ contact.company }}</p>
      <p class="company-reg">{{ $t('landing.contact.regNo', { no: contact.registration }) }}</p>
      <address class="company-address">
        <span v-for="line in contact.address" :key="line">{{ line }}</span>
      </address>
      <a class="directions" :href="contact.wazeUrl" target="_blank" rel="noopener noreferrer">
        {{ $t('landing.contact.directions') }} <PhArrowUpRight :size="16" aria-hidden="true" />
        <span class="sr-only">{{ $t('landing.contact.newTab') }}</span>
      </a>
    </div>
    <p class="sr-only" role="status" aria-live="polite">{{ copied ? $t('landing.contact.copied') : '' }}</p>
  </div>
</template>

<script setup>
import { onBeforeUnmount, ref } from 'vue'
import { PhArrowUpRight, PhCheck, PhCopy, PhEnvelopeSimple, PhMapPin, PhPhone, PhPrinter } from '@phosphor-icons/vue'
import { telHref } from '@/config/supportContact'

defineProps({ contact: { type: Object, required: true } })

const copied = ref('')
let timer = null
async function copy(key, value) {
  try { await navigator.clipboard.writeText(value) } catch { return }
  copied.value = key
  clearTimeout(timer)
  timer = setTimeout(() => { copied.value = '' }, 2000)
}
onBeforeUnmount(() => clearTimeout(timer))
</script>

<style scoped>
.contact-grid { display: grid; gap: 16px; }
@media (min-width: 760px) { .contact-grid { grid-template-columns: 1fr 1fr; align-items: start; } }
.channels { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; }
.channel { display: flex; align-items: center; gap: 12px; min-height: 56px; padding: 8px 8px 8px 12px; background: var(--bg-card); border: 1px solid var(--border); border-radius: 12px; }
.channel-icon, .company-icon { display: inline-flex; align-items: center; justify-content: center; width: 40px; height: 40px; flex: none; border-radius: 10px; background: var(--bg-hover); color: var(--text-primary); }
.channel-text { display: flex; flex-direction: column; min-width: 0; flex: 1; }
.channel-label { font-size: 13px; color: var(--text-secondary); }
.channel-value { font-size: 16px; font-weight: 700; color: var(--text-primary); overflow-wrap: anywhere; text-decoration: none; }
a.channel-value { text-decoration: underline; text-underline-offset: 3px; }
.copy-btn { display: inline-flex; align-items: center; justify-content: center; min-width: 44px; min-height: 44px; border: none; border-radius: 10px; background: transparent; color: var(--text-secondary); cursor: pointer; }
.copy-btn:hover { background: var(--bg-hover); }
.company { padding: 18px; background: var(--bg-card); border: 1px solid var(--border); border-radius: 14px; }
.company-name { margin: 12px 0 2px; font-size: 18px; font-weight: 800; color: var(--text-primary); }
.company-reg { margin: 0 0 10px; font-size: 13px; color: var(--text-secondary); }
.company-address { display: flex; flex-direction: column; font-style: normal; line-height: 1.5; color: var(--text-primary); }
.directions { display: inline-flex; align-items: center; gap: 6px; min-height: 44px; margin-top: 8px; font-weight: 700; color: var(--text-primary); text-decoration: underline; text-underline-offset: 3px; }
.copy-btn:focus-visible, .directions:focus-visible, a.channel-value:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; }
.sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
</style>
