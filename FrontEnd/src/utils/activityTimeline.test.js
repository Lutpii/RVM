import { expect, it } from 'vitest'
import { presentActivityEvents, groupByDay } from './activityTimeline'

it('server_activity_reasons_after_seen_reset only projects public reason fields',()=>{
 const [row]=presentActivityEvents([{id:'adjustment-1',kind:'adjustment',points:'-9007199254740993',public_reason:{code:'demo_reset',text:'Demo points reset',internal_note:'SECRET'},item:{description:'Legacy fallback'}}])
 expect(row.publicReason).toEqual({code:'demo_reset',text:'Demo points reset'})
 expect(row.pointsChange).toBe('-9007199254740993')
 expect(JSON.stringify(row)).not.toContain('SECRET')
})

it('presents server events in server order without re-merging or filtering',()=>{
 const item={session_code:'CODE',machine_name:'Lobby',total_items:4}
 const rows=presentActivityEvents([{id:'session-1',kind:'session',occurred_at:'2026-12-02T16:00:00Z',currency:'demo',simulated:true,materials:['paper'],points:12,item},
  {id:'cashout-2',kind:'cashout',occurred_at:'2026-12-02T16:00:00Z',currency:'real',simulated:false,materials:[],points:-500,item:{amount_sen:500,status:'paid',destination:{type:'bank',provider:'Maybank'}}}])
 expect(rows.map(row=>row.id)).toEqual(['session-1','cashout-2'])
 expect(rows[0]).toMatchObject({sessionCode:'CODE',machineName:'Lobby',itemCount:4,pointsChange:12,isDemo:true,materials:['paper']})
 expect(rows[0].item).toBe(item);expect(rows[1]).toMatchObject({amountSen:500,status:'paid',destinationType:'bank',provider:'Maybank'})
})
it.each(['UTC','America/Los_Angeles','Asia/Tokyo'])('groups Malaysia midnight independently of device timezone (%s)', zone=>{
 const old=process.env.TZ;process.env.TZ=zone
 try {const groups=groupByDay([{id:'a',timestamp:'2026-12-02T16:00:00Z'},{id:'b',timestamp:'2026-12-02T15:59:59Z'}],new Date('2026-12-03T04:00:00Z'))
  expect(groups.map(g=>[g.kind,g.entries[0].id])).toEqual([['today','a'],['yesterday','b']])
 } finally {if(old===undefined)delete process.env.TZ;else process.env.TZ=old}
})

it('keeps refunds, voucher and cash-out status and provenance in the server projection',()=>{
 const item={reward_name:'Voucher',voucher_code:'CODE',status:'simulated_used',expires_at:null}
 const rows=presentActivityEvents([{id:'redemption-1',kind:'redemption',currency:'demo',simulated:true,points:-50,item},
  {id:'refund-1',kind:'refund',currency:'demo',simulated:true,points:50,item:{description:'Returned'}}])
 expect(rows[0]).toMatchObject({title:'Voucher',simulated:true,isDemo:true,item})
 expect(rows[1]).toMatchObject({title:'Returned',kind:'refund',pointsChange:50})
})
it('groups unknown timestamps last and retains server ordering within a day',()=>{
 const entries=[{id:'z',timestamp:'2026-12-02T16:00:00Z'},{id:'a',timestamp:'2026-12-02T16:00:00Z'},{id:'u',timestamp:null}]
 expect(groupByDay(entries,new Date('2026-12-03T00:00:00Z')).map(g=>[g.kind,g.entries.map(e=>e.id)])).toEqual([['today',['z','a']],['unknown',['u']]])
})
