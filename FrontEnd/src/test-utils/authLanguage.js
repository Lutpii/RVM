import { vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from './mountHost'
import { messages } from '@/locales'
import { useAuthStore } from '@/store/auth'
import { effectiveLanguage, htmlLang } from '@/utils/languagePreference'
export const deferred = () => { let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b});return {promise,resolve,reject} }
export function authGlobals() {
  const memory=()=>{const m=new Map();return {getItem:k=>m.get(k)??null,setItem:(k,v)=>m.set(k,String(v)),removeItem:k=>m.delete(k)}}
  vi.stubGlobal('localStorage',memory());vi.stubGlobal('sessionStorage',memory())
  vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{})
  vi.stubGlobal('document',{documentElement:{lang:'en'},activeElement:null,addEventListener(){},removeEventListener(){}})
  vi.stubGlobal('window',{location:{hostname:'localhost',origin:'http://localhost',href:''},addEventListener(){},removeEventListener(){}})
  const pinia=createPinia();setActivePinia(pinia);return pinia
}
export function mountLanguage(component,url,pinia,props={},provides={}) {
  const auth=useAuthStore(pinia)
  const locale=effectiveLanguage({route:{path:(auth.routeContext||'').split('?')[0]},user:auth.isLoggedIn?auth.user:null})
  document.documentElement.lang=htmlLang(locale)
  const i18n=createI18n({legacy:false,locale,fallbackLocale:'en',missingWarn:false,fallbackWarn:false,messages})
  const wrapper=mountHost(withClientRender(component,readFileSync(url,'utf8')),{props,plugins:[pinia,i18n,{install(app){for(const [key,value] of Object.entries(provides))app.provide(key,value)}}]})
  return {...wrapper,i18n}
}
