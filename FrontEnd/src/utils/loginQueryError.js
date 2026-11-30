// Login page `?error=` codes set by api.js or the Google callback redirect, mapped to i18n keys.
const KEYS = {
  account_suspended: 'auth.accountSuspended',
  // Security fix #7: Google never takes over an account whose email it does not own (proven).
  google_email_in_use: 'auth.googleEmailInUse',
  google_auth_failed: 'auth.googleAuthFailed',
}

export function loginQueryErrorKey(code) {
  return typeof code === 'string' && Object.hasOwn(KEYS, code) ? KEYS[code] : null
}
