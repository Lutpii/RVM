import { describe, expect, it } from 'vitest'
import { DSME_CONTACT, supportContact, telHref } from './supportContact'

describe('support contact', () => {
  it('defaults to the DSME published contact', () => {
    expect(supportContact(null)).toEqual({ ...DSME_CONTACT })
  })
  it('lets an admin phone/email override DSME and ignores blanks', () => {
    const c = supportContact({ email: ' help@example.test ', phone: '   ' })
    expect(c.email).toBe('help@example.test')
    expect(c.phone).toBe(DSME_CONTACT.phone)
    expect(c.address).toEqual(DSME_CONTACT.address)
  })
  it('builds a dialable tel link', () => {
    expect(telHref('+60 3-8061 9815')).toBe('tel:+60380619815')
  })
})
