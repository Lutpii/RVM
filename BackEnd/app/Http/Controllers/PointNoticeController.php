<?php

namespace App\Http\Controllers;

use App\Models\{PointNotice, User};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\DB;

class PointNoticeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_if($request->attributes->get('via_kiosk_token'), 403);
        $request->validate(['user_id' => 'prohibited']);
        $user = User::findOrFail($request->user()->id);
        abort_if($user->account_status === 'suspended', 403);
        $notices = PointNotice::where('user_id', $user->id)->where('currency', $user->isDemo() ? 'demo' : 'real')
            ->whereNull('seen_at')->orderBy('created_at')->orderBy('id')
            ->get(['id', 'currency', 'direction', 'points', 'balance_after', 'reason_code', 'reason_text', 'created_at']);
        return response()->json(['success' => true, 'notices' => $notices]);
    }

    public function seen(Request $request): JsonResponse
    {
        abort_if($request->attributes->get('via_kiosk_token'), 403);
        $data = $request->validate(['user_id' => 'prohibited', 'ids' => 'required|array|min:1',
            'ids.*' => 'required|integer|min:1']);
        // Acknowledgement remains writable during a pause. Lock the current owner
        // before notices to serialize role changes/deletion without admitting points.
        DB::transaction(function () use ($request, $data) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_if($user->account_status === 'suspended', 403);
            $query = PointNotice::where('user_id', $user->id)->where('currency', $user->isDemo() ? 'demo' : 'real')
                ->whereIn('id', $data['ids'])->whereNull('seen_at');
            $ids = (clone $query)->orderBy('id')->lockForUpdate()->pluck('id');
            if ($ids->isNotEmpty()) $query->whereIn('id', $ids)->update(['seen_at' => now()]);
        }, 3);
        return response()->json(['success' => true]);
    }
}
