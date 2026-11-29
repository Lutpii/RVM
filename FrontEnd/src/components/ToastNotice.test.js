import { describe, expect, it } from 'vitest'
import { createSSRApp, h } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createI18n } from 'vue-i18n'
import { messages } from '@/locales'
import ToastNotice from './ToastNotice.vue'

describe('toast semantics', () => {
  it.each([['success', 'status'], ['error', 'alert']])('announces %s with role %s and SVG icons', async (type, role) => {
    const app = createSSRApp({ render: () => h(ToastNotice, { message: 'Example', type }) })
    app.use(createI18n({ legacy: false, locale: 'en', messages }))
    const html = await renderToString(app)
    expect(html).toContain(`role="${role}"`)
    expect(html).toContain('Example')
    expect(html).toContain('<svg')
    expect(html).toContain('aria-hidden="true"')
    expect(html).toContain('aria-label="Close"')
  })
  it.each(['en', 'my', 'id'])('has a translated dismiss label in %s', lang => {
    expect(messages[lang].common.close).toBeTruthy()
  })
})
