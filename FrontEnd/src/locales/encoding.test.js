import { describe, it, expect } from 'vitest'
import { readFileSync, readdirSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

describe('locale file encoding', () => {
  it('all_locale_files_valid_utf8 (recursive JS and backend PHP, including unmerged modules)', () => {
    const roots = [fileURLToPath(new URL('.', import.meta.url)), fileURLToPath(new URL('../../../BackEnd/lang/', import.meta.url))]
    function visit(dir) {
      return readdirSync(dir, { withFileTypes: true }).flatMap(entry => {
        const file = path.join(dir, entry.name)
        return entry.isDirectory() ? visit(file) : /\.(js|php)$/.test(entry.name) ? [file] : []
      })
    }
    const files = roots.flatMap(visit)
    expect(files.length).toBeGreaterThan(30)
    for (const file of files) {
      const bytes = readFileSync(file)
      let source
      expect(() => { source = new TextDecoder('utf-8', { fatal: true }).decode(bytes) }, file).not.toThrow()
      expect(source, file).not.toMatch(/\uFFFD|Ã[\u0080-\u00BF]|Â[\u0080-\u00BF]|â[€™œž“”–—]/u)
    }
  })
})
