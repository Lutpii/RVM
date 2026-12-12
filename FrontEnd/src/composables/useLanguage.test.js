import { describe, it, expect } from 'vitest'
import { ref } from 'vue'
import { LANGUAGES, PUBLIC_LANGUAGES, effectiveLanguage, resolveStoredLanguage, intlLocale, applyLanguage, htmlLang } from './useLanguage.js'

const fakeStorage = (value) => {
  const data = { rvm_lang: value }
  return { getItem: (k) => data[k] ?? null, setItem: (k, v) => { data[k] = v }, data }
}
const memory = data => ({ data, getItem:k=>data[k]??null, setItem:(k,v)=>{data[k]=v} })
describe('test_language_context_matrix', () => {
  it('keeps an existing device choice when another key cannot be migrated', () => {
    const s={getItem:k=>k==='rvm_lang_public'?'my':null,setItem(){throw Error('blocked')}}
    expect(resolveStoredLanguage(s)).toBe('my')
  })
  it('uses the same visit choice for headers and document when storage is blocked', () => {
    const s={getItem:()=>null,setItem(){throw Error('blocked')}},locale=ref('en'),doc={documentElement:{}}
    expect(applyLanguage('my',{locale,storage:s,doc})).toBe(true)
    expect(effectiveLanguage({storage:s})).toBe('my');expect(doc.documentElement.lang).toBe('ms')
  })
  it('migrates only absent keys, rejects legacy Indonesian and restores independent device choices', () => {
    expect(PUBLIC_LANGUAGES.map(l=>l.code)).toEqual(['en','my','zh-Hans','ta'])
    const s=memory({rvm_lang:'my',rvm_lang_kiosk:'ta'})
    expect(resolveStoredLanguage(s)).toBe('my');expect(s.data.rvm_lang_kiosk).toBe('ta')
    expect(resolveStoredLanguage(memory({rvm_lang:'id'}))).toBe('en')
    expect(resolveStoredLanguage(memory({rvm_lang:'my',rvm_lang_public:'xx'}))).toBe('en')
    const user={preferred_language:'id'}
    expect(effectiveLanguage({route:{name:'dashboard'},user,storage:s})).toBe('id')
    for(const name of ['kiosk-landing','kiosk-session','demo-kiosk-summary']) expect(effectiveLanguage({route:{name},user,storage:s})).toBe('ta')
    expect(effectiveLanguage({route:{name:'welcome',query:{redirect:'/kiosk/x'}},user,storage:s})).toBe('ta')
    expect(effectiveLanguage({route:{name:'login'},user:null,storage:s})).toBe('my')
    const locale=ref('my');expect(applyLanguage('id',{locale,storage:s,context:'public'})).toBe(false)
    expect(applyLanguage('zh-Hans',{locale,storage:s,context:'kiosk'})).toBe(true)
    expect(s.data.rvm_lang_public).toBe('my');expect(s.data.rvm_lang_kiosk).toBe('zh-Hans')
    expect(intlLocale('zh-Hans')).toBe('zh-Hans-MY');expect(intlLocale('ta')).toBe('ta-MY')
  })
})

describe('LANGUAGES', () => {
  it('lists the five Account choices', () => {
    expect(LANGUAGES).toEqual([
      { code: 'en', short: 'EN', label: 'English' },
      { code: 'my', short: 'MY', label: 'Bahasa Melayu' },
      { code: 'zh-Hans', short: 'CN', label: '简体中文' },
      { code: 'ta', short: 'TA', label: 'தமிழ்' },
      { code: 'id', short: 'ID', label: 'Bahasa Indonesia' },
    ])
  })
})

describe('resolveStoredLanguage', () => {
  it('keeps a supported stored language', () => {
    expect(resolveStoredLanguage(fakeStorage('id'))).toBe('en')
    expect(resolveStoredLanguage(fakeStorage('my'))).toBe('my')
  })
  it('falls back to English for unknown, missing or unreadable values', () => {
    expect(resolveStoredLanguage(fakeStorage('ms'))).toBe('en')
    expect(resolveStoredLanguage(fakeStorage('xx'))).toBe('en')
    expect(resolveStoredLanguage(fakeStorage(undefined))).toBe('en')
    expect(resolveStoredLanguage({ getItem: () => { throw new Error('blocked') } })).toBe('en')
    expect(resolveStoredLanguage(undefined)).toBe('en')
  })
})

describe('intlLocale', () => {
  it('maps each language to its Intl locale', () => {
    expect(intlLocale('id')).toBe('id-ID')
    expect(intlLocale('my')).toBe('ms-MY')
    expect(intlLocale('en')).toBe('en-GB')
    expect(intlLocale('xx')).toBe('en-GB')
  })
})

describe('htmlLang', () => {
  it('uses the ISO code for Malay', () => {
    expect(htmlLang('my')).toBe('ms')
    expect(htmlLang('id')).toBe('id')
    expect(htmlLang('en')).toBe('en')
  })
})

describe('applyLanguage', () => {
  it('sets the i18n locale, the stored choice and the html lang', () => {
    const locale = ref('en')
    const storage = fakeStorage('en')
    const doc = { documentElement: { lang: 'en' } }
    expect(applyLanguage('id', { locale, storage, doc, context: 'account' })).toBe(true)
    expect(locale.value).toBe('id')
    expect(storage.data.rvm_lang).toBe('en')
    expect(doc.documentElement.lang).toBe('id')
  })
  it('ignores an unknown code', () => {
    const locale = ref('en')
    const storage = fakeStorage('en')
    expect(applyLanguage('xx', { locale, storage, doc: undefined })).toBe(false)
    expect(locale.value).toBe('en')
    expect(storage.data.rvm_lang).toBe('en')
  })
  it('still switches when storage is blocked', () => {
    const locale = ref('en')
    const storage = { setItem: () => { throw new Error('blocked') } }
    expect(applyLanguage('my', { locale, storage })).toBe(true)
    expect(locale.value).toBe('my')
  })
})
