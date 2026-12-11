<script setup>
import { computed, inject, shallowRef, watch, nextTick } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhMinusCircle, PhX } from '@phosphor-icons/vue'
import { sumPointValues, publicPointReason } from '@/utils/pointIntegers'
import ToastNotice from './ToastNotice.vue'

const props = defineProps({kind:{type:String,required:true}})
const feed = inject('pointNotices',null), {t} = useI18n()
const snapshot = shallowRef([]), busy = shallowRef(false), failed = shallowRef(false), confirmed = shallowRef(false)
let displayedScope = ''
function capture() {
  if (!feed || snapshot.value.length) return
  snapshot.value = feed.rows.value.filter(row=>row.direction === props.kind)
  displayedScope = feed.scope.value
  failed.value = false; confirmed.value = false
}
if (feed) watch([feed.rows,feed.scope],()=>{
  if (displayedScope !== feed.scope.value) {snapshot.value=[];busy.value=false;failed.value=false;confirmed.value=false}
  capture()
}, {immediate:true,flush:'sync'})
const summary = computed(()=>t(props.kind === 'add' ? 'pointChanges.added' : 'pointChanges.removed',{count:snapshot.value.length,total:sumPointValues(snapshot.value.map(row=>row.points))},snapshot.value.length))
const reason = row => publicPointReason({code:row.reason_code,text:row.reason_text},t) || t('pointChanges.noReason')
async function acknowledge() {
  if (!feed || busy.value || confirmed.value || !snapshot.value.length) return
  const identity=displayedScope, shown=snapshot.value
  busy.value = true; failed.value = false
  const success=await feed.ack(shown.map(row=>row.id),identity)
  if (displayedScope !== identity || snapshot.value !== shown) return
  busy.value=false;failed.value=!success;confirmed.value=success
  if(success && props.kind === 'remove'){snapshot.value=[];capture()}
}
if(feed) watch([snapshot,feed.visible],async()=>{
  if(props.kind !== 'add' || !feed.visible.value || !snapshot.value.length)return
  const shown=snapshot.value,identity=displayedScope
  await nextTick()
  if(snapshot.value === shown && displayedScope === identity && feed.visible.value) acknowledge()
}, {immediate:true})
function closeAddition(){if(busy.value || !confirmed.value)return;snapshot.value=[];capture()}
</script>
<template>
  <template v-if="feed">
    <ToastNotice v-if="kind === 'add' && snapshot.length" class="point-addition-toast" :message="summary" @close="closeAddition">
      <span v-if="snapshot[0].currency === 'demo'" class="point-simulated">{{ t('platform.simulated') }}</span>
      <ul class="point-reasons"><li v-for="row in snapshot" :key="row.id">+{{ row.points }} · {{ reason(row) }}</li></ul>
      <p v-if="failed" role="alert">{{ t('pointChanges.ackFailed') }}</p>
      <button v-if="failed" type="button" data-notice-ack-retry :disabled="busy" @click="acknowledge">{{ t('pointChanges.retry') }}</button>
    </ToastNotice>
    <!-- Same shape as the cash-out "Money sent" notice on Home. -->
    <div v-if="kind === 'remove' && snapshot.length" class="point-notice-card" role="status" aria-labelledby="point-removal-title" :aria-busy="busy">
      <span class="notice-icon"><PhMinusCircle :size="22" aria-hidden="true" /></span>
      <div class="notice-body">
        <strong id="point-removal-title">{{ summary }}</strong>
        <span v-if="snapshot[0].currency === 'demo'" class="point-simulated">{{ t('platform.simulated') }}</span>
        <ul class="point-reasons"><li v-for="row in snapshot" :key="row.id">−{{ row.points }} · {{ reason(row) }}</li></ul>
        <p v-if="failed" class="ack-failed" role="alert">{{ t('pointChanges.ackFailed') }}</p>
      </div>
      <button type="button" class="dismiss" data-notice-dismiss :aria-label="t(failed ? 'pointChanges.retry' : 'pointChanges.dismiss')" :disabled="busy" @click="acknowledge">
        <PhX :size="20" aria-hidden="true" />
      </button>
    </div>
    <p v-if="kind === 'remove' && feed.error.value" class="point-notice-card fetch-failed" role="alert"><span class="notice-body">{{ t('pointChanges.fetchFailed') }}</span> <button type="button" class="retry" data-notice-fetch-retry @click="feed.refresh">{{ t('pointChanges.retry') }}</button></p>
  </template>
</template>
<style scoped>
/* Below the top navigation, so it never covers it; ordinary toasts stay at the bottom. */
.point-addition-toast { top:calc(80px + env(safe-area-inset-top)); bottom:auto; }
.point-notice-card { display:flex; align-items:flex-start; gap:10px; padding:10px; margin:12px 0 0; border:1px solid var(--border); border-radius:12px; background:var(--bg-card); color:var(--text-primary); overflow-wrap:anywhere; }
.notice-icon { display:inline-flex; align-items:center; justify-content:center; flex:none; width:36px; height:36px; border-radius:50%; background:rgba(220,38,38,.10); color:#b91c1c; }
[data-theme="dark"] .notice-icon { background:rgba(248,113,113,.15); color:#fca5a5; }
.notice-body { flex:1; min-width:0; font-size:14px; }
.notice-body strong { display:block; font-size:15px; line-height:1.4; }
.point-reasons { padding-left:18px; margin:4px 0 0; max-height:35dvh; overflow:auto; line-height:1.5; color:var(--text-secondary); }
.point-simulated { display:block; font-weight:700; color:var(--text-secondary); }
.ack-failed { margin:6px 0 0; color:#b91c1c; }
[data-theme="dark"] .ack-failed { color:#fca5a5; }
.fetch-failed { align-items:center; }
.dismiss { display:inline-flex; align-items:center; justify-content:center; flex:none; width:44px; height:44px; padding:0; border:0; border-radius:8px; background:transparent; color:var(--text-secondary); cursor:pointer; }
.retry { min-height:44px; padding:8px 12px; background:var(--bg-card); color:var(--text-primary); border:1px solid var(--border); border-radius:8px; cursor:pointer; }
button:focus-visible { outline:2px solid #15803d; outline-offset:3px; } button:disabled { opacity:.6; cursor:wait; }
</style>
