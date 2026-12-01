// One minimum everywhere: registration, the settings form and the backend (security #6).
export const PASSWORD_MIN_LENGTH = 8

// i18n key of the first problem in the "change password" form, or null when it can be sent.
export function passwordChangeErrorKey({ newPw, confirm }) {
  if (newPw !== confirm) return 'settings.pwMismatch'
  if (Array.from(newPw || '').length < PASSWORD_MIN_LENGTH) return 'settings.pwTooShort'
  return null
}

export function passwordChecklist({current='',newPw='',confirm=''}) {
 return {length:Array.from(newPw).length>=PASSWORD_MIN_LENGTH,different:!!newPw&&newPw!==current,matches:!!confirm&&newPw===confirm}
}
