// Vitest's Node loader supplies SSR render functions; host tests need the
// client template for this real child component, just like PasswordInput.
import { readFileSync } from 'node:fs'
import { withClientRender } from './mountHost'
import MaterialIcon from '@/components/MaterialIcon.vue'
MaterialIcon.render = withClientRender(MaterialIcon, readFileSync(new URL('../components/MaterialIcon.vue', import.meta.url), 'utf8')).render
export default MaterialIcon
