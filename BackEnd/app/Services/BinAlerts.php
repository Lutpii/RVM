<?php

namespace App\Services;

use App\Models\{BinAlertEpisode, BinAlertNotification, RvmMachine};
use App\Services\CashOut\TelegramClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BinAlerts
{
    public const MATERIALS = ['aluminum','plastic','paper'];
    private bool $reconciling = false;

    public static function band(float $level): int
    {
        return $level >= 100 ? 100 : ($level >= 90 ? 90 : ($level >= 80 ? 80 : 0));
    }

    public function evaluate(RvmMachine $machine): void
    {
        DB::transaction(function () use ($machine) {
            $machine = RvmMachine::whereKey($machine->id)->lockForUpdate()->firstOrFail();
            if (($machine->machine_type ?? 'rvm') !== 'rvm') return;
            foreach (self::MATERIALS as $material) {
                $level = (float) $machine->{$material.'_level'};
                $band = self::band($level);
                $state = DB::table('bin_alert_states')->where('machine_id',$machine->id)->where('material',$material)->lockForUpdate()->first();
                if (!$state && !$band) continue;
                if (!$state) {
                    $stateId = DB::table('bin_alert_states')->insertGetId(['machine_id'=>$machine->id,'material'=>$material,'created_at'=>now()->utc(),'updated_at'=>now()->utc()]);
                    $state = (object) ['id'=>$stateId,'current_episode_id'=>null];
                }
                $episode = $state->current_episode_id ? BinAlertEpisode::whereKey($state->current_episode_id)->lockForUpdate()->firstOrFail() : null;
                if ($episode && $level < 75) {
                    $episode->update(['closed_at'=>now()->utc()]);
                    BinAlertNotification::where('episode_id',$episode->id)->whereIn('status',['pending','sending'])->update(['status'=>'cancelled']);
                    DB::table('bin_alert_states')->where('id',$state->id)->update(['current_episode_id'=>null,'updated_at'=>now()->utc()]);
                    continue;
                }
                if (!$episode && $band) {
                    $episode = BinAlertEpisode::create(['machine_id'=>$machine->id,'material'=>$material,'highest_band'=>$band,'opened_at'=>now()->utc()]);
                    DB::table('bin_alert_states')->where('id',$state->id)->update(['current_episode_id'=>$episode->id,'updated_at'=>now()->utc()]);
                }
                if (!$episode) continue;
                if ($band > $episode->highest_band) {
                    $episode->update(['highest_band'=>$band,'acknowledged_by'=>null,'acknowledged_at'=>null,'acknowledged_actor_id'=>null]);
                }
                // Suppress superseded severities as well as decreases. Sent history is immutable.
                BinAlertNotification::where('episode_id',$episode->id)->whereIn('status',['pending','sending'])
                    ->where(fn ($q) => $q->where('band','>',$band)->orWhere('band','<',$band))->update(['status'=>'cancelled']);
                if ($machine->is_demo || !$band || $episode->acknowledged_at) continue;
                $initial = BinAlertNotification::where('episode_id',$episode->id)->where('band',$band)->where('slot',0)->lockForUpdate()->first();
                if (!$initial && $band === $episode->highest_band) {
                    $this->queue($episode,$band,0);
                } elseif ($initial?->status === 'cancelled') {
                    $initial->update(['status'=>'pending','next_attempt_at'=>$initial->next_attempt_at->max($this->deliveryTime($band))]);
                } elseif ($initial?->status === 'sent' && $band >= 90 && $episode->last_notified_at
                    && $episode->last_notified_at->lte(now()->utc()->subHours(6))) {
                    $active = BinAlertNotification::where('episode_id',$episode->id)->where('band',$band)->where('slot','>',0)->whereIn('status',['pending','sending'])->lockForUpdate()->first();
                    if (!$active) {
                        $slot = (int) BinAlertNotification::where('episode_id',$episode->id)->where('band',$band)->orderByDesc('slot')->lockForUpdate()->value('slot') + 1;
                        $this->queue($episode,$band,$slot);
                    }
                }
            }
        },3);
    }

    private function queue(BinAlertEpisode $episode, int $band, int $slot): void
    {
        BinAlertNotification::create(['episode_id'=>$episode->id,'band'=>$band,'slot'=>$slot,'status'=>'pending','next_attempt_at'=>$this->deliveryTime($band)]);
        if (!$this->reconciling && $band === 100 && $slot === 0) DB::afterCommit(fn () => $this->sendDue());
    }

    private function deliveryTime(int $band): Carbon
    {
        $time = now()->setTimezone('Asia/Kuala_Lumpur');
        if ($band < 100 && ($time->hour >= 22 || $time->hour < 7)) {
            if ($time->hour >= 22) $time->addDay();
            $time->startOfDay()->addHours(7);
        }
        return $time->utc();
    }

    public function reconcileExisting(): int
    {
        $count=0;
        $this->reconciling = true;
        try {
            RvmMachine::rvmOnly()->orderBy('id')->chunkById(100,function ($machines) use (&$count) {
                foreach ($machines as $machine) { $this->evaluate($machine); $count++; }
            });
        } finally { $this->reconciling = false; }
        return $count;
    }

    public function sendDue(): int
    {
        // Candidate discovery is unlocked. Claim and pre-send recheck always use current rows.
        $ids = BinAlertNotification::where(fn ($q) => $q->where('status','pending')->where('next_attempt_at','<=',now()->utc()))
            ->orWhere(fn ($q) => $q->where('status','sending')->where('lease_until','<=',now()->utc()))->orderBy('id')->pluck('id');
        $sent=0;
        foreach ($ids as $id) {
            $claim = $this->claim((int) $id);
            if (!$claim) continue;
            [$notification,$episode,$machine] = $claim;
            // External I/O is outside all database transactions and retry closures.
            try {
                $escape = fn ($value) => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
                $html = '<b>'.$escape(__('messages.bin_alert_title',['band'=>$notification->band]))."</b>\n"
                    .$escape($machine->machine_code.' — '.$machine->name)."\n"
                    .$escape(__('messages.bin_alert_reading',['material'=>__('messages.materials.'.$episode->material),
                        'level'=>(float) $machine->{$episode->material.'_level'}]));
                $messageId = app(TelegramClient::class)->send($html);
            } catch (\Throwable $e) { $messageId=null; }
            $sent += (int) DB::transaction(function () use ($notification,$episode,$machine,$messageId) {
                RvmMachine::whereKey($machine->id)->lockForUpdate()->firstOrFail();
                $episode = BinAlertEpisode::whereKey($episode->id)->lockForUpdate()->firstOrFail();
                $row = BinAlertNotification::whereKey($notification->id)->lockForUpdate()->firstOrFail();
                if ($row->lease_token !== $notification->lease_token) return false;
                if ($messageId !== null && $messageId > 0) {
                    $row->update(['status'=>'sent','telegram_message_id'=>$messageId,'sent_at'=>now()->utc(),'last_error'=>null,'lease_token'=>null,'lease_until'=>null]);
                    $episode->update(['last_notified_at'=>now()->utc()]);
                    return true;
                }
                $delay = [1,5,15,60][min(3,$row->attempts-1)];
                $row->update(['status'=>$row->status === 'cancelled' ? 'cancelled' : 'pending',
                    'next_attempt_at'=>now()->utc()->addMinutes($delay),'last_error'=>'Telegram delivery failed.', 'lease_token'=>null,'lease_until'=>null]);
                return false;
            },3);
        }
        return $sent;
    }

    private function claim(int $id): ?array
    {
        $candidate = BinAlertNotification::find($id);
        if (!$candidate) return null;
        $episodeId = $candidate->episode_id;
        $machineId = BinAlertEpisode::findOrFail($episodeId)->machine_id;
        return DB::transaction(function () use ($id,$episodeId,$machineId) {
            $machine = RvmMachine::whereKey($machineId)->lockForUpdate()->firstOrFail();
            $episode = BinAlertEpisode::whereKey($episodeId)->lockForUpdate()->firstOrFail();
            $row = BinAlertNotification::whereKey($id)->lockForUpdate()->firstOrFail();
            if (!($row->status === 'pending' && $row->next_attempt_at->lte(now()->utc()))
                && !($row->status === 'sending' && $row->lease_until?->lte(now()->utc()))) return null;
            $band = self::band((float) $machine->{$episode->material.'_level'});
            if ($machine->is_demo || $episode->closed_at || $episode->acknowledged_at || $band !== $row->band) {
                $row->update(['status'=>'cancelled']); return null;
            }
            $safe = $this->deliveryTime($row->band);
            if ($safe->gt(now()->utc())) { $row->update(['status'=>'pending','next_attempt_at'=>$safe,'lease_token'=>null,'lease_until'=>null]); return null; }
            if ($row->slot > 0 && (!$episode->last_notified_at || $episode->last_notified_at->gt(now()->utc()->subHours(6)))) {
                $row->update(['status'=>'cancelled']); return null;
            }
            $row->update(['status'=>'sending','attempts'=>$row->attempts+1,'lease_token'=>(string) Str::uuid(),'lease_until'=>now()->utc()->addMinutes(2)]);
            return [$row,$episode,$machine];
        },3);
    }
}
