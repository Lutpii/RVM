<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Location, RvmMachine, User};
use App\Support\{AdminAudit, OpsPause};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LocationAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'locations' => Location::withCount('machines')->orderBy('id')->get()
            ->map(fn (Location $location) => $location->stationAttributes())]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $this->validateInput($request, true);
        return DB::transaction(function () use ($request, $input) {
            $admin = $this->lockActor($request);
            $this->validatePin($input);
            $location = Location::create($input);
            $after = $location->fresh()->stationAttributes(0);
            AdminAudit::record($admin, 'create_location', 'location', $location->id, __('messages.admin_station_created', ['name' => $location->name]),
                ['before' => null, 'after' => $after]);
            return response()->json(['success' => true, 'location' => $after], 201);
        }, 3);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $input = $this->validateInput($request, false);
        return DB::transaction(function () use ($request, $id, $input) {
            $admin = $this->lockActor($request);
            $machines = $this->lockMachines([$id]);
            $location = Location::whereKey($id)->lockForUpdate()->firstOrFail();
            $before = $location->stationAttributes($machines->count());
            $this->validatePin($input + $location->only(['latitude', 'longitude']));
            $location->update($input);
            $after = $location->stationAttributes($machines->count());
            AdminAudit::record($admin, 'update_location', 'location', $id, __('messages.admin_station_updated', ['name' => $location->name]),
                ['before' => $before, 'after' => $after]);
            return response()->json(['success' => true, 'location' => $after]);
        }, 3);
    }

    public function merge(Request $request, int $id): JsonResponse
    {
        $input = $request->validate(['target_id' => 'required|integer|exists:locations,id']);
        $targetId = (int) $input['target_id'];
        if ($targetId === $id) throw ValidationException::withMessages(['target_id' => __('messages.admin_station_merge_self')]);

        return DB::transaction(function () use ($request, $id, $targetId) {
            $admin = $this->lockActor($request);
            $machines = $this->lockMachines([$id, $targetId]);
            $locations = Location::whereIn('id', [$id, $targetId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $locations->get($id); $target = $locations->get($targetId);
            abort_unless($source, 404);
            if (!$target) throw ValidationException::withMessages(['target_id' => __('validation.exists', ['attribute' => 'target_id'])]);
            $moving = $machines->where('location_id', $id);
            $before = ['source' => $source->stationAttributes($moving->count()), 'target' => $target->stationAttributes($machines->count() - $moving->count()),
                'machines' => $moving->map(fn ($m) => ['id' => $m->id, 'location_id' => $m->location_id, 'is_demo' => $m->is_demo])->values()->all()];
            foreach ($moving as $machine) $machine->update(['location_id' => $targetId]);
            $source->delete();
            $after = $target->stationAttributes($machines->count());
            AdminAudit::record($admin, 'merge_location', 'location', $id, __('messages.admin_station_merged', ['name' => $source->name, 'target' => $target->name]),
                ['before' => $before, 'after' => ['target' => $after,
                    'machines' => $moving->map(fn ($m) => ['id' => $m->id, 'location_id' => $m->location_id, 'is_demo' => $m->is_demo])->values()->all()],
                    'target_id' => $targetId]);
            return response()->json(['success' => true, 'location' => $after]);
        }, 3);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id) {
            $admin = $this->lockActor($request);
            $machines = $this->lockMachines([$id]);
            $location = Location::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($machines->isNotEmpty()) return response()->json(['success' => false,
                'code' => 'station_has_machines', 'message' => __('messages.admin_station_has_machines')], 409);
            $before = $location->stationAttributes(0);
            $location->delete();
            AdminAudit::record($admin, 'delete_location', 'location', $id, __('messages.admin_station_deleted', ['name' => $location->name]),
                ['before' => $before, 'after' => null]);
            return response()->json(['success' => true]);
        }, 3);
    }

    private function lockActor(Request $request): User
    {
        OpsPause::assertOpen();
        $admin = User::whereIn('id', [$request->user()->id])->orderBy('id')->lockForUpdate()->firstOrFail();
        abort_unless($admin->isAdminRole() && $admin->account_status !== 'suspended', 403);
        return $admin;
    }

    private function lockMachines(array $locationIds)
    {
        // Current reads, in the same order as assignment/credit; held through audit.
        return RvmMachine::whereIn('location_id', $locationIds)->orderBy('id')->lockForUpdate()->get();
    }

    private function validateInput(Request $request, bool $creating): array
    {
        return $request->validate(['name' => ($creating ? 'required' : 'sometimes|required').'|string|max:255',
            'spot' => 'nullable|string|max:160', 'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180']);
    }

    private function validatePin(array $input): void
    {
        if (($input['latitude'] ?? null) === null xor ($input['longitude'] ?? null) === null) {
            throw ValidationException::withMessages(['latitude' => __('messages.admin_station_pin_pair'),
                'longitude' => __('messages.admin_station_pin_pair')]);
        }
    }
}
