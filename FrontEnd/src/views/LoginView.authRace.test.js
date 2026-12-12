import '@/test-utils/passwordInput'
import {it,expect,vi,afterEach} from 'vitest'
import {reactive,nextTick,defineComponent,h} from 'vue'
import api from '@/services/api'
import {useAuthStore} from '@/store/auth'
import {authGlobals,mountLanguage,deferred} from '@/test-utils/authLanguage'
import Login from './LoginView.vue'
const state=vi.hoisted(()=>({route:null,router:null}))
vi.mock('vue-router',()=>({useRoute:()=>state.route,useRouter:()=>state.router,RouterLink:defineComponent({setup:(_,ctx)=>()=>h('a',ctx.slots.default?.())})}))
let w
afterEach(()=>{w?.unmount();vi.restoreAllMocks();vi.unstubAllGlobals()})
it.each(['login','otp','resend'])('test_auth_attempt_race_matrix %s suppresses stale success/error/finally',async mode=>{
 for(const action of ['clearAuth','new-login','kiosk','away-back'])for(const rejected of [false,true]) {
  const pinia=authGlobals();state.route=reactive({path:'/login',fullPath:'/login',query:{}});state.router={push:vi.fn()};const auth=useAuthStore();auth.setAuthContext('/login')
  w=mountLanguage(Login,new URL('./LoginView.vue',import.meta.url),pinia)
  if(mode!=='login'){vi.spyOn(api,'post').mockResolvedValue({data:{success:false,needs_verification:true}});await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});await nextTick()}
  const d=deferred();vi.spyOn(api,'post').mockReturnValue(d.promise)
  const pending=mode==='resend'?w.find(n=>n.props.class==='resend-btn').props.onClick():mode==='otp'?w.find(n=>String(n.props.class).includes('whatsapp-btn')).props.onClick():w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}})
  await nextTick();const before=w.text()
  if(action==='new-login')auth.setAuth({id:9,preferred_language:'id'},'new')
  else if(action==='kiosk')auth.suspendForKiosk()
  else if(action==='away-back'){auth.setAuthContext('/other');auth.setAuthContext('/login')}
  else auth.clearAuth()
  if(rejected)d.reject({response:{data:{message:'obsolete error'}}});else d.resolve({data:{success:true,token:'old',user:{id:1}}})
  await pending;await nextTick();expect(state.router.push).not.toHaveBeenCalled();expect(w.text()).toBe(before);expect(auth.token).not.toBe('old');expect(w.all().filter(n=>n.type==='button'&&n.props.type==='submit').every(n=>n.props.disabled)).toBe(true)
  w.unmount();w=null;vi.restoreAllMocks()
 }
})
it('current password installs and navigates once',async()=>{
 const pinia=authGlobals();state.route=reactive({path:'/login',fullPath:'/login',query:{redirect:'/activity'}});state.router={push:vi.fn()};const auth=useAuthStore();auth.setAuthContext('/login');vi.spyOn(api,'post').mockResolvedValue({data:{success:true,token:'current',user:{id:1}}});w=mountLanguage(Login,new URL('./LoginView.vue',import.meta.url),pinia)
 await w.find(n=>n.type==='form').props.onSubmit({preventDefault(){}});expect(auth.token).toBe('current');expect(state.router.push).toHaveBeenCalledExactlyOnceWith({path:'/welcome',query:{redirect:'/activity'}})
})
