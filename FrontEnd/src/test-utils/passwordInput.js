// The node host renderer needs a client render function for nested Vue SFCs.
import {readFileSync} from 'node:fs'
import {withClientRender} from './mountHost'
import PasswordInput from '@/components/PasswordInput.vue'
PasswordInput.render=withClientRender(PasswordInput,readFileSync(new URL('../components/PasswordInput.vue',import.meta.url),'utf8')).render
export default PasswordInput
