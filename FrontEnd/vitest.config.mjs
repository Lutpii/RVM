// Keep tests independent of the development proxy's machine credentials.
import vue from '@vitejs/plugin-vue'
import { fileURLToPath } from 'node:url'

export default {
  envFile: false,
  plugins: [vue()],
  resolve: { preserveSymlinks: true, alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) } },
  test: { environment: 'node' },
}
