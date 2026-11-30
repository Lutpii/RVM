import { describe, it, expect } from 'vitest'
import { loginQueryErrorKey } from './loginQueryError'

describe('loginQueryErrorKey', () => {
  it('maps a refused Google email to its own message', () => {
    expect(loginQueryErrorKey('google_email_in_use')).toBe('auth.googleEmailInUse')
  })

  it('keeps the suspended account message', () => {
    expect(loginQueryErrorKey('account_suspended')).toBe('auth.accountSuspended')
  })

  it('maps a failed Google sign-in', () => {
    expect(loginQueryErrorKey('google_auth_failed')).toBe('auth.googleAuthFailed')
  })

  it('ignores unknown or missing codes', () => {
    expect(loginQueryErrorKey('something_else')).toBeNull()
    expect(loginQueryErrorKey(undefined)).toBeNull()
    expect(loginQueryErrorKey(['google_email_in_use'])).toBeNull()
  })
})
