import {it,expect} from 'vitest'
import {takeSessionIntro} from './sessionIntro'
it('shows once per session code, including after reload',()=>{
 const values={};const storage={getItem:k=>values[k]??null,setItem:(k,v)=>values[k]=v}
 expect(takeSessionIntro('A',storage)).toBe(true);expect(takeSessionIntro('A',storage)).toBe(false);expect(takeSessionIntro('B',storage)).toBe(true)
})
