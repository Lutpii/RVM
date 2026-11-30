import { describe, it, expect } from 'vitest'
import { PASSWORD_MIN_LENGTH, passwordChangeErrorKey } from './passwordRules'

describe('password change rules (security #6)', () => {
  it('uses the same minimum as registration and the backend', () => {
    expect(PASSWORD_MIN_LENGTH).toBe(8)
  })

  it('refuses a mismatch first', () => {
    expect(passwordChangeErrorKey({ newPw: 'abcdefgh', confirm: 'abcdefgX' })).toBe('settings.pwMismatch')
  })

  it('refuses 7 characters and accepts 8', () => {
    expect(passwordChangeErrorKey({ newPw: 'abcdefg', confirm: 'abcdefg' })).toBe('settings.pwTooShort')
    expect(passwordChangeErrorKey({ newPw: 'abcdefgh', confirm: 'abcdefgh' })).toBeNull()
  })
})
