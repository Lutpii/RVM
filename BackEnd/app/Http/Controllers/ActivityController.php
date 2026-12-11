<?php

namespace App\Http\Controllers;

use App\Services\ActivityTimeline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    public function index(Request $request, ActivityTimeline $timeline): JsonResponse
    {
        $filters = $request->validate([
            'user_id' => 'prohibited', 'cursor' => 'nullable|string|max:8192',
            'from' => 'nullable|string', 'to' => 'nullable|string',
            'kind' => 'nullable|in:all,recycling,rewards,adjustment,cashout,redemption',
            'material' => 'nullable|in:all,aluminum,plastic,paper',
        ]);
        return response()->json($timeline->page($request->user(), $filters, (bool) $request->attributes->get('via_kiosk_token')));
    }
}
