<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{BinAlertEpisode, BinAlertNotification, RvmMachine, User};
use App\Services\{BinAlerts, BinLevels};
use App\Support\{AdminAudit, ReportingScope};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\DB;

class BinAlertAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $scope = ReportingScope::requested($request);
        // Reading is side-effect free; the scheduler/writers own reconciliation.
        $machines = ReportingScope::machines(RvmMachine::rvmOnly(),$scope)->orderBy('id')->get();
        $episodes = BinAlertEpisode::whereIn('machine_id',$machines->modelKeys())->whereNull('closed_at')->get()->keyBy(fn ($e) => $e->machine_id.':'.$e->material);
        $alerts=[];
        foreach ($machines as $machine) foreach (BinAlerts::MATERIALS as $material) {
            $level=(float) $machine->{$material.'_level'};
            $band=BinAlerts::band($level);
            if (!$band) continue;
            $episode=$episodes->get($machine->id.':'.$material);
            $alerts[]=['episode_id'=>$episode?->id,'machine_id'=>$machine->id,'machine_code'=>$machine->machine_code,
                'machine_name'=>$machine->name,'material'=>$material,'level'=>$level,'band'=>$band,
                'highest_band'=>$episode?->highest_band ?? $band,'acknowledged_by'=>$episode?->acknowledged_by,
                'acknowledged_at'=>$episode?->acknowledged_at?->toIso8601String()];
        }
        return response()->json(['success'=>true,'scope'=>$scope,'warning_count'=>count($alerts),'alerts'=>$alerts]);
    }

    public function acknowledge(Request $request, int $id): JsonResponse
    {
        $scope=ReportingScope::requested($request);
        $machineId=BinAlertEpisode::findOrFail($id)->machine_id;
        DB::transaction(function () use ($request,$scope,$id,$machineId) {
            // Acknowledgement remains writable during an operational pause.
            $actor=User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->isAdminRole() && $actor->account_status !== 'suspended',403);
            $machine=ReportingScope::machines(RvmMachine::query(),$scope)->whereKey($machineId)->lockForUpdate()->firstOrFail();
            $state=DB::table('bin_alert_states')->where('machine_id',$machineId)->where('current_episode_id',$id)->lockForUpdate()->first();
            abort_unless($state,409);
            $episode=BinAlertEpisode::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_if($episode->closed_at !== null,409);
            if (!$episode->acknowledged_at) {
                $episode->update(['acknowledged_by'=>$actor->id,'acknowledged_actor_id'=>$actor->id,'acknowledged_at'=>now()->utc()]);
                BinAlertNotification::where('episode_id',$id)->where('band','<=',$episode->highest_band)->whereIn('status',['pending','sending'])->update(['status'=>'cancelled']);
                AdminAudit::record($actor,'bin_alert_acknowledged','machine',$machineId,'Capacity alert acknowledged',
                    ['episode_id'=>$id,'material'=>$episode->material,'band'=>$episode->highest_band,'demo'=>(bool) $machine->is_demo],['binAlertAck',['name'=>$machine->name]]);
            }
        },3);
        return $this->index($request);
    }

    public function reset(Request $request, int $id): JsonResponse
    {
        $scope=ReportingScope::requested($request);
        $input=$request->validate(['materials'=>'required|array|min:1|max:3','materials.*'=>'required|distinct|in:aluminum,plastic,paper']);
        // No target/level aliases are accepted by the selected-emptying endpoint.
        abort_if(array_diff(array_keys($request->all()),['materials','scope','data']) !== [],422);
        $machine=ReportingScope::machines(RvmMachine::rvmOnly(),$scope)->findOrFail($id);
        app(BinLevels::class)->set($machine,array_fill_keys(array_map(fn ($m) => $m.'_level',$input['materials']),0),$request->user(),'pickup',$scope);
        return $this->index($request);
    }
}
