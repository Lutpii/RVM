import { afterEach, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { readFileSync } from 'node:fs'
import { mountHost, withClientRender } from '@/test-utils/mountHost'
import { messages } from '@/locales'
import Create from './CreateAccountSheet.vue'
import Role from './RoleChangeSheet.vue'
import Reset from './ResetDemoPointsSheet.vue'
import './testSheet'
const api=vi.hoisted(()=>({post:vi.fn(),put:vi.fn()}))
vi.mock('@/services/api',()=>({default:api}))
vi.mock('@/store/auth',()=>({useAuthStore:()=>({user:{id:1,account_role:'admin'},token:'t'})}))
let w
afterEach(()=>{w?.unmount();vi.unstubAllGlobals()})
it.each([['create',Create],['role',Role],['reset',Reset]])('%s announces saving outside the busy form',async(name,component)=>{
 vi.stubGlobal('Document',class{});vi.stubGlobal('ShadowRoot',class{});vi.stubGlobal('document',{activeElement:null})
 // Reset keeps its replay key in sessionStorage before sending (Task 14).
 const store=new Map();vi.stubGlobal('sessionStorage',{getItem:k=>store.has(k)?store.get(k):null,setItem:(k,v)=>store.set(k,String(v)),removeItem:k=>store.delete(k)})
 let finish;api.post.mockImplementation(()=>new Promise(r=>{finish=r}));api.put.mockImplementation(()=>new Promise(r=>{finish=r}))
 w=mountHost(withClientRender(component,readFileSync(new URL(`./${component.__name}.vue`,import.meta.url),'utf8')),{props:{demoEnabled:true,count:2,user:{id:2,role:'user',total_points:0}},plugins:[createI18n({legacy:false,locale:'en',messages})]})
 if(component===Create)for(const [key,value] of Object.entries({name:'New',email:'new@example.test',password:'password123',password_confirmation:'password123'}))w.find(n=>n.props.id==='create-'+key).props['onUpdate:modelValue'](value)
 const form=w.find(n=>n.type==='form');expect(form).toBeTruthy()
 const live=w.find(n=>n.props.role==='status');expect(live).toBeTruthy()
 const pending=form.props.onSubmit({preventDefault(){}});await nextTick();await nextTick()
 expect(form.props['aria-busy']).toBe(true);expect(live.text).toBe(messages.en.settings.saving)
 for(let parent=live.parent;parent;parent=parent.parent)expect(parent.props['aria-busy']).not.toBe(true)
 finish({data:{success:true,reset_accounts:2,user:{id:2}}});await pending;await nextTick();expect(form.props['aria-busy']).toBe(false)
})
