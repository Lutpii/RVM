// DSME company contact, as published on DSME's own website (contact page, 30 Nov 2026).
// Used by the landing page Contact section and Account > Help & contact.
// An admin-configured support contact (GET /user/support-contact) overrides phone/email.
export const DSME_CONTACT = Object.freeze({
  company: 'DSME Engineering Sdn Bhd',
  registration: '682857-D',
  phone: '+60 3-8061 9815',
  fax: '+60 3-8061 9479',
  email: 'dsme171@yahoo.com',
  address: Object.freeze(['No. 12, Jalan Industri Mas 3', 'Taman Mas, 47100 Puchong', 'Selangor, Malaysia']),
  wazeUrl: 'https://www.waze.com/live-map/directions/dsme-engineering-sdn-bhd-jalan-industri-mas-3-12-puchong?to=place.w.66584606.665714985.6100608',
})

export const telHref = (phone) => 'tel:' + String(phone || '').replace(/[^+0-9]/g, '')

// Admin settings win for phone/email; everything else comes from the DSME record.
export function supportContact(stored) {
  const out = { ...DSME_CONTACT }
  for (const key of ['phone', 'email']) {
    const value = stored?.[key]
    if (typeof value === 'string' && value.trim()) out[key] = value.trim()
  }
  return out
}
