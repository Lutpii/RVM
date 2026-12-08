<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\LandingShowcase;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\DB;

class LandingShowcaseController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'showcase' => $this->present(LandingShowcase::state())]);
    }

    public function update(Request $request): JsonResponse
    {
        $input = $request->validate(['enabled' => ['required', 'boolean']]);
        $on = filter_var($input['enabled'], FILTER_VALIDATE_BOOLEAN);
        $state = DB::transaction(function () use ($request, $on) {
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->isAdminRole() && $actor->account_status !== 'suspended', 403);
            return LandingShowcase::set($on, $actor);
        }, 3);
        // After the commit, so a visitor never caches the old mode's numbers again.
        LandingShowcase::forgetCaches();

        return response()->json(['success' => true, 'showcase' => $this->present($state)]);
    }

    private function present(array $state): array
    {
        return [
            'enabled' => $state['enabled'] === true,
            'changed_at' => $state['changed_at'],
            'changed_by_name' => $state['changed_by'] ? User::whereKey($state['changed_by'])->value('name') : null,
        ];
    }
}
