import {it,expect,vi,afterEach} from 'vitest'
import {reactive,defineComponent,h,nextTick} from 'vue'
import api from '@/services/api'
import {useAuthStore} from '@/store/auth'
import {authGlobals,mountLanguage,deferred} from '@/test-utils/authLanguage'
import Callback from './GoogleCallbackView.vue'
const state=vi.hoisted(()=>({route:null,router:null}))
vi.mock('vue-router',()=>({useRoute:()=>state.route,useRouter:()=>state.router,RouterLink:defineComponent({setup:(_,ctx)=>()=>h('a',ctx.slots.default?.())})}))
let w
afterEach(()=>{w?.unmount();vi.restoreAllMocks();vi.unstubAllGlobals()})
async function start(kind='valid') {
 const pinia=authGlobals();const auth=useAuthStore();auth.setAuthContext('/login');const ticket=auth.beginAuthAttempt('/login');vi.spyOn(api,'get').mockResolvedValue({data:{url:'http://localhost/google'}});await auth.loginWithGoogle(ticket)
 if(kind==='missing')sessionStorage.removeItem('rvm_google_attempt')
 if(kind==='superseded')auth.setAuth({id:9},'new')
 const id=kind==='mismatch'?'wrong':ticket.attemptId;state.route=reactive({path:'/auth/callback',fullPath:`/auth/callback?code=c&ticket=${id}`,query:{code:'c',ticket:id}});state.router={replace:vi.fn()}
 return {pinia,auth,ticket}
}
it.each(['missing','mismatch','superseded'])('test_auth_attempt_race_matrix refuses %s OAuth metadata',async kind=>{
 const {pinia,auth}=await start(kind);const post=vi.spyOn(api,'post');w=mountLanguage(Callback,new URL('./GoogleCallbackView.vue',import.meta.url),pinia);await nextTick();expect(post).not.toHaveBeenCalled();expect(state.router.replace).not.toHaveBeenCalled();expect(auth.token).not.toBe('old')
})
it.each([false,true])('obsolete OAuth success/error cannot install, report error or navigate (%s)',async rejected=>{
 const {pinia,auth}=await start();const d=deferred();vi.spyOn(api,'post').mockReturnValue(d.promise);w=mountLanguage(Callback,new URL('./GoogleCallbackView.vue',import.meta.url),pinia);await nextTick();const before=w.text();auth.setAuth({id:9},'new');if(rejected)d.reject(Error('old'));else d.resolve({data:{success:true,user:{id:1},token:'old'}});await new Promise(r=>setTimeout(r,0));await nextTick();expect(auth.token).toBe('new');expect(w.text()).toBe(before);expect(state.router.replace).not.toHaveBeenCalled()
})
it('current exchange installs/navigates once and consumes only its redirect',async()=>{
 const {pinia,auth}=await start();sessionStorage.setItem('rvm_post_login_redirect','/activity');vi.spyOn(api,'post').mockResolvedValue({data:{success:true,user:{id:1},token:'current'}});w=mountLanguage(Callback,new URL('./GoogleCallbackView.vue',import.meta.url),pinia);await new Promise(r=>setTimeout(r,0));expect(auth.token).toBe('current');expect(state.router.replace).toHaveBeenCalledExactlyOnceWith({path:'/welcome',query:{redirect:'/activity'}});expect(sessionStorage.getItem('rvm_post_login_redirect')).toBeNull()
})
