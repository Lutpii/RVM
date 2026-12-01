import {it,expect} from 'vitest'
import {loadCashOutDraft,saveCashOutDraft,clearCashOutDraft} from './cashOutDraft'
it('typed drafts survive remounts and tab switches, isolated per user',()=>{
 const values={};const storage={getItem:k=>values[k]??null,setItem:(k,v)=>values[k]=v,removeItem:k=>delete values[k]}
 saveCashOutDraft(1,{picker:{type:'ewallet',mobile:'1234'}},storage);saveCashOutDraft(1,{amountText:'5'},storage)
 expect(loadCashOutDraft(1,storage)).toEqual({picker:{type:'ewallet',mobile:'1234'},amountText:'5'});expect(loadCashOutDraft(2,storage)).toEqual({})
 clearCashOutDraft(1,storage);expect(loadCashOutDraft(1,storage)).toEqual({})
})

it('drafts are separate per user and currency',()=>{
 const values={};const storage={getItem:k=>values[k]??null,setItem:(k,v)=>values[k]=v,removeItem:k=>delete values[k]}
 saveCashOutDraft(1,{amountText:'5'},storage,'demo');saveCashOutDraft(1,{amountText:'10'},storage,'real')
 expect(loadCashOutDraft(1,storage,'demo')).toEqual({amountText:'5'});clearCashOutDraft(1,storage,'demo')
 expect(loadCashOutDraft(1,storage,'real')).toEqual({amountText:'10'});expect(loadCashOutDraft(2,storage,'real')).toEqual({})
})
