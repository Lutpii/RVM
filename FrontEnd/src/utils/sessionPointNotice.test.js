import {it,expect} from 'vitest'
import {sessionPointNotice} from './sessionPointNotice'
const row=(points,is_demo=false,session_code='A')=>({points_earned:points,is_demo,session_code})
it('rise toasts difference once',()=>{expect(sessionPointNotice(row(5),row(10))).toEqual({points:5,simulated:false});expect(sessionPointNotice(row(10),row(10))).toBeNull()})
it('first load, a new session, and decreases do not toast',()=>{expect(sessionPointNotice(null,row(5))).toBeNull();expect(sessionPointNotice(row(5),row(20,false,'B'))).toBeNull();expect(sessionPointNotice(row(5),row(0))).toBeNull()})
it('demo rise is labelled simulated',()=>expect(sessionPointNotice(row(5,true),row(10,true))).toEqual({points:5,simulated:true}))
