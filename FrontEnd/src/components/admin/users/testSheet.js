import '@/test-utils/passwordInput'
import { readFileSync } from 'node:fs'
import { withClientRender } from '@/test-utils/mountHost'
import AccountSheet from './AccountSheet.vue'
AccountSheet.render = withClientRender(AccountSheet, readFileSync(new URL('./AccountSheet.vue', import.meta.url), 'utf8')).render
