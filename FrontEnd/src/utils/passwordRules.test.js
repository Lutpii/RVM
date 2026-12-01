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

import {passwordChecklist} from './passwordRules'
it('live checklist checks length, difference, and matching confirmation',()=>{
 expect(passwordChecklist({current:'old-pass',newPw:'old-pass',confirm:'old-pass'})).toEqual({length:true,different:false,matches:true})
 expect(passwordChecklist({current:'old-pass',newPw:'12345678',confirm:'no'})).toEqual({length:true,different:true,matches:false})
 expect(passwordChecklist({current:'old-pass',newPw:'12345678',confirm:'12345678'})).toEqual({length:true,different:true,matches:true})
})

it('counts Unicode code points like Laravel min:8, not UTF-16 code units',()=>{
 const short='😀😀😀😀'
 expect(passwordChangeErrorKey({newPw:short,confirm:short})).toBe('settings.pwTooShort')
 expect(passwordChecklist({current:'initial123',newPw:short,confirm:short}).length).toBe(false)
 const valid='😀😀😀😀😀😀😀😀'
 expect(passwordChangeErrorKey({newPw:valid,confirm:valid})).toBeNull()
 expect(passwordChecklist({current:'initial123',newPw:valid,confirm:valid}).length).toBe(true)
})
