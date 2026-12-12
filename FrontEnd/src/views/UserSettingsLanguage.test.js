import {it,expect,vi,afterEach} from 'vitest'
import {reactive,ref,defineComponent,h,nextTick} from 'vue'
import api from '@/services/api'
import {useAuthStore} from '@/store/auth'
import {authGlobals,mountLanguage,deferred} from '@/test-utils/authLanguage'
import Settings from './UserSettingsView.vue'
const state=vi.hoisted(()=>({route:null,router:null}))
vi.mock('vue-router',()=>({useRoute:()=>state.route,useRouter:()=>state.router,RouterLink:defineComponent({setup:(_,ctx)=>()=>h('a',ctx.slots.default?.())})}))
let w
afterEach(()=>{w?.unmount();vi.restoreAllMocks();vi.unstubAllGlobals()})
async function start(profile=false) {
 const pinia=authGlobals();state.route=reactive({name:'account',path:'/account',fullPath:profile?'/account?view=profile':'/account',query:profile?{view:'profile'}:{}});state.router={push:vi.fn(),replace:vi.fn()};const auth=useAuthStore();auth.setAuthContext(state.route.fullPath);auth.setAuth({id:1,name:'First',email:'first@test.local',preferred_language:'my'},'first')
 vi.spyOn(api,'get').mockResolvedValue({data:{success:false}})
 w=mountLanguage(Settings,new URL('./UserSettingsView.vue',import.meta.url),pinia,{}, {theme:ref('light'),toggleTheme(){},showToast(){}});await new Promise(r=>setTimeout(r,0));return auth
}
it.each([false,true])('obsolete profile response cannot replace new account or render success/error (%s)',async rejected=>{
 const auth=await start(true);w.find(n=>n.props.class==='edit-btn').props.onClick();await nextTick();w.find(n=>n.props.id==='pf-name').props['onUpdate:modelValue']('Changed');const d=deferred();vi.spyOn(api,'put').mockReturnValue(d.promise);const pending=w.find(n=>n.props.class==='save-btn-sm').props.onClick();await nextTick();auth.setAuth({id:2,name:'Second',preferred_language:'id'},'second');const before=w.text();if(rejected)d.reject(Error('old'));else d.resolve({data:{success:true,user:{id:1,name:'Changed',preferred_language:'my'}}});await pending;await nextTick();expect(auth.user.id).toBe(2);expect(auth.user.preferred_language).toBe('id');expect(w.text()).toBe(before)
})
it('late logout cannot navigate away from newer login',async()=>{
 const auth=await start();const d=deferred();vi.spyOn(api,'post').mockReturnValue(d.promise);const pending=w.find(n=>String(n.props.class).includes('logout-row')).props.onClick();auth.setAuth({id:2},'second');d.resolve({data:{success:true}});await pending;expect(auth.token).toBe('second');expect(state.router.push).not.toHaveBeenCalled()
})
