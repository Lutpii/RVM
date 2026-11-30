import { describe, expect, it } from 'vitest'
import { createSSRApp, h } from 'vue'
import { renderToString } from 'vue/server-renderer'
import ProviderLogo from './ProviderLogo.vue'

describe('provider tiles', () => {
  it.each([
    [{ provider: 'ShopeePay' }, '40px', '#fff'],
    [{ provider: 'Boost', size: 28 }, '28px', '#ee3124'],
    [{ type: 'bank', size: 32 }, '32px', 'var(--bg-hover)'],
  ])('renders the requested square tile for %o', async (props, side, background) => {
    const html = await renderToString(createSSRApp({ render: () => h(ProviderLogo, props) }))
    expect(html).toContain(`width:${side};height:${side}`)
    expect(html).toContain(`background:${background}`)
    expect(html).toContain('aria-hidden="true"')
    expect(html).toContain(props.type === 'bank' ? '<svg' : '<img')
  })
})
